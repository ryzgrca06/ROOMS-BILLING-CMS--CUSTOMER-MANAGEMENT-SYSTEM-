Room Billing System - XAMPP Setup Instructions

1) Create the project folder
- Copy the entire project folder into:
  C:\xampp\htdocs\room_billing\
  (so you should have these files directly under that folder:)
  - index.php
  - db.php
  - rooms.php, guests.php, billing.php, checkout.php, payment.php
  - room_billing.sql
  - assets/

2) Create the MySQL database/tables
- Open: http://localhost/phpmyadmin
- Click “New” and create a database named: room_billing
  (optional; the SQL file also includes CREATE DATABASE IF NOT EXISTS)
- Click “Import”
  - Choose file: room_billing.sql
  - Click “Go”

3) Verify / configure DB credentials
- Open db.php
- Ensure these settings match your XAMPP MySQL credentials:
  $DB_HOST = '127.0.0.1';
  $DB_NAME = 'room_billing';
  $DB_USER = 'root';
  $DB_PASS = '';
- If your MySQL root password is not empty, update $DB_PASS accordingly.

4) Run the application
- Open in your browser:
  http://localhost/room_billing/index.php

5) Typical workflow
- Rooms: set up room numbers, types, daily prices, and statuses.
- Guests: check-in guests and assign available rooms.
- Billing: generate a bill for checked-in guests (add any extra charges).
- Checkout: finalize checkout to mark room available + guest checked out.
- Payment: record payment(s) and update payment status (unpaid/partial/paid).

Notes
- Billing totals are computed as:
  room_charges = nights × room.price
  total = room_charges + extra_charges
- Checkout finalization updates:
  - billing.bill_status = 'finalized'
  - rooms.status = 'available'
  - guests.status = 'checked_out'
