<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function redirect_to(string $url): void { header("Location: {$url}"); exit; }

$action = $_POST['action'] ?? null;

if ($action === 'add_guest') {
    $name = trim((string)($_POST['name'] ?? ''));
    $contact = trim((string)($_POST['contact'] ?? ''));
    $address = trim((string)($_POST['address'] ?? ''));
    $check_in = trim((string)($_POST['check_in'] ?? ''));
    $check_out = trim((string)($_POST['check_out'] ?? ''));
    $room_id = isset($_POST['room_id']) && $_POST['room_id'] !== '' ? (int)$_POST['room_id'] : null;

    if ($name !== '' && $contact !== '' && $check_in !== '' && $room_id) {
        // Keep guests status in sync with room status
        $stmt = $pdo->prepare("
            INSERT INTO guests (name, contact, address, check_in, check_out, room_id, status)
            VALUES (:name, :contact, :address, :check_in, :check_out, :room_id, 'checked_in')
        ");
        $stmt->execute([
            ':name' => $name,
            ':contact' => $contact,
            ':address' => $address !== '' ? $address : null,
            ':check_in' => $check_in,
            ':check_out' => $check_out !== '' ? $check_out : null,
            ':room_id' => $room_id,
        ]);

        $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=:id")->execute([':id' => $room_id]);
    }
    redirect_to('guests.php');
}

if ($action === 'check_in') {
    // "Check-in" is treated as assigning a room_id and setting status=checked_in.
    $guest_id = (int)($_POST['guest_id'] ?? 0);
    $room_id = isset($_POST['room_id']) && $_POST['room_id'] !== '' ? (int)$_POST['room_id'] : 0;

    if ($guest_id > 0 && $room_id > 0) {
        $pdo->prepare("UPDATE guests SET room_id=:room_id, status='checked_in', check_in=COALESCE(check_in, CURDATE()) WHERE id=:id")
            ->execute([':room_id' => $room_id, ':id' => $guest_id]);
        $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=:id")->execute([':id' => $room_id]);
    }
    redirect_to('guests.php');
}

if ($action === 'cancel_guest') {
    $guest_id = (int)($_POST['guest_id'] ?? 0);
    if ($guest_id > 0) {
        // free room if exists
        $row = $pdo->prepare("SELECT room_id FROM guests WHERE id=:id");
        $row->execute([':id' => $guest_id]);
        $room_id = $row->fetchColumn();

        $pdo->prepare("UPDATE guests SET status='cancelled' WHERE id=:id")->execute([':id' => $guest_id]);
        if ($room_id) {
            $pdo->prepare("UPDATE rooms SET status='available' WHERE id=:id")->execute([':id' => (int)$room_id]);
        }
    }
    redirect_to('guests.php');
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Guests - Room Billing System</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand__logo">👥</div>
        <div class="brand__text">
          <div class="brand__title">Room Billing System</div>
          <div class="brand__subtitle">Guests</div>
        </div>
      </div>
      <div class="topbar__actions">
        <a class="btn btn--ghost" href="index.php">Dashboard</a>
        <a class="btn btn--ghost" href="rooms.php">Rooms</a>
        <a class="btn btn--ghost" href="billing.php">Billing</a>
      </div>
    </header>

    <main class="container">
      <section class="panel">
        <div class="panel__header">
          <h1 class="panel__title" style="margin:0;">Add Guest / Check-in</h1>
        </div>

        <div class="panel__body">
          <div class="grid grid--2">
            <div>
              <form method="post" class="form card__inset" id="guestForm">
                <input type="hidden" name="action" value="add_guest" />

                <label class="field">
                  <span class="field__label">Full Name</span>
                  <input class="field__input" type="text" name="name" id="name" required />
                </label>

                <label class="field">
                  <span class="field__label">Contact</span>
                  <input class="field__input" type="text" name="contact" id="contact" required />
                </label>

                <label class="field">
                  <span class="field__label">Address</span>
                  <textarea class="field__input" name="address" id="address" rows="3"></textarea>
                </label>

                <div class="form__row">
                  <label class="field" style="flex:1;">
                    <span class="field__label">Check-in</span>
                    <input class="field__input" type="date" name="check_in" id="check_in" required />
                  </label>

                  <label class="field" style="flex:1;">
                    <span class="field__label">Expected Check-out</span>
                    <input class="field__input" type="date" name="check_out" id="check_out" />
                  </label>
                </div>

                <label class="field">
                  <span class="field__label">Assign Room</span>
                  <select class="field__input" name="room_id" id="room_id" required>
                    <option value="">Select an available room</option>
                    <?php
                    $rooms = $pdo->query("SELECT id, room_number, room_type, price FROM rooms WHERE status='available' ORDER BY room_number ASC")->fetchAll();
                    foreach ($rooms as $r):
                    ?>
                      <option value="<?php echo (int)$r['id']; ?>">
                        <?php echo h($r['room_number'] . ' (' . $r['room_type'] . ') - ' . number_format((float)$r['price'], 2)); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </label>

                <div class="form__row">
                  <button class="btn btn--primary" type="submit">Check In Guest</button>
                  <button class="btn btn--secondary" type="button" onclick="resetGuestForm()">Reset</button>
                </div>
              </form>

              <p class="help help--small">
                Only <strong>available</strong> rooms appear in the dropdown.
              </p>
            </div>

            <div>
              <div class="table-wrap">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Guest</th>
                      <th>Room</th>
                      <th>Check-in</th>
                      <th>Status</th>
                      <th style="width:160px;">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php
                    $guests = $pdo->query("
                      SELECT g.id, g.name, g.contact, g.check_in, g.check_out, g.status,
                             r.id AS room_id, r.room_number, r.room_type
                      FROM guests g
                      LEFT JOIN rooms r ON r.id = g.room_id
                      ORDER BY g.id DESC
                    ")->fetchAll();
                    ?>
                    <?php foreach ($guests as $g): ?>
                      <tr>
                        <td>
                          <div style="font-weight:600;"><?php echo h($g['name']); ?></div>
                          <div class="muted"><?php echo h($g['contact']); ?></div>
                        </td>
                        <td>
                          <?php if ($g['room_number'] ?? null): ?>
                            <div><?php echo h($g['room_number']); ?> - <?php echo h($g['room_type']); ?></div>
                          <?php else: ?>
                            <span class="muted">Not assigned</span>
                          <?php endif; ?>
                        </td>
                        <td><?php echo h((string)$g['check_in']); ?></td>
                        <td><span class="badge badge--<?php echo h((string)$g['status']); ?>"><?php echo h((string)$g['status']); ?></span></td>
                        <td>
                          <form method="post" onsubmit="return confirm('Cancel this guest?');" style="display:inline;">
                            <input type="hidden" name="action" value="cancel_guest" />
                            <input type="hidden" name="guest_id" value="<?php echo (int)$g['id']; ?>" />
                            <button class="btn btn--danger btn--small" type="submit">Cancel</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$guests): ?>
                      <tr><td colspan="5" class="empty">No guests found.</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <div class="panel panel--muted" style="margin-top:16px;">
                <div class="panel__body">
                  <strong>How billing flow works:</strong>
                  <ol class="help" style="margin-top:8px;">
                    <li>Add guest and assign an available room.</li>
                    <li>Go to <strong>Billing</strong> to generate charges.</li>
                    <li>Use <strong>Checkout</strong> to finalize the stay and free the room.</li>
                  </ol>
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
