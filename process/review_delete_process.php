<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$venueId = (int) read_text($_POST, 'venue');

$queryText = "DELETE FROM VenueReview WHERE VenueID = ? AND AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }

if (sqlsrv_rows_affected($queryResult) > 0) {
    add_message('success', 'Your review is deleted.');
} else {
    add_message('error', 'You have no review there.');
}
go_to('court_venue.php?id=' . $venueId . '#reviews');
