<?php
/** GMM: serves /image/... for stores on a custom domain (subdomain stores are handled by .htaccess directly). */
require __DIR__ . '/system/gmm/resolve.php';

$f = (string)($_GET['f'] ?? '');
$types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon', 'svg' => 'image/svg+xml'];
$ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));

if ($f === '' || strpos($f, "\0") !== false || preg_match('#(^|/)\.\.?(/|$)#', $f) || !isset($types[$ext])) {
	http_response_code(404);
	exit;
}

$t = gmm_tenant('admin');
$base = $t ? realpath(__DIR__ . '/image/tenants/' . $t['sub']) : false;
$path = $base ? realpath($base . '/' . $f) : false;

if (!$path || strpos($path, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
	http_response_code(404);
	exit;
}

header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
