<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function redirect_to(string $url): void { header("Location: {$url}"); exit; }

$action = $_POST['action'] ?? null;
$billing_id = isset($_GET['billing_id']) ? (int)$_GET['billing_id'] : 0;

if ($action === 'record_payment') {
    $billing_id_post = (int)($_POST['billing_id'] ?? 0);
    $amount = (float)($_POST['amount'] ?? 0);
    $payment_method = trim((string)($_POST['payment_method'] ?? ''));
    $reference = trim((string)($_POST['reference'] ?? ''));

    if ($billing_id_post > 0 && $amount > 0) {
        $billing = $pdo->prepare("SELECT id, total, payment_status FROM billing WHERE id=:id");
        $billing->execute([':id' => $billing_id_post]);
        $bill = $billing->fetch();

        if ($bill) {
            // Insert payment
            $pdo->prepare("
                INSERT INTO payments (billing_id, amount, payment_method, reference)
                VALUES (:billing_id, :amount, :payment_method, :reference)
            ")->execute([
                ':billing_id' => $billing_id_post,
                ':amount' => $amount,
                ':payment_method' => $payment_method !== '' ? $payment_method : null,
                ':reference' => $reference !== '' ? $reference : null,
            ]);

            // Recalculate paid sum
            $paidSum = (float)$pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE billing_id=:bid")
                ->execute([':bid' => $billing_id_post]) || null;
            $stmtPaid = $pdo->prepare("SELECT COALESCE(SUM(amount),0) AS paid FROM payments WHERE billing_id=:bid");
            $stmtPaid->execute([':bid' => $billing_id_post]);
            $paid = (float)$stmtPaid->fetchColumn();

            $total = (float)$bill['total'];
            $newStatus = 'unpaid';
            if ($paid >= $total) $newStatus = 'paid';
            else if ($paid > 0) $newStatus = 'partial';

            $pdo->prepare("UPDATE billing SET payment_status=:ps WHERE id=:id")->execute([
                ':ps' => $newStatus,
                ':id' => $billing_id_post,
            ]);
        }
    }
    redirect_to('payment.php?billing_id=' . $billing_id_post);
}

// Load bill for display
$bill = null;
if ($billing_id > 0) {
    $stmt = $pdo->prepare("
      SELECT b.*,
             g.name, g.contact, g.check_in, g.check_out,
             r.room_number, r.room_type
      FROM billing b
      JOIN guests g ON g.id=b.guest_id
      JOIN rooms r ON r.id=b.room_id
      WHERE b.id=:id
      LIMIT 1
    ");
    $stmt->execute([':id' => $billing_id]);
    $bill = $stmt->fetch();
}

$payments = [];
if ($billing_id > 0) {
    $payments = $pdo->prepare("
      SELECT id, amount, payment_method, reference, paid_at
      FROM payments
      WHERE billing_id=:id
      ORDER BY id DESC
    ");
    $payments->execute([':id' => $billing_id]);
    $payments = $payments->fetchAll();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Payment - Room Billing System</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand__logo">💳</div>
        <div class="brand__text">
          <div class="brand__title">Room Billing System</div>
          <div class="brand__subtitle">Payment</div>
        </div>
      </div>
      <div class="topbar__actions">
        <a class="btn btn--ghost" href="index.php">Dashboard</a>
        <a class="btn btn--ghost" href="billing.php">Billing</a>
        <a class="btn btn--ghost" href="checkout.php">Checkout</a>
      </div>
    </header>

    <main class="container">
      <section class="panel">
        <div class="panel__header">
          <h1 class="panel__title" style="margin:0;">Record Payment</h1>
        </div>

        <div class="panel__body">
          <?php if (!$bill): ?>
            <div class="empty">
              No billing record selected. Go to <a href="billing.php">Billing</a> to generate a bill.
            </div>
          <?php else: ?>
            <?php
              // compute paid sum
              $stmtPaid = $pdo->prepare("SELECT COALESCE(SUM(amount),0) AS paid FROM payments WHERE billing_id=:bid");
              $stmtPaid->execute([':bid' => (int)$bill['id']]);
              $paid = (float)$stmtPaid->fetchColumn();
              $remaining = max(0, (float)$bill['total'] - $paid);
            ?>
            <div class="grid grid--2">
              <div>
                <div class="card card--inset">
                  <h2 class="card__title" style="margin-top:0;">Bill</h2>
                  <div class="kv">
                    <div class="kv__row"><div class="kv__k">Bill ID</div><div class="kv__v">#<?php echo (int)$bill['id']; ?></div></div>
                    <div class="kv__row"><div class="kv__k">Guest</div><div class="kv__v"><?php echo h($bill['name']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Room</div><div class="kv__v"><?php echo h($bill['room_number']) . ' - ' . h($bill['room_type']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Total</div><div class="kv__v"><?php echo number_format((float)$bill['total'],2); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Paid</div><div class="kv__v"><?php echo number_format($paid,2); ?></div></div>
                    <div class="kv__row kv__row--total"><div class="kv__k">Remaining</div><div class="kv__v"><?php echo number_format($remaining,2); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Payment Status</div><div class="kv__v">
                      <span class="badge badge--<?php echo h((string)$bill['payment_status']); ?>"><?php echo h((string)$bill['payment_status']); ?></span>
                    </div></div>
                  </div>
                </div>

                <div class="panel panel--muted" style="margin-top:16px;">
                  <div class="panel__body">
                    <div class="help">
                      Room checkout must be finalized in <strong>Checkout</strong> before payment is meaningful. You can still record payments for the selected bill.
                    </div>
                  </div>
                </div>
              </div>

              <div>
                <form method="post" class="card card--inset" id="paymentForm" onsubmit="return validatePaymentForm()">
                  <h2 class="card__title" style="margin-top:0;">Add Payment</h2>
                  <input type="hidden" name="action" value="record_payment" />
                  <input type="hidden" name="billing_id" value="<?php echo (int)$bill['id']; ?>" />

                  <label class="field">
                    <span class="field__label">Amount</span>
                    <input class="field__input" type="number" name="amount" id="amount" step="0.01" min="0.01" required value="<?php echo number_format($remaining,2,'.',''); ?>" />
                  </label>

                  <label class="field">
                    <span class="field__label">Payment Method</span>
                    <select class="field__input" name="payment_method" id="payment_method">
                      <option value="">Select</option>
                      <option value="cash">cash</option>
                      <option value="card">card</option>
                      <option value="bank_transfer">bank_transfer</option>
                      <option value="other">other</option>
                    </select>
                  </label>

                  <label class="field">
                    <span class="field__label">Reference (optional)</span>
                    <input class="field__input" type="text" name="reference" id="reference" maxlength="120" />
                  </label>

                  <div class="form__row">
                    <button class="btn btn--primary" type="submit">Record Payment</button>
                    <a class="btn btn--ghost" href="checkout.php?guest_id=<?php echo (int)$bill['guest_id']; ?>">Back to Checkout</a>
                  </div>

                  <p class="help help--small">
                    Amount will update <strong>payment_status</strong> automatically: unpaid / partial / paid.
                  </p>
                </form>

                <div class="panel panel--inset" style="margin-top:16px;">
                  <div class="panel__header">
                    <h3 class="panel__title" style="margin:0;">Payment History</h3>
                  </div>
                  <div class="panel__body">
                    <div class="table-wrap">
                      <table class="table table--compact">
                        <thead>
                          <tr>
                            <th>Paid At</th>
                            <th>Amount</th>
                            <th>Method</th>
                          </tr>
                        </thead>
                        <tbody>
                          <?php if (!$payments): ?>
                            <tr><td colspan="3" class="empty">No payments recorded yet.</td></tr>
                          <?php else: ?>
                            <?php foreach ($payments as $p): ?>
                              <tr>
                                <td><?php echo h((string)$p['paid_at']); ?></td>
                                <td><?php echo number_format((float)$p['amount'],2); ?></td>
                                <td><?php echo h((string)($p['payment_method'] ?? '')); ?></td>
                              </tr>
                            <?php endforeach; ?>
                          <?php endif; ?>
                        </tbody>
                      </table>
                    </div>
                  </div>
                </div>

              </div>
            </div>
          <?php endif; ?>
        </div>
      </section>
    </main>

    <footer class="footer">
      <div>Room Billing System &copy; <?php echo date('Y'); ?></div>
    </footer>
  </div>

  <script src="assets/js/script.js"></script>
</body>
</html>
