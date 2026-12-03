<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);

$courtId = (int) read_text($_POST, 'court');
$queryText = "SELECT CourtID, CourtName, IsOpen FROM Court WHERE CourtID = ? AND VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId, $venueRecord['VenueID']]);
if ($queryResult === false) { show_db_error(); }
$courtRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$courtRecord) {
    add_message('error', 'We could not find that court.');
    go_to('admin_courts.php');
}

if (!$courtRecord['IsOpen']) {
    $queryText = "UPDATE Court SET IsOpen = 1 WHERE CourtID = ?";
    if (sqlsrv_query($dbConnection, $queryText, [$courtId]) === false) { show_db_error(); }
    add_message('success', $courtRecord['CourtName'] . ' is open for booking again.');
    go_to('admin_courts.php');
}

$queryText = "SELECT
                (SELECT COUNT(*) FROM CourtRental WHERE CourtID = ? AND StatusTypeID = 1
                   AND (RentalDate > CAST(GETDATE() AS DATE) OR (RentalDate = CAST(GETDATE() AS DATE) AND EndsAt > CAST(GETDATE() AS TIME)))) AS RentalCount,
                (SELECT COUNT(*) FROM GameSessionCourt gc JOIN GameSession g ON g.SessionID = gc.SessionID
                  WHERE gc.CourtID = ? AND g.StatusTypeID = 4
                   AND (g.SessionDate > CAST(GETDATE() AS DATE) OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt > CAST(GETDATE() AS TIME)))) AS GameCount";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId, $courtId]);
if ($queryResult === false) { show_db_error(); }
$upcomingRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if ((int) $upcomingRow['RentalCount'] > 0 || (int) $upcomingRow['GameCount'] > 0) {
    add_message('error', $courtRecord['CourtName'] . ' has ' . (int) $upcomingRow['RentalCount'] . ' booking(s) and ' . (int) $upcomingRow['GameCount']
        . ' game(s) coming up. Cancel or move them first, or close only some hours on the Closures page.');
    go_to('admin_courts.php');
}

$queryText = "UPDATE Court SET IsOpen = 0 WHERE CourtID = ?";
if (sqlsrv_query($dbConnection, $queryText, [$courtId]) === false) { show_db_error(); }
add_message('success', $courtRecord['CourtName'] . ' is closed for booking. Players no longer see it.');
go_to('admin_courts.php');
