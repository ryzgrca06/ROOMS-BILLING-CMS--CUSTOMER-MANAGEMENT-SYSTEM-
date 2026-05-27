<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function redirect_to(string $url): void { header("Location: {$url}"); exit; }

$action = $_POST['action'] ?? null;

/**
 * Generate billing for a guest for a given date range.
 * - room_charges = nights * room.price
 * - extra_charges = posted value
 */
if ($action === 'generate') {
    $guest_id = (int)($_POST['guest_id'] ?? 0);
    $extra_charges = (float)($_POST['extra_charges'] ?? 0);

    if ($guest_id > 0 && $extra_charges >= 0) {
        // Fetch guest + room
        $stmt = $pdo->prepare("
            SELECT g.id AS guest_id, g.check_in, g.check_out,
                   r.id AS room_id, r.room_number, r.price
            FROM guests g
            JOIN rooms r ON r.id = g.room_id
            WHERE g.id = :gid
        ");
        $stmt->execute([':gid' => $guest_id]);
        $row = $stmt->fetch();

        if ($row) {
            // Determine end date
            $start = new DateTime($row['check_in']);
            $end = $row['check_out'] ? new DateTime($row['check_out']) : new DateTime();
            // nights: at least 1
            $diff = $end->diff($start);
            $nights = (int)max(1, $diff->days);

            $room_charges = (float)$row['price'] * $nights;
            $total = $room_charges + $extra_charges;

            // Create billing row if none exists for this guest with status != finalized
            $existing = $pdo->prepare("SELECT id FROM billing WHERE guest_id=:gid AND bill_status IN ('generated','draft') ORDER BY id DESC LIMIT 1");
            $existing->execute([':gid' => $guest_id]);
            $existingId = $existing->fetchColumn();

            if ($existingId) {
                // Update existing
                $pdo->prepare("
                    UPDATE billing
                    SET room_id=:room_id,
                        room_charges=:room_charges,
                        extra_charges=:extra_charges,
                        total=:total,
                        payment_status='unpaid',
                        bill_status='generated'
                    WHERE id=:id
                ")->execute([
                    ':room_id' => (int)$row['room_id'],
                    ':room_charges' => $room_charges,
                    ':extra_charges' => $extra_charges,
                    ':total' => $total,
                    ':id' => (int)$existingId,
                ]);
            } else {
                $pdo->prepare("
                    INSERT INTO billing (guest_id, room_id, room_charges, extra_charges, total, payment_status, bill_status)
                    VALUES (:guest_id,:room_id,:room_charges,:extra_charges,:total,'unpaid','generated')
                ")->execute([
                    ':guest_id' => (int)$row['guest_id'],
                    ':room_id' => (int)$row['room_id'],
                    ':room_charges' => $room_charges,
                    ':extra_charges' => $extra_charges,
                    ':total' => $total,
                ]);
            }

            redirect_to('checkout.php?guest_id=' . $guest_id);
        }
    }

    redirect_to('billing.php');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Billing - Room Billing System</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand__logo">🧾</div>
        <div class="brand__text">
          <div class="brand__title">Room Billing System</div>
          <div class="brand__subtitle">Billing</div>
        </div>
      </div>
      <div class="topbar__actions">
        <a class="btn btn--ghost" href="index.php">Dashboard</a>
        <a class="btn btn--ghost" href="rooms.php">Rooms</a>
        <a class="btn btn--ghost" href="guests.php">Guests</a>
        <a class="btn btn--ghost" href="checkout.php">Checkout</a>
      </div>
    </header>

    <main class="container">
      <section class="panel">
        <div class="panel__header">
          <h1 class="panel__title" style="margin:0;">Generate Bills</h1>
        </div>

        <div class="panel__body">
          <div class="panel panel--muted" style="margin-bottom:16px;">
            <div class="panel__body">
              <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
                <div style="font-weight:700;">Billing rules</div>
                <div class="help">Room charge = nights × room price. Extra charges added manually.</div>
              </div>
            </div>
          </div>

          <div class="grid grid--2">
            <div>
              <div class="table-wrap">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Guest</th>
                      <th>Room</th>
                      <th>Stay</th>
                      <th style="width:260px;">Billing</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $guests = $pdo->query("
                      SELECT g.id,
                             g.name, g.contact,
                             g.check_in, g.check_out,
                             r.id AS room_id, r.room_number, r.room_type, r.price,
                             (SELECT MAX(b.id) FROM billing b WHERE b.guest_id=g.id) AS latest_billing_id
                      FROM guests g
                      JOIN rooms r ON r.id=g.room_id
                      WHERE g.status='checked_in'
                      ORDER BY g.id DESC
                    ")->fetchAll();
                    ?>
                    <?php foreach ($guests as $g): ?>
                      <tr>
                        <td>
                          <div style="font-weight:700;"><?php echo h($g['name']); ?></div>
                          <div class="muted"><?php echo h($g['contact']); ?></div>
                        </td>
                        <td>
                          <div><?php echo h($g['room_number']); ?> - <?php echo h($g['room_type']); ?></div>
                          <div class="muted">Price/day: <?php echo number_format((float)$g['price'], 2); ?></div>
                        </td>
                        <td>
                          <div><?php echo h((string)$g['check_in']); ?></div>
                          <div class="muted"><?php echo $g['check_out'] ? h((string)$g['check_out']) : 'In progress'; ?></div>
                        </td>
                        <td>
                          <form method="post" class="card__inset form"
                                onsubmit="return confirm('Generate/update bill for this guest?');">
                            <input type="hidden" name="action" value="generate" />
                            <input type="hidden" name="guest_id" value="<?php echo (int)$g['id']; ?>" />

                            <label class="field" style="margin-bottom:10px;">
                              <span class="field__label">Extra Charges (optional)</span>
                              <input class="field__input" type="number" name="extra_charges" min="0" step="0.01" value="0.00" />
                            </label>

                            <button class="btn btn--primary" type="submit">Generate Bill & Go to Checkout</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>

                    <?php if (!$guests): ?>
                      <tr><td colspan="4" class="empty">No checked-in guests found. Add a guest in the Guests page.</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>
            </div>

            <div>
              <div class="panel panel--inset">
                <div class="panel__header">
                  <h2 class="panel__title" style="margin:0;">Recent Billing</h2>
                </div>
                <div class="panel__body">
                  <div class="table-wrap">
                    <table class="table table--compact">
                      <thead>
                        <tr>
                          <th>Bill ID</th>
                          <th>Total</th>
                          <th>Payment</th>
                          <th>Status</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php
                        $recent = $pdo->query("
                          SELECT b.id, b.total, b.payment_status, b.bill_status, g.name
                          FROM billing b
                          JOIN guests g ON g.id=b.guest_id
                          ORDER BY b.id DESC
                          LIMIT 10
                        ")->fetchAll();
                        ?>
                        <?php foreach ($recent as $b): ?>
                          <tr>
                            <td>#<?php echo (int)$b['id']; ?></td>
                            <td><?php echo number_format((float)$b['total'], 2); ?></td>
                            <td><span class="badge badge--<?php echo h($b['payment_status']); ?>"><?php echo h($b['payment_status']); ?></span></td>
                            <td><span class="badge badge--muted"><?php echo h($b['bill_status']); ?></span></td>
                          </tr>
                        <?php endforeach; ?>
                        <?php if (!$recent): ?>
                          <tr><td colspan="4" class="empty">No bills yet.</td></tr>
                        <?php endif; ?>
                      </tbody>
                    </table>
                  </div>

                  <p class="help help--small" style="margin-top:10px;">
                    Billing is created when you click <strong>Generate Bill & Go to Checkout</strong>.
                  </p>
                </div>
              </div>

            </div>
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
