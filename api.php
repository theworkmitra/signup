<?php
/**
 * GMM public API for the main website (React). JSON in, JSON out.
 *   GET  api.php?action=config            -> {suffix, themes, plans}
 *   GET  api.php?action=check&sub=myshop  -> {available, message}
 *   POST api.php?action=signup            -> {ok, store:{url, admin, user, plan, expires}}
 * Allowed websites: platform page > Settings > Website API (or: gmm-tenant set api_origins https://ovaam.com)
 */
require __DIR__ . '/system/gmm/Provision.php';

$conf = GmmProvision::conf();

$host = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));

if (!in_array($host, array_merge([$conf['main_domain'], 'www.' . $conf['main_domain'], GmmProvision::platformHost()], $conf['main_hosts']), true)) {
	http_response_code(404);
	exit('Not found');
}

function out(int $code, array $data): void {
	http_response_code($code);
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: no-store');
	header('X-Content-Type-Options: nosniff');
	echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

function fail(int $code, string $message, string $field = ''): void {
	out($code, ['ok' => false, 'error' => $message] + ($field !== '' ? ['field' => $field] : []));
}

// ---- CORS: only the websites you allow
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
$allowed = array_values(array_filter(array_map('trim', explode(',', GmmSettings::get('api_origins')))));

if ($origin !== '') {
	if (!in_array($origin, $allowed, true) && !in_array('*', $allowed, true)) {
		fail(403, 'Ye website allowed nahi hai.');
	}

	header('Access-Control-Allow-Origin: ' . $origin);
	header('Vary: Origin');
	header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
	header('Access-Control-Allow-Headers: Content-Type, X-Api-Key');
	header('Access-Control-Max-Age: 600');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
	http_response_code(204);
	exit;
}

$action = (string)($_GET['action'] ?? '');
$ip = GmmProvision::clientIp();
$ipKey = md5($ip);
$apiKey = GmmSettings::get('api_key_secret');
$trusted = $apiKey !== '' && hash_equals($apiKey, (string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
$scheme = $conf['scheme'] ?? 'http';

if (GmmSettings::get('api_require_key', '0') === '1' && !$trusted) {
	fail(401, 'API key chahiye.');
}

try {
	if ($action === 'config' && $method === 'GET') {
		$plans = array_map(fn($p) => ['code' => $p['code'], 'name' => $p['name'], 'price' => (int)$p['price'], 'days' => (int)$p['days'], 'free' => (int)$p['price'] === 0], GmmProvision::plans(true));

		out(200, ['ok' => true, 'suffix' => '.' . $conf['main_domain'], 'default_plan' => $conf['default_plan'] ?? 'trial', 'themes' => array_map(fn($c, $t) => ['code' => $c, 'title' => $t], array_keys(GmmProvision::themes()), GmmProvision::themes()), 'plans' => $plans]);
	}

	if ($action === 'check' && $method === 'GET') {
		if (GmmProvision::rateHits('api_check_' . $ipKey, 600) >= 120) {
			fail(429, 'Bahut zyada check ho gaye, thodi der baad try karo.');
		}

		GmmProvision::rateAdd('api_check_' . $ipKey, 600);

		$sub = strtolower(trim((string)($_GET['sub'] ?? '')));
		$reason = GmmProvision::subTaken($sub);

		out(200, ['ok' => true, 'available' => $reason === null, 'message' => $reason ?? 'Ye address available hai.']);
	}

	if ($action === 'signup') {
		if (($conf['local_mode'] ?? true) !== false) {
			fail(403, 'Store signup is available on the live website only.');
		}

		if ($method !== 'POST') {
			fail(405, 'POST se bhejo.');
		}

		$raw = (string)file_get_contents('php://input');

		if (strlen($raw) > 8192) {
			fail(413, 'Request bahut badi hai.');
		}

		$in = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? json_decode($raw, true) : $_POST;

		if (!is_array($in)) {
			fail(400, 'Sahi JSON bhejo.');
		}

		$get = fn(string $k) => trim((string)($in[$k] ?? ''));

		if ($get('website') !== '') {
			fail(400, 'Request rok di gayi.');
		}

		$limit = $trusted ? 200 : (int)($conf['signups_per_hour'] ?? 3);

		if (GmmProvision::rateHits('api_signup_' . $ipKey, 3600) >= $limit || GmmProvision::rateHits('api_signup_all', 3600) >= (int)($conf['signups_all_per_hour'] ?? 60)) {
			fail(429, 'Bahut zyada koshish ho gayi. Kuch der baad dobara try karo.');
		}

		$name = $get('name');
		$sub = strtolower($get('sub'));
		$owner = $get('owner') ?: $sub;
		$email = $get('email');
		$pass = (string)($in['password'] ?? '');
		$theme = $get('theme') ?: 'ecommerce';
		$planCode = $get('plan') ?: ($conf['default_plan'] ?? 'trial');

		if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
			fail(400, 'Store ka naam 2 se 80 akshar ka hona chahiye.', 'name');
		}

		if ($e = GmmProvision::validateSub($sub)) {
			fail(400, $e, 'sub');
		}

		if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $owner)) {
			fail(400, 'Username 3 se 30 akshar ka ho (letters, numbers, . _ -).', 'owner');
		}

		if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
			fail(400, 'Sahi email daalo.', 'email');
		}

		if (strlen($pass) < 8 || strlen($pass) > 100) {
			fail(400, 'Password kam se kam 8 akshar ka hona chahiye.', 'password');
		}

		if (!isset(GmmProvision::themes()[$theme])) {
			fail(400, 'Ye theme maujood nahi hai.', 'theme');
		}

		if ($taken = GmmProvision::subTaken($sub)) {
			fail(400, $taken, 'sub');
		}

		$plan = GmmProvision::planInfo($planCode);

		if (!$plan || !$plan['active'] || (int)$plan['price'] > 0) {
			fail(400, 'Paid plan ke liye pehle free trial se shuru karo.', 'plan');
		}

		try {
			$r = GmmProvision::create(['sub' => $sub, 'name' => $name, 'email' => $email, 'user' => $owner, 'pass' => $pass, 'theme' => $theme, 'plan' => $planCode, 'ip' => $ip]);
		} catch (InvalidArgumentException $e) {
			fail(400, $e->getMessage(), strpos($e->getMessage(), 'address') !== false ? 'sub' : '');
		}

		GmmProvision::rateAdd('api_signup_' . $ipKey);
		GmmProvision::rateAdd('api_signup_all');

		out(200, ['ok' => true, 'message' => 'Store ban gaya!', 'store' => ['name' => $r['name'], 'sub' => $r['sub'], 'url' => $r['url'], 'admin' => $r['admin'], 'user' => $r['user'], 'plan' => $r['plan'], 'expires' => $r['expires'] ?: null]]);
	}

	if ($action === 'register') {
		if ($method !== 'POST') {
			fail(405, 'POST se bhejo.');
		}

		$raw = (string)file_get_contents('php://input');

		if (strlen($raw) > 8192) {
			fail(413, 'Request bahut badi hai.');
		}

		$in = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? json_decode($raw, true) : $_POST;

		if (!is_array($in)) {
			fail(400, 'Sahi JSON bhejo.');
		}

		$get = fn(string $k) => trim((string)($in[$k] ?? ''));

		if ($get('website') !== '') {
			fail(400, 'Request rok di gayi.');
		}

		$limit = $trusted ? 200 : (int)($conf['signups_per_hour'] ?? 3);

		if (GmmProvision::rateHits('api_register_' . $ipKey, 3600) >= $limit || GmmProvision::rateHits('api_signup_all', 3600) >= (int)($conf['signups_all_per_hour'] ?? 60)) {
			fail(429, 'Bahut zyada koshish ho gayi. Kuch der baad dobara try karo.');
		}

		$store = $get('store_name');
		$theme = $get('theme') ?: GmmSettings::get('default_theme', 'ecommerce');

		if (mb_strlen($get('first_name')) < 1) {
			fail(400, 'Please enter your first name.', 'first_name');
		}

		if (!filter_var($get('email'), FILTER_VALIDATE_EMAIL)) {
			fail(400, 'Please enter a valid email address.', 'email');
		}

		if (strlen((string)($in['password'] ?? '')) < 8) {
			fail(400, 'Password must be at least 8 characters.', 'password');
		}

		if (mb_strlen($store) < 2 || mb_strlen($store) > 80) {
			fail(400, 'Store name must be 2 to 80 characters.', 'store_name');
		}

		if (!isset(GmmProvision::themes()[$theme])) {
			fail(400, 'Ye theme maujood nahi hai.', 'theme');
		}

		try {
			$client = GmmProvision::clientCreate($get('first_name'), $get('last_name'), $get('email'), (string)$in['password'], $ip);
		} catch (InvalidArgumentException $e) {
			fail(400, $e->getMessage(), 'email');
		}

		GmmProvision::rateAdd('api_register_' . $ipKey);
		GmmProvision::rateAdd('api_signup_all');

		try {
			$r = GmmProvision::createStoreForClient($client, $store, $theme, $ip);
		} catch (Throwable $e) {
			error_log('GMM api register store: ' . $e->getMessage());
			$r = null;
		}

		$portal = $scheme . '://' . GmmProvision::platformHost();

		out(200, ['ok' => true, 'message' => $r ? 'Account aur store ban gaya!' : 'Account ban gaya, store abhi nahi bana. Dashboard se naya store banao.', 'client' => ['email' => $client['email'], 'first_name' => $client['first_name']],
			'store' => $r ? ['name' => $r['name'], 'sub' => $r['sub'], 'url' => $r['url'], 'admin' => $r['admin'], 'plan' => $r['plan'], 'expires' => $r['expires'] ?: null] : null,
			'portal' => ['login' => $portal . '/login.php', 'dashboard' => $portal . '/dashboard.php']]);
	}

	fail(404, 'Unknown action.');
} catch (Throwable $e) {
	error_log('GMM api: ' . $e->getMessage());
	fail(500, 'Abhi store nahi ban saka. Thodi der baad dobara try karo.');
}
