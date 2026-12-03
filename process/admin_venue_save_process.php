<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();
$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];

$venueName     = read_text($_POST, 'venue_name');
$streetAddress = read_text($_POST, 'street_address');
$cityName      = read_text($_POST, 'city');
$opensAt       = read_text($_POST, 'opens_at');
$closesAt      = read_text($_POST, 'closes_at');
$contactNumber = read_text($_POST, 'contact_number');
$aboutText     = read_text($_POST, 'about');
$removePhoto   = read_text($_POST, 'remove_photo') === '1';

$formErrors = [];
if ($venueName === '' || mb_strlen($venueName) > 100) {
    $formErrors['venue_name'] = 'Enter the venue name (up to 100 characters).';
}
if ($streetAddress === '' || mb_strlen($streetAddress) > 200) {
    $formErrors['street_address'] = 'Enter the street address.';
}
if ($cityName === '' || mb_strlen($cityName) > 60) {
    $formErrors['city'] = 'Enter the city, e.g. Bacoor, Cavite.';
}
if (!is_real_time($opensAt) || substr($opensAt, 3, 2) !== '00') {
    $formErrors['opens_at'] = 'Choose an opening time.';
}
if (!is_real_time($closesAt) || substr($closesAt, 3, 2) !== '00') {
    $formErrors['closes_at'] = 'Choose a closing time.';
} elseif (!isset($formErrors['opens_at']) && $closesAt <= $opensAt) {
    $formErrors['closes_at'] = 'Closing time must be after opening time.';
}
if ($contactNumber !== '' && !is_phone_number($contactNumber)) {
    $formErrors['contact_number'] = 'Enter a valid contact number.';
}
if (mb_strlen($aboutText) > 1000) {
    $formErrors['about'] = 'Keep it under 1000 characters.';
}

if (!isset($formErrors['opens_at']) && !isset($formErrors['closes_at'])) {
    $newOpens  = $opensAt . ':00';
    $newCloses = $closesAt . ':00';
    $queryText = "SELECT COUNT(*) AS OutsideCount FROM (
                      SELECT r.StartsAt, r.EndsAt FROM CourtRental r JOIN Court c ON c.CourtID = r.CourtID
                      WHERE c.VenueID = ? AND r.StatusTypeID = 1 AND r.RentalDate >= CAST(GETDATE() AS DATE)
                      UNION ALL
                      SELECT g.StartsAt, g.EndsAt FROM GameSession g
                      WHERE g.VenueID = ? AND g.StatusTypeID = 4 AND g.SessionDate >= CAST(GETDATE() AS DATE)
                      UNION ALL
                      SELECT cl.StartsAt, cl.EndsAt FROM CourtClosure cl JOIN Court c ON c.CourtID = cl.CourtID
                      WHERE c.VenueID = ? AND cl.ClosureDate >= CAST(GETDATE() AS DATE)
                  ) AS Planned
                  WHERE StartsAt < ? OR EndsAt > ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $venueId, $venueId, $newOpens, $newCloses]);
    if ($queryResult === false) { show_db_error(); }
    $outsideRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if ((int) $outsideRow['OutsideCount'] > 0) {
        $formErrors['opens_at'] = (int) $outsideRow['OutsideCount'] . ' booking(s), game(s) or closed hours coming up are outside these hours. Keep the hours wider until they are over.';
    }
}

$newPhoto = null;
if (count($formErrors) === 0) {
    $photoUpload = save_photo('photo', 'venues', 5 * 1024 * 1024);
    $newPhoto = $photoUpload['file'];
    if ($photoUpload['error'] !== '') {
        $formErrors['photo'] = $photoUpload['error'];
    }
}
if (count($formErrors) > 0) {
    keep_form_input($formErrors, $_POST);
    go_to('admin_venue.php');
}

$photoToSave = $venueRecord['PhotoFile'];
if ($newPhoto !== null) {
    $photoToSave = $newPhoto;
} elseif ($removePhoto) {
    $photoToSave = null;
}

$queryText = "UPDATE Venue SET VenueName = ?, StreetAddress = ?, City = ?, OpensAt = ?, ClosesAt = ?, ContactNumber = ?, About = ?, PhotoFile = ?
              WHERE VenueID = ?";
$queryValues = [$venueName, $streetAddress, $cityName, $opensAt, $closesAt,
                $contactNumber === '' ? null : $contactNumber, $aboutText === '' ? null : $aboutText, $photoToSave, $venueId];
if (sqlsrv_query($dbConnection, $queryText, $queryValues) === false) {
    remove_photo($newPhoto);
    show_db_error();
}

if ($photoToSave !== $venueRecord['PhotoFile']) {
    remove_photo($venueRecord['PhotoFile']);
}

add_message('success', 'Your venue is saved.');
go_to('admin_venue.php');
