<?php

$documentRoot = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
$projectFolder = str_replace('\\', '/', dirname(__DIR__));
$siteRoot = '/';
if ($documentRoot !== '' && stripos($projectFolder, $documentRoot) === 0) {
    $siteRoot = rtrim(substr($projectFolder, strlen($documentRoot)), '/') . '/';
}
define('SITE_ROOT', $siteRoot);

function page_link($path)
{
    return SITE_ROOT . ltrim($path, '/');
}

function file_link($path)
{
    $fullPath = dirname(__DIR__) . '/' . ltrim($path, '/');
    $version = '';
    if (is_file($fullPath)) {
        $version = '?v=' . filemtime($fullPath);
    }
    return page_link($path) . $version;
}

function go_to($path)
{
    header('Location: ' . page_link($path));
    exit();
}

function safe_text($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function show_money($amount)
{
    return '₱' . number_format((float) $amount, 2);
}

function show_time($time)
{
    return date('g:i A', strtotime($time));
}

function show_hour($time)
{
    $stamp = strtotime($time);
    if (date('i', $stamp) === '00') {
        return date('g A', $stamp);
    }
    return date('g:i A', $stamp);
}

function show_date($date, $format = 'D, M j')
{
    return date($format, strtotime($date));
}

function level_label($level)
{
    if ($level === 'all' || $level === '' || $level === null) {
        return 'All levels';
    }
    return ucfirst($level);
}

function photo_link($photoFile)
{
    if ($photoFile) {
        return page_link($photoFile);
    }
    return page_link('img/court-default.jpg');
}

function add_message($kind, $text)
{
    $_SESSION['messages'][] = ['kind' => $kind, 'text' => $text];
}

function take_messages()
{
    $messages = $_SESSION['messages'] ?? [];
    unset($_SESSION['messages']);
    return $messages;
}

function show_db_error()
{
    error_log('Rally Hour database error: ' . print_r(sqlsrv_errors(), true));
    http_response_code(500);
    die('Something went wrong on our side. Please try again in a moment.');
}

function read_text($from, $name)
{
    $value = $from[$name] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return trim($value);
}

function is_real_date($text)
{
    if (!is_string($text) || strlen($text) !== 10 || $text[4] !== '-' || $text[7] !== '-') {
        return false;
    }
    $year  = substr($text, 0, 4);
    $month = substr($text, 5, 2);
    $day   = substr($text, 8, 2);
    if (!ctype_digit($year) || !ctype_digit($month) || !ctype_digit($day)) {
        return false;
    }
    return checkdate((int) $month, (int) $day, (int) $year);
}

function is_real_time($text)
{
    if (!is_string($text) || strlen($text) !== 5 || $text[2] !== ':') {
        return false;
    }
    $hours   = substr($text, 0, 2);
    $minutes = substr($text, 3, 2);
    if (!ctype_digit($hours) || !ctype_digit($minutes)) {
        return false;
    }
    return (int) $hours <= 23 && (int) $minutes <= 59;
}

function is_email($text)
{
    return filter_var($text, FILTER_VALIDATE_EMAIL) !== false && strlen($text) <= 150;
}

function is_phone_number($text)
{
    if (strlen($text) < 7 || strlen($text) > 20) {
        return false;
    }
    for ($i = 0; $i < strlen($text); $i++) {
        $character = $text[$i];
        $allowed = ctype_digit($character) || $character === ' ' || $character === '-' || ($character === '+' && $i === 0);
        if (!$allowed) {
            return false;
        }
    }
    return true;
}

function keep_form_input($formErrors, $typedValues)
{
    unset($typedValues['form_token'], $typedValues['password'], $typedValues['password_again'],
          $typedValues['current_password'], $typedValues['new_password'], $typedValues['new_password_again']);
    $_SESSION['form_errors'] = $formErrors;
    $_SESSION['form_values'] = $typedValues;
}

function take_form_input()
{
    $formInput = [
        'errors' => $_SESSION['form_errors'] ?? [],
        'values' => $_SESSION['form_values'] ?? [],
    ];
    unset($_SESSION['form_errors'], $_SESSION['form_values']);
    return $formInput;
}

function error_text($formErrors, $fieldName)
{
    if (!isset($formErrors[$fieldName])) {
        return '';
    }
    return '<p class="field-error">' . safe_text($formErrors[$fieldName]) . '</p>';
}

function save_photo($fieldName, $folderName, $maxBytes)
{
    $upload = $_FILES[$fieldName] ?? null;
    if (!$upload || $upload['error'] === UPLOAD_ERR_NO_FILE) {
        return ['file' => null, 'error' => ''];
    }
    if ($upload['error'] !== UPLOAD_ERR_OK) {
        return ['file' => null, 'error' => 'The upload did not work. Please try again.'];
    }
    if ($upload['size'] > $maxBytes) {
        return ['file' => null, 'error' => 'The photo must be ' . ($maxBytes / 1024 / 1024) . ' MB or smaller.'];
    }

    $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $fileInfo = new finfo(FILEINFO_MIME_TYPE);
    $realType = $fileInfo->file($upload['tmp_name']);
    if (!isset($allowedTypes[$realType]) || @getimagesize($upload['tmp_name']) === false) {
        return ['file' => null, 'error' => 'Please choose a JPG, PNG or WebP photo.'];
    }

    $savedFile = 'uploads/' . $folderName . '/' . bin2hex(random_bytes(12)) . '.' . $allowedTypes[$realType];
    $fullPath = dirname(__DIR__) . '/' . $savedFile;
    if (!is_dir(dirname($fullPath))) {
        mkdir(dirname($fullPath), 0775, true);
    }

    if (!move_uploaded_file($upload['tmp_name'], $fullPath)) {
        return ['file' => null, 'error' => 'The photo could not be saved. Please try again.'];
    }
    return ['file' => $savedFile, 'error' => ''];
}

function remove_photo($savedFile)
{
    if ($savedFile && substr($savedFile, 0, 8) === 'uploads/') {
        $fullPath = dirname(__DIR__) . '/' . $savedFile;
        if (is_file($fullPath)) {
            unlink($fullPath);
        }
    }
}

function like_pattern($typedText)
{
    $safeText = '';
    for ($i = 0; $i < strlen($typedText); $i++) {
        $character = $typedText[$i];
        if ($character === '%' || $character === '_' || $character === '[') {
            $safeText .= '[' . $character . ']';
        } else {
            $safeText .= $character;
        }
    }
    return '%' . $safeText . '%';
}

const FREE_TIME_DAYS = 7;

function next_free_times($dbConnection, $venueList)
{
    $firstDay = date('Y-m-d');
    $lastDay  = date('Y-m-d', strtotime('+' . (FREE_TIME_DAYS - 1) . ' days'));

    $queryText = "SELECT VenueID, CourtID FROM Court WHERE IsOpen = 1";
    $queryResult = sqlsrv_query($dbConnection, $queryText);
    if ($queryResult === false) { show_db_error(); }
    $courtsOfVenue = [];
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $courtsOfVenue[$rowData['VenueID']][] = (int) $rowData['CourtID'];
    }

    $queryText = "SELECT CourtID, RentalDate AS BusyDate, StartsAt, EndsAt FROM CourtRental
                  WHERE StatusTypeID = 1 AND RentalDate BETWEEN ? AND ?
                  UNION ALL
                  SELECT CourtID, ClosureDate, StartsAt, EndsAt FROM CourtClosure
                  WHERE ClosureDate BETWEEN ? AND ?
                  UNION ALL
                  SELECT gc.CourtID, g.SessionDate, g.StartsAt, g.EndsAt
                  FROM GameSession g JOIN GameSessionCourt gc ON gc.SessionID = g.SessionID
                  WHERE g.StatusTypeID = 4 AND g.SessionDate BETWEEN ? AND ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$firstDay, $lastDay, $firstDay, $lastDay, $firstDay, $lastDay]);
    if ($queryResult === false) { show_db_error(); }
    $busyList = [];
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $busyList[$rowData['CourtID']][$rowData['BusyDate']][] = [$rowData['StartsAt'], $rowData['EndsAt']];
    }

    $nowTime = date('H:i:s');
    $freeTimes = [];
    foreach ($venueList as $venueRecord) {
        $venueId = $venueRecord['VenueID'];
        if (empty($courtsOfVenue[$venueId])) {
            continue;
        }
        $openHour  = (int) substr($venueRecord['OpensAt'], 0, 2);
        $closeHour = (int) substr($venueRecord['ClosesAt'], 0, 2);

        for ($dayNumber = 0; $dayNumber < FREE_TIME_DAYS && !isset($freeTimes[$venueId]); $dayNumber++) {
            $dayDate = date('Y-m-d', strtotime('+' . $dayNumber . ' days'));
            for ($hour = $openHour; $hour < $closeHour && !isset($freeTimes[$venueId]); $hour++) {
                $hourStart = sprintf('%02d:00:00', $hour);
                $hourEnd   = sprintf('%02d:00:00', $hour + 1);
                if ($dayNumber === 0 && $hourStart <= $nowTime) {
                    continue;
                }
                foreach ($courtsOfVenue[$venueId] as $courtId) {
                    $isFree = true;
                    foreach ($busyList[$courtId][$dayDate] ?? [] as $busyTime) {
                        if ($busyTime[0] < $hourEnd && $busyTime[1] > $hourStart) {
                            $isFree = false;
                            break;
                        }
                    }
                    if ($isFree) {
                        $freeTimes[$venueId] = ['date' => $dayDate, 'hour' => $hourStart];
                        break;
                    }
                }
            }
        }
    }
    return $freeTimes;
}

function free_time_text($freeTime)
{
    $whichDay = show_date($freeTime['date'], 'D');
    if ($freeTime['date'] === date('Y-m-d')) {
        $whichDay = 'today';
    } elseif ($freeTime['date'] === date('Y-m-d', strtotime('+1 day'))) {
        $whichDay = 'tomorrow';
    }
    return 'Free ' . $whichDay . ' from ' . show_hour($freeTime['hour']);
}

const RENTAL_DAYS_AHEAD   = 90;
const DAY_STRIP_DAYS      = 14;
const RENTAL_MAX_HOURS    = 6;
const RENTAL_CANCEL_HOURS = 2;

function strip_first_day($chosenDay, $earliestDay, $latestDay)
{
    $todayDate = date('Y-m-d');
    $firstDay = $todayDate;
    if ($chosenDay < $todayDate || $chosenDay > date('Y-m-d', strtotime('+' . (DAY_STRIP_DAYS - 1) . ' days'))) {
        $firstDay = date('Y-m-d', strtotime($chosenDay . ' -3 days'));
    }
    $lastPossibleStart = date('Y-m-d', strtotime($latestDay . ' -' . (DAY_STRIP_DAYS - 1) . ' days'));
    if ($firstDay > $lastPossibleStart) {
        $firstDay = $lastPossibleStart;
    }
    if ($firstDay < $earliestDay) {
        $firstDay = $earliestDay;
    }
    return $firstDay;
}

function times_overlap($startA, $endA, $startB, $endB)
{
    return $startA < $endB && $endA > $startB;
}

function court_busy_list($dbConnection, $courtId, $firstDay, $lastDay, $skipSessionId = 0)
{
    $queryText = "SELECT RentalDate AS BusyDate, StartsAt, EndsAt, 'rental' AS Kind, CAST(NULL AS NVARCHAR(100)) AS Label
                  FROM CourtRental WHERE CourtID = ? AND StatusTypeID = 1 AND RentalDate BETWEEN ? AND ?
                  UNION ALL
                  SELECT ClosureDate, StartsAt, EndsAt, 'closure', Reason
                  FROM CourtClosure WHERE CourtID = ? AND ClosureDate BETWEEN ? AND ?
                  UNION ALL
                  SELECT g.SessionDate, g.StartsAt, g.EndsAt, 'game', g.SessionTitle
                  FROM GameSession g JOIN GameSessionCourt gc ON gc.SessionID = g.SessionID
                  WHERE gc.CourtID = ? AND g.StatusTypeID = 4 AND g.SessionDate BETWEEN ? AND ? AND g.SessionID <> ?
                  ORDER BY BusyDate, StartsAt";
    $queryValues = [$courtId, $firstDay, $lastDay, $courtId, $firstDay, $lastDay, $courtId, $firstDay, $lastDay, $skipSessionId];
    $queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
    if ($queryResult === false) { show_db_error(); }

    $busyByDay = [];
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $busyByDay[$rowData['BusyDate']][] = [
            'start' => $rowData['StartsAt'],
            'end'   => $rowData['EndsAt'],
            'kind'  => $rowData['Kind'],
            'label' => $rowData['Label'],
        ];
    }
    return $busyByDay;
}

function hour_rail($dbConnection, $courtNames, $firstDay, $dayCount, $chosenDay, $opensAt, $closesAt, $skipSessionId)
{
    $lastDay = date('Y-m-d', strtotime($firstDay . ' +' . ($dayCount - 1) . ' days'));
    $busyByCourt = [];
    foreach ($courtNames as $courtId => $courtName) {
        $busyByCourt[$courtId] = court_busy_list($dbConnection, $courtId, $firstDay, $lastDay, $skipSessionId);
    }

    $openHour  = (int) substr($opensAt, 0, 2);
    $closeHour = (int) substr($closesAt, 0, 2);
    $todayDate = date('Y-m-d');
    $nowTime   = date('H:i:s');
    $freePerDay = [];
    $hourRows = [];

    for ($dayNumber = 0; $dayNumber < $dayCount; $dayNumber++) {
        $dayDate = date('Y-m-d', strtotime($firstDay . ' +' . $dayNumber . ' days'));
        $freeCount = 0;
        for ($hour = $openHour; $hour < $closeHour; $hour++) {
            $hourStart = sprintf('%02d:00:00', $hour);
            $hourEnd   = sprintf('%02d:00:00', $hour + 1);
            $hourState = 'free';
            $hourLabel = '';
            $hourKind  = '';
            if ($dayDate === $todayDate && $hourStart <= $nowTime) {
                $hourState = 'past';
                $hourLabel = 'Already started';
            } else {
                foreach ($busyByCourt as $courtId => $busyByDay) {
                    foreach ($busyByDay[$dayDate] ?? [] as $busyTime) {
                        if (times_overlap($hourStart, $hourEnd, $busyTime['start'], $busyTime['end'])) {
                            $hourState = 'busy';
                            $hourKind  = $busyTime['kind'];
                            if ($busyTime['kind'] === 'rental') {
                                $hourLabel = 'Booked';
                            } elseif ($busyTime['kind'] === 'closure') {
                                $hourLabel = 'Closed: ' . $busyTime['label'];
                            } else {
                                $hourLabel = 'Open game: ' . $busyTime['label'];
                            }
                            if (count($courtNames) > 1) {
                                $hourLabel = $courtNames[$courtId] . ': ' . $hourLabel;
                            }
                            break 2;
                        }
                    }
                }
            }
            if ($hourState === 'free') {
                $freeCount++;
            }

            if ($dayDate === $chosenDay) {
                $lastRow = count($hourRows) - 1;
                if ($hourState !== 'free' && $lastRow >= 0 && $hourRows[$lastRow]['state'] === $hourState
                    && $hourRows[$lastRow]['label'] === $hourLabel && $hourRows[$lastRow]['end'] === $hourStart) {
                    $hourRows[$lastRow]['end'] = $hourEnd;
                } else {
                    $hourRows[] = ['start' => $hourStart, 'end' => $hourEnd, 'state' => $hourState, 'label' => $hourLabel, 'kind' => $hourKind];
                }
            }
        }
        $freePerDay[$dayDate] = $freeCount;
    }
    return ['freePerDay' => $freePerDay, 'rows' => $hourRows];
}

function chosen_courts($courtsText, $courtList)
{
    $chosenNames = [];
    foreach (explode('-', $courtsText) as $courtValue) {
        foreach ($courtList as $courtRecord) {
            if (ctype_digit($courtValue) && (int) $courtValue === (int) $courtRecord['CourtID']) {
                $chosenNames[(int) $courtRecord['CourtID']] = $courtRecord['CourtName'];
            }
        }
    }
    return $chosenNames;
}

function check_manager_time($venueRecord, $courtNames, $day, $start, $hourCount)
{
    $answer = ['error' => '', 'startTime' => '', 'endTime' => ''];
    if (count($courtNames) === 0) {
        $answer['error'] = 'Choose at least one of your open courts.';
        return $answer;
    }
    if (!is_real_date($day) || $day < date('Y-m-d') || $day > date('Y-m-d', strtotime('+' . ADMIN_DAYS_AHEAD . ' days'))) {
        $answer['error'] = 'Choose a day from today to ' . ADMIN_DAYS_AHEAD . ' days ahead.';
        return $answer;
    }
    if (!is_real_time($start) || substr($start, 3, 2) !== '00') {
        $answer['error'] = 'Pick a start time on the timeline.';
        return $answer;
    }
    $startHour = (int) substr($start, 0, 2);
    $startTime = sprintf('%02d:00:00', $startHour);
    $endTime   = sprintf('%02d:00:00', $startHour + $hourCount);
    if ($hourCount < 1 || $startHour + $hourCount > 23 || $startTime < $venueRecord['OpensAt'] || $endTime > $venueRecord['ClosesAt']) {
        $answer['error'] = 'Your venue is open ' . show_hour($venueRecord['OpensAt']) . ' - ' . show_hour($venueRecord['ClosesAt']) . '. Pick hours inside that time.';
        return $answer;
    }
    if ($day === date('Y-m-d') && $startTime <= date('H:i:s')) {
        $answer['error'] = 'That hour has already started. Pick a later time.';
        return $answer;
    }
    $answer['startTime'] = $startTime;
    $answer['endTime']   = $endTime;
    return $answer;
}

function court_clash($dbConnection, $courtId, $date, $startTime, $endTime, $lockRows, $skipSessionId = 0)
{
    $lockHint = '';
    if ($lockRows) {
        $lockHint = 'WITH (UPDLOCK, HOLDLOCK)';
    }

    $queryText = "SELECT StartsAt, EndsAt FROM CourtRental $lockHint
                  WHERE CourtID = ? AND RentalDate = ? AND StatusTypeID = 1";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId, $date]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        if (times_overlap($startTime, $endTime, $rowData['StartsAt'], $rowData['EndsAt'])) {
            return 'Booked ' . show_time($rowData['StartsAt']) . ' - ' . show_time($rowData['EndsAt']);
        }
    }

    $queryText = "SELECT StartsAt, EndsAt, Reason FROM CourtClosure $lockHint
                  WHERE CourtID = ? AND ClosureDate = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId, $date]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        if (times_overlap($startTime, $endTime, $rowData['StartsAt'], $rowData['EndsAt'])) {
            return 'Closed (' . $rowData['Reason'] . ') ' . show_time($rowData['StartsAt']) . ' - ' . show_time($rowData['EndsAt']);
        }
    }

    $queryText = "SELECT g.StartsAt, g.EndsAt, g.SessionTitle
                  FROM GameSession g $lockHint
                  JOIN GameSessionCourt gc $lockHint ON gc.SessionID = g.SessionID
                  WHERE gc.CourtID = ? AND g.SessionDate = ? AND g.StatusTypeID = 4 AND g.SessionID <> ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId, $date, $skipSessionId]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        if (times_overlap($startTime, $endTime, $rowData['StartsAt'], $rowData['EndsAt'])) {
            return 'Open game "' . $rowData['SessionTitle'] . '" ' . show_time($rowData['StartsAt']) . ' - ' . show_time($rowData['EndsAt']);
        }
    }
    return '';
}

function new_code($letter)
{
    return 'RH-' . $letter . '-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function rental_status_text($statusTypeId, $rentalDate, $endsAt)
{
    if ((int) $statusTypeId === 2) {
        return 'Cancelled';
    }
    if ((int) $statusTypeId === 3 || $rentalDate . ' ' . $endsAt <= date('Y-m-d H:i:s')) {
        return 'Completed';
    }
    return 'Confirmed';
}

function check_rental_request($dbConnection, $courtId, $day, $start, $hourCount)
{
    $answer = ['error' => '', 'court' => null, 'startTime' => '', 'endTime' => '', 'total' => 0];

    $queryText = "SELECT c.CourtID, c.CourtName, c.RatePerHour, sp.SportName,
                         v.VenueID, v.VenueName, v.StreetAddress, v.City, v.OpensAt, v.ClosesAt
                  FROM Court c
                  JOIN Venue v  ON v.VenueID = c.VenueID
                  JOIN Sport sp ON sp.SportID = c.SportID
                  WHERE c.CourtID = ? AND c.IsOpen = 1";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$courtId]);
    if ($queryResult === false) { show_db_error(); }
    $courtRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if (!$courtRecord) {
        $answer['error'] = 'That court is not available for booking.';
        return $answer;
    }
    $answer['court'] = $courtRecord;

    $lastDay = date('Y-m-d', strtotime('+' . (RENTAL_DAYS_AHEAD - 1) . ' days'));
    if (!is_real_date($day) || $day < date('Y-m-d') || $day > $lastDay) {
        $answer['error'] = 'Choose a day within the next ' . RENTAL_DAYS_AHEAD . ' days.';
        return $answer;
    }

    if (!is_real_time($start) || substr($start, 3, 2) !== '00') {
        $answer['error'] = 'Pick a start time on the timeline.';
        return $answer;
    }
    if ($hourCount < 1 || $hourCount > RENTAL_MAX_HOURS) {
        $answer['error'] = 'You can book from 1 to ' . RENTAL_MAX_HOURS . ' hours.';
        return $answer;
    }
    $startHour = (int) substr($start, 0, 2);
    $startTime = sprintf('%02d:00:00', $startHour);
    $endTime   = sprintf('%02d:00:00', $startHour + $hourCount);
    if ($startHour + $hourCount > 24) {
        $endTime = '24:00:00';
    }

    if ($startTime < $courtRecord['OpensAt'] || $endTime > $courtRecord['ClosesAt']) {
        $answer['error'] = 'The venue is open ' . show_hour($courtRecord['OpensAt']) . ' - ' . show_hour($courtRecord['ClosesAt']) . '. Pick hours inside that time.';
        return $answer;
    }
    if ($day === date('Y-m-d') && $startTime <= date('H:i:s')) {
        $answer['error'] = 'That hour has already started. Pick a later time.';
        return $answer;
    }

    $clashText = court_clash($dbConnection, $courtId, $day, $startTime, $endTime, false);
    if ($clashText !== '') {
        $answer['error'] = 'Sorry, those hours are no longer free: ' . $clashText . '.';
        return $answer;
    }

    $answer['startTime'] = $startTime;
    $answer['endTime']   = $endTime;
    $answer['total']     = $hourCount * (float) $courtRecord['RatePerHour'];
    return $answer;
}

const GAME_MAX_SPOTS   = 4;
const GAME_LEAVE_HOURS = 2;

function signup_status_text($signupStatusId, $gameStatusId, $sessionDate, $endsAt)
{
    if ((int) $signupStatusId === 6) {
        return 'Left';
    }
    if ((int) $gameStatusId === 2) {
        return 'Cancelled by venue';
    }
    if ((int) $gameStatusId === 3 || $sessionDate . ' ' . $endsAt <= date('Y-m-d H:i:s')) {
        return 'Played';
    }
    return 'Joined';
}

function fill_from_waitlist($dbConnection, $sessionId)
{
    $queryText = "SELECT g.SpotLimit, g.FeePerSpot,
                         (SELECT COALESCE(SUM(SpotsTaken), 0) FROM SessionSignup
                           WHERE SessionID = g.SessionID AND StatusTypeID = 5) AS SpotsFilled
                  FROM GameSession g WHERE g.SessionID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
    if ($queryResult === false) { show_db_error(); }
    $gameRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if (!$gameRecord) {
        return 0;
    }
    $freeSpots = (int) $gameRecord['SpotLimit'] - (int) $gameRecord['SpotsFilled'];
    $movedUp = 0;

    while ($freeSpots > 0) {
        $queryText = "SELECT TOP 1 WaitlistID, AccountID FROM Waitlist WHERE SessionID = ? ORDER BY QueuedOn, WaitlistID";
        $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
        if ($queryResult === false) { show_db_error(); }
        $waitingRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
        if (!$waitingRow) {
            break;
        }

        $queryText = "SELECT SignupID, StatusTypeID FROM SessionSignup WHERE SessionID = ? AND AccountID = ?";
        $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $waitingRow['AccountID']]);
        if ($queryResult === false) { show_db_error(); }
        $oldSignup = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

        if ($oldSignup && (int) $oldSignup['StatusTypeID'] === 5) {
        } elseif ($oldSignup) {
            $queryText = "UPDATE SessionSignup SET SpotsTaken = 1, AmountDue = ?, StatusTypeID = 5, SignedUpOn = SYSDATETIME()
                          WHERE SignupID = ?";
            if (sqlsrv_query($dbConnection, $queryText, [$gameRecord['FeePerSpot'], $oldSignup['SignupID']]) === false) { show_db_error(); }
            $queryText = "DELETE FROM SignupGuest WHERE SignupID = ?";
            if (sqlsrv_query($dbConnection, $queryText, [$oldSignup['SignupID']]) === false) { show_db_error(); }
            $freeSpots--;
            $movedUp++;
        } else {
            $queryText = "INSERT INTO SessionSignup (SessionID, AccountID, SpotsTaken, AmountDue, SignupCode, StatusTypeID)
                          VALUES (?, ?, 1, ?, ?, 5)";
            $queryValues = [$sessionId, $waitingRow['AccountID'], $gameRecord['FeePerSpot'], new_code('G')];
            if (sqlsrv_query($dbConnection, $queryText, $queryValues) === false) { show_db_error(); }
            $freeSpots--;
            $movedUp++;
        }

        $queryText = "DELETE FROM Waitlist WHERE WaitlistID = ?";
        if (sqlsrv_query($dbConnection, $queryText, [$waitingRow['WaitlistID']]) === false) { show_db_error(); }
    }
    return $movedUp;
}

const ADMIN_DAYS_AHEAD = 180;

function manager_venue($dbConnection)
{
    must_be('manager');
    $currentAccount = signed_in_account();
    $queryText = "SELECT TOP 1 VenueID, VenueName, StreetAddress, City, About, ContactNumber, PhotoFile, OpensAt, ClosesAt
                  FROM Venue WHERE OwnerID = ? ORDER BY VenueID";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    $venueRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if (!$venueRecord) {
        http_response_code(404);
        die('This manager account has no venue. Please contact Rally Hour.');
    }
    return $venueRecord;
}

function venue_court_list($dbConnection, $venueId, $openOnly)
{
    $queryText = "SELECT c.CourtID, c.CourtName, c.RatePerHour, c.IsOpen, c.SportID, sp.SportName
                  FROM Court c JOIN Sport sp ON sp.SportID = c.SportID
                  WHERE c.VenueID = ?";
    if ($openOnly) {
        $queryText .= " AND c.IsOpen = 1";
    }
    $queryText .= " ORDER BY c.CourtName";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
    if ($queryResult === false) { show_db_error(); }
    $courtList = [];
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $courtList[] = $rowData;
    }
    return $courtList;
}

function hour_choices($opensAt, $closesAt, $includeClose)
{
    $choices = [];
    $lastHour = (int) substr($closesAt, 0, 2);
    if (!$includeClose) {
        $lastHour--;
    }
    for ($hour = (int) substr($opensAt, 0, 2); $hour <= $lastHour; $hour++) {
        $choices[sprintf('%02d:00', $hour)] = show_hour(sprintf('%02d:00:00', $hour));
    }
    return $choices;
}

function show_day_links($pageLink, $chosenDay, $firstDay, $dayCount, $countsByDay, $countWord)
{
    echo '<nav class="date-strip" aria-label="Pick a day">';
    for ($dayNumber = 0; $dayNumber < $dayCount; $dayNumber++) {
        $dayDate = date('Y-m-d', strtotime($firstDay . ' +' . $dayNumber . ' days'));
        $topWord = show_date($dayDate, 'D');
        if ($dayDate === date('Y-m-d')) {
            $topWord = 'Today';
        }
        $dayTotal = $countsByDay[$dayDate] ?? 0;
        echo '<a class="date-strip__day' . ($dayDate === $chosenDay ? ' is-on' : '') . '" href="' . page_link($pageLink . $dayDate) . '">'
           . '<small>' . $topWord . '</small><b>' . show_date($dayDate, 'j') . '</b>'
           . '<small>' . ($dayTotal > 0 ? $dayTotal . ' ' . $countWord : '-') . '</small></a>';
    }
    echo '</nav>';
}

function has_played_at($dbConnection, $accountId, $venueId)
{
    $queryText = "SELECT
                    (SELECT COUNT(*) FROM CourtRental r JOIN Court c ON c.CourtID = r.CourtID
                      WHERE r.AccountID = ? AND c.VenueID = ? AND r.StatusTypeID IN (1, 3)
                        AND (r.RentalDate < CAST(GETDATE() AS DATE) OR (r.RentalDate = CAST(GETDATE() AS DATE) AND r.EndsAt <= CAST(GETDATE() AS TIME))))
                  + (SELECT COUNT(*) FROM SessionSignup su JOIN GameSession g ON g.SessionID = su.SessionID
                      WHERE su.AccountID = ? AND g.VenueID = ? AND su.StatusTypeID = 5 AND g.StatusTypeID IN (4, 3)
                        AND (g.SessionDate < CAST(GETDATE() AS DATE) OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt <= CAST(GETDATE() AS TIME))))
                  AS TimesPlayed";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$accountId, $venueId, $accountId, $venueId]);
    if ($queryResult === false) { show_db_error(); }
    $rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    return (int) $rowData['TimesPlayed'] > 0;
}

function star_text($stars)
{
    $stars = (int) $stars;
    return str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
}
