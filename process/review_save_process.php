<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$venueId     = (int) read_text($_POST, 'venue');
$starsText   = read_text($_POST, 'stars');
$commentText = read_text($_POST, 'comment');
$backToVenue = 'court_venue.php?id=' . $venueId . '#reviews';

$queryText = "SELECT COUNT(*) AS Found FROM Venue WHERE VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$venueRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if ((int) $venueRow['Found'] === 0) {
    add_message('error', 'We could not find that venue.');
    go_to('courts.php');
}
if (!has_played_at($dbConnection, $currentAccount['id'], $venueId)) {
    add_message('error', 'You can review a venue after you have played there.');
    go_to($backToVenue);
}

$formErrors = [];
if (!ctype_digit($starsText) || (int) $starsText < 1 || (int) $starsText > 5) {
    $formErrors['stars'] = 'Choose 1 to 5 stars.';
}
if (mb_strlen($commentText) > 500) {
    $formErrors['comment'] = 'Keep it under 500 characters.';
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to($backToVenue);
}
$commentValue = $commentText === '' ? null : $commentText;

$queryText = "UPDATE VenueReview SET Stars = ?, Comment = ?, ReviewedOn = SYSDATETIME() WHERE VenueID = ? AND AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [(int) $starsText, $commentValue, $venueId, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }

if (sqlsrv_rows_affected($queryResult) > 0) {
    add_message('success', 'Your review is updated.');
} else {
    $queryText = "INSERT INTO VenueReview (VenueID, AccountID, Stars, Comment) VALUES (?, ?, ?, ?)";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $currentAccount['id'], (int) $starsText, $commentValue]);
    if ($queryResult === false) {
        $sqlErrors = sqlsrv_errors();
        if (($sqlErrors[0]['SQLSTATE'] ?? '') !== '23000') {
            show_db_error();
        }
    }
    add_message('success', 'Thanks! Your review is posted.');
}
go_to($backToVenue);
