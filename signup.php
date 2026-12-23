<?php
/** GMM: store signup page (main domain only). */
session_start();

require __DIR__ . '/system/gmm/Provision.php';

$conf = GmmProvision::conf();
$host = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));

if (!($host === $conf['main_domain'] || $host === 'www.' . $conf['main_domain'] || in_array($host, $conf['main_hosts'], true))) {
	http_response_code(404);
	exit('Not found');
}

if (($conf['local_mode'] ?? true) !== false) {
	http_response_code(403);
	exit('Store signup is available on the live website only.');
}

function e(string $v): string {
	return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['csrf'])) {
	$_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$themes = GmmProvision::signupThemes();
$error = '';
$done = null;
$val = ['name' => '', 'sub' => '', 'owner' => '', 'email' => '', 'theme' => 'ecommerce'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	foreach ($val as $k => $_) {
		$val[$k] = trim((string)($_POST[$k] ?? ''));
	}

	$ip = GmmProvision::clientIp();
	$rateDir = GmmProvision::root() . 'system/storage/tenants/_rate';
	$rateFile = $rateDir . '/' . md5($ip) . '.json';
	@mkdir($rateDir, 0775, true);

	$hits = array_filter((array)json_decode((string)@file_get_contents($rateFile), true), fn($t) => $t > time() - 3600);

	if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
		$error = 'Page purana ho gaya. Dobara try karo.';
	} elseif (!empty($_POST['website'])) {
		$error = 'Request rok di gayi.';
	} elseif (count($hits) >= (int)($conf['signups_per_hour'] ?? 3)) {
		$error = 'Bahut zyada koshish ho gayi. Kuch der baad dobara try karo.';
	} elseif (($pass = (string)($_POST['pass'] ?? '')) !== (string)($_POST['pass2'] ?? '')) {
		$error = 'Dono password same nahi hain.';
	} else {
		try {
			$done = GmmProvision::create(['sub' => $val['sub'], 'name' => $val['name'], 'email' => $val['email'], 'user' => $val['owner'], 'pass' => $pass, 'theme' => $val['theme'], 'ip' => $ip]);

			$hits[] = time();
			@file_put_contents($rateFile, json_encode(array_values($hits)));
			$_SESSION['csrf'] = bin2hex(random_bytes(16));
		} catch (InvalidArgumentException $ex) {
			$error = $ex->getMessage();
		} catch (Throwable $ex) {
			error_log('GMM signup: ' . $ex->getMessage());
			$error = 'Store abhi nahi ban saka. Thodi der baad dobara try karo.';
		}
	}
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create your online store</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:Inter,'Segoe UI',system-ui,Arial,sans-serif;background:#f1f1f1;color:#1f2328}
header{background:#000;color:#2aa5ff;padding:1rem 1.5rem;font-size:1.6rem;font-weight:800;font-style:italic}
main{max-width:620px;margin:2rem auto;padding:0 1rem}.card{background:#fff;border:1px solid #e3e3e3;border-radius:26px;padding:2rem}
h1{margin:0 0 .3rem;font-size:1.7rem}p.sub{margin:0 0 1.5rem;color:#666}label{display:block;font-weight:600;margin:1rem 0 .3rem}
input,select{width:100%;padding:.8rem 1rem;border:1px solid #d8d8d8;border-radius:14px;font-size:1rem;background:#fff}
input:focus,select:focus{outline:0;border-color:#1d6dff;box-shadow:0 0 0 3px rgba(29,109,255,.15)}
.addr{display:flex;align-items:center;gap:.4rem}.addr span{white-space:nowrap;color:#666}
button{margin-top:1.5rem;width:100%;padding:.95rem;border:0;border-radius:12px;background:#222;color:#fff;font-size:1.05rem;font-weight:600;cursor:pointer}button:hover{background:#000}
.err{background:#fdecec;border:1px solid #f6b5b5;color:#b91c1c;border-radius:14px;padding:.8rem 1rem;margin-bottom:1rem}
.ok{background:#e7f8ec;border:1px solid #a7e5b8;border-radius:14px;padding:1rem 1.2rem;margin:1rem 0}.ok a{color:#1d6dff}
small{color:#777}.hp{position:absolute;left:-9999px}code{background:#f3f3f3;padding:.15rem .4rem;border-radius:6px}
</style></head><body>
<header>gmm</header>
<main><div class="card">
<?php if ($done): ?>
	<h1>Your store is ready!</h1>
	<div class="ok">
		<p><b>Store:</b> <a href="<?= e($done['url']) ?>"><?= e($done['url']) ?></a></p>
		<p><b>Admin panel:</b> <a href="<?= e($done['admin']) ?>"><?= e($done['admin']) ?></a></p>
		<p><b>Username:</b> <?= e($done['user']) ?> (password wahi jo aapne diya)</p>
	</div>
	<?php if (!empty($conf['local_mode'])): ?><p><small>Local testing: agar address na khule to <code>127.0.0.1 <?= e($done['host']) ?></code> ko /etc/hosts me jodo (ya <code>gmm-hosts-sync</code> chalao).</small></p><?php endif; ?>
<?php else: ?>
	<h1>Create your online store</h1>
	<p class="sub">Apna store 1 minute me taiyar. Alag address, alag panel, alag data.</p>
	<?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
	<form method="post" autocomplete="off">
		<input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
		<div class="hp"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
		<label>Store name</label><input name="name" value="<?= e($val['name']) ?>" maxlength="80" required>
		<label>Store address</label>
		<div class="addr"><input name="sub" id="sub" value="<?= e($val['sub']) ?>" maxlength="24" placeholder="myshop" required><span>.<?= e($conf['main_domain']) ?></span></div>
		<small>Chhote letters aur numbers, 3 se 24.</small>
		<label>Your name (login username)</label><input name="owner" value="<?= e($val['owner']) ?>" maxlength="30" required>
		<label>Email</label><input type="email" name="email" value="<?= e($val['email']) ?>" required>
		<label>Password</label><input type="password" name="pass" minlength="8" required>
		<label>Confirm password</label><input type="password" name="pass2" minlength="8" required>
		<label>Choose a design</label>
		<select name="theme"><?php foreach ($themes as $code => $title): ?><option value="<?= e($code) ?>"<?= $val['theme'] === $code ? ' selected' : '' ?>><?= e($title) ?></option><?php endforeach; ?></select>
		<button type="submit">Create my store</button>
	</form>
	<script>document.getElementById('sub').addEventListener('input',function(){this.value=this.value.toLowerCase().replace(/[^a-z0-9]/g,'');});</script>
<?php endif; ?>
</div></main></body></html>
