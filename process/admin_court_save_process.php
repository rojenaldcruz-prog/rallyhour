<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];

$courtId   = (int) read_text($_POST, 'court');
$courtName = read_text($_POST, 'name');
$sportId   = (int) read_text($_POST, 'sport');
$rateText  = read_text($_POST, 'rate');
$backToForm = 'admin_courts.php' . ($courtId > 0 ? '?edit=' . $courtId : '');

$oldCourt = null;
if ($courtId > 0) {
    $queryText = "SELECT CourtID, SportID FROM Court WHERE CourtID = ? AND VenueID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId, $venueId]);
    if ($queryResult === false) { show_db_error(); }
    $oldCourt = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if (!$oldCourt) {
        add_message('error', 'We could not find that court.');
        go_to('admin_courts.php');
    }
}

$formErrors = [];
if (mb_strlen($courtName) < 1 || mb_strlen($courtName) > 50) {
    $formErrors['name'] = 'Type a name (up to 50 characters).';
}
$queryText = "SELECT COUNT(*) AS Found FROM Sport WHERE SportID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sportId]);
if ($queryResult === false) { show_db_error(); }
$sportRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if ((int) $sportRow['Found'] === 0) {
    $formErrors['sport'] = 'Choose a sport.';
}
if (!is_numeric($rateText) || (float) $rateText < 0 || (float) $rateText > 100000) {
    $formErrors['rate'] = 'Type a price from 0 to 100,000.';
}
if (!isset($formErrors['sport']) && $oldCourt && (int) $oldCourt['SportID'] !== $sportId) {
    $queryText = "SELECT COUNT(*) AS GameCount FROM GameSessionCourt gc JOIN GameSession g ON g.SessionID = gc.SessionID
                  WHERE gc.CourtID = ? AND g.StatusTypeID = 4 AND g.SessionDate >= CAST(GETDATE() AS DATE)";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId]);
    if ($queryResult === false) { show_db_error(); }
    $gameRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if ((int) $gameRow['GameCount'] > 0) {
        $formErrors['sport'] = 'This court has upcoming games, so its sport can\'t change now.';
    }
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to($backToForm);
}

if ($courtId > 0) {
    $queryText = "UPDATE Court SET CourtName = ?, SportID = ?, RatePerHour = ? WHERE CourtID = ? AND VenueID = ?";
    $queryValues = [$courtName, $sportId, (float) $rateText, $courtId, $venueId];
} else {
    $queryText = "INSERT INTO Court (VenueID, SportID, CourtName, RatePerHour, IsOpen) VALUES (?, ?, ?, ?, 1)";
    $queryValues = [$venueId, $sportId, $courtName, (float) $rateText];
}
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) {
    $sqlErrors = sqlsrv_errors();
    if (($sqlErrors[0]['SQLSTATE'] ?? '') === '23000') {
        keep_form_input(['name' => 'You already have a court called "' . $courtName . '".'], $_POST);
        go_to($backToForm);
    }
    show_db_error();
}

add_message('success', $courtId > 0 ? $courtName . ' is saved.' : $courtName . ' is added. Players can book it now.');
go_to('admin_courts.php');
