<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$venueId  = (int) read_text($_POST, 'venue');
$backPage = read_text($_POST, 'back');
$allowedPages = ['courts.php', 'court_venue.php', 'my_favorites.php'];
$pageName = $backPage;
if (strpos($pageName, '?') !== false) {
    $pageName = substr($pageName, 0, strpos($pageName, '?'));
}
if (!in_array($pageName, $allowedPages) || strpos($backPage, '://') !== false) {
    $backPage = 'my_favorites.php';
}

$queryText = "SELECT VenueName FROM Venue WHERE VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$venueRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$venueRecord) {
    add_message('error', 'We could not find that venue.');
    go_to('courts.php');
}

$queryText = "DELETE FROM FavoriteVenue WHERE AccountID = ? AND VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $venueId]);
if ($queryResult === false) { show_db_error(); }

if (sqlsrv_rows_affected($queryResult) > 0) {
    add_message('success', $venueRecord['VenueName'] . ' was removed from your favourites.');
} else {
    $queryText = "INSERT INTO FavoriteVenue (AccountID, VenueID) VALUES (?, ?)";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $venueId]);
    if ($queryResult === false) {
        $sqlErrors = sqlsrv_errors();
        if (($sqlErrors[0]['SQLSTATE'] ?? '') !== '23000') {
            show_db_error();
        }
    }
    add_message('success', $venueRecord['VenueName'] . ' was added to your favourites. Favourites show first on Find a court.');
}
go_to($backPage);
