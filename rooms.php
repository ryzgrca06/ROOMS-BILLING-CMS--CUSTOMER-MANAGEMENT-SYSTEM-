<?php
declare(strict_types=1);
require __DIR__ . '/db.php';

$action = $_POST['action'] ?? null;

$search = trim((string)($_GET['q'] ?? ''));
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$pageSize = 10;

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

function redirect_to(string $url): void {
    header("Location: {$url}");
    exit;
}

if ($action === 'upsert') {
    $id = isset($_POST['id']) && $_POST['id'] !== '' ? (int)$_POST['id'] : null;
    $room_number = trim((string)($_POST['room_number'] ?? ''));
    $room_type = trim((string)($_POST['room_type'] ?? ''));
    $price = (string)($_POST['price'] ?? '0');
    $status = trim((string)($_POST['status'] ?? 'available'));

    $allowedStatuses = ['available','occupied','maintenance'];
    if (!in_array($status, $allowedStatuses, true)) $status = 'available';

    if ($room_number !== '' && $room_type !== '' && is_numeric($price)) {
        $priceFloat = (float)$price;

        // Hardening for unique room_number constraint (uq_rooms_room_number):
        // If hidden id is missing/empty, upsert by unique room_number.
        if ($id) {
            $stmt = $pdo->prepare("
                UPDATE rooms
                SET room_number=:room_number, room_type=:room_type, price=:price, status=:status
                WHERE id=:id
            ");
            $stmt->execute([
                ':room_number' => $room_number,
                ':room_type' => $room_type,
                ':price' => $priceFloat,
                ':status' => $status,
                ':id' => $id,
            ]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO rooms (room_number, room_type, price, status)
                VALUES (:room_number,:room_type,:price,:status)
                ON DUPLICATE KEY UPDATE
                    room_type=VALUES(room_type),
                    price=VALUES(price),
                    status=VALUES(status)
            ");
            $stmt->execute([
                ':room_number' => $room_number,
                ':room_type' => $room_type,
                ':price' => $priceFloat,
                ':status' => $status,
            ]);
        }
    }

    redirect_to('rooms.php');
}

if ($action === 'delete') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id > 0) {
        $stmt = $pdo->prepare("DELETE FROM rooms WHERE id=:id");
        $stmt->execute([':id' => $id]);
    }
    redirect_to('rooms.php');
}

/* Query with search + pagination (robust parameter binding) */
$totalRows = 0;
$offset = 0;

if ($search !== '') {
    $q = '%' . $search . '%';

    // COUNT using positional placeholders
    $stmtTotal = $pdo->prepare("
      SELECT COUNT(*)
      FROM rooms
      WHERE room_number LIKE ? OR room_type LIKE ?
    ");
    $stmtTotal->execute([$q, $q]);
    $totalRows = (int)$stmtTotal->fetchColumn();

    $stmtRooms = $pdo->prepare("
      SELECT *
      FROM rooms
      WHERE room_number LIKE ? OR room_type LIKE ?
      ORDER BY CAST(room_number AS UNSIGNED) ASC, room_number ASC
      LIMIT ? OFFSET ?
    ");
    $stmtRooms->execute([$q, $q, (int)$pageSize, (int)$offset]);
    $rooms = $stmtRooms->fetchAll();
} else {
    // COUNT without WHERE
    $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM rooms");
    $stmtTotal->execute();
    $totalRows = (int)$stmtTotal->fetchColumn();

    $stmtRooms = $pdo->prepare("
      SELECT *
      FROM rooms
      ORDER BY CAST(room_number AS UNSIGNED) ASC, room_number ASC
      LIMIT ? OFFSET ?
    ");
    $stmtRooms->execute([(int)$pageSize, (int)$offset]);
    $rooms = $stmtRooms->fetchAll();
}

$totalPages = max(1, (int)ceil($totalRows / $pageSize));
if ($page > $totalPages) $page = $totalPages;

?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Rooms - Room Billing System</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand__logo">🛏️</div>
        <div class="brand__text">
          <div class="brand__title">Room Billing System</div>
          <div class="brand__subtitle">Rooms</div>
        </div>
      </div>
      <div class="topbar__actions">
        <a class="btn btn--ghost" href="index.php">Dashboard</a>
        <a class="btn btn--ghost" href="guests.php">Guests</a>
        <a class="btn btn--ghost" href="billing.php">Billing</a>
      </div>
    </header>

    <main class="container">
      <section class="panel">
        <div class="panel__header">
          <h1 class="panel__title" style="margin:0;">Manage Rooms</h1>
        </div>

        <div class="panel__body">
          <div class="grid grid--2">
            <div>
              <form method="post" class="form card__inset">
                <input type="hidden" name="action" value="upsert" />
                <input type="hidden" name="id" id="room_id" value="" />

                <label class="field">
                  <span class="field__label">Room Number</span>
                  <input class="field__input" type="text" name="room_number" id="room_number" required />
                </label>

                <label class="field">
                  <span class="field__label">Room Type</span>
                  <input class="field__input" type="text" name="room_type" id="room_type" required />
                </label>

                <label class="field">
                  <span class="field__label">Price (per day)</span>
                  <input class="field__input" type="number" name="price" id="price" step="0.01" min="0" required />
                </label>

                <label class="field">
                  <span class="field__label">Status</span>
                  <select class="field__input" name="status" id="status" required>
                    <option value="available">available</option>
                    <option value="occupied">occupied</option>
                    <option value="maintenance">maintenance</option>
                  </select>
                </label>

                <div class="form__row">
                  <button class="btn btn--primary" type="submit">Save Room</button>
                  <button class="btn btn--secondary" type="button" onclick="resetRoomForm()">Reset</button>
                </div>
                <p class="help help--small">Click “Edit” on a row to prefill this form.</p>
              </form>
            </div>

            <div>
              <form method="get" action="rooms.php" class="form" style="padding:0 0 12px;">
                <div class="form__row" style="margin-top:0;">
                  <label class="field" style="margin:0; flex: 1;">
                    <span class="field__label">Search</span>
                    <input class="field__input" type="text" name="q" value="<?php echo h($search); ?>" placeholder="Room # or type..." />
                  </label>
                  <button class="btn btn--primary" type="submit" style="height:44px; align-self:flex-end;">Search</button>
                  <a class="btn btn--ghost" href="rooms.php" style="height:44px; align-self:flex-end;">Reset</a>
                </div>
              </form>

              <div class="table-wrap">
                <table class="table">
                  <thead>
                    <tr>
                      <th>Room #</th>
                      <th>Type</th>
                      <th>Price</th>
                      <th>Status</th>
                      <th style="width:160px;">Actions</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($rooms as $r): ?>
                      <tr>
                        <td><?php echo h($r['room_number']); ?></td>
                        <td><?php echo h($r['room_type']); ?></td>
                        <td><?php echo number_format((float)$r['price'], 2); ?></td>
                        <td><span class="badge badge--<?php echo h($r['status']); ?>"><?php echo h($r['status']); ?></span></td>
                        <td>
                          <button class="btn btn--ghost btn--small"
                            type="button"
                            onclick="prefillRoom(<?php echo (int)$r['id']; ?>, <?php echo json_encode($r['room_number']); ?>, <?php echo json_encode($r['room_type']); ?>, <?php echo json_encode((string)$r['price']); ?>, <?php echo json_encode($r['status']); ?>)">
                            Edit
                          </button>
                          <form method="post" style="display:inline;" onsubmit="return confirm('Delete this room?');">
                            <input type="hidden" name="action" value="delete" />
                            <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>" />
                            <button class="btn btn--danger btn--small" type="submit">Delete</button>
                          </form>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                    <?php if (!$rooms): ?>
                      <tr><td colspan="5" class="empty">No rooms found.</td></tr>
                    <?php endif; ?>
                  </tbody>
                </table>
              </div>

              <?php if ($totalRows > 0 && $totalPages > 1): ?>
                <?php $qParam = $search !== '' ? '&q=' . urlencode($search) : ''; ?>
                <div class="pagination" style="margin-top:14px; display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
                  <a class="btn btn--ghost btn--small" style="<?php echo $page <= 1 ? 'pointer-events:none; opacity:0.55;' : ''; ?>"
                     href="rooms.php?page=<?php echo (int)($page - 1); ?><?php echo $qParam; ?>">
                    Prev
                  </a>

                  <?php
                    $start = max(1, $page - 2);
                    $end = min($totalPages, $page + 2);
                    for ($p = $start; $p <= $end; $p++):
                  ?>
                    <a class="btn btn--small <?php echo $p === $page ? 'btn--primary' : 'btn--ghost'; ?>"
                       href="rooms.php?page=<?php echo (int)$p; ?><?php echo $qParam; ?>"
                       style="<?php echo $p === $page ? '' : 'text-decoration:none;'; ?>">
                      <?php echo (int)$p; ?>
                    </a>
                  <?php endfor; ?>

                  <a class="btn btn--ghost btn--small" style="<?php echo $page >= $totalPages ? 'pointer-events:none; opacity:0.55;' : ''; ?>"
                     href="rooms.php?page=<?php echo (int)($page + 1); ?><?php echo $qParam; ?>">
                    Next
                  </a>

                  <span class="help help--small" style="margin-left:8px;">
                    Page <?php echo (int)$page; ?> of <?php echo (int)$totalPages; ?> (<?php echo (int)$totalRows; ?> total)
                  </span>
                </div>
              <?php endif; ?>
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
  <script>
    function resetRoomForm(){
      document.getElementById('room_id').value = '';
      document.getElementById('room_number').value = '';
      document.getElementById('room_type').value = '';
      document.getElementById('price').value = '';
      document.getElementById('status').value = 'available';
    }
    function prefillRoom(id, room_number, room_type, price, status){
      document.getElementById('room_id').value = id;
      document.getElementById('room_number').value = room_number;
      document.getElementById('room_type').value = room_type;
      document.getElementById('price').value = price;
      document.getElementById('status').value = status;
      window.scrollTo({top: 0, behavior: 'smooth'});
    }
  </script>
</body>
</html>
