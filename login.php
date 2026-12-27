<?php
/** Client login. */
require __DIR__ . '/portal_lib.php';
portal_start();

if (portal_client()) {
	portal_go('dashboard.php');
}

$email = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	$email = strtolower(trim((string)($_POST['email'] ?? '')));
	$bucket = 'client_login_' . md5(GmmProvision::clientIp() . '|' . $email);

	if (!portal_csrf_ok()) {
		$error = 'This page expired. Please try again.';
	} elseif (GmmProvision::rateHits($bucket, 900) >= 8) {
		$error = 'Too many failed attempts. Please try again in 15 minutes.';
	} else {
		$client = GmmProvision::clientAuth($email, (string)($_POST['password'] ?? ''));

		if ($client) {
			portal_login($client);
			portal_go('dashboard.php');
		}

		GmmProvision::rateAdd($bucket, 900);
		$error = 'Incorrect email or password.';
	}
}

auth_open('Manage all your stores', 'Log in to see your websites, plans and payments in one place.');
echo '<h2>Log in</h2><p class="sub">Welcome back to ' . e(brand()) . '.</p>';
echo $error ? '<div class="alert err">' . e($error) . '</div>' : '';
echo '<form method="post" novalidate><input type="hidden" name="csrf" value="' . e(portal_csrf()) . '">';
echo '<div class="fld"><label for="email">Email address</label><input id="email" name="email" type="email" value="' . e($email) . '" placeholder="you@example.com" autocomplete="username" autofocus></div>';
echo '<div class="fld"><label for="password">Password</label><div class="pw"><input id="password" name="password" type="password" placeholder="Your password" autocomplete="current-password"><button type="button" aria-label="Show password" onclick="var i=document.getElementById(\'password\');i.type=i.type===\'password\'?\'text\':\'password\'">&#128065;</button></div></div>';
echo '<button class="btn-green" type="submit">Log in</button></form>';
echo '<p class="have">New here? <a href="signup.php">Create an account</a></p>';
auth_close();
