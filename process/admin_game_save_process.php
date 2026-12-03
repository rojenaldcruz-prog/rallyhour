<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];

$sessionId  = (int) read_text($_POST, 'session');
$copyId     = (int) read_text($_POST, 'copy');
$courtsText = read_text($_POST, 'courts');
$chosenDay  = read_text($_POST, 'day');
$startText  = read_text($_POST, 'start');
$hourCount  = (int) read_text($_POST, 'hours');
$gameTitle  = read_text($_POST, 'title');
$levelName  = read_text($_POST, 'level');
$feeText    = read_text($_POST, 'fee');
$spotsText  = read_text($_POST, 'spots');
$detailText = read_text($_POST, 'details');

$keepGame = '';
if ($sessionId > 0) {
    $keepGame = '&id=' . $sessionId;
} elseif ($copyId > 0) {
    $keepGame = '&copy=' . $copyId;
}
$backToStep1 = 'admin_game_form.php?courts=' . urlencode($courtsText) . '&day=' . urlencode($chosenDay) . $keepGame;
$backToStep2 = 'admin_game_details.php?courts=' . urlencode($courtsText) . '&day=' . urlencode($chosenDay)
             . '&start=' . urlencode($startText) . '&hours=' . $hourCount . $keepGame;

$openCourts = venue_court_list($dbConnection, $venueId, true);
$courtNames = chosen_courts($courtsText, $openCourts);
$chosenCourts = array_keys($courtNames);
$sportId = 0;
foreach ($openCourts as $courtRecord) {
    if (isset($courtNames[(int) $courtRecord['CourtID']])) {
        if ($sportId !== 0 && $sportId !== (int) $courtRecord['SportID']) {
            add_message('error', 'All courts of a game must be for the same sport.');
            go_to($backToStep1);
        }
        $sportId = (int) $courtRecord['SportID'];
    }
}
$timeCheck = check_manager_time($venueRecord, $courtNames, $chosenDay, $startText, $hourCount);
if ($timeCheck['error'] !== '') {
    add_message('error', $timeCheck['error']);
    go_to($backToStep1);
}
$startTime = $timeCheck['startTime'];
$endTime   = $timeCheck['endTime'];

$formErrors = [];
if (mb_strlen($gameTitle) < 3 || mb_strlen($gameTitle) > 100) {
    $formErrors['title'] = 'Give the game a title (3 to 100 characters).';
}
if (!in_array($levelName, ['all', 'beginner', 'intermediate', 'advanced'])) {
    $formErrors['level'] = 'Choose a level.';
}
if (!is_numeric($feeText) || (float) $feeText < 0 || (float) $feeText > 10000) {
    $formErrors['fee'] = 'Type a price from 0 to 10,000.';
}
if (!ctype_digit($spotsText) || (int) $spotsText < 1 || (int) $spotsText > 100) {
    $formErrors['spots'] = 'Type a number of spots from 1 to 100.';
}
if (mb_strlen($detailText) > 1000) {
    $formErrors['details'] = 'Keep it under 1,000 characters.';
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to($backToStep2);
}

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

if ($sessionId > 0) {
    $queryText = "SELECT SessionID, SessionDate, StartsAt, StatusTypeID FROM GameSession WITH (UPDLOCK, ROWLOCK) WHERE SessionID = ? AND VenueID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $venueId]);
    if ($queryResult === false) { show_db_error(); }
    $oldGame = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if (!$oldGame || (int) $oldGame['StatusTypeID'] !== 4 || strtotime($oldGame['SessionDate'] . ' ' . $oldGame['StartsAt']) <= time()) {
        sqlsrv_rollback($dbConnection);
        add_message('error', 'Only scheduled games that have not started can be changed.');
        go_to('admin_games.php');
    }
    $queryText = "SELECT COALESCE(SUM(SpotsTaken), 0) AS SpotsFilled FROM SessionSignup WHERE SessionID = ? AND StatusTypeID = 5";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
    if ($queryResult === false) { show_db_error(); }
    $countRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if ((int) $spotsText < (int) $countRow['SpotsFilled']) {
        sqlsrv_rollback($dbConnection);
        keep_form_input(['spots' => (int) $countRow['SpotsFilled'] . ' spots are already taken, so there must be at least that many.'], $_POST);
        go_to($backToStep2);
    }
}

$clashList = [];
foreach ($chosenCourts as $courtId) {
    $clashText = court_clash($dbConnection, $courtId, $chosenDay, $startTime, $endTime, true, $sessionId);
    if ($clashText !== '') {
        $clashList[] = $courtNames[$courtId] . ': ' . $clashText;
    }
}
if (count($clashList) > 0) {
    sqlsrv_rollback($dbConnection);
    add_message('error', 'Sorry, not free any more: ' . implode('; ', $clashList) . '. Please pick another time.');
    go_to($backToStep1);
}

$detailValue = $detailText === '' ? null : $detailText;
if ($sessionId > 0) {
    $queryText = "UPDATE GameSession
                  SET SportID = ?, SessionTitle = ?, Details = ?, LevelRequired = ?, SessionDate = ?, StartsAt = ?, EndsAt = ?, FeePerSpot = ?, SpotLimit = ?
                  WHERE SessionID = ?";
    $queryValues = [$sportId, $gameTitle, $detailValue, $levelName, $chosenDay, $startTime, $endTime, (float) $feeText, (int) $spotsText, $sessionId];
    if (sqlsrv_query($dbConnection, $queryText, $queryValues) === false) { show_db_error(); }
    $queryText = "DELETE FROM GameSessionCourt WHERE SessionID = ?";
    if (sqlsrv_query($dbConnection, $queryText, [$sessionId]) === false) { show_db_error(); }
} else {
    $queryText = "INSERT INTO GameSession (VenueID, SportID, SessionTitle, Details, LevelRequired, SessionDate, StartsAt, EndsAt, FeePerSpot, SpotLimit, StatusTypeID)
                  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 4);
                  SELECT SCOPE_IDENTITY() AS NewID;";
    $queryValues = [$venueId, $sportId, $gameTitle, $detailValue, $levelName, $chosenDay, $startTime, $endTime, (float) $feeText, (int) $spotsText];
    $queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
    if ($queryResult === false) { show_db_error(); }
    sqlsrv_next_result($queryResult);
    $newRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    $sessionId = (int) $newRow['NewID'];
}

$queryText = "INSERT INTO GameSessionCourt (SessionID, CourtID) VALUES (?, ?)";
foreach ($chosenCourts as $courtId) {
    if (sqlsrv_query($dbConnection, $queryText, [$sessionId, $courtId]) === false) { show_db_error(); }
}

$movedUp = fill_from_waitlist($dbConnection, $sessionId);

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

$messageText = '"' . $gameTitle . '" is saved for ' . show_date($chosenDay, 'D, M j') . ', ' . show_hour($startTime) . ' - ' . show_hour($endTime) . '.';
if ($movedUp > 0) {
    $messageText .= ' ' . $movedUp . ' player' . ($movedUp === 1 ? '' : 's') . ' from the waitlist got a spot.';
}
add_message('success', $messageText);
go_to('admin_games.php');
