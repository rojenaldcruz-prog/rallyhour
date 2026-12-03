<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);
$currentAccount = signed_in_account();

$courtsText = read_text($_POST, 'courts');
$chosenDay  = read_text($_POST, 'day');
$startText  = read_text($_POST, 'start');
$hourCount  = (int) read_text($_POST, 'hours');
$reasonText = read_text($_POST, 'reason');
$backToPage = 'admin_closures.php?courts=' . urlencode($courtsText) . '&day=' . urlencode($chosenDay);

$courtNames = chosen_courts($courtsText, venue_court_list($dbConnection, $venueRecord['VenueID'], true));
$timeCheck = check_manager_time($venueRecord, $courtNames, $chosenDay, $startText, $hourCount);
if ($timeCheck['error'] !== '') {
    add_message('error', $timeCheck['error']);
    keep_form_input([], $_POST);
    go_to($backToPage);
}
if (mb_strlen($reasonText) < 2 || mb_strlen($reasonText) > 100) {
    keep_form_input(['reason' => 'Type a short reason.'], $_POST);
    go_to($backToPage);
}
$startTime = $timeCheck['startTime'];
$endTime   = $timeCheck['endTime'];

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }
$clashList = [];
foreach ($courtNames as $courtId => $courtName) {
    $clashText = court_clash($dbConnection, $courtId, $chosenDay, $startTime, $endTime, true);
    if ($clashText !== '') {
        $clashList[] = $courtName . ': ' . $clashText;
    }
}
if (count($clashList) > 0) {
    sqlsrv_rollback($dbConnection);
    add_message('error', 'Nothing was closed, already taken: ' . implode('; ', $clashList) . '. Cancel those first or choose other hours.');
    keep_form_input([], $_POST);
    go_to($backToPage);
}

$queryText = "INSERT INTO CourtClosure (CourtID, ClosureDate, StartsAt, EndsAt, Reason, CreatedBy) VALUES (?, ?, ?, ?, ?, ?)";
foreach ($courtNames as $courtId => $courtName) {
    if (sqlsrv_query($dbConnection, $queryText, [$courtId, $chosenDay, $startTime, $endTime, $reasonText, $currentAccount['id']]) === false) { show_db_error(); }
}
if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

add_message('success', implode(', ', $courtNames) . ' closed on ' . show_date($chosenDay, 'D, M j') . ', ' . show_hour($startTime) . ' - ' . show_hour($endTime) . '.');
go_to($backToPage);
