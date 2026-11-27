<?php
/** GMM: Razorpay webhook (events: payment.captured, order.paid). Set this URL in the Razorpay dashboard. */
require __DIR__ . '/system/gmm/Provision.php';

$body = (string)file_get_contents('php://input');
$sig = (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '');
$secret = GmmSettings::get('razorpay_webhook_secret');

header('Content-Type: application/json');

if ($secret === '' || !hash_equals(hash_hmac('sha256', $body, $secret), $sig)) {
	http_response_code(400);
	exit(json_encode(['ok' => false]));
}

$event = json_decode($body, true) ?: [];
$type = (string)($event['event'] ?? '');

if ($type === 'payment.captured' || $type === 'order.paid') {
	$pay = $event['payload']['payment']['entity'] ?? [];
	$orderId = (string)($pay['order_id'] ?? ($event['payload']['order']['entity']['id'] ?? ''));
	$payId = (string)($pay['id'] ?? '');

	if ($orderId !== '' && $payId !== '') {
		GmmProvision::fulfill($orderId, $payId, json_encode(['via' => 'webhook', 'event' => $type]));
	}
}

echo json_encode(['ok' => true]);
