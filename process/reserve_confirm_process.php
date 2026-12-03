<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$courtId   = (int) read_text($_POST, 'court');
$chosenDay = read_text($_POST, 'day');
$startText = read_text($_POST, 'start');
$hourCount = (int) read_text($_POST, 'hours');

$rentalCheck = check_rental_request($dbConnection, $courtId, $chosenDay, $startText, $hourCount);
if ($rentalCheck['error'] !== '') {
    add_message('error', $rentalCheck['error']);
    if ($rentalCheck['court'] === null) {
        go_to('courts.php');
    }
    $backDay = $chosenDay;
    if (!is_real_date($backDay)) {
        $backDay = date('Y-m-d');
    }
    go_to('reserve.php?venue=' . $rentalCheck['court']['VenueID'] . '&court=' . $courtId . '&day=' . $backDay);
}
$courtRecord = $rentalCheck['court'];
$backToPicking = 'reserve.php?venue=' . $courtRecord['VenueID'] . '&court=' . $courtId . '&day=' . $chosenDay;

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

$clashText = court_clash($dbConnection, $courtId, $chosenDay, $rentalCheck['startTime'], $rentalCheck['endTime'], true);
if ($clashText !== '') {
    sqlsrv_rollback($dbConnection);
    add_message('error', 'Sorry, someone just took those hours (' . $clashText . '). Please pick another time.');
    go_to($backToPicking);
}

$queryText = "INSERT INTO CourtRental (AccountID, CourtID, RentalDate, StartsAt, EndsAt, AmountDue, RentalCode, StatusTypeID)
              VALUES (?, ?, ?, ?, ?, ?, ?, 1)";
$rentalCode = '';
for ($attempt = 1; $attempt <= 3 && $rentalCode === ''; $attempt++) {
    $tryCode = new_code('R');
    $queryValues = [$currentAccount['id'], $courtId, $chosenDay, $rentalCheck['startTime'], $rentalCheck['endTime'], $rentalCheck['total'], $tryCode];
    $queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
    if ($queryResult !== false) {
        $rentalCode = $tryCode;
    } else {
        $sqlErrors = sqlsrv_errors();
        if (($sqlErrors[0]['SQLSTATE'] ?? '') !== '23000' || $attempt === 3) {
            sqlsrv_rollback($dbConnection);
            show_db_error();
        }
    }
}

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

add_message('success', 'Your court is booked! Show this receipt at the venue.');
go_to('receipt.php?code=' . urlencode($rentalCode));
