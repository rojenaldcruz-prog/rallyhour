<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();
$rentalCode = read_text($_POST, 'code');

$queryText = "SELECT RentalID, RentalDate, StartsAt, StatusTypeID FROM CourtRental WHERE RentalCode = ? AND AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$rentalCode, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$rentalRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

if (!$rentalRecord || (int) $rentalRecord['StatusTypeID'] !== 1) {
    add_message('error', 'That booking can\'t be cancelled.');
    if (!$rentalRecord) {
        go_to('courts.php');
    }
    go_to('receipt.php?code=' . urlencode($rentalCode));
}
$startStamp = strtotime($rentalRecord['RentalDate'] . ' ' . $rentalRecord['StartsAt']);
if ($startStamp - time() < RENTAL_CANCEL_HOURS * 3600) {
    add_message('error', 'Bookings can only be cancelled until ' . RENTAL_CANCEL_HOURS . ' hours before the start. Please call the venue.');
    go_to('receipt.php?code=' . urlencode($rentalCode));
}

$queryText = "UPDATE CourtRental SET StatusTypeID = 2 WHERE RentalID = ? AND StatusTypeID = 1";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$rentalRecord['RentalID']]);
if ($queryResult === false) { show_db_error(); }

add_message('success', 'Your booking is cancelled. The court is free for others again.');
go_to('receipt.php?code=' . urlencode($rentalCode));
