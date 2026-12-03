<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
must_sign_in();
$currentAccount = signed_in_account();

$queryText = "SELECT PhotoFile FROM Account WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
$oldPhoto = $rowData['PhotoFile'] ?? null;

$newPhoto = null;
if (isset($_POST['remove_photo'])) {
    $doneMessage = 'Your photo was removed.';
} else {
    $photoUpload = save_photo('photo', 'avatars', 2 * 1024 * 1024);
    if ($photoUpload['error'] !== '') {
        keep_form_input(['photo' => $photoUpload['error']], []);
        go_to('account.php#photo');
    }
    if ($photoUpload['file'] === null) {
        keep_form_input(['photo' => 'Choose a photo first.'], []);
        go_to('account.php#photo');
    }
    $newPhoto = $photoUpload['file'];
    $doneMessage = 'Your new photo is saved.';
}

$queryText = "UPDATE Account SET PhotoFile = ? WHERE AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$newPhoto, $currentAccount['id']]);
if ($queryResult === false) {
    remove_photo($newPhoto);
    show_db_error();
}

if ($oldPhoto !== $newPhoto) {
    remove_photo($oldPhoto);
}
$_SESSION['account']['photo'] = $newPhoto;

add_message('success', $doneMessage);
go_to('account.php#photo');
