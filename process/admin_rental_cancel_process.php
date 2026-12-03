<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);

$rentalId = (int) read_text($_POST, 'rental');
$queryText = "SELECT r.RentalDate, r.StartsAt, r.StatusTypeID, r.RentalCode, a.FullName
              FROM CourtRental r
              JOIN Court c   ON c.CourtID = r.CourtID
              JOIN Account a ON a.AccountID = r.AccountID
              WHERE r.RentalID = ? AND c.VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$rentalId, $venueRecord['VenueID']]);
if ($queryResult === false) { show_db_error(); }
$rentalRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$rentalRecord) {
    add_message('error', 'We could not find that booking.');
    go_to('admin_rentals.php');
}
$backToDay = 'admin_rentals.php?day=' . $rentalRecord['RentalDate'];

if ((int) $rentalRecord['StatusTypeID'] !== 1 || strtotime($rentalRecord['RentalDate'] . ' ' . $rentalRecord['StartsAt']) <= time()) {
    add_message('error', 'Only confirmed bookings that have not started can be cancelled.');
    go_to($backToDay);
}

$queryText = "UPDATE CourtRental SET StatusTypeID = 2 WHERE RentalID = ? AND StatusTypeID = 1";
if (sqlsrv_query($dbConnection, $queryText, [$rentalId]) === false) { show_db_error(); }

add_message('success', $rentalRecord['FullName'] . '\'s booking ' . $rentalRecord['RentalCode'] . ' is cancelled. Please let them know.');
go_to($backToDay);
