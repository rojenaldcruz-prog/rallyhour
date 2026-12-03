<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

must_be('player');
$currentAccount = signed_in_account();
$todayDate = date('Y-m-d');
$nowTime   = date('H:i:s');

$chosenType = read_text($_GET, 'type');
if ($chosenType !== 'courts' && $chosenType !== 'games') {
    $chosenType = 'all';
}

$courtPart = "SELECT 'court' AS Kind, r.RentalCode AS ReceiptCode, r.RentalDate AS DayDate, r.StartsAt, r.EndsAt, r.AmountDue,
                     v.VenueName, CAST(c.CourtName AS NVARCHAR(100)) AS Detail, r.StatusTypeID AS StatusID, CAST(0 AS TINYINT) AS GameStatusID
              FROM CourtRental r
              JOIN Court c ON c.CourtID = r.CourtID
              JOIN Venue v ON v.VenueID = c.VenueID
              WHERE r.AccountID = ?
                AND (r.StatusTypeID IN (2, 3) OR r.RentalDate < ? OR (r.RentalDate = ? AND r.EndsAt <= ?))";
$gamePart = "SELECT 'game' AS Kind, su.SignupCode AS ReceiptCode, g.SessionDate AS DayDate, g.StartsAt, g.EndsAt, su.AmountDue,
                    v.VenueName, g.SessionTitle AS Detail, su.StatusTypeID AS StatusID, g.StatusTypeID AS GameStatusID
             FROM SessionSignup su
             JOIN GameSession g ON g.SessionID = su.SessionID
             JOIN Venue v       ON v.VenueID = g.VenueID
             WHERE su.AccountID = ?
               AND (su.StatusTypeID = 6 OR g.StatusTypeID IN (2, 3) OR g.SessionDate < ? OR (g.SessionDate = ? AND g.EndsAt <= ?))";
$partValues = [$currentAccount['id'], $todayDate, $todayDate, $nowTime];

if ($chosenType === 'courts') {
    $queryText = $courtPart;
    $queryValues = $partValues;
} elseif ($chosenType === 'games') {
    $queryText = $gamePart;
    $queryValues = $partValues;
} else {
    $queryText = $courtPart . " UNION ALL " . $gamePart;
    $queryValues = array_merge($partValues, $partValues);
}
$queryText .= " ORDER BY DayDate DESC, StartsAt DESC";

$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) { show_db_error(); }

$historyByMonth = [];
$playedCount = 0;
$spentTotal = 0;
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    if ($rowData['Kind'] === 'court') {
        $rowData['StatusText'] = rental_status_text($rowData['StatusID'], $rowData['DayDate'], $rowData['EndsAt']);
    } else {
        $rowData['StatusText'] = signup_status_text($rowData['StatusID'], $rowData['GameStatusID'], $rowData['DayDate'], $rowData['EndsAt']);
    }
    if ($rowData['StatusText'] === 'Completed' || $rowData['StatusText'] === 'Played') {
        $playedCount++;
        $spentTotal += (float) $rowData['AmountDue'];
    }
    $historyByMonth[substr($rowData['DayDate'], 0, 7)][] = $rowData;
}

$tabTitle = 'History';
$navActive = 'my_schedule.php';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">My schedule</h1>
    <nav class="subnav" aria-label="My pages">
        <a href="<?= page_link('my_schedule.php') ?>">Coming up</a>
        <a class="is-here" href="<?= page_link('my_history.php') ?>">History</a>
        <a href="<?= page_link('my_favorites.php') ?>">Favourite venues</a>
    </nav>

    <div class="history-bar">
        <nav class="tabs tabs--inline" aria-label="Show">
            <a class="<?= $chosenType === 'all' ? 'is-on' : '' ?>" href="<?= page_link('my_history.php') ?>">All</a>
            <a class="<?= $chosenType === 'courts' ? 'is-on' : '' ?>" href="<?= page_link('my_history.php?type=courts') ?>">Courts</a>
            <a class="<?= $chosenType === 'games' ? 'is-on' : '' ?>" href="<?= page_link('my_history.php?type=games') ?>">Open games</a>
        </nav>
        <p class="muted"><?= $playedCount ?> played &middot; <?= show_money($spentTotal) ?> paid at venues</p>
    </div>

    <?php if (count($historyByMonth) === 0): ?>
        <div class="empty">Nothing here yet. Past bookings and games show up here after they end.</div>
    <?php endif; ?>

    <?php foreach ($historyByMonth as $monthKey => $monthRows): ?>
        <section class="history-month">
            <h2 class="sub-title"><?= safe_text(show_date($monthKey . '-01', 'F Y')) ?></h2>
            <div class="panel history-list">
                <?php foreach ($monthRows as $historyRow):
                    $isVoid = $historyRow['StatusText'] === 'Cancelled' || $historyRow['StatusText'] === 'Left' || $historyRow['StatusText'] === 'Cancelled by venue';
                ?>
                    <a class="history-row <?= $isVoid ? 'is-void' : '' ?>" href="<?= page_link('receipt.php?code=' . urlencode($historyRow['ReceiptCode'])) ?>">
                        <span class="history-row__date"><b><?= show_date($historyRow['DayDate'], 'j') ?></b><?= show_date($historyRow['DayDate'], 'D') ?></span>
                        <div class="history-row__body">
                            <b><?= safe_text($historyRow['Detail']) ?> &middot; <?= safe_text($historyRow['VenueName']) ?></b>
                            <p class="muted"><?= $historyRow['Kind'] === 'court' ? 'Court booking' : 'Open game' ?>, <?= show_time($historyRow['StartsAt']) ?> - <?= show_time($historyRow['EndsAt']) ?></p>
                        </div>
                        <span class="tag <?= $isVoid ? 'tag--bad' : '' ?>"><?= safe_text($historyRow['StatusText']) ?></span>
                        <span class="history-row__amount"><?= show_money($historyRow['AmountDue']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
