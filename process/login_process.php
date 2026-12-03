<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();

$typedEmail    = strtolower(read_text($_POST, 'email'));
$typedPassword = $_POST['password'] ?? '';

$formErrors = [];
if ($typedEmail === '') {
    $formErrors['email'] = 'Enter your email.';
}
if (!is_string($typedPassword) || $typedPassword === '') {
    $formErrors['password'] = 'Enter your password.';
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to('login.php');
}

$queryText = "SELECT AccountID, RoleID, FullName, EmailAddress, PasswordHash, PhotoFile
              FROM Account WHERE EmailAddress = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$typedEmail]);
if ($queryResult === false) { show_db_error(); }
$accountRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

if (!$accountRow || !password_verify($typedPassword, $accountRow['PasswordHash'])) {
    keep_form_input(['login' => 'That email and password do not match. Please try again.'], $_POST);
    go_to('login.php');
}

sign_in($accountRow);
add_message('success', 'Welcome back, ' . $accountRow['FullName'] . '!');

$backLink = safe_back_link();
if ($backLink !== '') {
    go_to($backLink);
}
go_to(home_page_for(signed_in_account()['role']));
