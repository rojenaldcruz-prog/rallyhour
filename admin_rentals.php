<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];
$todayDate = date('Y-m-d');

$chosenDay = read_text($_GET, 'day');
$earliestDay = date('Y-m-d', strtotime('-30 days'));
$latestDay   = date('Y-m-d', strtotime('+' . ADMIN_DAYS_AHEAD . ' days'));
if (!is_real_date($chosenDay) || $chosenDay < $earliestDay || $chosenDay > $latestDay) {
    $chosenDay = $todayDate;
}
$stripStart = strip_first_day($chosenDay, $earliestDay, $latestDay);
$stripEnd = date('Y-m-d', strtotime($stripStart . ' +13 days'));

$queryText = "SELECT r.RentalDate, COUNT(*) AS RentalCount
              FROM CourtRental r JOIN Court c ON c.CourtID = r.CourtID
              WHERE c.VenueID = ? AND r.StatusTypeID IN (1, 3) AND r.RentalDate BETWEEN ? AND ?
              GROUP BY r.RentalDate";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $stripStart, $stripEnd]);
if ($queryResult === false) { show_db_error(); }
$countsByDay = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $countsByDay[$rowData['RentalDate']] = (int) $rowData['RentalCount'];
}

$queryText = "SELECT r.RentalID, r.RentalCode, r.RentalDate, r.StartsAt, r.EndsAt, r.AmountDue, r.StatusTypeID,
                     c.CourtName, a.FullName, a.EmailAddress, a.MobileNumber
              FROM CourtRental r
              JOIN Court c   ON c.CourtID = r.CourtID
              JOIN Account a ON a.AccountID = r.AccountID
              WHERE c.VenueID = ? AND r.RentalDate = ?
              ORDER BY r.StartsAt, c.CourtName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $chosenDay]);
if ($queryResult === false) { show_db_error(); }
$rentalList = [];
$activeCount = 0;
$hourTotal = 0;
$moneyTotal = 0;
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $rowData['StatusText'] = rental_status_text($rowData['StatusTypeID'], $rowData['RentalDate'], $rowData['EndsAt']);
    if ($rowData['StatusText'] !== 'Cancelled') {
        $activeCount++;
        $hourTotal += (int) substr($rowData['EndsAt'], 0, 2) - (int) substr($rowData['StartsAt'], 0, 2);
        $moneyTotal += (float) $rowData['AmountDue'];
    }
    $rentalList[] = $rowData;
}

$tabTitle = 'Rentals';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Rentals</h1>
    <p class="page-lead">Court bookings at <?= safe_text($venueRecord['VenueName']) ?>, day by day. Players pay at the front desk.</p>

    <?php show_day_links('admin_rentals.php?day=', $chosenDay, $stripStart, 14, $countsByDay, 'booked'); ?>
    <?php
    $jumpPage = 'admin_rentals.php';
    $jumpKeep = [];
    $jumpMin = $earliestDay;
    $jumpMax = $latestDay;
    require __DIR__ . '/partials/day_jump.php';
    ?>

    <h2 class="sub-title"><?= safe_text($chosenDay === $todayDate ? 'Today, ' . show_date($chosenDay, 'F j') : show_date($chosenDay, 'l, F j')) ?></h2>
    <div class="overview overview--three">
        <div class="counter"><b><?= $activeCount ?></b><span>booking<?= $activeCount === 1 ? '' : 's' ?></span></div>
        <div class="counter"><b><?= $hourTotal ?></b><span>court hour<?= $hourTotal === 1 ? '' : 's' ?></span></div>
        <div class="counter"><b><?= show_money($moneyTotal) ?></b><span>to collect</span></div>
    </div>

    <?php if (count($rentalList) === 0): ?>
        <div class="empty">No court bookings on this day.</div>
    <?php else: ?>
        <div class="rail">
            <?php foreach ($rentalList as $rentalRow):
                $isVoid = $rentalRow['StatusText'] === 'Cancelled';
                $canCancel = $rentalRow['StatusText'] === 'Confirmed' && strtotime($rentalRow['RentalDate'] . ' ' . $rentalRow['StartsAt']) > time();
            ?>
                <div class="slot <?= $isVoid ? 'slot--quiet' : '' ?>">
                    <span class="slot__time"><?= show_hour($rentalRow['StartsAt']) ?></span>
                    <div class="card <?= $isVoid ? 'card--void' : '' ?>">
                        <div>
                            <h4><?= safe_text($rentalRow['CourtName']) ?> &middot; <?= safe_text($rentalRow['FullName']) ?></h4>
                            <p><?= show_time($rentalRow['StartsAt']) ?> - <?= show_time($rentalRow['EndsAt']) ?> &middot;
                               <a class="link" href="<?= page_link('receipt.php?code=' . urlencode($rentalRow['RentalCode'])) ?>"><?= safe_text($rentalRow['RentalCode']) ?></a></p>
                            <p><?= safe_text($rentalRow['EmailAddress']) ?><?= $rentalRow['MobileNumber'] ? ' &middot; ' . safe_text($rentalRow['MobileNumber']) : '' ?></p>
                        </div>
                        <div class="card__side">
                            <b><?= show_money($rentalRow['AmountDue']) ?></b>
                            <span class="tag <?= $isVoid ? 'tag--bad' : ($rentalRow['StatusText'] === 'Confirmed' ? 'tag--good' : '') ?>"><?= $rentalRow['StatusText'] ?></span>
                            <?php if ($canCancel): ?>
                                <form method="post" action="<?= page_link('process/admin_rental_cancel_process.php') ?>"
                                      data-confirm="Cancel <?= safe_text($rentalRow['FullName']) ?>'s booking (<?= safe_text($rentalRow['CourtName']) ?>, <?= show_hour($rentalRow['StartsAt']) ?>)? Please tell the player.">
                                    <?= form_token_field() ?>
                                    <input type="hidden" name="rental" value="<?= (int) $rentalRow['RentalID'] ?>">
                                    <button class="link link--danger" type="submit">Cancel booking</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
