<?php
/**
 * GMM multi-store: decide which store (database) a request belongs to.
 * Included by config.php and controlpanel/config.php.
 */
function gmm_conf(): array {
	static $conf = null;

	return $conf ??= require __DIR__ . '/conf.php';
}

function gmm_host(): string {
	return preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));
}

function gmm_scheme(): string {
	if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
		return 'https';
	}

	return 'http';
}

function gmm_db_pass(string $sub): string {
	return substr(hash_hmac('sha256', 'db|' . $sub, gmm_conf()['secret']), 0, 24);
}

function gmm_stop(int $code, string $message): void {
	http_response_code($code);
	header('Content-Type: text/html; charset=utf-8');
	echo '<!doctype html><meta charset="utf-8"><title>' . $code . '</title><body style="font-family:Segoe UI,Arial,sans-serif;text-align:center;padding:12vh 1rem;color:#333"><h1>' . $code . '</h1><p>' . htmlspecialchars($message) . '</p></body>';
	exit;
}

/**
 * @return array|null null = main store, array = tenant (sub, host, db, user, pass)
 */
function gmm_tenant(string $app = 'catalog'): ?array {
	if (PHP_SAPI === 'cli') {
		return null;
	}

	$conf = gmm_conf();
	$host = gmm_host();

	if ($host === '' || $host === $conf['main_domain'] || $host === 'www.' . $conf['main_domain'] || in_array($host, $conf['main_hosts'], true)) {
		return null;
	}

	$suffix = '.' . $conf['main_domain'];
	$sub = '';

	if (substr($host, -strlen($suffix)) === $suffix) {
		$sub = substr($host, 0, -strlen($suffix));

		if (!preg_match('/^[a-z][a-z0-9]{2,23}$/', $sub)) {
			gmm_stop(404, 'Store not found');
		}
	}

	$dir = dirname(__DIR__) . '/storage/tenants/_cache';
	$file = $dir . '/' . md5($host) . '.json';
	$row = null;

	if (is_file($file) && (time() - filemtime($file)) < (int)$conf['cache_ttl']) {
		$row = json_decode((string)file_get_contents($file), true);
	}

	if (!is_array($row)) {
		mysqli_report(MYSQLI_REPORT_OFF);

		$db = @new mysqli($conf['master']['host'], $conf['master']['user'], $conf['master']['pass'], $conf['master']['db']);

		if ($db->connect_errno) {
			gmm_stop(503, 'Service temporarily unavailable');
		}

		$stmt = $db->prepare("SELECT `sub`, `db_name`, `db_user`, `status`, `plan`, `expires_at` FROM `tenants` WHERE (`sub` = ? AND ? <> '') OR `custom_domain` = ? LIMIT 1");
		$stmt->bind_param('sss', $sub, $sub, $host);
		$stmt->execute();

		$result = $stmt->get_result();
		$row = $result ? $result->fetch_assoc() : null;
		$row = $row ?: ['missing' => true];

		$db->close();

		if (!is_dir($dir)) {
			@mkdir($dir, 0775, true);
		}

		@file_put_contents($file, json_encode($row));
	}

	if (!empty($row['missing'])) {
		gmm_stop(404, 'Store not found');
	}

	if ($row['status'] === 'provisioning') {
		gmm_stop(503, 'This store is being set up. Please try again in a minute.');
	}

	$expired = !empty($row['expires_at']) && $row['expires_at'] < date('Y-m-d');
	$state = ($row['status'] === 'active' && !$expired) ? 'active' : 'suspended';

	if ($state === 'suspended' && $app !== 'admin') {
		gmm_stop(503, 'This store is temporarily unavailable.');
	}

	return ['sub' => $row['sub'], 'host' => $host, 'db' => $row['db_name'], 'user' => $row['db_user'], 'pass' => gmm_db_pass($row['sub']), 'state' => $state, 'plan' => (string)($row['plan'] ?? ''), 'expires' => (string)($row['expires_at'] ?? '')];
}


/** Signed link for the "Pay Now" button (valid 7 days). */
function gmm_pay_url(string $sub): string {
	$conf = gmm_conf();
	$ts = time();
	$sig = substr(hash_hmac('sha256', $sub . '|' . $ts, $conf['secret']), 0, 32);
	$token = rtrim(strtr(base64_encode($sub . '|' . $ts), '+/', '-_'), '=') . '.' . $sig;

	return ($conf['scheme'] ?? 'http') . '://' . ($conf['platform_host'] ?? $conf['main_domain']) . '/pay.php?t=' . $token;
}
