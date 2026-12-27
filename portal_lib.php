<?php
/** GMM client portal: shared helpers, layout and styles (Shopify style signup, Commrz style dashboard). */
require_once __DIR__ . '/system/gmm/Provision.php';
require_once __DIR__ . '/system/gmm/resolve.php';

function e($v): string {
	return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function portal_start(): void {
	$conf = GmmProvision::conf();
	$host = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));

	if (!in_array($host, array_merge([$conf['main_domain'], 'www.' . $conf['main_domain'], GmmProvision::platformHost()], $conf['main_hosts']), true)) {
		http_response_code(404);
		exit('Not found');
	}

	session_name('gmmportal');
	session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => ($conf['scheme'] ?? 'http') === 'https']);
	session_start();

	if (empty($_SESSION['csrf'])) {
		$_SESSION['csrf'] = bin2hex(random_bytes(16));
	}

	header('X-Frame-Options: SAMEORIGIN');
	header('X-Content-Type-Options: nosniff');
	header('Referrer-Policy: same-origin');
}

function portal_csrf(): string {
	return (string)$_SESSION['csrf'];
}

function portal_csrf_ok(): bool {
	return hash_equals(portal_csrf(), (string)($_POST['csrf'] ?? $_GET['csrf'] ?? ''));
}

function portal_client(): ?array {
	if (empty($_SESSION['cid'])) {
		return null;
	}

	$c = GmmProvision::client((int)$_SESSION['cid']);

	if (!$c || $c['status'] !== 'active') {
		unset($_SESSION['cid']);

		return null;
	}

	return $c;
}

function portal_login(array $client): void {
	session_regenerate_id(true);
	$_SESSION['cid'] = (int)$client['id'];
	$_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function portal_go(string $url): void {
	header('Location: ' . $url);
	exit;
}

function portal_flash(string $msg, string $type = 'ok'): void {
	$_SESSION['flash'] = [$type, $msg];
}

function brand(): string {
	return GmmSettings::get('brand_name', 'ovaam');
}

function portal_css(): string {
	return <<<'CSS'
*{box-sizing:border-box}html,body{margin:0}body{font-family:Inter,'Segoe UI',system-ui,-apple-system,Roboto,Arial,sans-serif;color:#111827;-webkit-font-smoothing:antialiased}
a{color:#0a7b52}button,input,select{font-family:inherit}
/* ---------- auth (signup / login) ---------- */
body.auth{background:#f3f6fb;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px}
.au-card{display:grid;grid-template-columns:1fr 1.05fr;width:100%;max-width:1180px;background:#fff;border-radius:30px;box-shadow:0 20px 60px rgba(17,24,39,.08);overflow:hidden;min-height:640px}
.au-left{background:linear-gradient(180deg,#e9f6ee 0%,#f1f9f4 60%,#eaf5ee 100%);padding:48px 44px 0;position:relative;overflow:hidden;display:flex;flex-direction:column}
.au-brand{display:flex;align-items:center;gap:12px;margin-bottom:34px}
.au-logo{width:46px;height:46px;border-radius:13px;background:#0a7b52;color:#fff;font-size:24px;display:flex;align-items:center;justify-content:center;box-shadow:0 6px 14px rgba(10,123,82,.35)}
.au-name{font-size:34px;font-weight:800;font-style:italic;letter-spacing:-1px}
.au-left h1{font-size:46px;line-height:1.05;margin:0 0 18px;font-weight:800;letter-spacing:-1.5px}
.au-left p{font-size:19px;line-height:1.45;margin:0;max-width:340px;color:#1f2937}
.au-art{position:relative;margin-top:auto;height:300px}
.au-art .blob{position:absolute;border-radius:50%}
.au-art .b1{left:-60px;bottom:-60px;width:300px;height:300px;background:#cdebd8}
.au-art .b2{right:-70px;bottom:-30px;width:220px;height:220px;background:#d9f1e2}
.laptop{position:absolute;left:30px;bottom:34px;width:330px}
.laptop .screen{height:200px;background:#fff;border:7px solid #20242d;border-radius:14px 14px 4px 4px;position:relative;box-shadow:0 14px 30px rgba(0,0,0,.18);overflow:hidden}
.laptop .shoe{position:absolute;left:14px;top:26px;width:130px;height:110px;background:#f3f4f6;border-radius:10px;font-size:64px;display:flex;align-items:center;justify-content:center}
.laptop .lines{position:absolute;left:156px;top:30px;right:14px}.laptop .lines i{display:block;height:10px;background:#e5e7eb;border-radius:5px;margin-bottom:9px}.laptop .lines i:nth-child(2){width:70%}
.laptop .cart{position:absolute;left:156px;bottom:26px;background:#111827;color:#fff;font-size:11px;font-weight:700;padding:9px 16px;border-radius:8px}
.laptop .base{height:14px;background:linear-gradient(#c9ced6,#9aa1ad);border-radius:0 0 16px 16px;margin:0 -20px}
.sales{position:absolute;right:20px;top:-6px;background:#fff;border-radius:14px;padding:12px 16px;box-shadow:0 10px 26px rgba(0,0,0,.12);min-width:150px}
.sales small{display:block;color:#4b5563;font-size:12px}.sales b{font-size:22px}.sales em{display:block;color:#0a7b52;font-style:normal;font-weight:700;font-size:13px}
.sales .bars{position:absolute;right:14px;bottom:14px;display:flex;gap:4px;align-items:flex-end}.sales .bars i{width:7px;background:#0a7b52;border-radius:2px}.bars i:nth-child(1){height:10px}.bars i:nth-child(2){height:18px}.bars i:nth-child(3){height:26px}.bars i:nth-child(4){height:36px}
.au-right{padding:54px 56px;display:flex;flex-direction:column;justify-content:center}
.au-right h2{font-size:42px;margin:0 0 8px;font-weight:800;letter-spacing:-1px}
.au-right .sub{margin:0 0 26px;font-size:18px;color:#374151}
.fld{margin-bottom:16px}.fld label{display:block;font-weight:700;font-size:15px;margin-bottom:7px}
.fld input,.fld select{width:100%;padding:15px 16px;font-size:17px;border:1.5px solid #c8ccd6;border-radius:12px;background:#fff;color:#111827}
.fld input:focus,.fld select:focus{outline:0;border-color:#0a7b52;box-shadow:0 0 0 4px rgba(10,123,82,.14)}
.fld.err input{border-color:#dc2626}.fld .msg{color:#b91c1c;font-size:14px;margin-top:5px}
.pw{position:relative}.pw button{position:absolute;right:10px;top:50%;transform:translateY(-50%);border:0;background:none;cursor:pointer;font-size:19px;color:#4b5563;padding:6px}
.btn-green{display:block;width:100%;padding:16px;margin-top:8px;border:0;border-radius:14px;background:#0a7b52;color:#fff;font-size:19px;font-weight:700;cursor:pointer;text-align:center;text-decoration:none}
.btn-green:hover{background:#08674a}.btn-green:disabled{opacity:.65;cursor:wait}
.terms{text-align:center;font-size:15px;margin:16px 0;color:#374151}.terms a{color:#0a7b52;text-decoration:none}
.or{display:flex;align-items:center;gap:14px;color:#4b5563;margin:14px 0}.or:before,.or:after{content:'';flex:1;height:1px;background:#d1d5db}
.btn-google{display:flex;align-items:center;justify-content:center;gap:12px;width:100%;padding:14px;border:1.5px solid #c8ccd6;border-radius:14px;background:#fff;font-size:18px;font-weight:600;cursor:pointer;text-decoration:none;color:#111827}
.have{text-align:center;margin-top:22px;font-size:17px;color:#374151}.have a{font-weight:600;text-decoration:none}
.alert{padding:13px 16px;border-radius:12px;margin-bottom:16px;font-size:15px}.alert.err{background:#fdecec;border:1px solid #f6b5b5;color:#b91c1c}.alert.ok{background:#e7f8ec;border:1px solid #a7e5b8;color:#14532d}
.hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}
@media(max-width:860px){.au-card{grid-template-columns:1fr}.au-left{display:none}.au-right{padding:36px 26px}.au-right h2{font-size:34px}}
/* ---------- app (dashboard) ---------- */
body.app{background:#cfd9ee;min-height:100vh}
.tb{background:#fff;height:84px;display:flex;align-items:center;justify-content:space-between;padding:0 28px;position:sticky;top:0;z-index:20;box-shadow:0 1px 0 rgba(0,0,0,.05)}
.tb .logo{font-size:36px;font-weight:800;font-style:italic;letter-spacing:-1.5px;color:#1565f0;text-decoration:none;display:flex;align-items:center;gap:8px}
.tb .actions{display:flex;align-items:center;gap:14px}
.btn-blue{display:inline-flex;align-items:center;gap:8px;background:#1565f0;color:#fff;border:0;border-radius:12px;padding:13px 20px;font-size:17px;font-weight:600;cursor:pointer;text-decoration:none}
.btn-blue:hover{background:#0f53cc}
.btn-line{display:inline-flex;align-items:center;justify-content:center;gap:8px;background:#fff;color:#1565f0;border:1.5px solid #1565f0;border-radius:10px;padding:13px 20px;font-size:16px;font-weight:600;cursor:pointer;text-decoration:none}
.btn-line:hover{background:#f0f6ff}
.acct{position:relative}.acct summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:10px;border:1.5px solid #d6dbe6;border-radius:12px;padding:10px 16px;background:#fff;font-size:17px}
.acct summary::-webkit-details-marker{display:none}.acct .ava{width:32px;height:32px;border-radius:50%;border:1.5px solid #374151;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px}
.drop{position:absolute;right:0;top:calc(100% + 8px);background:#fff;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,.18);min-width:210px;padding:8px;z-index:30}
.drop a,.drop button{display:flex;justify-content:space-between;align-items:center;width:100%;padding:12px 14px;color:#111827;text-decoration:none;border:0;background:none;font-size:16px;border-radius:8px;cursor:pointer;text-align:left}
.drop a:hover,.drop button:hover{background:#f3f6fb}
.shell{display:grid;grid-template-columns:330px 1fr;min-height:calc(100vh - 84px)}
.side{background:#fff;padding:36px 20px;position:sticky;top:84px;height:calc(100vh - 84px)}
.side h6{margin:0 0 14px 14px;font-size:15px;font-weight:500;color:#6b7280;letter-spacing:.3px;text-transform:uppercase}
.side nav a{display:flex;align-items:center;gap:14px;padding:15px 16px;border-radius:10px;color:#111827;text-decoration:none;font-size:18px;margin-bottom:6px}
.side nav a.on{background:#dbe8ff;color:#1565f0;font-weight:500}.side nav a:hover{background:#eef3fc}
.side .sp{height:34px}
.main{padding:40px 8px 60px 36px}
.col{max-width:900px}
.card{background:#fff;border-radius:18px;margin-bottom:26px;overflow:visible}
.site{display:grid;grid-template-columns:312px 1fr;gap:26px;padding:0;position:relative}
.thumb{border-radius:18px 0 0 18px;min-height:290px;display:flex;flex-direction:column;align-items:center;justify-content:center;color:#fff;text-align:center;padding:16px}
.thumb .ini{font-size:84px;font-weight:800;line-height:1;text-shadow:0 4px 14px rgba(0,0,0,.25)}.thumb small{margin-top:10px;font-size:14px;opacity:.9;text-transform:uppercase;letter-spacing:1px}
.sinfo{padding:26px 26px 26px 0}.sinfo h3{margin:0 0 6px;font-size:24px;font-weight:600}.sinfo .url{color:#4b5563;text-decoration:none;font-size:18px}
.kv{display:grid;grid-template-columns:90px 1fr;gap:10px 14px;margin:26px 0 22px;font-size:17px}.kv b{font-weight:600}
.red{color:#e5302a}.orange{color:#d97706}.gray{color:#6b7280}
.srow{display:grid;grid-template-columns:1fr 1fr;gap:30px}
.kebab{position:absolute;right:26px;top:22px}.kebab summary{list-style:none;cursor:pointer;width:44px;height:44px;border:1.5px solid #d6dbe6;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:22px;background:#fff}
.kebab summary::-webkit-details-marker{display:none}.kebab .drop{right:0;min-width:240px}
.page-h{font-size:30px;font-weight:700;margin:0 0 22px}
.pad{padding:28px}.pad h3{margin-top:0}
.tbl{width:100%;border-collapse:collapse}.tbl th,.tbl td{padding:14px 10px;border-bottom:1px solid #e5e7eb;text-align:left;font-size:16px}.tbl th{color:#6b7280;font-weight:600;font-size:14px;text-transform:uppercase}
.pill{display:inline-block;padding:3px 11px;border-radius:999px;font-size:13px;font-weight:600}.pill.paid{background:#e7f8ec;color:#14532d}.pill.created{background:#fff4e0;color:#a15c00}
.form2 .fld input,.form2 .fld select{max-width:560px}
.addr{display:flex;align-items:center;gap:8px;max-width:760px}.addr input{max-width:300px}.addr span{color:#4b5563;white-space:nowrap}
.note{color:#6b7280;font-size:15px;margin-top:6px}
.empty{padding:60px 28px;text-align:center;color:#4b5563}.empty h3{margin:0 0 8px;font-size:24px;color:#111827}
.help{position:fixed;left:24px;bottom:22px;background:#fff;border-radius:40px;padding:14px 22px;box-shadow:0 6px 20px rgba(0,0,0,.2);font-size:18px;text-decoration:none;color:#111827;display:flex;gap:12px;align-items:center;z-index:25}
@media(max-width:1000px){.shell{grid-template-columns:1fr}.side{position:static;height:auto;padding:14px}.side nav{display:flex;flex-wrap:wrap;gap:6px}.side h6,.side .sp{display:none}.main{padding:22px 14px}.site{grid-template-columns:1fr}.thumb{border-radius:18px 18px 0 0;min-height:160px}.sinfo{padding:0 20px 24px}.srow{grid-template-columns:1fr}.tb{padding:0 14px}.tb .logo{font-size:28px}.btn-blue span.t{display:none}.help{display:none}}
CSS;
}

function portal_head(string $title, string $bodyClass): void {
	echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' | ' . e(brand()) . '</title><style>' . portal_css() . '</style></head><body class="' . e($bodyClass) . '">';
}

function auth_open(string $headline, string $text): void {
	portal_head($headline, 'auth');
	echo '<div class="au-card"><div class="au-left"><div class="au-brand"><span class="au-logo">&#128717;</span><span class="au-name">' . e(brand()) . '</span></div><h1>' . e($headline) . '</h1><p>' . e($text) . '</p>'
		. '<div class="au-art"><div class="blob b1"></div><div class="blob b2"></div><div class="laptop"><div class="screen"><div class="shoe">&#128095;</div><div class="lines"><i></i><i></i><i></i></div><span class="cart">Add to cart</span></div><div class="base"></div></div>'
		. '<div class="sales"><small>Total sales</small><b>$12,536</b><em>&uarr; 24%</em><span class="bars"><i></i><i></i><i></i><i></i></span></div></div></div><div class="au-right">';
}

function auth_close(): void {
	echo '</div></div></body></html>';
}

function app_open(array $client, string $active, string $title): void {
	portal_head($title, 'app');
	$nav = fn($p, $icon, $label) => '<a href="dashboard.php?p=' . $p . '" class="' . ($active === $p ? 'on' : '') . '"><span>' . $icon . '</span> ' . $label . '</a>';
	$initial = strtoupper(substr($client['first_name'], 0, 1));

	echo '<div class="tb"><a class="logo" href="dashboard.php">' . e(brand()) . '</a><div class="actions"><a class="btn-blue" href="dashboard.php?p=create">+ <span class="t">Create New Website</span></a>'
		. '<details class="acct"><summary><span class="ava">' . e($initial) . '</span> My Account <span>&#9662;</span></summary><div class="drop"><a href="dashboard.php?p=settings">Settings</a><a href="dashboard.php?p=help">Help &amp; Support</a>'
		. '<form method="post" action="logout.php"><input type="hidden" name="csrf" value="' . e(portal_csrf()) . '"><button type="submit">Log out</button></form></div></details></div></div>'
		. '<div class="shell"><aside class="side"><h6>Navigation</h6><nav>' . $nav('sites', '&#9638;', 'My Websites') . $nav('billing', '&#9636;', 'Billing &amp; Payments') . '</nav><div class="sp"></div><h6>Preferences</h6><nav>' . $nav('settings', '&#9881;', 'Settings') . $nav('help', '&#10067;', 'Help &amp; Support') . '</nav></aside><main class="main"><div class="col">';

	if (!empty($_SESSION['flash'])) {
		[$type, $msg] = $_SESSION['flash'];
		unset($_SESSION['flash']);
		echo '<div class="alert ' . ($type === 'err' ? 'err' : 'ok') . '">' . e($msg) . '</div>';
	}
}

function app_close(): void {
	$wa = preg_replace('/\D/', '', GmmSettings::get('support_whatsapp'));
	echo '</div></main></div>' . ($wa ? '<a class="help" href="https://wa.me/' . e($wa) . '" target="_blank" rel="noopener">Need help? <span>&#128172;</span></a>' : '')
		. '<script>document.addEventListener("click",function(e){document.querySelectorAll("details.kebab[open],details.acct[open]").forEach(function(d){if(!d.contains(e.target))d.removeAttribute("open")})});</script></body></html>';
}
