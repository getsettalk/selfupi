<?php

declare(strict_types=1);

/**
 * A complete merchant page: cart → create order on the server → popup checkout
 * → confirm on the server before showing success.
 *
 * Run it with:  php -S localhost:8898 -t examples/php-merchant
 */

require __DIR__ . '/selfupi.php';

$gateway = getenv('SELFUPI_URL') ?: 'http://localhost:8787';
$apiKey = getenv('SELFUPI_KEY') ?: '';
$webhook = getenv('SELFUPI_WEBHOOK') ?: '';

// --- Your real cart lives on the server. Never trust a browser-sent amount. ---
$cart = ['item' => 'Masala Chai × 2 + Samosa', 'amount' => '149.00'];

$api = new SelfUpiClient($gateway, $apiKey);

// POST /?action=create  → start a payment
if (($_GET['action'] ?? '') === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $order = $api->createOrder($cart['amount'], 'Walk-in customer', $webhook);

    if (empty($order['ok'])) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => $order['message'] ?? 'Could not start payment']);
        exit;
    }

    // Save order_id against this buyer/session so the webhook can find them.
    session_start();
    $_SESSION['pending_order'] = $order['order_id'];

    echo json_encode(['ok' => true, 'order_id' => $order['order_id'], 'payment_url' => $order['payment_url']]);
    exit;
}

// GET /?action=confirm → the ONLY place that decides "paid"
if (($_GET['action'] ?? '') === 'confirm') {
    header('Content-Type: application/json');
    session_start();

    $orderId = (string) ($_SESSION['pending_order'] ?? '');

    if ($orderId === '') {
        echo json_encode(['ok' => false, 'status' => 'unknown']);
        exit;
    }

    $status = $api->orderStatus($orderId);
    $state = $status['order']['status'] ?? 'unknown';

    if ($state === 'paid') {
        // fulfil_order_once($orderId);
        unset($_SESSION['pending_order']);
    }

    echo json_encode(['ok' => true, 'status' => $state]);
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chai Point — checkout demo</title>
    <style>
        :root { color-scheme: light dark; }
        body { font: 16px/1.6 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
               display: grid; place-items: center; min-height: 100vh; margin: 0;
               background: #f6f7fb; color: #121726; padding: 24px; }
        .card { background: #fff; border: 1px solid #e3e7f0; border-radius: 18px;
                padding: 28px; max-width: 420px; width: 100%; box-shadow: 0 8px 30px -12px rgba(16,24,40,.2); }
        h1 { margin: 0 0 4px; font-size: 1.25rem; }
        .muted { color: #5b6480; }
        .total { font-size: 2rem; font-weight: 700; margin: 16px 0; letter-spacing: -.02em; }
        button { width: 100%; padding: 14px; font: inherit; font-weight: 650; border: 0;
                 border-radius: 12px; background: #2b59ff; color: #fff; cursor: pointer; }
        button:disabled { opacity: .6; cursor: not-allowed; }
        #status { margin-top: 14px; min-height: 24px; font-weight: 550; }
        @media (prefers-color-scheme: dark) {
            body { background: #0c111d; color: #e8ecf6; }
            .card { background: #141d2e; border-color: #243049; }
            .muted { color: #9aa5bf; }
        }
    </style>
</head>
<body>
<div class="card">
    <h1>Chai Point</h1>
    <p class="muted"><?= htmlspecialchars($cart['item'], ENT_QUOTES) ?></p>
    <div class="total">₹<?= htmlspecialchars($cart['amount'], ENT_QUOTES) ?></div>

    <button id="pay">Pay with UPI</button>
    <p id="status" role="status"></p>
</div>

<script src="<?= htmlspecialchars($gateway, ENT_QUOTES) ?>/checkout.js"></script>
<script>
  const payButton = document.getElementById('pay');
  const statusEl = document.getElementById('status');

  payButton.onclick = async () => {
    payButton.disabled = true;
    statusEl.textContent = 'Starting payment…';

    try {
      const response = await fetch('?action=create', { method: 'POST' });
      const order = await response.json();

      if (!response.ok || !order.ok) throw new Error(order.message || 'Could not start payment');
      if (!window.SelfUpi) throw new Error('Checkout script did not load');

      SelfUpi.open({
        url: order.payment_url,
        onSuccess: async () => {
          statusEl.textContent = 'Confirming with our server…';
          const confirmed = await (await fetch('?action=confirm')).json();
          statusEl.textContent = confirmed.status === 'paid'
            ? '✅ Payment confirmed. Your order is on the way!'
            : '⏳ Payment reported but not confirmed yet.';
          payButton.disabled = false;
        },
        onFailure: (result) => {
          statusEl.textContent = result.status === 'cancelled'
            ? 'Payment cancelled.'
            : 'Payment failed or expired. Please try again.';
          payButton.disabled = false;
        }
      });

      statusEl.textContent = 'Waiting for payment…';
    } catch (error) {
      statusEl.textContent = error.message;
      payButton.disabled = false;
    }
  };
</script>
</body>
</html>
