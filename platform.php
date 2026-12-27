<?php
/** GMM platform admin: all stores, plans, payments, settings. Main domain only. */
session_start();
require __DIR__ . '/system/gmm/Provision.php';

$conf = GmmProvision::conf();
$host = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));

if (!($host === $conf['main_domain'] || $host === 'www.' . $conf['main_domain'] || in_array($host, $conf['main_hosts'], true))) {
	http_response_code(404);
	exit('Not found');
}

function e($v): string {
	return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

$ip = GmmProvision::clientIp();
$lockDir = GmmProvision::root() . 'system/storage/tenants/_rate';
$lockFile = $lockDir . '/platform_' . md5($ip) . '.json';
@mkdir($lockDir, 0775, true);

$hash = GmmSettings::get('platform_password_hash');
$flash = $_SESSION['flash'] ?? '';
$flashErr = $_SESSION['flash_err'] ?? '';
unset($_SESSION['flash'], $_SESSION['flash_err']);

if (empty($_SESSION['pcsrf'])) {
	$_SESSION['pcsrf'] = bin2hex(random_bytes(16));
}

$self = strtok($_SERVER['REQUEST_URI'] ?? 'platform.php', '?');
$tab = (string)($_GET['tab'] ?? 'stores');
$login = !empty($_SESSION['platform_ok']);
$loginErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$action = (string)($_POST['action'] ?? '');

	if ($action === 'login') {
		$fails = array_filter((array)json_decode((string)@file_get_contents($lockFile), true), fn($t) => $t > time() - 600);

		if (count($fails) >= 5) {
			$loginErr = 'Bahut galat koshish. 10 minute baad try karo.';
		} elseif ($hash !== '' && password_verify((string)($_POST['password'] ?? ''), $hash)) {
			session_regenerate_id(true);
			$_SESSION['platform_ok'] = true;
			$_SESSION['pcsrf'] = bin2hex(random_bytes(16));
			@unlink($lockFile);
			header('Location: ' . $self);
			exit;
		} else {
			$fails[] = time();
			@file_put_contents($lockFile, json_encode(array_values($fails)));
			$loginErr = 'Password galat hai.';
		}
	} elseif ($login && hash_equals($_SESSION['pcsrf'], (string)($_POST['csrf'] ?? ''))) {
		try {
			$sub = (string)($_POST['sub'] ?? '');

			switch ($action) {
				case 'logout':
					$_SESSION = [];
					session_destroy();
					header('Location: ' . $self);
					exit;

				case 'create':
					$r = GmmProvision::create(['sub' => $sub, 'name' => $_POST['name'] ?? '', 'email' => $_POST['email'] ?? '', 'user' => $_POST['user'] ?? '', 'pass' => $_POST['pass'] ?? '', 'theme' => $_POST['theme'] ?? 'ecommerce', 'plan' => $_POST['plan'] ?? 'trial', 'ip' => $ip]);
					$_SESSION['flash'] = 'Store ban gaya: ' . $r['url'];
					break;

				case 'suspend':
				case 'activate':
					GmmProvision::setStatus($sub, $action === 'suspend' ? 'suspended' : 'active');
					$_SESSION['flash'] = $sub . ($action === 'suspend' ? ' suspend kiya' : ' activate kiya');
					break;

				case 'delete':
					if (($_POST['confirm'] ?? '') !== $sub) {
						throw new InvalidArgumentException('Delete ke liye store ka naam sahi likho.');
					}

					GmmProvision::delete($sub);
					$_SESSION['flash'] = $sub . ' hamesha ke liye hata diya';
					break;

				case 'extend':
					$_SESSION['flash'] = $sub . ' ab ' . GmmProvision::extend($sub, max(1, min(3650, (int)($_POST['days'] ?? 30)))) . ' tak chalega';
					break;

				case 'plan':
					GmmProvision::setPlan($sub, (string)($_POST['plan'] ?? ''));
					$_SESSION['flash'] = $sub . ' ka plan badal diya';
					break;

				case 'domain':
					if (!empty($_POST['remove'])) {
						GmmProvision::removeCustomDomain($sub);
						$_SESSION['flash'] = $sub . ' ka custom domain hata diya';
					} else {
						$_SESSION['flash'] = $sub . ' par ' . GmmProvision::setCustomDomain($sub, (string)($_POST['domain'] ?? ''), !empty($_POST['skipdns'])) . ' laga diya';
					}
					break;

				case 'saveplan':
					GmmProvision::savePlan(strtolower(trim((string)($_POST['code'] ?? ''))), trim((string)($_POST['name'] ?? '')), max(0, (int)($_POST['price'] ?? 0)), max(1, (int)($_POST['days'] ?? 30)), empty($_POST['active']) ? 0 : 1, (int)($_POST['sort'] ?? 0));
					$_SESSION['flash'] = 'Plan save ho gaya';
					break;

				case 'settings':
					foreach (['mail_transport', 'mail_from', 'mail_from_name', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user', 'razorpay_key_id'] as $k) {
						GmmSettings::set($k, trim((string)($_POST[$k] ?? '')));
					}

					GmmSettings::set('razorpay_mock', empty($_POST['razorpay_mock']) ? '0' : '1');

					foreach (['smtp_pass', 'razorpay_key_secret', 'razorpay_webhook_secret'] as $k) {
						if (trim((string)($_POST[$k] ?? '')) !== '') {
							GmmSettings::set($k, trim((string)$_POST[$k]));
						}
					}

					$_SESSION['flash'] = 'Settings save ho gayi';
					break;

				case 'apisettings':
					GmmSettings::set('api_origins', trim((string)($_POST['api_origins'] ?? '')));
					GmmSettings::set('api_require_key', empty($_POST['api_require_key']) ? '0' : '1');

					if (trim((string)($_POST['api_key_secret'] ?? '')) !== '') {
						GmmSettings::set('api_key_secret', trim((string)$_POST['api_key_secret']));
					}

					$_SESSION['flash'] = 'API settings save ho gayi';
					break;

				case 'assign':
					GmmProvision::assignStore($sub, (string)($_POST['email'] ?? ''));
					$_SESSION['flash'] = $sub . ' ab ' . trim((string)$_POST['email']) . ' ke account me hai';
					break;

				case 'clientstatus':
					GmmProvision::clientSetStatus((int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''));
					$_SESSION['flash'] = 'Client ka status badal diya';
					break;

				case 'portal':
					foreach (['brand_name', 'default_theme', 'support_whatsapp', 'support_email', 'terms_url', 'privacy_url'] as $k) {
						GmmSettings::set($k, trim((string)($_POST[$k] ?? '')));
					}

					$_SESSION['flash'] = 'Portal settings save ho gayi';
					break;

				case 'mailtest':
					$_SESSION['flash'] = GmmMail::send((string)($_POST['to'] ?? ''), 'GMM test email', '<p>Test email.</p>') ? 'Test email bhej di (transport: ' . GmmSettings::get('mail_transport', 'log') . ')' : 'Email nahi gayi';
					break;

				case 'cron':
					$r = GmmProvision::cron();
					$_SESSION['flash'] = 'Cron chala: ' . $r['suspended'] . ' suspend, ' . $r['warned'] . ' warning';
					break;

				case 'sync':
					$r = GmmProvision::sync();
					$_SESSION['flash'] = count($r) . ' store(s) main store ke saath update ho gaye';
					break;
			}
		} catch (InvalidArgumentException $ex) {
			$_SESSION['flash_err'] = $ex->getMessage();
		} catch (Throwable $ex) {
			error_log('GMM platform: ' . $ex->getMessage());
			$_SESSION['flash_err'] = 'Kaam nahi ho saka: ' . $ex->getMessage();
		}

		header('Location: ' . $self . '?tab=' . urlencode($tab));
		exit;
	}
}

$themes = $login ? GmmProvision::themes() : [];
$plans = $login ? GmmProvision::plans() : [];
$stores = $login ? GmmProvision::listing() : [];
$stats = $login ? GmmProvision::stats() : [];
$scheme = $conf['scheme'] ?? 'http';
$csrf = $_SESSION['pcsrf'];

function pform(string $action, string $csrf, array $hidden = [], string $inner = '', string $cls = 'inl'): string {
	$h = '<form method="post" class="' . $cls . '"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="action" value="' . e($action) . '">';

	foreach ($hidden as $k => $v) {
		$h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
	}

	return $h . $inner . '</form>';
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Platform admin</title>
<style>
*{box-sizing:border-box}body{margin:0;font-family:Inter,'Segoe UI',Arial,sans-serif;background:#f1f1f1;color:#1f2328;font-size:15px}
header{background:#000;color:#fff;padding:.8rem 1.5rem;display:flex;justify-content:space-between;align-items:center}header b{color:#2aa5ff;font-size:1.5rem;font-style:italic}
nav a{color:#ccc;text-decoration:none;margin-left:1.2rem}nav a.on,nav a:hover{color:#fff;border-bottom:2px solid #2aa5ff}main{max-width:1250px;margin:1.5rem auto;padding:0 1rem}
.card{background:#fff;border:1px solid #e3e3e3;border-radius:22px;padding:1.4rem;margin-bottom:1.2rem;overflow-x:auto}h2{margin:.2rem 0 1rem}
.stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem;margin-bottom:1.2rem}.stat{background:#fff;border:1px solid #e3e3e3;border-radius:18px;padding:1rem;text-align:center}.stat b{display:block;font-size:1.7rem}
table{width:100%;border-collapse:collapse}th,td{padding:.6rem .5rem;border-bottom:1px solid #eee;text-align:left;vertical-align:middle}th{font-size:.8rem;color:#666;text-transform:uppercase}
input,select{padding:.5rem .7rem;border:1px solid #d3d3d3;border-radius:10px;font-size:.9rem;max-width:100%}.inl{display:inline-flex;gap:.3rem;align-items:center;margin:.1rem}
button{padding:.45rem .9rem;border:0;border-radius:9px;background:#222;color:#fff;cursor:pointer;font-size:.85rem}button.r{background:#ef4444}button.g{background:#16a34a}button.l{background:#fff;color:#222;border:1px solid #ccc}
.pill{display:inline-block;padding:.15rem .6rem;border-radius:999px;font-size:.75rem;font-weight:600}.active{background:#e7f8ec;color:#14532d}.suspended{background:#fdecec;color:#b91c1c}.provisioning{background:#fff4e0;color:#a15c00}
.ok{background:#e7f8ec;border:1px solid #a7e5b8;border-radius:14px;padding:.7rem 1rem;margin-bottom:1rem}.err{background:#fdecec;border:1px solid #f6b5b5;color:#b91c1c;border-radius:14px;padding:.7rem 1rem;margin-bottom:1rem}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.8rem}label{font-weight:600;font-size:.85rem;display:block;margin-bottom:.2rem}small{color:#777}a{color:#1d6dff}details summary{cursor:pointer;color:#1d6dff}
</style></head><body>
<?php if (!$login): ?>
<header><b>gmm</b><span>Platform admin</span></header>
<main><div class="card" style="max-width:420px;margin:3rem auto"><h2>Login</h2>
<?php if ($hash === ''): ?><div class="err">Platform password set nahi hai. Terminal me chalao: <code>gmm-tenant platform-password</code></div><?php endif; ?>
<?php if ($loginErr): ?><div class="err"><?= e($loginErr) ?></div><?php endif; ?>
<form method="post"><input type="hidden" name="action" value="login"><label>Password</label><input type="password" name="password" style="width:100%" autofocus required><p><button type="submit">Login</button></p></form></div></main>
<?php else: ?>
<header><b>gmm</b><nav><?php foreach (['stores' => 'Stores', 'clients' => 'Clients', 'create' => 'New store', 'plans' => 'Plans', 'payments' => 'Payments', 'settings' => 'Settings'] as $k => $v): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><?= $v ?></a><?php endforeach; ?></nav><?= pform('logout', $csrf, [], '<button class="l">Logout</button>') ?></header>
<main>
<?php if ($flash): ?><div class="ok"><?= e($flash) ?></div><?php endif; ?>
<?php if ($flashErr): ?><div class="err"><?= e($flashErr) ?></div><?php endif; ?>

<?php if ($tab === 'stores'): ?>
	<div class="stats"><div class="stat"><b><?= $stats['total'] ?></b>Stores</div><div class="stat"><b><?= $stats['active'] ?></b>Active</div><div class="stat"><b><?= $stats['suspended'] ?></b>Suspended</div><div class="stat"><b><?= $stats['expiring'] ?></b>Expiring (7 din)</div><div class="stat"><b>Rs <?= number_format($stats['revenue']) ?></b>Is mahine</div></div>
	<div class="card"><h2>All stores</h2>
	<p><?= pform('cron', $csrf, [], '<button class="l">Expiry check abhi chalao</button>') ?> <?= pform('sync', $csrf, [], '<button class="l">Sab stores ko main store se update karo</button>') ?></p>
	<table><tr><th>Store</th><th>Owner</th><th>Plan</th><th>Expiry</th><th>Status</th><th>Links</th><th>Actions</th></tr>
	<?php foreach ($stores as $s): $expired = $s['expires_at'] && $s['expires_at'] < date('Y-m-d'); $state = ($s['status'] === 'active' && $expired) ? 'suspended' : $s['status']; $u = $scheme . '://' . $s['sub'] . '.' . $conf['main_domain'] . '/'; ?>
	<tr><td><b><?= e($s['store_name']) ?></b><br><small><?= e($s['sub']) ?> &middot; <?= e($s['theme']) ?> &middot; <?= e(substr($s['created_at'], 0, 10)) ?></small></td>
	<td><?= e($s['owner_email']) ?></td>
	<td><?= pform('plan', $csrf, ['sub' => $s['sub']], '<select name="plan" onchange="this.form.submit()">' . implode('', array_map(fn($p) => '<option value="' . e($p['code']) . '"' . ($p['code'] === $s['plan'] ? ' selected' : '') . '>' . e($p['name']) . '</option>', $plans)) . '</select>') ?></td>
	<td><?= $s['expires_at'] ? e($s['expires_at']) : '<small>no expiry</small>' ?><br><?= pform('extend', $csrf, ['sub' => $s['sub']], '<input name="days" value="30" size="3"><button class="l">+ din</button>') ?></td>
	<td><span class="pill <?= e($state) ?>"><?= e($state) ?><?= $s['blocked'] ? ' (manual)' : '' ?></span></td>
	<td><a href="<?= e($u) ?>" target="_blank">Store</a> &middot; <a href="<?= e(GmmProvision::ssoUrl($s['sub'])) ?>" target="_blank">Panel</a><?php if ($s['custom_domain']): ?><br><small><?= e($s['custom_domain']) ?></small><?php endif; ?></td>
	<td><?= $s['status'] === 'suspended' ? pform('activate', $csrf, ['sub' => $s['sub']], '<button class="g">Activate</button>') : pform('suspend', $csrf, ['sub' => $s['sub']], '<button class="r">Suspend</button>') ?>
	<details><summary>Aur</summary>
	<?= pform('assign', $csrf, ['sub' => $s['sub']], '<input name="email" type="email" placeholder="client ka email" required><button class="l">Client ko do</button>') ?>
	<?= pform('domain', $csrf, ['sub' => $s['sub']], '<input name="domain" placeholder="www.apnashop.com" value="' . e((string)$s['custom_domain']) . '"><label><input type="checkbox" name="skipdns" value="1"> DNS skip</label><button class="l">Domain</button>') ?>
	<?php if ($s['custom_domain']): ?><?= pform('domain', $csrf, ['sub' => $s['sub'], 'remove' => 1], '<button class="l">Domain hatao</button>') ?><?php endif; ?>
	<?= pform('delete', $csrf, ['sub' => $s['sub']], '<input name="confirm" placeholder="naam likho: ' . e($s['sub']) . '" size="14"><button class="r" onclick="return confirm(\'Poora data hamesha ke liye hat jayega. Pakka?\')">Delete</button>') ?></details></td></tr>
	<?php endforeach; ?>
	<?php if (!$stores): ?><tr><td colspan="7">Abhi koi store nahi.</td></tr><?php endif; ?></table></div>

<?php elseif ($tab === 'create'): ?>
	<div class="card"><h2>New store</h2><?= pform('create', $csrf, [], '<div class="grid">
	<div><label>Store name</label><input name="name" required></div><div><label>Address (sub)</label><input name="sub" required placeholder="myshop"></div>
	<div><label>Owner username</label><input name="user" required></div><div><label>Owner email</label><input type="email" name="email" required></div>
	<div><label>Password (8+)</label><input type="password" name="pass" minlength="8" required></div>
	<div><label>Theme</label><select name="theme">' . implode('', array_map(fn($c, $t) => '<option value="' . e($c) . '">' . e($t) . '</option>', array_keys($themes), $themes)) . '</select></div>
	<div><label>Plan</label><select name="plan">' . implode('', array_map(fn($p) => '<option value="' . e($p['code']) . '">' . e($p['name']) . '</option>', $plans)) . '</select></div></div><p><button>Create store</button></p>', '') ?></div>

<?php elseif ($tab === 'clients'): ?>
	<div class="card"><h2>Clients (accounts)</h2><table><tr><th>#</th><th>Name</th><th>Email</th><th>Websites</th><th>Joined</th><th>Last login</th><th>Status</th><th></th></tr>
	<?php foreach (GmmProvision::clients() as $c): ?><tr><td><?= (int)$c['id'] ?></td><td><?= e($c['first_name'] . ' ' . $c['last_name']) ?></td><td><?= e($c['email']) ?></td><td><?= (int)$c['stores'] ?></td><td><?= e(substr($c['created_at'], 0, 10)) ?></td><td><?= e((string)$c['last_login']) ?></td>
	<td><span class="pill <?= $c['status'] === 'active' ? 'active' : 'suspended' ?>"><?= e($c['status']) ?></span></td>
	<td><?= pform('clientstatus', $csrf, ['id' => $c['id'], 'status' => $c['status'] === 'active' ? 'blocked' : 'active'], '<button class="' . ($c['status'] === 'active' ? 'r' : 'g') . '">' . ($c['status'] === 'active' ? 'Block' : 'Unblock') . '</button>') ?></td></tr><?php endforeach; ?></table>
	<p><small>Client ka link: <?= e($scheme . '://' . GmmProvision::platformHost()) ?>/signup.php (naya account) aur /login.php (dashboard).</small></p></div>

<?php elseif ($tab === 'plans'): ?>
	<div class="card"><h2>Plans</h2><table><tr><th>Code</th><th>Name</th><th>Price (Rs)</th><th>Days</th><th>Active</th><th>Sort</th><th></th></tr>
	<?php foreach ($plans as $p): ?><tr><?= pform('saveplan', $csrf, ['code' => $p['code']], '<td>' . e($p['code']) . '</td><td><input name="name" value="' . e($p['name']) . '"></td><td><input name="price" value="' . (int)$p['price'] . '" size="6"></td><td><input name="days" value="' . (int)$p['days'] . '" size="5"></td><td><input type="checkbox" name="active" value="1"' . ($p['active'] ? ' checked' : '') . '></td><td><input name="sort" value="' . (int)$p['sort'] . '" size="3"></td><td><button>Save</button></td>', '') ?></tr><?php endforeach; ?></table>
	<h3>Naya plan</h3><?= pform('saveplan', $csrf, [], '<input name="code" placeholder="code (quarterly)"><input name="name" placeholder="Name"><input name="price" placeholder="Price" size="6"><input name="days" placeholder="Days" size="5"><label><input type="checkbox" name="active" value="1" checked> Active</label><input name="sort" value="9" size="3"><button>Add</button>') ?>
	<p><small>Price 0 = free plan (payment page par nahi dikhta). Days = kitne din ka plan.</small></p></div>

<?php elseif ($tab === 'payments'): ?>
	<div class="card"><h2>Payments</h2><table><tr><th>#</th><th>Store</th><th>Plan</th><th>Amount</th><th>Status</th><th>Order</th><th>Paid at</th></tr>
	<?php foreach (GmmProvision::payments('', 200) as $p): ?><tr><td><?= (int)$p['id'] ?></td><td><?= e($p['sub']) ?></td><td><?= e($p['plan']) ?></td><td>Rs <?= number_format($p['amount'] / 100, 2) ?></td><td><span class="pill <?= $p['status'] === 'paid' ? 'active' : 'provisioning' ?>"><?= e($p['status']) ?></span></td><td><small><?= e($p['order_id']) ?></small></td><td><?= e((string)$p['paid_at']) ?></td></tr><?php endforeach; ?></table></div>

<?php else: $g = fn($k, $d = '') => GmmSettings::get($k, $d); ?>
	<div class="card"><h2>Settings</h2><?= pform('settings', $csrf, [], '<h3>Razorpay</h3><div class="grid">
	<div><label>Key ID</label><input name="razorpay_key_id" value="' . e($g('razorpay_key_id')) . '"></div>
	<div><label>Key Secret</label><input type="password" name="razorpay_key_secret" placeholder="' . ($g('razorpay_key_secret') ? '******** (badalna ho to likho)' : '') . '"></div>
	<div><label>Webhook Secret</label><input type="password" name="razorpay_webhook_secret" placeholder="' . ($g('razorpay_webhook_secret') ? '********' : '') . '"></div></div>
	<p><label><input type="checkbox" name="razorpay_mock" value="1"' . ($g('razorpay_mock') === '1' ? ' checked' : '') . '> Test mode (sirf local; asli paisa nahi)</label><br><small>Webhook URL (Razorpay dashboard me): ' . e($scheme . '://' . GmmProvision::platformHost() . '/razorpay_webhook.php') . ' &nbsp; Events: payment.captured, order.paid</small></p>
	<h3>Email</h3><div class="grid"><div><label>Kaise bhejna</label><select name="mail_transport">' . implode('', array_map(fn($k, $v) => '<option value="' . $k . '"' . ($g('mail_transport', 'log') === $k ? ' selected' : '') . '>' . $v . '</option>', ['log', 'smtp', 'mail'], ['Sirf log (test)', 'SMTP', 'Server mail()'])) . '</select></div>
	<div><label>From email</label><input name="mail_from" value="' . e($g('mail_from')) . '"></div><div><label>From name</label><input name="mail_from_name" value="' . e($g('mail_from_name', 'GMM')) . '"></div>
	<div><label>SMTP host</label><input name="smtp_host" value="' . e($g('smtp_host')) . '"></div><div><label>SMTP port</label><input name="smtp_port" value="' . e($g('smtp_port', '587')) . '"></div>
	<div><label>SMTP security</label><select name="smtp_secure">' . implode('', array_map(fn($k) => '<option value="' . $k . '"' . ($g('smtp_secure', 'tls') === $k ? ' selected' : '') . '>' . $k . '</option>', ['tls', 'ssl', 'none'])) . '</select></div>
	<div><label>SMTP user</label><input name="smtp_user" value="' . e($g('smtp_user')) . '"></div><div><label>SMTP password</label><input type="password" name="smtp_pass" placeholder="' . ($g('smtp_pass') ? '********' : '') . '"></div></div><p><button>Save settings</button></p>', '') ?>
	<h3>Website API (ovaam.com signup)</h3><?= pform('apisettings', $csrf, [], '<div class="grid"><div><label>Allowed websites (browser se seedha call ke liye)</label><input name="api_origins" style="width:100%" value="' . e($g('api_origins')) . '" placeholder="https://ovaam.com,https://www.ovaam.com"></div><div><label>API key (ovaam-backend ke liye)</label><input type="password" name="api_key_secret" placeholder="' . ($g('api_key_secret') ? '******** (badalna ho to likho)' : 'lamba random key') . '"></div></div><p><label><input type="checkbox" name="api_require_key" value="1"' . ($g('api_require_key') === '1' ? ' checked' : '') . '> Sirf backend (API key ke bina koi store nahi bana sakta)</label><br><small>API URL: ' . e($scheme . '://' . GmmProvision::platformHost() . '/api.php') . '</small></p><p><button>Save API settings</button></p>', '') ?>
	<h3>Client portal (signup / dashboard)</h3><?= pform('portal', $csrf, [], '<div class="grid"><div><label>Brand name</label><input name="brand_name" value="' . e($g('brand_name', 'ovaam')) . '"></div><div><label>Pehle store ka default design</label><select name="default_theme">' . implode('', array_map(fn($c, $t) => '<option value="' . e($c) . '"' . ($g('default_theme', 'ecommerce') === $c ? ' selected' : '') . '>' . e($t) . '</option>', array_keys($themes), $themes)) . '</select></div><div><label>Support WhatsApp (91...)</label><input name="support_whatsapp" value="' . e($g('support_whatsapp')) . '"></div><div><label>Support email</label><input name="support_email" value="' . e($g('support_email')) . '"></div><div><label>Terms of Service link</label><input name="terms_url" value="' . e($g('terms_url')) . '"></div><div><label>Privacy Policy link</label><input name="privacy_url" value="' . e($g('privacy_url')) . '"></div></div><p><button>Save portal settings</button></p>', '') ?>
	<h3>Test email</h3><?= pform('mailtest', $csrf, [], '<input type="email" name="to" placeholder="aapka email" required><button class="l">Bhejo</button>') ?></div>
<?php endif; ?>
</main>
<?php endif; ?>
</body></html>
