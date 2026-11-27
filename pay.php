<?php
/** GMM: renew / pay for a store plan (Razorpay Checkout). Link comes from the panel "Pay Now" button. */
session_start();
require __DIR__ . '/system/gmm/Provision.php';

$conf = GmmProvision::conf();
$host = preg_replace('/:\d+$/', '', strtolower((string)($_SERVER['HTTP_HOST'] ?? '')));

if (!($host === $conf['main_domain'] || $host === 'www.' . $conf['main_domain'] || in_array($host, $conf['main_hosts'], true))) {
	http_response_code(404);
	exit('Not found');
}

function e(string $v): string {
	return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$sub = GmmProvision::parsePayToken($token);
$store = $sub ? GmmProvision::tenant($sub) : null;
$error = '';
$checkout = null;

if (!$store) {
	http_response_code(400);
	$error = 'Ye payment link galat ya purana hai. Apne panel me "Pay Now" button se naya link kholo.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
	if (!hash_equals((string)($_SESSION['pay_csrf'] ?? ''), (string)($_POST['csrf'] ?? ''))) {
		$error = 'Page purana ho gaya, dobara try karo.';
	} else {
		try {
			$checkout = GmmProvision::startPayment($sub, (string)($_POST['plan'] ?? ''));
		} catch (Throwable $ex) {
			$error = $ex->getMessage();
		}
	}
}

$_SESSION['pay_csrf'] = $_SESSION['pay_csrf'] ?? bin2hex(random_bytes(16));
$plans = $store ? array_filter(GmmProvision::plans(true), fn($p) => (int)$p['price'] > 0) : [];
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Plan payment</title>
<style>*{box-sizing:border-box}body{margin:0;font-family:Inter,'Segoe UI',Arial,sans-serif;background:#f1f1f1;color:#1f2328}header{background:#000;color:#2aa5ff;padding:1rem 1.5rem;font-size:1.6rem;font-weight:800;font-style:italic}
main{max-width:560px;margin:2rem auto;padding:0 1rem}.card{background:#fff;border:1px solid #e3e3e3;border-radius:26px;padding:2rem}h1{margin-top:0;font-size:1.5rem}
.plan{display:flex;justify-content:space-between;align-items:center;border:1px solid #ddd;border-radius:16px;padding:1rem 1.2rem;margin:.8rem 0}.plan b{font-size:1.1rem}
button{padding:.7rem 1.3rem;border:0;border-radius:10px;background:#222;color:#fff;font-size:1rem;cursor:pointer}.err{background:#fdecec;border:1px solid #f6b5b5;color:#b91c1c;border-radius:14px;padding:.8rem 1rem;margin-bottom:1rem}
.test{background:#fff7e0;border:1px solid #f5cf8d;border-radius:14px;padding:.8rem 1rem;margin:1rem 0}small{color:#777}</style></head><body><header>gmm</header>
<main><div class="card">
<?php if ($error && !$store): ?><h1>Payment</h1><div class="err"><?= e($error) ?></div>
<?php elseif ($checkout): ?>
	<h1>Pay Rs <?= e(number_format($checkout['amount'] / 100, 2)) ?></h1>
	<p><b><?= e($checkout['tenant']['store_name']) ?></b> &middot; <?= e($checkout['plan']['name']) ?> (<?= (int)$checkout['plan']['days'] ?> din)</p>
	<?php if ($checkout['mock']): $payId = 'pay_test_' . bin2hex(random_bytes(5)); ?>
		<div class="test"><b>TEST MODE</b> (sirf local testing). Asli paisa nahi katega.</div>
		<form method="post" action="pay_verify.php"><input type="hidden" name="razorpay_order_id" value="<?= e($checkout['order_id']) ?>"><input type="hidden" name="razorpay_payment_id" value="<?= e($payId) ?>"><input type="hidden" name="razorpay_signature" value="<?= e(GmmProvision::mockSignature($checkout['order_id'], $payId)) ?>"><button type="submit">Simulate successful payment</button></form>
	<?php else: ?>
		<button id="rzp">Pay now</button>
		<form id="rzpf" method="post" action="pay_verify.php"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form>
		<script src="https://checkout.razorpay.com/v1/checkout.js"></script>
		<script>
		var o = {key: <?= json_encode(GmmSettings::get('razorpay_key_id')) ?>, amount: <?= (int)$checkout['amount'] ?>, currency: 'INR', name: 'GMM', description: <?= json_encode($checkout['plan']['name']) ?>, order_id: <?= json_encode($checkout['order_id']) ?>,
		  prefill: {name: <?= json_encode($checkout['tenant']['store_name']) ?>, email: <?= json_encode($checkout['tenant']['owner_email']) ?>}, theme: {color: '#222222'},
		  handler: function (r) { var f = document.getElementById('rzpf'); f.razorpay_order_id.value = r.razorpay_order_id; f.razorpay_payment_id.value = r.razorpay_payment_id; f.razorpay_signature.value = r.razorpay_signature; f.submit(); }};
		document.getElementById('rzp').onclick = function () { new Razorpay(o).open(); };
		window.onload = function () { document.getElementById('rzp').click(); };
		</script>
	<?php endif; ?>
<?php else: ?>
	<h1>Renew your plan</h1>
	<p><b><?= e($store['store_name']) ?></b><br><small>Abhi: <?= e($store['plan']) ?><?= $store['expires_at'] ? ' &middot; ' . e($store['expires_at']) . ' tak' : '' ?></small></p>
	<?php if ($error): ?><div class="err"><?= e($error) ?></div><?php endif; ?>
	<?php foreach ($plans as $p): ?>
		<form method="post" class="plan"><div><b><?= e($p['name']) ?></b><br><small><?= (int)$p['days'] ?> din &middot; Rs <?= (int)$p['price'] ?></small></div>
		<input type="hidden" name="t" value="<?= e($token) ?>"><input type="hidden" name="csrf" value="<?= e($_SESSION['pay_csrf']) ?>"><input type="hidden" name="plan" value="<?= e($p['code']) ?>"><button type="submit">Pay Rs <?= (int)$p['price'] ?></button></form>
	<?php endforeach; ?>
	<?php if (!$plans): ?><p>Abhi koi paid plan available nahi hai.</p><?php endif; ?>
<?php endif; ?>
</div></main></body></html>
