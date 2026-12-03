<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_be('player');
$currentAccount = signed_in_account();

$skillLevel = read_text($_POST, 'skill_level');
$pickedSports = [];
foreach ((array) ($_POST['sports'] ?? []) as $sportId) {
    $sportId = (int) $sportId;
    if ($sportId > 0 && !in_array($sportId, $pickedSports)) {
        $pickedSports[] = $sportId;
    }
}

if ($skillLevel !== '' && !in_array($skillLevel, ['beginner', 'intermediate', 'advanced'])) {
    keep_form_input(['skill_level' => 'Pick a level from the list.'], $_POST);
    go_to('account.php#play');
}
if ($skillLevel === '') {
    $skillLevel = null;
}

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

$queryText = "UPDATE Account SET SkillLevel = ? WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$skillLevel, $currentAccount['id']]);
if ($queryResult === false) { sqlsrv_rollback($dbConnection); show_db_error(); }

$queryText = "DELETE FROM AccountSport WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
if ($queryResult === false) { sqlsrv_rollback($dbConnection); show_db_error(); }

$queryText = "INSERT INTO AccountSport (AccountID, SportID) SELECT ?, SportID FROM Sport WHERE SportID = ?";
foreach ($pickedSports as $sportId) {
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $sportId]);
    if ($queryResult === false) { sqlsrv_rollback($dbConnection); show_db_error(); }
}

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

add_message('success', 'Your play style is saved.');
go_to('account.php#play');
