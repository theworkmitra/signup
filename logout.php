<?php
require __DIR__ . '/portal_lib.php';
portal_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && portal_csrf_ok()) {
	$_SESSION = [];
	session_destroy();
}

portal_go('login.php');
