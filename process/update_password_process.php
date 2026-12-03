<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_sign_in();
$currentAccount = signed_in_account();

$currentPassword  = $_POST['current_password'] ?? '';
$newPassword      = $_POST['new_password'] ?? '';
$newPasswordAgain = $_POST['new_password_again'] ?? '';

$queryText = "SELECT PasswordHash FROM Account WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$formErrors = [];
if (!$rowData || !is_string($currentPassword) || !password_verify($currentPassword, $rowData['PasswordHash'])) {
    $formErrors['current_password'] = 'Your current password is not right.';
}
if (!is_string($newPassword) || strlen($newPassword) < 8) {
    $formErrors['new_password'] = 'Use at least 8 characters.';
} elseif ($newPassword !== $newPasswordAgain) {
    $formErrors['new_password_again'] = 'The two new passwords are not the same.';
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, []);
    go_to('account.php#password');
}

$queryText = "UPDATE Account SET PasswordHash = ? WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [password_hash($newPassword, PASSWORD_DEFAULT), $currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }

session_regenerate_id(true);
add_message('success', 'Your password is changed.');
go_to('account.php#password');
