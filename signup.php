<?php
/** Account signup (Shopify style): creates the account and the first store, then opens the dashboard. */
require __DIR__ . '/portal_lib.php';
portal_start();

if (portal_client()) {
	portal_go('dashboard.php');
}

$v = ['first' => '', 'last' => '', 'email' => '', 'store' => ''];
$errors = [];
$general = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	foreach ($v as $k => $_) {
		$v[$k] = trim((string)($_POST[$k] ?? ''));
	}

	$pass = (string)($_POST['password'] ?? '');
	$ip = GmmProvision::clientIp();
	$bucket = 'client_signup_' . md5($ip);

	if (!portal_csrf_ok()) {
		$general = 'This page expired. Please try again.';
	} elseif (!empty($_POST['website'])) {
		$general = 'Request blocked.';
	} elseif (GmmProvision::rateHits($bucket, 3600) >= max(5, (int)(GmmProvision::conf()['signups_per_hour'] ?? 3))) {
		$general = 'Too many attempts. Please try again later.';
	} else {
		if (mb_strlen($v['first']) < 1) $errors['first'] = 'Please enter your first name.';
		if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Please enter a valid email address.';
		if (strlen($pass) < 8) $errors['password'] = 'Password must be at least 8 characters.';
		if (mb_strlen($v['store']) < 2 || mb_strlen($v['store']) > 80) $errors['store'] = 'Store name must be 2 to 80 characters.';

		if (!$errors) {
			try {
				$client = GmmProvision::clientCreate($v['first'], $v['last'], $v['email'], $pass, $ip);
				GmmProvision::rateAdd($bucket);
				portal_login($client);

				try {
					$theme = GmmSettings::get('default_theme', 'ecommerce');
					GmmProvision::createStoreForClient($client, $v['store'], isset(GmmProvision::themes()[$theme]) ? $theme : array_key_first(GmmProvision::themes()), $ip);
					portal_flash('Your account and your first website are ready.');
				} catch (Throwable $ex) {
					error_log('GMM signup store: ' . $ex->getMessage());
					portal_flash('Your account is ready, but the website could not be created. Please click "Create New Website".', 'err');
				}

				portal_go('dashboard.php');
			} catch (InvalidArgumentException $ex) {
				$errors['email'] = $ex->getMessage();
			} catch (Throwable $ex) {
				error_log('GMM signup: ' . $ex->getMessage());
				$general = 'Something went wrong. Please try again in a minute.';
			}
		}
	}
}

$fld = function (string $k, string $label, string $ph, string $type = 'text', array $extra = []) use ($v, $errors) {
	$val = $type === 'password' ? '' : e($v[$k] ?? '');
	$input = '<input id="' . $k . '" name="' . $k . '" type="' . $type . '" value="' . $val . '" placeholder="' . e($ph) . '" ' . ($extra['attr'] ?? '') . '>';

	if ($type === 'password') {
		$input = '<div class="pw">' . $input . '<button type="button" aria-label="Show password" onclick="var i=document.getElementById(\'password\');i.type=i.type===\'password\'?\'text\':\'password\'">&#128065;</button></div>';
	}

	return '<div class="fld' . (isset($errors[$k]) ? ' err' : '') . '"><label for="' . $k . '">' . e($label) . '</label>' . $input . (isset($errors[$k]) ? '<div class="msg">' . e($errors[$k]) . '</div>' : '') . '</div>';
};

auth_open('Create your store', "Start your online business today. It's free and easy.");
echo '<h2>Create account</h2><p class="sub">Join ' . e(brand()) . ' and start selling today.</p>';
echo $general ? '<div class="alert err">' . e($general) . '</div>' : '';
echo '<form method="post" autocomplete="off" novalidate><input type="hidden" name="csrf" value="' . e(portal_csrf()) . '"><div class="hp"><input name="website" tabindex="-1" autocomplete="off"></div>';
echo $fld('first', 'First name', 'Enter first name', 'text', ['attr' => 'maxlength="60" autocomplete="given-name"']);
echo $fld('last', 'Last name', 'Enter last name', 'text', ['attr' => 'maxlength="60" autocomplete="family-name"']);
echo $fld('email', 'Email address', 'you@example.com', 'email', ['attr' => 'maxlength="190" autocomplete="email"']);
echo $fld('password', 'Password', 'Create password', 'password', ['attr' => 'autocomplete="new-password"']);
echo $fld('store', 'Store name', 'Your store name', 'text', ['attr' => 'maxlength="80"']);
echo '<button class="btn-green" type="submit">Create account</button></form>';
echo '<p class="terms">By signing up, you agree to our <a href="' . e(GmmSettings::get('terms_url', '#')) . '">Terms of Service</a><br>and <a href="' . e(GmmSettings::get('privacy_url', '#')) . '">Privacy Policy</a>.</p>';

if (GmmSettings::get('google_client_id') !== '') {
	echo '<div class="or">or</div><a class="btn-google" href="login.php?google=1"><b style="color:#4285f4">G</b> Sign up with Google</a>';
}

echo '<p class="have">Already have an account? <a href="login.php">Log in</a></p>';
auth_close();
