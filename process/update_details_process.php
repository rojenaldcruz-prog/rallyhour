<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_sign_in();
$currentAccount = signed_in_account();

$fullName     = read_text($_POST, 'full_name');
$emailAddress = strtolower(read_text($_POST, 'email'));
$mobileNumber = read_text($_POST, 'mobile');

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

if (!isset($formErrors['email'])) {
    $queryText = "SELECT COUNT(*) AS Total FROM Account WHERE EmailAddress = ? AND AccountID <> ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$emailAddress, $currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    $rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if ((int) $rowData['Total'] > 0) {
        $formErrors['email'] = 'Another account already uses this email.';
    }
}

if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to('account.php#details');
}

if ($mobileNumber === '') {
    $mobileNumber = null;
}
$queryText = "UPDATE Account SET FullName = ?, EmailAddress = ?, MobileNumber = ? WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$fullName, $emailAddress, $mobileNumber, $currentAccount['id']]);
if ($queryResult === false) {
    $sqlErrors = sqlsrv_errors();
    if (($sqlErrors[0]['SQLSTATE'] ?? '') === '23000') {
        keep_form_input(['email' => 'Another account already uses this email.'], $_POST);
        go_to('account.php#details');
    }
    show_db_error();
}

$_SESSION['account']['name']  = $fullName;
$_SESSION['account']['email'] = $emailAddress;

add_message('success', 'Your details are saved.');
go_to('account.php#details');
