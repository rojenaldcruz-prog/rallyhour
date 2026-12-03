<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);

$sessionId = (int) read_text($_POST, 'session');

$queryText = "SELECT SessionTitle, SessionDate, StartsAt, StatusTypeID FROM GameSession WHERE SessionID = ? AND VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $venueRecord['VenueID']]);
if ($queryResult === false) { show_db_error(); }
$game = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$game || (int) $game['StatusTypeID'] !== 4 || strtotime($game['SessionDate'] . ' ' . $game['StartsAt']) <= time()) {
    add_message('error', 'Only scheduled games that have not started can be cancelled.');
    go_to('admin_games.php');
}

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }
$queryText = "UPDATE GameSession SET StatusTypeID = 2 WHERE SessionID = ? AND StatusTypeID = 4";
if (sqlsrv_query($dbConnection, $queryText, [$sessionId]) === false) { show_db_error(); }
$queryText = "DELETE FROM Waitlist WHERE SessionID = ?";
if (sqlsrv_query($dbConnection, $queryText, [$sessionId]) === false) { show_db_error(); }
if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

add_message('success', '"' . $game['SessionTitle'] . '" on ' . show_date($game['SessionDate'], 'M j') . ' is cancelled. Its courts are free again.');
go_to('admin_games.php');
