<?php
/** GMM: Razorpay returns here after payment. The signature is checked before anything is activated. */
require __DIR__ . '/system/gmm/Provision.php';

$conf = GmmProvision::conf();

function e(string $v): string {
	return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
}

$order = (string)($_POST['razorpay_order_id'] ?? '');
$payment = (string)($_POST['razorpay_payment_id'] ?? '');
$sig = (string)($_POST['razorpay_signature'] ?? '');
$result = null;
$msg = '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $order === '' || $payment === '') {
	http_response_code(400);
	$msg = 'Galat request.';
} elseif (!GmmProvision::signatureOk($order, $payment, $sig)) {
	http_response_code(400);
	$msg = 'Payment verify nahi ho saka. Agar paisa kat gaya hai to thodi der me apne aap activate ho jayega, ya support se baat karo.';
} else {
	$result = GmmProvision::fulfill($order, $payment, json_encode(['via' => 'browser']));
	$msg = $result ? '' : 'Order nahi mila.';
}

$panel = $result ? ($conf['scheme'] ?? 'http') . '://' . $result['sub'] . '.' . $conf['main_domain'] . '/' . ($conf['admin_dir'] ?? 'controlpanel') . '/' : '';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Payment</title>
<style>body{margin:0;font-family:Inter,'Segoe UI',Arial,sans-serif;background:#f1f1f1;color:#1f2328}header{background:#000;color:#2aa5ff;padding:1rem 1.5rem;font-size:1.6rem;font-weight:800;font-style:italic}main{max-width:560px;margin:2rem auto;padding:0 1rem}.card{background:#fff;border:1px solid #e3e3e3;border-radius:26px;padding:2rem}.ok{background:#e7f8ec;border:1px solid #a7e5b8;border-radius:14px;padding:1rem}.err{background:#fdecec;border:1px solid #f6b5b5;color:#b91c1c;border-radius:14px;padding:1rem}a{color:#1d6dff}</style></head>
<body><header>gmm</header><main><div class="card">
<?php if ($result): ?><h1>Payment mil gaya!</h1><div class="ok">Aapka store <b><?= e($result['sub']) ?></b> ab <b><?= e($result['expires']) ?></b> tak chalega.</div><p><a href="<?= e($panel) ?>">Panel kholo</a></p>
<?php else: ?><h1>Payment</h1><div class="err"><?= e($msg) ?></div><?php endif; ?>
</div></main></body></html>
