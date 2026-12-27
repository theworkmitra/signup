<?php
/** Client dashboard (Commrz style): My Websites, Create New Website, Billing & Payments, Settings, Help & Support. */
require __DIR__ . '/portal_lib.php';
portal_start();

$client = portal_client();

if (!$client) {
	portal_go('login.php');
}

$cid = (int)$client['id'];
$conf = GmmProvision::conf();
$scheme = $conf['scheme'] ?? 'http';
$p = (string)($_GET['p'] ?? 'sites');
$ip = GmmProvision::clientIp();

function store_url(array $t): string {
	$c = GmmProvision::conf();

	return ($c['scheme'] ?? 'http') . '://' . (!empty($t['custom_domain']) ? $t['custom_domain'] : $t['sub'] . '.' . $c['main_domain']) . '/';
}

/** [label, css class, date text] for the plan row of a store */
function store_state(array $t): array {
	if ($t['status'] === 'suspended') {
		return ['Status', 'red', 'Suspended'];
	}

	if ($t['status'] === 'provisioning') {
		return ['Status', 'gray', 'Setting up...'];
	}

	if (empty($t['expires_at'])) {
		return ['Expiry', 'gray', 'No expiry'];
	}

	$days = (int)floor((strtotime($t['expires_at']) - strtotime(date('Y-m-d'))) / 86400);
	$date = date('M j, Y', strtotime($t['expires_at']));

	if ($days < 0) {
		return ['Expired', 'red', $date . ' &bull; Expired'];
	}

	if ($days === 0) {
		return ['Expiry', 'red', $date . ' &bull; Expiring today'];
	}

	if ($days <= 7) {
		return ['Expiry', 'orange', $date . ' &bull; Expires in ' . $days . ' day' . ($days > 1 ? 's' : '')];
	}

	return ['Expiry', 'gray', $date];
}

// ---------------------------------------------------------------- actions
if ($p === 'go') {
	$sub = (string)($_GET['sub'] ?? '');

	if (!portal_csrf_ok() || !GmmProvision::clientOwns($cid, $sub)) {
		portal_flash('That website was not found.', 'err');
		portal_go('dashboard.php');
	}

	portal_go(GmmProvision::ssoUrl($sub));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!portal_csrf_ok()) {
		portal_flash('This page expired. Please try again.', 'err');
		portal_go('dashboard.php?p=' . urlencode($p));
	}

	try {
		if ($p === 'create') {
			$name = trim((string)($_POST['store'] ?? ''));
			$sub = strtolower(trim((string)($_POST['sub'] ?? '')));
			$theme = (string)($_POST['theme'] ?? '');

			if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
				throw new InvalidArgumentException('Website name must be 2 to 80 characters.');
			}

			if (!isset(GmmProvision::themes()[$theme])) {
				throw new InvalidArgumentException('Please choose a design.');
			}

			if ($sub !== '') {
				if ($e = GmmProvision::subTaken($sub)) {
					throw new InvalidArgumentException($e === 'Ye address pehle se kisi ne le liya hai, koi aur chuno.' ? 'This address is already taken. Please try another one.' : 'Address: use 3 to 24 lowercase letters or numbers, starting with a letter.');
				}
			}

			if (GmmProvision::rateHits('client_create_' . $cid, 3600) >= (int)GmmSettings::get('max_sites_per_hour', '10')) {
				throw new InvalidArgumentException('You created many websites in the last hour. Please try again later.');
			}

			$r = GmmProvision::createStoreForClient($client, $name, $theme, $ip, $sub !== '' ? $sub : null);
			GmmProvision::rateAdd('client_create_' . $cid);
			portal_flash('Your website is ready: ' . $r['url']);
			portal_go('dashboard.php');
		}

		if ($p === 'settings') {
			$m = GmmProvision::master();
			$act = (string)($_POST['do'] ?? '');

			if ($act === 'profile') {
				$f = trim((string)($_POST['first'] ?? ''));
				$l = trim((string)($_POST['last'] ?? ''));

				if ($f === '' || mb_strlen($f) > 60 || mb_strlen($l) > 60) {
					throw new InvalidArgumentException('Please enter your name.');
				}

				$stmt = $m->prepare('UPDATE `clients` SET `first_name` = ?, `last_name` = ? WHERE `id` = ?');
				$stmt->bind_param('ssi', $f, $l, $cid);
				$stmt->execute();
				portal_flash('Profile saved.');
			} elseif ($act === 'password') {
				if (!password_verify((string)($_POST['current'] ?? ''), $client['password_hash'])) {
					throw new InvalidArgumentException('Your current password is not correct.');
				}

				if ((string)($_POST['new'] ?? '') !== (string)($_POST['new2'] ?? '')) {
					throw new InvalidArgumentException('The two new passwords do not match.');
				}

				GmmProvision::clientSetPassword($cid, (string)$_POST['new']);
				portal_flash('Password changed. It now also works for the control panel of all your websites.');
			}

			portal_go('dashboard.php?p=settings');
		}

		if ($p === 'domain') {
			$sub = (string)($_POST['sub'] ?? '');

			if (!GmmProvision::clientOwns($cid, $sub)) {
				throw new InvalidArgumentException('That website was not found.');
			}

			if (!empty($_POST['remove'])) {
				GmmProvision::removeCustomDomain($sub);
				portal_flash('Custom domain removed.');
			} else {
				portal_flash('Domain connected: ' . GmmProvision::setCustomDomain($sub, (string)($_POST['domain'] ?? '')));
			}

			portal_go('dashboard.php');
		}
	} catch (InvalidArgumentException $ex) {
		portal_flash($ex->getMessage(), 'err');
		portal_go('dashboard.php?p=' . urlencode($p) . ($p === 'domain' ? '&sub=' . urlencode((string)($_POST['sub'] ?? '')) : ''));
	} catch (Throwable $ex) {
		error_log('GMM dashboard ' . $p . ': ' . $ex->getMessage());
		portal_flash('Something went wrong. Please try again.', 'err');
		portal_go('dashboard.php?p=' . urlencode($p));
	}
}

$stores = GmmProvision::clientStores($cid);
$csrf = portal_csrf();

// ---------------------------------------------------------------- pages
if ($p === 'create') {
	app_open($client, 'create', 'Create New Website');
	echo '<h1 class="page-h">Create New Website</h1><div class="card pad form2"><form method="post" action="dashboard.php?p=create" novalidate><input type="hidden" name="csrf" value="' . e($csrf) . '">';
	echo '<div class="fld"><label for="store">Website name</label><input id="store" name="store" maxlength="80" placeholder="My Fashion Store" required></div>';
	echo '<div class="fld"><label for="sub">Website address <small style="font-weight:400;color:#6b7280">(optional, made from the name if empty)</small></label><div class="addr"><input id="sub" name="sub" maxlength="24" placeholder="myfashion" autocomplete="off"><span>.' . e($conf['main_domain']) . '</span></div></div>';
	echo '<div class="fld"><label for="theme">Design</label><select id="theme" name="theme">';

	foreach (GmmProvision::themes() as $code => $title) {
		echo '<option value="' . e($code) . '"' . ($code === 'ecommerce' ? ' selected' : '') . '>' . e($title) . '</option>';
	}

	echo '</select></div><button class="btn-blue" type="submit">Create website</button><p class="note">Every new website starts with a free trial. You can create as many websites as you need.</p></form></div>';
	echo '<script>var s=document.getElementById("sub");s.addEventListener("input",function(){s.value=s.value.toLowerCase().replace(/[^a-z0-9]/g,"")});</script>';
	app_close();
	exit;
}

if ($p === 'billing') {
	app_open($client, 'billing', 'Billing & Payments');
	echo '<h1 class="page-h">Billing &amp; Payments</h1>';
	$due = array_filter($stores, fn($t) => $t['status'] !== 'provisioning' && (!empty($t['expires_at']) && strtotime($t['expires_at']) <= strtotime('+7 days') || $t['status'] === 'suspended'));
	echo '<div class="card pad"><h3>Plans that need attention</h3>';

	if (!$due) {
		echo '<p class="gray">Nothing is due. All your websites are in good standing.</p>';
	} else {
		echo '<table class="tbl"><tr><th>Website</th><th>Plan</th><th>Expiry</th><th></th></tr>';

		foreach ($due as $t) {
			[$label, $cls, $text] = store_state($t);
			echo '<tr><td>' . e($t['store_name']) . '</td><td>' . e($t['plan_name'] ?: $t['plan']) . '</td><td class="' . $cls . '">' . $text . '</td><td><a class="btn-blue" href="' . e(gmm_pay_url($t['sub'])) . '">' . ((int)$t['plan_price'] > 0 ? 'Renew Plan' : 'Upgrade Plan') . '</a></td></tr>';
		}

		echo '</table>';
	}

	echo '</div><div class="card pad"><h3>Payment history</h3>';
	$rows = [];

	foreach ($stores as $t) {
		foreach (GmmProvision::payments($t['sub'], 50) as $pay) {
			$rows[] = $pay + ['store' => $t['store_name']];
		}
	}

	usort($rows, fn($a, $b) => strcmp((string)($b['paid_at'] ?: $b['created_at']), (string)($a['paid_at'] ?: $a['created_at'])));

	if (!$rows) {
		echo '<p class="gray">No payments yet.</p>';
	} else {
		echo '<table class="tbl"><tr><th>Date</th><th>Website</th><th>Plan</th><th>Amount</th><th>Status</th></tr>';

		foreach ($rows as $r) {
			echo '<tr><td>' . e(substr((string)($r['paid_at'] ?: $r['created_at']), 0, 10)) . '</td><td>' . e($r['store']) . '</td><td>' . e($r['plan']) . '</td><td>Rs ' . number_format($r['amount'] / 100, 2) . '</td><td><span class="pill ' . e($r['status']) . '">' . e($r['status']) . '</span></td></tr>';
		}

		echo '</table>';
	}

	echo '</div>';
	app_close();
	exit;
}

if ($p === 'settings') {
	app_open($client, 'settings', 'Settings');
	echo '<h1 class="page-h">Settings</h1><div class="card pad form2"><h3>Profile</h3><form method="post" action="dashboard.php?p=settings"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="do" value="profile">';
	echo '<div class="fld"><label>First name</label><input name="first" value="' . e($client['first_name']) . '" maxlength="60"></div><div class="fld"><label>Last name</label><input name="last" value="' . e($client['last_name']) . '" maxlength="60"></div>';
	echo '<div class="fld"><label>Email (your login)</label><input value="' . e($client['email']) . '" disabled></div><button class="btn-blue" type="submit">Save profile</button></form></div>';
	echo '<div class="card pad form2"><h3>Change password</h3><form method="post" action="dashboard.php?p=settings" autocomplete="off"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="do" value="password">';
	echo '<div class="fld"><label>Current password</label><input type="password" name="current" autocomplete="current-password"></div><div class="fld"><label>New password</label><input type="password" name="new" autocomplete="new-password"></div><div class="fld"><label>New password again</label><input type="password" name="new2" autocomplete="new-password"></div>';
	echo '<button class="btn-blue" type="submit">Change password</button><p class="note">The same email and password also open the control panel of every website you own.</p></form></div>';
	app_close();
	exit;
}

if ($p === 'help') {
	app_open($client, 'help', 'Help & Support');
	$wa = preg_replace('/\D/', '', GmmSettings::get('support_whatsapp'));
	$mail = GmmSettings::get('support_email');
	echo '<h1 class="page-h">Help &amp; Support</h1><div class="card pad"><h3>We are here to help</h3>';
	echo $wa ? '<p><a class="btn-blue" href="https://wa.me/' . e($wa) . '" target="_blank" rel="noopener">Chat on WhatsApp</a></p>' : '';
	echo $mail ? '<p><a class="btn-line" href="mailto:' . e($mail) . '">Email ' . e($mail) . '</a></p>' : '';
	echo (!$wa && !$mail) ? '<p class="gray">Support details have not been added yet.</p>' : '';
	echo '</div>';
	app_close();
	exit;
}

if ($p === 'domain') {
	$sub = (string)($_GET['sub'] ?? '');
	$t = GmmProvision::clientOwns($cid, $sub) ? GmmProvision::tenant($sub) : null;

	if (!$t) {
		portal_flash('That website was not found.', 'err');
		portal_go('dashboard.php');
	}

	app_open($client, 'sites', 'Connect Domain');
	echo '<h1 class="page-h">Connect Domain</h1><div class="card pad form2"><h3>' . e($t['store_name']) . '</h3><ol><li>In your domain provider, create a <b>CNAME</b> record: <code>www</code> &rarr; <code>' . e($sub . '.' . $conf['main_domain']) . '</code></li><li>Wait 10 to 30 minutes, then enter the domain below.</li></ol>';
	echo '<form method="post" action="dashboard.php?p=domain"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="sub" value="' . e($sub) . '"><div class="fld"><label>Your domain</label><input name="domain" value="' . e((string)$t['custom_domain']) . '" placeholder="www.mystore.com"></div><button class="btn-blue" type="submit">Connect</button></form>';

	if ($t['custom_domain']) {
		echo '<form method="post" action="dashboard.php?p=domain" style="margin-top:14px"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="sub" value="' . e($sub) . '"><input type="hidden" name="remove" value="1"><button class="btn-line" type="submit">Remove domain</button></form>';
	}

	echo '</div>';
	app_close();
	exit;
}

// ---------------------------------------------------------------- My Websites
app_open($client, 'sites', 'My Websites');

if (!$stores) {
	echo '<div class="card empty"><h3>You have no websites yet</h3><p>Create your first website in a minute.</p><a class="btn-blue" href="dashboard.php?p=create">+ Create New Website</a></div>';
}

foreach ($stores as $t) {
	[$label, $cls, $text] = store_state($t);
	$hue = hexdec(substr(md5($t['theme']), 0, 4)) % 360;
	$free = (int)($t['plan_price'] ?? 0) === 0;
	$url = store_url($t);
	$ready = $t['status'] !== 'provisioning';

	echo '<div class="card site"><div class="thumb" style="background:linear-gradient(135deg,hsl(' . $hue . ',62%,52%),hsl(' . (($hue + 40) % 360) . ',58%,38%))"><div class="ini">' . e(strtoupper(substr($t['store_name'], 0, 1))) . '</div><small>' . e($t['theme']) . '</small></div>';
	echo '<div class="sinfo"><details class="kebab"><summary>&#8942;</summary><div class="drop"><a href="dashboard.php?p=domain&amp;sub=' . e($t['sub']) . '">Connect Domain <span>&#128279;</span></a><a href="' . e($url) . '" target="_blank" rel="noopener">View Website <span>&#8599;</span></a></div></details>';
	echo '<h3>' . e($t['store_name']) . '</h3><a class="url" href="' . e($url) . '" target="_blank" rel="noopener">' . e(rtrim($url, '/')) . ' &#8599;</a>';
	echo '<div class="kv"><b>Plan</b><span>' . e($t['plan_name'] ?: $t['plan']) . '</span><b>' . e($label) . '</b><span class="' . $cls . '">' . $text . '</span></div>';
	echo '<div class="srow"><a class="btn-line" href="dashboard.php?p=go&amp;sub=' . e($t['sub']) . '&amp;csrf=' . e($csrf) . '"' . ($ready ? '' : ' style="pointer-events:none;opacity:.5"') . '>&#9881; Control Panel</a>';
	echo '<a class="btn-blue" href="' . e(gmm_pay_url($t['sub'])) . '">&#9813; ' . ($free ? 'Upgrade Plan' : 'Renew Plan') . '</a></div></div></div>';
}

app_close();
