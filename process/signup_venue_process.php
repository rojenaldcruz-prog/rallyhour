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
$venueName     = read_text($_POST, 'venue_name');
$streetAddress = read_text($_POST, 'street_address');
$cityName      = read_text($_POST, 'city');
$opensAt       = read_text($_POST, 'opens_at');
$closesAt      = read_text($_POST, 'closes_at');
$contactNumber = read_text($_POST, 'contact_number');
$aboutText     = read_text($_POST, 'about');

$formErrors = [];
if ($fullName === '' || mb_strlen($fullName) > 100) {
    $formErrors['full_name'] = 'Enter your name (up to 100 characters).';
}
if (!is_email($emailAddress)) {
    $formErrors['email'] = 'Enter a valid email address.';
}
if ($mobileNumber !== '' && !is_phone_number($mobileNumber)) {
    $formErrors['mobile'] = 'Enter a valid mobile number.';
}
if (!is_string($newPassword) || strlen($newPassword) < 8) {
    $formErrors['password'] = 'Use at least 8 characters.';
} elseif ($newPassword !== $passwordAgain) {
    $formErrors['password_again'] = 'The two passwords are not the same.';
}
if ($venueName === '' || mb_strlen($venueName) > 100) {
    $formErrors['venue_name'] = 'Enter the venue name (up to 100 characters).';
}
if ($streetAddress === '' || mb_strlen($streetAddress) > 200) {
    $formErrors['street_address'] = 'Enter the street address.';
}
if ($cityName === '' || mb_strlen($cityName) > 60) {
    $formErrors['city'] = 'Enter the city, e.g. Bacoor, Cavite.';
}
if (!is_real_time($opensAt)) {
    $formErrors['opens_at'] = 'Choose an opening time.';
}
if (!is_real_time($closesAt)) {
    $formErrors['closes_at'] = 'Choose a closing time.';
} elseif (is_real_time($opensAt) && $closesAt <= $opensAt) {
    $formErrors['closes_at'] = 'Closing time must be after opening time.';
}
if ($contactNumber !== '' && !is_phone_number($contactNumber)) {
    $formErrors['contact_number'] = 'Enter a valid contact number.';
}
if (mb_strlen($aboutText) > 1000) {
    $formErrors['about'] = 'Keep it under 1000 characters.';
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

$photoFile = null;
if (count($formErrors) === 0) {
    $photoUpload = save_photo('photo', 'venues', 5 * 1024 * 1024);
    $photoFile = $photoUpload['file'];
    if ($photoUpload['error'] !== '') {
        $formErrors['photo'] = $photoUpload['error'];
    }
}

if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to('signup_venue.php');
}

if ($mobileNumber === '') {
    $mobileNumber = null;
}
if ($contactNumber === '') {
    $contactNumber = null;
}
if ($aboutText === '') {
    $aboutText = null;
}

if (sqlsrv_begin_transaction($dbConnection) === false) { show_db_error(); }

$queryText = "INSERT INTO Account (RoleID, FullName, EmailAddress, PasswordHash, MobileNumber)
              VALUES (2, ?, ?, ?, ?);
              SELECT SCOPE_IDENTITY() AS NewID;";
$queryValues = [$fullName, $emailAddress, password_hash($newPassword, PASSWORD_DEFAULT), $mobileNumber];
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) {
    sqlsrv_rollback($dbConnection);
    remove_photo($photoFile);
    $sqlErrors = sqlsrv_errors();
    if (($sqlErrors[0]['SQLSTATE'] ?? '') === '23000') {
        keep_form_input(['email' => 'There is already an account with this email. Try logging in.'], $_POST);
        go_to('signup_venue.php');
    }
    show_db_error();
}
sqlsrv_next_result($queryResult);
$rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
$newAccountId = (int) $rowData['NewID'];

$queryText = "INSERT INTO Venue (OwnerID, VenueName, StreetAddress, City, About, ContactNumber, PhotoFile, OpensAt, ClosesAt)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
$queryValues = [$newAccountId, $venueName, $streetAddress, $cityName, $aboutText, $contactNumber, $photoFile, $opensAt, $closesAt];
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) {
    sqlsrv_rollback($dbConnection);
    remove_photo($photoFile);
    show_db_error();
}

if (sqlsrv_commit($dbConnection) === false) { show_db_error(); }

sign_in([
    'AccountID'    => $newAccountId,
    'RoleID'       => 2,
    'FullName'     => $fullName,
    'EmailAddress' => $emailAddress,
    'PhotoFile'    => null,
]);
add_message('success', $venueName . ' is listed! Next, add your courts so players can book them.');
go_to(home_page_for('manager'));
