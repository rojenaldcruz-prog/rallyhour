<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$sessionId = (int) read_text($_POST, 'session');

$queryText = "DELETE FROM Waitlist WHERE SessionID = ? AND AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }

if (sqlsrv_rows_affected($queryResult) > 0) {
    add_message('success', 'You left the waitlist.');
} else {
    add_message('error', 'You were not on that waitlist.');
}
go_to('game.php?id=' . $sessionId . '#join');
