<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

must_be('player');

$courtId   = (int) read_text($_GET, 'court');
$chosenDay = read_text($_GET, 'day');
$startText = read_text($_GET, 'start');
$hourCount = (int) read_text($_GET, 'hours');

$rentalCheck = check_rental_request($dbConnection, $courtId, $chosenDay, $startText, $hourCount);
if ($rentalCheck['error'] !== '') {
    add_message('error', $rentalCheck['error']);
    if ($rentalCheck['court'] === null) {
        go_to('courts.php');
    }
    $backDay = $chosenDay;
    if (!is_real_date($backDay)) {
        $backDay = date('Y-m-d');
    }
    go_to('reserve.php?venue=' . $rentalCheck['court']['VenueID'] . '&court=' . $courtId . '&day=' . $backDay);
}
$courtRecord = $rentalCheck['court'];
$currentAccount = signed_in_account();

$tabTitle = 'Review your booking';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Review your booking</h1>
    <p class="page-lead">Check the details, then confirm. You pay at the venue's front desk.</p>

    <div class="ticket">
        <div class="ticket__main">
            <p class="ticket__venue"><?= safe_text($courtRecord['VenueName']) ?></p>
            <p class="muted"><?= safe_text($courtRecord['StreetAddress']) ?>, <?= safe_text($courtRecord['City']) ?></p>
            <dl class="ticket__facts">
                <div><dt>Court</dt><dd><?= safe_text($courtRecord['CourtName']) ?> (<?= safe_text($courtRecord['SportName']) ?>)</dd></div>
                <div><dt>Day</dt><dd><?= show_date($chosenDay, 'l, F j, Y') ?></dd></div>
                <div><dt>Time</dt><dd><?= show_time($rentalCheck['startTime']) ?> - <?= show_time($rentalCheck['endTime']) ?></dd></div>
                <div><dt>Hours</dt><dd><?= $hourCount ?> &times; <?= show_money($courtRecord['RatePerHour']) ?></dd></div>
                <div><dt>Booked by</dt><dd><?= safe_text($currentAccount['name']) ?></dd></div>
            </dl>
        </div>
        <div class="ticket__stub">
            <p class="muted">Total</p>
            <p class="ticket__total"><?= show_money($rentalCheck['total']) ?></p>
            <p class="muted ticket__note">Pay at the venue</p>
        </div>
    </div>

    <form class="ticket-actions" method="post" action="<?= page_link('process/reserve_confirm_process.php') ?>">
        <?= form_token_field() ?>
        <input type="hidden" name="court" value="<?= (int) $courtId ?>">
        <input type="hidden" name="day" value="<?= safe_text($chosenDay) ?>">
        <input type="hidden" name="start" value="<?= safe_text($startText) ?>">
        <input type="hidden" name="hours" value="<?= (int) $hourCount ?>">
        <a class="btn btn--ghost" href="<?= page_link('reserve.php?venue=' . $courtRecord['VenueID'] . '&court=' . $courtId . '&day=' . $chosenDay) ?>">Change time</a>
        <button class="btn btn--accent" type="submit">Confirm booking</button>
    </form>
    <p class="field-help ticket-help">You can cancel up to <?= RENTAL_CANCEL_HOURS ?> hours before the start, from your receipt.</p>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
