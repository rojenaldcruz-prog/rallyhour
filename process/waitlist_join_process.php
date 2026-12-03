<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$sessionId = (int) read_text($_POST, 'session');
$backToGame = 'game.php?id=' . $sessionId . '#join';

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

$queryText = "SELECT g.SessionID, g.SessionDate, g.StartsAt, g.SpotLimit, g.StatusTypeID,
                     (SELECT COALESCE(SUM(SpotsTaken), 0) FROM SessionSignup WHERE SessionID = g.SessionID AND StatusTypeID = 5) AS SpotsFilled
              FROM GameSession g WITH (UPDLOCK, ROWLOCK) WHERE g.SessionID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
$game = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$game) {
    sqlsrv_rollback($dbConnection);
    add_message('error', 'We could not find that game.');
    go_to('games.php');
}

$queryText = "SELECT
                (SELECT COUNT(*) FROM SessionSignup WHERE SessionID = ? AND AccountID = ? AND StatusTypeID = 5) AS AlreadyIn,
                (SELECT COUNT(*) FROM Waitlist WHERE SessionID = ? AND AccountID = ?) AS AlreadyWaiting";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id'], $sessionId, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$myPlace = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$problem = '';
if ((int) $game['StatusTypeID'] !== 4 || strtotime($game['SessionDate'] . ' ' . $game['StartsAt']) <= time()) {
    $problem = 'This game is not taking players any more.';
} elseif ((int) $myPlace['AlreadyIn'] > 0) {
    $problem = 'You have already joined this game.';
} elseif ((int) $myPlace['AlreadyWaiting'] > 0) {
    $problem = 'You are already on the waitlist.';
} elseif ((int) $game['SpotsFilled'] < (int) $game['SpotLimit']) {
    $problem = 'Good news: a spot is free, so you can join the game directly.';
}
if ($problem !== '') {
    sqlsrv_rollback($dbConnection);
    add_message('error', $problem);
    go_to($backToGame);
}

$queryText = "INSERT INTO Waitlist (SessionID, AccountID) VALUES (?, ?)";
if (sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id']]) === false) {
    sqlsrv_rollback($dbConnection);
    show_db_error();
}
if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

add_message('success', 'You are on the waitlist. If a spot frees up, it is yours automatically.');
go_to($backToGame);
