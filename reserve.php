<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueId = (int) read_text($_GET, 'venue');

$queryText = "SELECT VenueID, VenueName, City, OpensAt, ClosesAt FROM Venue WHERE VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$venueRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$venueRecord) {
    add_message('error', 'Choose a venue first.');
    go_to('courts.php');
}

$queryText = "SELECT c.CourtID, c.CourtName, c.RatePerHour, sp.SportName
              FROM Court c JOIN Sport sp ON sp.SportID = c.SportID
              WHERE c.VenueID = ? AND c.IsOpen = 1
              ORDER BY c.CourtName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$courtList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $courtList[] = $rowData;
}

$chosenCourt = null;
$askedCourtId = (int) read_text($_GET, 'court');
foreach ($courtList as $courtRecord) {
    if ((int) $courtRecord['CourtID'] === $askedCourtId) {
        $chosenCourt = $courtRecord;
    }
}
if ($chosenCourt === null && count($courtList) > 0) {
    $chosenCourt = $courtList[0];
}

$todayDate = date('Y-m-d');
$lastDate  = date('Y-m-d', strtotime('+' . (RENTAL_DAYS_AHEAD - 1) . ' days'));
$chosenDay = read_text($_GET, 'day');
if (!is_real_date($chosenDay) || $chosenDay < $todayDate || $chosenDay > $lastDate) {
    $chosenDay = $todayDate;
}

$freeHoursPerDay = [];
$hourRows = [];
if ($chosenCourt !== null) {
    $courtNames = [(int) $chosenCourt['CourtID'] => $chosenCourt['CourtName']];
    $stripStart = strip_first_day($chosenDay, $todayDate, $lastDate);
    $railData = hour_rail($dbConnection, $courtNames, $stripStart, DAY_STRIP_DAYS, $chosenDay, $venueRecord['OpensAt'], $venueRecord['ClosesAt'], 0);
    $freeHoursPerDay = $railData['freePerDay'];
    $hourRows = $railData['rows'];
}

function reserve_link($venueId, $courtId, $dayDate)
{
    return page_link('reserve.php?venue=' . $venueId . '&court=' . $courtId . '&day=' . $dayDate);
}

$currentAccount = signed_in_account();
$isManager = $currentAccount !== null && $currentAccount['role'] === 'manager';

$tabTitle = 'Book a court at ' . $venueRecord['VenueName'];
$pageScript = 'js/reserve.js';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <nav class="crumbs" aria-label="You are here">
        <a href="<?= page_link('courts.php') ?>">Courts</a> <span aria-hidden="true">/</span>
        <a href="<?= page_link('court_venue.php?id=' . $venueId) ?>"><?= safe_text($venueRecord['VenueName']) ?></a> <span aria-hidden="true">/</span>
        <span aria-current="page">Book</span>
    </nav>
    <h1 class="page-title">Book a court</h1>
    <p class="page-lead"><?= safe_text($venueRecord['VenueName']) ?>, <?= safe_text($venueRecord['City']) ?>. Open <?= show_hour($venueRecord['OpensAt']) ?> - <?= show_hour($venueRecord['ClosesAt']) ?>. Pay at the venue.</p>

    <?php if ($chosenCourt === null): ?>
        <div class="empty">This venue has not added any courts yet.</div>
    <?php else: ?>

        <div class="court-pick" role="group" aria-label="Court">
            <?php foreach ($courtList as $courtRecord):
                $isChosen = (int) $courtRecord['CourtID'] === (int) $chosenCourt['CourtID'];
            ?>
                <a class="court-pick__item <?= $isChosen ? 'is-on' : '' ?>" href="<?= reserve_link($venueId, $courtRecord['CourtID'], $chosenDay) ?>"
                   <?= $isChosen ? 'aria-current="true"' : '' ?>>
                    <b><?= safe_text($courtRecord['CourtName']) ?></b>
                    <span><?= safe_text($courtRecord['SportName']) ?> &middot; <?= show_money($courtRecord['RatePerHour']) ?>/hr</span>
                </a>
            <?php endforeach; ?>
        </div>

        <nav class="date-strip" aria-label="Day">
            <?php foreach ($freeHoursPerDay as $dayDate => $freeCount):
                $isChosen = $dayDate === $chosenDay;
            ?>
                <a class="date-strip__day <?= $isChosen ? 'is-on' : '' ?> <?= $freeCount === 0 ? 'is-full' : '' ?>"
                   href="<?= reserve_link($venueId, $chosenCourt['CourtID'], $dayDate) ?>" <?= $isChosen ? 'aria-current="date"' : '' ?>>
                    <small><?= $dayDate === $todayDate ? 'Today' : show_date($dayDate, 'D') ?></small>
                    <b><?= show_date($dayDate, 'j') ?></b>
                    <small><?= $freeCount === 0 ? 'Full' : $freeCount . ' free' ?></small>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
        $jumpPage = 'reserve.php';
        $jumpKeep = ['venue' => $venueId, 'court' => $chosenCourt['CourtID']];
        $jumpMin = $todayDate;
        $jumpMax = $lastDate;
        require __DIR__ . '/partials/day_jump.php';
        ?>

        <form class="reserve" method="get" action="<?= page_link('reserve_review.php') ?>"
              data-rate="<?= safe_text($chosenCourt['RatePerHour']) ?>" data-max-hours="<?= RENTAL_MAX_HOURS ?>">
            <input type="hidden" name="court" value="<?= (int) $chosenCourt['CourtID'] ?>">
            <input type="hidden" name="day" value="<?= safe_text($chosenDay) ?>">

            <div class="reserve__day">
                <h2 class="reserve__title"><?= safe_text($chosenCourt['CourtName']) ?>, <?= show_date($chosenDay, 'l, F j') ?></h2>
                <p class="muted reserve__hint">Click a free hour to start, then choose how many hours.</p>

                <?php require __DIR__ . '/partials/hour_rail.php'; ?>
            </div>

            <aside class="panel reserve__side">
                <h2>Your booking</h2>
                <div class="field">
                    <label for="hours">How long?</label>
                    <select class="select" id="hours" name="hours">
                        <?php for ($hourCount = 1; $hourCount <= RENTAL_MAX_HOURS; $hourCount++): ?>
                            <option value="<?= $hourCount ?>"><?= $hourCount ?> hour<?= $hourCount === 1 ? '' : 's' ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <p class="reserve__summary" id="booking-summary" aria-live="polite">Pick a start time on the left.</p>
                <?php if ($isManager): ?>
                    <p class="field-help">Log in with a player account to book a court.</p>
                <?php else: ?>
                    <button class="btn btn--accent btn--wide" type="submit" id="review-button">Review booking</button>
                    <p class="field-help">Nothing is booked yet. You check everything on the next page.</p>
                <?php endif; ?>
            </aside>
        </form>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
