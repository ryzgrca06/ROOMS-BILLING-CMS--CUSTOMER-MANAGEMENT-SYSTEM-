<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function redirect_to(string $url): void { header("Location: {$url}"); exit; }

$guest_id = isset($_GET['guest_id']) ? (int)$_GET['guest_id'] : 0;

$action = $_POST['action'] ?? null;

if ($action === 'finalize_checkout') {
    $billing_id = (int)($_POST['billing_id'] ?? 0);

    if ($billing_id > 0) {
        // Finalize checkout: set room available + set billing bill_status finalized
        $row = $pdo->prepare("
            SELECT b.id, b.guest_id, b.room_id, b.total, b.bill_status
            FROM billing b
            WHERE b.id=:id
        ");
        $row->execute([':id' => $billing_id]);
        $bill = $row->fetch();

        if ($bill) {
            $pdo->prepare("UPDATE billing SET bill_status='finalized' WHERE id=:id")->execute([':id' => $billing_id]);
            $pdo->prepare("UPDATE rooms SET status='available' WHERE id=:rid")->execute([':rid' => (int)$bill['room_id']]);
            $pdo->prepare("UPDATE guests SET status='checked_out', check_out=COALESCE(check_out, CURDATE()) WHERE id=:gid")
                ->execute([':gid' => (int)$bill['guest_id']]);
        }
    }
    redirect_to('payment.php?billing_id=' . $billing_id);
}

// Default: show latest generated bill (optionally by guest_id)
$bill = null;
if ($guest_id > 0) {
    $stmt = $pdo->prepare("
      SELECT b.*, g.name, g.contact, g.check_in, g.check_out,
             r.room_number, r.room_type
      FROM billing b
      JOIN guests g ON g.id=b.guest_id
      JOIN rooms r ON r.id=b.room_id
      WHERE b.guest_id=:gid
      ORDER BY b.id DESC
      LIMIT 1
    ");
    $stmt->execute([':gid' => $guest_id]);
    $bill = $stmt->fetch();
} else {
    $stmt = $pdo->query("
      SELECT b.*, g.name, g.contact, g.check_in, g.check_out,
             r.room_number, r.room_type
      FROM billing b
      JOIN guests g ON g.id=b.guest_id
      JOIN rooms r ON r.id=b.room_id
      ORDER BY b.id DESC
      LIMIT 1
    ");
    $bill = $stmt->fetch();
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Checkout - Room Billing System</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand__logo">🧾</div>
        <div class="brand__text">
          <div class="brand__title">Room Billing System</div>
          <div class="brand__subtitle">Checkout</div>
        </div>
      </div>
      <div class="topbar__actions">
        <a class="btn btn--ghost" href="index.php">Dashboard</a>
        <a class="btn btn--ghost" href="billing.php">Billing</a>
        <a class="btn btn--ghost" href="payment.php">Payment</a>
      </div>
    </header>

    <main class="container">
      <section class="panel">
        <div class="panel__header">
          <h1 class="panel__title" style="margin:0;">Checkout & Finalize</h1>
        </div>

        <div class="panel__body">
          <?php if (!$bill): ?>
            <div class="empty">
              No billing record found. Go to <a href="billing.php">Billing</a> to generate one.
            </div>
          <?php else: ?>
            <?php
              $alreadyFinal = ($bill['bill_status'] ?? '') === 'finalized';
            ?>
            <div class="grid grid--2">
              <div>
                <div class="card card--inset">
                  <h2 class="card__title" style="margin-top:0;">Guest</h2>
                  <div class="kv">
                    <div class="kv__row"><div class="kv__k">Name</div><div class="kv__v"><?php echo h($bill['name']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Contact</div><div class="kv__v"><?php echo h($bill['contact']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Check-in</div><div class="kv__v"><?php echo h((string)$bill['check_in']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Check-out</div><div class="kv__v"><?php echo h((string)$bill['check_out']); ?></div></div>
                  </div>
                </div>

                <div class="card card--inset" style="margin-top:16px;">
                  <h2 class="card__title" style="margin-top:0;">Room</h2>
                  <div class="kv">
                    <div class="kv__row"><div class="kv__k">Room #</div><div class="kv__v"><?php echo h($bill['room_number']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Type</div><div class="kv__v"><?php echo h($bill['room_type']); ?></div></div>
                    <div class="kv__row"><div class="kv__k">Room Charges</div><div class="kv__v"><?php echo number_format((float)$bill['room_charges'], 2); ?></div></div>
                  </div>
                </div>
              </div>

              <div>
                <div class="card card--inset">
                  <h2 class="card__title" style="margin-top:0;">Bill Summary</h2>

                  <div class="kv">
                    <div class="kv__row"><div class="kv__k">Bill ID</div><div class="kv__v">#<?php echo (int)$bill['id']; ?></div></div>
                    <div class="kv__row"><div class="kv__k">Extra Charges</div><div class="kv__v"><?php echo number_format((float)$bill['extra_charges'], 2); ?></div></div>
                    <div class="kv__row kv__row--total">
                      <div class="kv__k">Total</div>
                      <div class="kv__v"><?php echo number_format((float)$bill['total'], 2); ?></div>
                    </div>
                    <div class="kv__row"><div class="kv__k">Payment Status</div><div class="kv__v">
                      <span class="badge badge--<?php echo h((string)$bill['payment_status']); ?>">
                        <?php echo h((string)$bill['payment_status']); ?>
                      </span>
                    </div></div>
                    <div class="kv__row"><div class="kv__k">Bill Status</div><div class="kv__v">
                      <span class="badge badge--muted"><?php echo h((string)$bill['bill_status']); ?></span>
                    </div></div>
                  </div>

                  <div class="hr" style="margin:16px 0;"></div>

                  <div class="actions">
                    <?php if ($alreadyFinal): ?>
                      <a class="btn btn--secondary" href="payment.php?billing_id=<?php echo (int)$bill['id']; ?>">Go to Payment</a>
                    <?php else: ?>
                      <form method="post" onsubmit="return confirm('Finalize checkout? This will mark the room available and guest checked out.')">
                        <input type="hidden" name="action" value="finalize_checkout" />
                        <input type="hidden" name="billing_id" value="<?php echo (int)$bill['id']; ?>" />
                        <button class="btn btn--primary" type="submit">Finalize Checkout</button>
                      </form>
                    <?php endif; ?>
                    <a class="btn btn--ghost" href="billing.php">Back to Billing</a>
                  </div>

                  <p class="help help--small" style="margin-top:10px;">
                    Finalizing checkout will:
                    <br/>• set billing <strong>bill_status</strong> to <strong>finalized</strong>
                    <br/>• mark the room as <strong>available</strong>
                    <br/>• set guest status to <strong>checked_out</strong>
                  </p>
                </div>

                <div class="panel panel--muted" style="margin-top:16px;">
                  <div class="panel__body">
                    <strong>Next:</strong> finalize payment in <strong>Payment</strong>.
                  </div>
                </div>

              </div>
            </div>
          <?php endif; ?>
        </div>
      </section>

      <section class="panel panel--muted" style="margin-top:16px;">
        <div class="panel__body">
          <div class="help">
            If room charges look incorrect, regenerate the bill in <a href="billing.php">Billing</a>.
          </div>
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
