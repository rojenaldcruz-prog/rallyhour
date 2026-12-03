<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$sessionId   = (int) read_text($_POST, 'session');
$spotsWanted = (int) read_text($_POST, 'spots');
$backToGame  = 'game.php?id=' . $sessionId . '#join';

$formErrors = [];
$guestNames = [];
if ($spotsWanted < 1 || $spotsWanted > GAME_MAX_SPOTS) {
    $formErrors['spots'] = 'Choose 1 to ' . GAME_MAX_SPOTS . ' spots.';
} else {
    for ($guestNumber = 1; $guestNumber < $spotsWanted; $guestNumber++) {
        $guestName = read_text($_POST, 'guest_' . $guestNumber);
        if ($guestName === '') {
            $formErrors['guest_' . $guestNumber] = 'Type the name of friend ' . $guestNumber . '.';
        } elseif (mb_strlen($guestName) > 100) {
            $formErrors['guest_' . $guestNumber] = 'Keep the name under 100 characters.';
        } else {
            $guestNames[] = $guestName;
        }
    }
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to($backToGame);
}

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

$queryText = "SELECT SessionID, SessionDate, StartsAt, FeePerSpot, SpotLimit, StatusTypeID
              FROM GameSession WITH (UPDLOCK, ROWLOCK) WHERE SessionID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
$game = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$game) {
    sqlsrv_rollback($dbConnection);
    add_message('error', 'We could not find that game.');
    go_to('games.php');
}

$problem = '';
if ((int) $game['StatusTypeID'] !== 4) {
    $problem = 'This game is not open for joining any more.';
} elseif (strtotime($game['SessionDate'] . ' ' . $game['StartsAt']) <= time()) {
    $problem = 'This game has already started.';
}

$queryText = "SELECT SignupID, StatusTypeID FROM SessionSignup WHERE SessionID = ? AND AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$oldSignup = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if ($problem === '' && $oldSignup && (int) $oldSignup['StatusTypeID'] === 5) {
    $problem = 'You have already joined this game.';
}

if ($problem === '') {
    $queryText = "SELECT COALESCE(SUM(SpotsTaken), 0) AS SpotsFilled FROM SessionSignup WHERE SessionID = ? AND StatusTypeID = 5";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
    if ($queryResult === false) { show_db_error(); }
    $countRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    $spotsLeft = (int) $game['SpotLimit'] - (int) $countRow['SpotsFilled'];
    if ($spotsLeft <= 0) {
        $problem = 'Sorry, the game just filled up. You can join the waitlist.';
    } elseif ($spotsWanted > $spotsLeft) {
        $problem = 'Only ' . $spotsLeft . ' spot' . ($spotsLeft === 1 ? ' is' : 's are') . ' left. Please choose fewer.';
    }
}
if ($problem !== '') {
    sqlsrv_rollback($dbConnection);
    add_message('error', $problem);
    go_to($backToGame);
}

$amountDue = $spotsWanted * (float) $game['FeePerSpot'];
if ($oldSignup) {
    $signupId = (int) $oldSignup['SignupID'];
    $queryText = "UPDATE SessionSignup SET SpotsTaken = ?, AmountDue = ?, StatusTypeID = 5, SignedUpOn = SYSDATETIME() WHERE SignupID = ?";
    if (sqlsrv_query($dbConnection, $queryText, [$spotsWanted, $amountDue, $signupId]) === false) { show_db_error(); }
    $queryText = "DELETE FROM SignupGuest WHERE SignupID = ?";
    if (sqlsrv_query($dbConnection, $queryText, [$signupId]) === false) { show_db_error(); }
} else {
    $signupId = 0;
    $queryText = "INSERT INTO SessionSignup (SessionID, AccountID, SpotsTaken, AmountDue, SignupCode, StatusTypeID)
                  VALUES (?, ?, ?, ?, ?, 5);
                  SELECT SCOPE_IDENTITY() AS NewID;";
    for ($attempt = 1; $attempt <= 3 && $signupId === 0; $attempt++) {
        $queryValues = [$sessionId, $currentAccount['id'], $spotsWanted, $amountDue, new_code('G')];
        $queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
        if ($queryResult !== false) {
            sqlsrv_next_result($queryResult);
            $newRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
            $signupId = (int) $newRow['NewID'];
        } else {
            $sqlErrors = sqlsrv_errors();
            if (($sqlErrors[0]['SQLSTATE'] ?? '') !== '23000' || $attempt === 3) {
                sqlsrv_rollback($dbConnection);
                show_db_error();
            }
        }
    }
}

$queryText = "INSERT INTO SignupGuest (SignupID, GuestName) VALUES (?, ?)";
foreach ($guestNames as $guestName) {
    if (sqlsrv_query($dbConnection, $queryText, [$signupId, $guestName]) === false) { show_db_error(); }
}

$queryText = "DELETE FROM Waitlist WHERE SessionID = ? AND AccountID = ?";
if (sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id']]) === false) { show_db_error(); }

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

$queryText = "SELECT SignupCode FROM SessionSignup WHERE SignupID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$signupId]);
if ($queryResult === false) { show_db_error(); }
$codeRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

add_message('success', 'You joined the game! Show this receipt at the venue.');
go_to('receipt.php?code=' . urlencode($codeRow['SignupCode']));
