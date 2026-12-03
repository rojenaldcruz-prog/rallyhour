<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$sessionId = (int) read_text($_POST, 'session');
$backToGame = 'game.php?id=' . $sessionId;

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

$queryText = "SELECT SessionID, SessionDate, StartsAt, StatusTypeID FROM GameSession WITH (UPDLOCK, ROWLOCK) WHERE SessionID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
$game = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$queryText = "SELECT SignupID FROM SessionSignup WHERE SessionID = ? AND AccountID = ? AND StatusTypeID = 5";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$mySignup = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$problem = '';
if (!$game || !$mySignup) {
    $problem = 'You are not in that game.';
} elseif ((int) $game['StatusTypeID'] !== 4) {
    $problem = 'This game is no longer scheduled.';
} elseif (strtotime($game['SessionDate'] . ' ' . $game['StartsAt']) - time() < GAME_LEAVE_HOURS * 3600) {
    $problem = 'You can only leave until ' . GAME_LEAVE_HOURS . ' hours before the start. Please tell the venue if you can\'t come.';
}
if ($problem !== '') {
    sqlsrv_rollback($dbConnection);
    add_message('error', $problem);
    if (!$game) {
        go_to('games.php');
    }
    go_to($backToGame);
}

$queryText = "UPDATE SessionSignup SET StatusTypeID = 6 WHERE SignupID = ? AND StatusTypeID = 5";
if (sqlsrv_query($dbConnection, $queryText, [$mySignup['SignupID']]) === false) { show_db_error(); }

$movedUp = fill_from_waitlist($dbConnection, $sessionId);

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

$messageText = 'You left the game.';
if ($movedUp === 1) {
    $messageText .= ' Your spot went to the next player on the waitlist.';
} elseif ($movedUp > 1) {
    $messageText .= ' Your spots went to ' . $movedUp . ' players on the waitlist.';
}
add_message('success', $messageText);
go_to($backToGame);
