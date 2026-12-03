<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];
$todayDate = date('Y-m-d');
$lastDay = date('Y-m-d', strtotime('+' . ADMIN_DAYS_AHEAD . ' days'));
$courtList = venue_court_list($dbConnection, $venueId, true);

$chosenNames = chosen_courts(read_text($_GET, 'courts'), $courtList);
if (count($chosenNames) === 0 && count($courtList) > 0) {
    $chosenNames = [(int) $courtList[0]['CourtID'] => $courtList[0]['CourtName']];
}
$chosenDay = read_text($_GET, 'day');
if (!is_real_date($chosenDay) || $chosenDay < $todayDate || $chosenDay > $lastDay) {
    $chosenDay = $todayDate;
}

$freeHoursPerDay = [];
$hourRows = [];
if (count($chosenNames) > 0) {
    $stripStart = strip_first_day($chosenDay, $todayDate, $lastDay);
    $railData = hour_rail($dbConnection, $chosenNames, $stripStart, DAY_STRIP_DAYS, $chosenDay, $venueRecord['OpensAt'], $venueRecord['ClosesAt'], 0);
    $freeHoursPerDay = $railData['freePerDay'];
    $hourRows = $railData['rows'];
}
$mostHours = (int) substr($venueRecord['ClosesAt'], 0, 2) - (int) substr($venueRecord['OpensAt'], 0, 2);

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$reasonValue = $formInput['values']['reason'] ?? '';

$queryText = "SELECT cl.ClosureID, cl.ClosureDate, cl.StartsAt, cl.EndsAt, cl.Reason, c.CourtName, a.FullName AS ClosedBy
              FROM CourtClosure cl
              JOIN Court c   ON c.CourtID = cl.CourtID
              JOIN Account a ON a.AccountID = cl.CreatedBy
              WHERE c.VenueID = ? AND cl.ClosureDate >= ?
              ORDER BY cl.ClosureDate, cl.StartsAt, c.CourtName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $todayDate]);
if ($queryResult === false) { show_db_error(); }
$closureList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $closureList[] = $rowData;
}

function closure_pick_link($courtIds, $dayDate)
{
    return page_link('admin_closures.php?courts=' . implode('-', $courtIds) . '&day=' . $dayDate);
}

$tabTitle = 'Closures';
$pageScript = 'js/reserve.js';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Close hours</h1>
    <p class="page-lead">Close courts so nobody can book them. Click a court to add it or take it out. Bookings and games already there are never removed.</p>

    <?php if (count($courtList) === 0): ?>
        <div class="empty">You have no open courts.</div>
    <?php else: ?>

        <div class="court-pick" role="group" aria-label="Courts">
            <?php foreach ($courtList as $courtRecord):
                $courtId = (int) $courtRecord['CourtID'];
                $isChosen = isset($chosenNames[$courtId]);
                $nextIds = [];
                foreach ($chosenNames as $otherId => $otherName) {
                    if ($otherId !== $courtId) {
                        $nextIds[] = $otherId;
                    }
                }
                if (!$isChosen || count($nextIds) === 0) {
                    $nextIds[] = $courtId;
                }
            ?>
                <a class="court-pick__item <?= $isChosen ? 'is-on' : '' ?>" href="<?= closure_pick_link($nextIds, $chosenDay) ?>" aria-pressed="<?= $isChosen ? 'true' : 'false' ?>">
                    <b><?= $isChosen ? '&#10003; ' : '' ?><?= safe_text($courtRecord['CourtName']) ?></b>
                    <span><?= safe_text($courtRecord['SportName']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <nav class="date-strip" aria-label="Day">
            <?php foreach ($freeHoursPerDay as $dayDate => $freeCount):
                $isChosen = $dayDate === $chosenDay;
            ?>
                <a class="date-strip__day <?= $isChosen ? 'is-on' : '' ?> <?= $freeCount === 0 ? 'is-full' : '' ?>"
                   href="<?= closure_pick_link(array_keys($chosenNames), $dayDate) ?>" <?= $isChosen ? 'aria-current="date"' : '' ?>>
                    <small><?= $dayDate === $todayDate ? 'Today' : show_date($dayDate, 'D') ?></small>
                    <b><?= show_date($dayDate, 'j') ?></b>
                    <small><?= $freeCount === 0 ? 'Full' : $freeCount . ' free' ?></small>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
        $jumpPage = 'admin_closures.php';
        $jumpKeep = ['courts' => implode('-', array_keys($chosenNames))];
        $jumpMin = $todayDate;
        $jumpMax = $lastDay;
        require __DIR__ . '/partials/day_jump.php';
        ?>

        <form class="reserve" method="post" action="<?= page_link('process/admin_closure_add_process.php') ?>" data-max-hours="<?= $mostHours ?>">
            <?= form_token_field() ?>
            <input type="hidden" name="courts" value="<?= safe_text(implode('-', array_keys($chosenNames))) ?>">
            <input type="hidden" name="day" value="<?= safe_text($chosenDay) ?>">

            <div class="reserve__day">
                <h2 class="reserve__title"><?= safe_text(implode(', ', $chosenNames)) ?>, <?= show_date($chosenDay, 'l, F j') ?></h2>
                <p class="muted reserve__hint">Click the first hour to close, then choose how long.</p>
                <?php require __DIR__ . '/partials/hour_rail.php'; ?>
            </div>

            <aside class="panel reserve__side">
                <h2>Close hours</h2>
                <div class="field">
                    <label for="hours">How long?</label>
                    <select class="select" id="hours" name="hours">
                        <?php for ($hourCount = 1; $hourCount <= $mostHours; $hourCount++): ?>
                            <option value="<?= $hourCount ?>"><?= $hourCount ?> hour<?= $hourCount === 1 ? '' : 's' ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <p class="reserve__summary" id="booking-summary" aria-live="polite">Pick a start time on the left.</p>
                <div class="field">
                    <label for="reason">Reason</label>
                    <input class="input <?= isset($formErrors['reason']) ? 'has-error' : '' ?>" id="reason" name="reason" maxlength="100" value="<?= safe_text($reasonValue) ?>" placeholder="Net repair">
                    <?= error_text($formErrors, 'reason') ?>
                </div>
                <button class="btn btn--accent btn--wide" type="submit" id="review-button">Close these hours</button>
                <p class="field-help">Players see "Closed" on the booking page.</p>
            </aside>
        </form>
    <?php endif; ?>

    <section class="section">
        <h2 class="sub-title">Closed hours coming up</h2>
        <?php if (count($closureList) === 0): ?>
            <div class="empty">No closed hours coming up.</div>
        <?php else: ?>
            <div class="rail rail--days">
                <?php foreach ($closureList as $rowNumber => $closureRow): ?>
                    <?php if ($rowNumber === 0 || $closureRow['ClosureDate'] !== $closureList[$rowNumber - 1]['ClosureDate']): ?>
                        <p class="rail__day"><?= safe_text(show_date($closureRow['ClosureDate'], 'l, F j')) ?></p>
                    <?php endif; ?>
                    <div class="slot">
                        <span class="slot__time"><?= show_hour($closureRow['StartsAt']) ?></span>
                        <div class="card">
                            <div>
                                <h4><?= safe_text($closureRow['CourtName']) ?>: <?= safe_text($closureRow['Reason']) ?></h4>
                                <p><?= show_time($closureRow['StartsAt']) ?> - <?= show_time($closureRow['EndsAt']) ?> &middot; by <?= safe_text($closureRow['ClosedBy']) ?></p>
                            </div>
                            <form method="post" action="<?= page_link('process/admin_closure_remove_process.php') ?>">
                                <?= form_token_field() ?>
                                <input type="hidden" name="closure" value="<?= (int) $closureRow['ClosureID'] ?>">
                                <button class="btn btn--ghost btn--sm" type="submit">Open again</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
