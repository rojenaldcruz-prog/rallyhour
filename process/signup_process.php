<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();

$fullName      = read_text($_POST, 'full_name');
$emailAddress  = strtolower(read_text($_POST, 'email'));
$mobileNumber  = read_text($_POST, 'mobile');
$newPassword   = $_POST['password'] ?? '';
$passwordAgain = $_POST['password_again'] ?? '';
$skillLevel    = read_text($_POST, 'skill_level');
$pickedSports  = [];
foreach ((array) ($_POST['sports'] ?? []) as $sportId) {
    $sportId = (int) $sportId;
    if ($sportId > 0 && !in_array($sportId, $pickedSports)) {
        $pickedSports[] = $sportId;
    }
}

$formErrors = [];
if ($fullName === '' || mb_strlen($fullName) > 100) {
    $formErrors['full_name'] = 'Enter your name (up to 100 characters).';
}
if (!is_email($emailAddress)) {
    $formErrors['email'] = 'Enter a valid email address.';
}
if ($mobileNumber !== '' && !is_phone_number($mobileNumber)) {
    $formErrors['mobile'] = 'Enter a valid mobile number, e.g. 0917 123 4567.';
}
if (!is_string($newPassword) || strlen($newPassword) < 8) {
    $formErrors['password'] = 'Use at least 8 characters.';
} elseif ($newPassword !== $passwordAgain) {
    $formErrors['password_again'] = 'The two passwords are not the same.';
}
if ($skillLevel !== '' && !in_array($skillLevel, ['beginner', 'intermediate', 'advanced'])) {
    $formErrors['skill_level'] = 'Pick a level from the list.';
}

if (!isset($formErrors['email'])) {
    $queryText = "SELECT COUNT(*) AS Total FROM Account WHERE EmailAddress = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$emailAddress]);
    if ($queryResult === false) { show_db_error(); }
    $rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if ((int) $rowData['Total'] > 0) {
        $formErrors['email'] = 'There is already an account with this email. Try logging in.';
    }
}

if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to('signup.php');
}

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

if ($mobileNumber === '') {
    $mobileNumber = null;
}
if ($skillLevel === '') {
    $skillLevel = null;
}
$queryText = "INSERT INTO Account (RoleID, FullName, EmailAddress, PasswordHash, MobileNumber, SkillLevel)
              VALUES (1, ?, ?, ?, ?, ?);
              SELECT SCOPE_IDENTITY() AS NewID;";
$queryValues = [$fullName, $emailAddress, password_hash($newPassword, PASSWORD_DEFAULT), $mobileNumber, $skillLevel];
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) {
    sqlsrv_rollback($dbConnection);
    $sqlErrors = sqlsrv_errors();
    if (($sqlErrors[0]['SQLSTATE'] ?? '') === '23000') {
        keep_form_input(['email' => 'There is already an account with this email. Try logging in.'], $_POST);
        go_to('signup.php');
    }
    show_db_error();
}
sqlsrv_next_result($queryResult);
$rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
$newAccountId = (int) $rowData['NewID'];

$queryText = "INSERT INTO AccountSport (AccountID, SportID) SELECT ?, SportID FROM Sport WHERE SportID = ?";
foreach ($pickedSports as $sportId) {
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$newAccountId, $sportId]);
    if ($queryResult === false) {
        sqlsrv_rollback($dbConnection);
        show_db_error();
    }
}

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

sign_in([
    'AccountID'    => $newAccountId,
    'RoleID'       => 1,
    'FullName'     => $fullName,
    'EmailAddress' => $emailAddress,
    'PhotoFile'    => null,
]);
add_message('success', 'Welcome to Rally Hour, ' . $fullName . '! Your account is ready.');
go_to(home_page_for('player'));
