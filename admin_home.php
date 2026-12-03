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

$queryText = "SELECT DayDate, COUNT(*) AS ItemCount FROM (
                  SELECT r.RentalDate AS DayDate FROM CourtRental r JOIN Court c ON c.CourtID = r.CourtID
                  WHERE c.VenueID = ? AND r.StatusTypeID IN (1, 3) AND r.RentalDate BETWEEN ? AND ?
                  UNION ALL
                  SELECT g.SessionDate FROM GameSession g
                  WHERE g.VenueID = ? AND g.StatusTypeID IN (4, 3) AND g.SessionDate BETWEEN ? AND ?
              ) AS DayItems
              GROUP BY DayDate";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $stripStart, $stripEnd, $venueId, $stripStart, $stripEnd]);
if ($queryResult === false) { show_db_error(); }
$countsByDay = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $countsByDay[$rowData['DayDate']] = (int) $rowData['ItemCount'];
}

$queryText = "SELECT c.CourtID, 'rental' AS Kind, r.StartsAt, r.EndsAt, a.FullName AS Label, r.RentalCode AS LinkKey, r.AmountDue AS Amount
              FROM CourtRental r
              JOIN Court c   ON c.CourtID = r.CourtID
              JOIN Account a ON a.AccountID = r.AccountID
              WHERE c.VenueID = ? AND r.RentalDate = ? AND r.StatusTypeID IN (1, 3)
              UNION ALL
              SELECT c.CourtID, 'closure', cl.StartsAt, cl.EndsAt, cl.Reason, '', 0
              FROM CourtClosure cl JOIN Court c ON c.CourtID = cl.CourtID
              WHERE c.VenueID = ? AND cl.ClosureDate = ?
              UNION ALL
              SELECT gc.CourtID, 'game', g.StartsAt, g.EndsAt, g.SessionTitle, CAST(g.SessionID AS VARCHAR(30)),
                     (SELECT COALESCE(SUM(su.AmountDue), 0) FROM SessionSignup su WHERE su.SessionID = g.SessionID AND su.StatusTypeID = 5)
              FROM GameSession g JOIN GameSessionCourt gc ON gc.SessionID = g.SessionID
              WHERE g.VenueID = ? AND g.SessionDate = ? AND g.StatusTypeID IN (4, 3)
              ORDER BY StartsAt";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId, $chosenDay, $venueId, $chosenDay, $venueId, $chosenDay]);
if ($queryResult === false) { show_db_error(); }
$itemsByCourt = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $itemsByCourt[$rowData['CourtID']][] = $rowData;
}

$queryText = "SELECT
                (SELECT COUNT(*) FROM CourtRental r JOIN Court c ON c.CourtID = r.CourtID
                  WHERE c.VenueID = ? AND r.RentalDate = ? AND r.StatusTypeID IN (1, 3)) AS RentalCount,
                (SELECT COALESCE(SUM(r.AmountDue), 0) FROM CourtRental r JOIN Court c ON c.CourtID = r.CourtID
                  WHERE c.VenueID = ? AND r.RentalDate = ? AND r.StatusTypeID IN (1, 3)) AS RentalMoney,
                (SELECT COUNT(*) FROM GameSession g WHERE g.VenueID = ? AND g.SessionDate = ? AND g.StatusTypeID IN (4, 3)) AS GameCount,
                (SELECT COALESCE(SUM(su.SpotsTaken), 0) FROM SessionSignup su JOIN GameSession g ON g.SessionID = su.SessionID
                  WHERE g.VenueID = ? AND g.SessionDate = ? AND g.StatusTypeID IN (4, 3) AND su.StatusTypeID = 5) AS PlayerCount,
                (SELECT COALESCE(SUM(su.AmountDue), 0) FROM SessionSignup su JOIN GameSession g ON g.SessionID = su.SessionID
                  WHERE g.VenueID = ? AND g.SessionDate = ? AND g.StatusTypeID IN (4, 3) AND su.StatusTypeID = 5) AS GameMoney";
$queryValues = [$venueId, $chosenDay, $venueId, $chosenDay, $venueId, $chosenDay, $venueId, $chosenDay, $venueId, $chosenDay];
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) { show_db_error(); }
$dayTotals = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$courtList = venue_court_list($dbConnection, $venueId, false);
$nowStamp = time();

$dayTitle = show_date($chosenDay, 'l, F j');
if ($chosenDay === $todayDate) {
    $dayTitle = 'Today, ' . show_date($chosenDay, 'F j');
}

$tabTitle = 'Today at ' . $venueRecord['VenueName'];
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <div class="admin-head">
        <div>
            <h1 class="page-title"><?= safe_text($venueRecord['VenueName']) ?></h1>
            <p class="page-lead">Open <?= show_hour($venueRecord['OpensAt']) ?> - <?= show_hour($venueRecord['ClosesAt']) ?>. Everything on one day, court by court.</p>
        </div>
        <div class="form-actions">
            <a class="btn btn--accent btn--sm" href="<?= page_link('admin_game_form.php?day=' . $chosenDay) ?>">New game</a>
            <a class="btn btn--ghost btn--sm" href="<?= page_link('admin_closures.php?day=' . $chosenDay) ?>">Close hours</a>
        </div>
    </div>

    <?php show_day_links('admin_home.php?day=', $chosenDay, $stripStart, 14, $countsByDay, 'on'); ?>
    <?php
    $jumpPage = 'admin_home.php';
    $jumpKeep = [];
    $jumpMin = $earliestDay;
    $jumpMax = $latestDay;
    require __DIR__ . '/partials/day_jump.php';
    ?>

    <h2 class="sub-title"><?= safe_text($dayTitle) ?></h2>
    <div class="overview overview--four">
        <div class="counter"><b><?= (int) $dayTotals['RentalCount'] ?></b><span>court booking<?= (int) $dayTotals['RentalCount'] === 1 ? '' : 's' ?></span></div>
        <div class="counter"><b><?= (int) $dayTotals['GameCount'] ?></b><span>game<?= (int) $dayTotals['GameCount'] === 1 ? '' : 's' ?></span></div>
        <div class="counter"><b><?= (int) $dayTotals['PlayerCount'] ?></b><span>players in games</span></div>
        <div class="counter"><b><?= show_money((float) $dayTotals['RentalMoney'] + (float) $dayTotals['GameMoney']) ?></b><span>to collect</span></div>
    </div>

    <?php if (count($courtList) === 0): ?>
        <div class="empty">You have no courts yet. <a class="link" href="<?= page_link('admin_courts.php') ?>">Add your first court</a></div>
    <?php endif; ?>

    <div class="court-rails">
        <?php foreach ($courtList as $courtRecord):
            $courtItems = $itemsByCourt[$courtRecord['CourtID']] ?? [];
            if (!$courtRecord['IsOpen'] && count($courtItems) === 0) {
                continue;
            }
            $freeFrom = $venueRecord['OpensAt'];
        ?>
            <section class="court-rail">
                <h3><?= safe_text($courtRecord['CourtName']) ?> <span class="muted"><?= safe_text($courtRecord['SportName']) ?><?= $courtRecord['IsOpen'] ? '' : ', closed' ?></span></h3>
                <div class="rail rail--compact">
                    <?php foreach ($courtItems as $courtItem): ?>
                        <?php if ($courtItem['StartsAt'] > $freeFrom): ?>
                            <p class="gap">Free <?= show_hour($freeFrom) ?> - <?= show_hour($courtItem['StartsAt']) ?></p>
                        <?php endif; ?>
                        <?php
                        $isPast = strtotime($chosenDay . ' ' . $courtItem['EndsAt']) <= $nowStamp;
                        $itemLink = '';
                        if ($courtItem['Kind'] === 'rental') {
                            $itemLink = page_link('receipt.php?code=' . urlencode($courtItem['LinkKey']));
                        } elseif ($courtItem['Kind'] === 'game') {
                            $itemLink = page_link('game.php?id=' . $courtItem['LinkKey']);
                        } else {
                            $itemLink = page_link('admin_closures.php?day=' . $chosenDay);
                        }
                        ?>
                        <div class="slot">
                            <span class="slot__time"><?= show_hour($courtItem['StartsAt']) ?></span>
                            <a class="hour-card hour-card--<?= $courtItem['Kind'] ?> <?= $isPast ? 'is-past' : '' ?>" href="<?= $itemLink ?>">
                                <b><?= $courtItem['Kind'] === 'rental' ? 'Booked' : ($courtItem['Kind'] === 'game' ? 'Game' : 'Closed') ?>: <?= safe_text($courtItem['Label']) ?></b>
                                <span><?= show_time($courtItem['StartsAt']) ?> - <?= show_time($courtItem['EndsAt']) ?><?= (float) $courtItem['Amount'] > 0 ? ' &middot; ' . show_money($courtItem['Amount']) : '' ?></span>
                            </a>
                        </div>
                        <?php
                        if ($courtItem['EndsAt'] > $freeFrom) {
                            $freeFrom = $courtItem['EndsAt'];
                        }
                        ?>
                    <?php endforeach; ?>
                    <?php if ($freeFrom < $venueRecord['ClosesAt']): ?>
                        <p class="gap"><?= count($courtItems) === 0 ? 'Free all day' : 'Free ' . show_hour($freeFrom) . ' - ' . show_hour($venueRecord['ClosesAt']) ?></p>
                    <?php endif; ?>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
