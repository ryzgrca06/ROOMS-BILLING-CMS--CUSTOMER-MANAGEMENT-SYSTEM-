<?php
declare(strict_types=1);
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Room Billing System</title>
  <link rel="stylesheet" href="assets/css/style.css" />
</head>
<body>
  <div class="app-shell">
    <header class="topbar">
      <div class="brand">
        <div class="brand__logo">🏨</div>
        <div class="brand__text">
          <div class="brand__title">Room Billing System</div>
          <div class="brand__subtitle">Dashboard</div>
        </div>
      </div>
      <div class="topbar__actions">
        <a class="btn btn--ghost" href="billing.php">Billing</a>
        <a class="btn btn--ghost" href="rooms.php">Rooms</a>
        <a class="btn btn--ghost" href="guests.php">Guests</a>
      </div>
    </header>

    <main class="container">
      <section class="grid grid--3">
        <a class="card" href="rooms.php">
          <div class="card__icon">🛏️</div>
          <div class="card__title">Manage Rooms</div>
          <div class="card__desc">Add rooms, update prices & statuses.</div>
        </a>

        <a class="card" href="guests.php">
          <div class="card__icon">👥</div>
          <div class="card__title">Manage Guests</div>
          <div class="card__desc">Check-in guests and track occupancy.</div>
        </a>

        <a class="card" href="billing.php">
          <div class="card__icon">🧾</div>
          <div class="card__title">Generate Bills</div>
          <div class="card__desc">Create bills and proceed to checkout.</div>
        </a>
      </section>

      <section class="panel panel--muted">
        <h2 class="panel__title">Quick Actions</h2>
        <div class="panel__body">
          <div class="actions">
            <a class="btn btn--primary" href="checkout.php">Go to Checkout</a>
            <a class="btn btn--secondary" href="payment.php">Record Payment</a>
          </div>
          <p class="help">
            Tip: Use <strong>Rooms</strong> to set room prices and availability,
            then add guests/check-in, generate bills, and finalize checkout.
          </p>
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
