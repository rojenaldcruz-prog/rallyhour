<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

must_be('player');
$currentAccount = signed_in_account();
$todayDate = date('Y-m-d');
$nowTime   = date('H:i:s');

$queryText = "SELECT r.RentalCode, r.RentalDate, r.StartsAt, r.EndsAt, r.AmountDue,
                     c.CourtName, sp.SportName, v.VenueName
              FROM CourtRental r
              JOIN Court c  ON c.CourtID = r.CourtID
              JOIN Sport sp ON sp.SportID = c.SportID
              JOIN Venue v  ON v.VenueID = c.VenueID
              WHERE r.AccountID = ? AND r.StatusTypeID = 1
                AND (r.RentalDate > ? OR (r.RentalDate = ? AND r.EndsAt > ?))
              ORDER BY r.RentalDate, r.StartsAt";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $todayDate, $todayDate, $nowTime]);
if ($queryResult === false) { show_db_error(); }
$rentalList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $rentalList[] = $rowData;
}

$queryText = "SELECT su.SignupCode, su.SpotsTaken, su.AmountDue,
                     g.SessionID, g.SessionTitle, g.SessionDate, g.StartsAt, g.EndsAt, g.StatusTypeID AS GameStatusID,
                     sp.SportName, v.VenueName
              FROM SessionSignup su
              JOIN GameSession g ON g.SessionID = su.SessionID
              JOIN Sport sp      ON sp.SportID = g.SportID
              JOIN Venue v       ON v.VenueID = g.VenueID
              WHERE su.AccountID = ? AND su.StatusTypeID = 5 AND g.StatusTypeID IN (4, 2)
                AND (g.SessionDate > ? OR (g.SessionDate = ? AND g.EndsAt > ?))
              ORDER BY g.SessionDate, g.StartsAt";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $todayDate, $todayDate, $nowTime]);
if ($queryResult === false) { show_db_error(); }
$gameList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $gameList[] = $rowData;
}

$queryText = "SELECT g.SessionID, g.SessionTitle, g.SessionDate, g.StartsAt, g.EndsAt, v.VenueName,
                     (SELECT COUNT(*) FROM Waitlist w2
                       WHERE w2.SessionID = w.SessionID
                         AND (w2.QueuedOn < w.QueuedOn OR (w2.QueuedOn = w.QueuedOn AND w2.WaitlistID < w.WaitlistID))) + 1 AS PlaceInLine
              FROM Waitlist w
              JOIN GameSession g ON g.SessionID = w.SessionID
              JOIN Venue v       ON v.VenueID = g.VenueID
              WHERE w.AccountID = ? AND g.StatusTypeID = 4
                AND (g.SessionDate > ? OR (g.SessionDate = ? AND g.StartsAt > ?))
              ORDER BY g.SessionDate, g.StartsAt";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $todayDate, $todayDate, $nowTime]);
if ($queryResult === false) { show_db_error(); }
$waitingList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $waitingList[] = $rowData;
}

$toPay = 0;
foreach ($rentalList as $rentalRow) {
    $toPay += (float) $rentalRow['AmountDue'];
}
$activeGames = 0;
foreach ($gameList as $gameRow) {
    if ((int) $gameRow['GameStatusID'] === 4) {
        $toPay += (float) $gameRow['AmountDue'];
        $activeGames++;
    }
}

$nextUp = null;
if (count($rentalList) > 0) {
    $nextUp = ['kind' => 'court', 'row' => $rentalList[0], 'when' => $rentalList[0]['RentalDate'] . ' ' . $rentalList[0]['StartsAt']];
}
foreach ($gameList as $gameRow) {
    if ((int) $gameRow['GameStatusID'] !== 4) {
        continue;
    }
    $gameWhen = $gameRow['SessionDate'] . ' ' . $gameRow['StartsAt'];
    if ($nextUp === null || $gameWhen < $nextUp['when']) {
        $nextUp = ['kind' => 'game', 'row' => $gameRow, 'when' => $gameWhen];
    }
    break;
}

$chosenTab = read_text($_GET, 'tab');
if ($chosenTab !== 'courts' && $chosenTab !== 'games') {
    $chosenTab = 'courts';
    if ($nextUp !== null && $nextUp['kind'] === 'game') {
        $chosenTab = 'games';
    }
}

function agenda_day($dayDate, $todayDate)
{
    if ($dayDate === $todayDate) {
        return 'Today';
    }
    if ($dayDate === date('Y-m-d', strtotime($todayDate . ' +1 day'))) {
        return 'Tomorrow';
    }
    return show_date($dayDate, 'l, F j');
}

$tabTitle = 'My schedule';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">My schedule</h1>
    <nav class="subnav" aria-label="My pages">
        <a class="is-here" href="<?= page_link('my_schedule.php') ?>">Coming up</a>
        <a href="<?= page_link('my_history.php') ?>">History</a>
        <a href="<?= page_link('my_favorites.php') ?>">Favourite venues</a>
    </nav>

    <div class="overview">
        <div class="panel next-up">
            <p class="muted">Next up</p>
            <?php if ($nextUp === null): ?>
                <h2>Nothing booked yet</h2>
                <div class="form-actions">
                    <a class="btn btn--accent btn--sm" href="<?= page_link('courts.php') ?>">Book a court</a>
                    <a class="btn btn--ghost btn--sm" href="<?= page_link('games.php') ?>">Find a game</a>
                </div>
            <?php elseif ($nextUp['kind'] === 'court'): ?>
                <h2><?= safe_text($nextUp['row']['CourtName']) ?> at <?= safe_text($nextUp['row']['VenueName']) ?></h2>
                <p><?= safe_text(agenda_day($nextUp['row']['RentalDate'], $todayDate)) ?>, <?= show_time($nextUp['row']['StartsAt']) ?> - <?= show_time($nextUp['row']['EndsAt']) ?></p>
                <a class="link" href="<?= page_link('receipt.php?code=' . urlencode($nextUp['row']['RentalCode'])) ?>">Receipt</a>
            <?php else: ?>
                <h2><?= safe_text($nextUp['row']['SessionTitle']) ?> at <?= safe_text($nextUp['row']['VenueName']) ?></h2>
                <p><?= safe_text(agenda_day($nextUp['row']['SessionDate'], $todayDate)) ?>, <?= show_time($nextUp['row']['StartsAt']) ?> - <?= show_time($nextUp['row']['EndsAt']) ?></p>
                <a class="link" href="<?= page_link('game.php?id=' . $nextUp['row']['SessionID']) ?>">Open the game</a>
            <?php endif; ?>
        </div>
        <div class="counter"><b><?= count($rentalList) ?></b><span>court booking<?= count($rentalList) === 1 ? '' : 's' ?></span></div>
        <div class="counter"><b><?= $activeGames ?></b><span>game<?= $activeGames === 1 ? '' : 's' ?> joined</span></div>
        <div class="counter"><b><?= show_money($toPay) ?></b><span>to pay at the venues</span></div>
    </div>

    <nav class="tabs" aria-label="Show">
        <a class="<?= $chosenTab === 'courts' ? 'is-on' : '' ?>" href="<?= page_link('my_schedule.php?tab=courts') ?>">Courts <span><?= count($rentalList) ?></span></a>
        <a class="<?= $chosenTab === 'games' ? 'is-on' : '' ?>" href="<?= page_link('my_schedule.php?tab=games') ?>">Open games <span><?= count($gameList) + count($waitingList) ?></span></a>
    </nav>

    <?php if ($chosenTab === 'courts'): ?>
        <?php if (count($rentalList) === 0): ?>
            <div class="empty">No court bookings coming up. <a class="link" href="<?= page_link('courts.php') ?>">Find a court</a></div>
        <?php else: ?>
            <div class="rail rail--days">
                <?php foreach ($rentalList as $rowNumber => $rentalRow): ?>
                    <?php if ($rowNumber === 0 || $rentalRow['RentalDate'] !== $rentalList[$rowNumber - 1]['RentalDate']): ?>
                        <p class="rail__day"><?= safe_text(agenda_day($rentalRow['RentalDate'], $todayDate)) ?></p>
                    <?php endif; ?>
                    <div class="slot">
                        <span class="slot__time"><?= show_hour($rentalRow['StartsAt']) ?></span>
                        <a class="card" href="<?= page_link('receipt.php?code=' . urlencode($rentalRow['RentalCode'])) ?>">
                            <div>
                                <h4><?= safe_text($rentalRow['CourtName']) ?> &middot; <?= safe_text($rentalRow['VenueName']) ?></h4>
                                <p><?= safe_text($rentalRow['SportName']) ?>, <?= show_time($rentalRow['StartsAt']) ?> - <?= show_time($rentalRow['EndsAt']) ?> &middot; <?= safe_text($rentalRow['RentalCode']) ?></p>
                            </div>
                            <div class="card__side">
                                <b><?= show_money($rentalRow['AmountDue']) ?></b>
                                <small>Receipt</small>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <?php if (count($gameList) === 0 && count($waitingList) === 0): ?>
            <div class="empty">No games coming up. <a class="link" href="<?= page_link('games.php') ?>">Find a game</a></div>
        <?php endif; ?>

        <?php if (count($gameList) > 0): ?>
            <div class="rail rail--days">
                <?php foreach ($gameList as $rowNumber => $gameRow):
                    $isCancelled = (int) $gameRow['GameStatusID'] === 2;
                ?>
                    <?php if ($rowNumber === 0 || $gameRow['SessionDate'] !== $gameList[$rowNumber - 1]['SessionDate']): ?>
                        <p class="rail__day"><?= safe_text(agenda_day($gameRow['SessionDate'], $todayDate)) ?></p>
                    <?php endif; ?>
                    <div class="slot <?= $isCancelled ? 'slot--quiet' : '' ?>">
                        <span class="slot__time"><?= show_hour($gameRow['StartsAt']) ?></span>
                        <a class="card <?= $isCancelled ? 'card--void' : '' ?>" href="<?= page_link('game.php?id=' . $gameRow['SessionID']) ?>">
                            <div>
                                <h4><?= safe_text($gameRow['SessionTitle']) ?> &middot; <?= safe_text($gameRow['VenueName']) ?></h4>
                                <p><?= safe_text($gameRow['SportName']) ?>, <?= show_time($gameRow['StartsAt']) ?> - <?= show_time($gameRow['EndsAt']) ?> &middot; <?= (int) $gameRow['SpotsTaken'] ?> spot<?= (int) $gameRow['SpotsTaken'] === 1 ? '' : 's' ?></p>
                            </div>
                            <div class="card__side">
                                <?php if ($isCancelled): ?>
                                    <span class="tag tag--bad">Cancelled by venue</span>
                                <?php else: ?>
                                    <b><?= show_money($gameRow['AmountDue']) ?></b>
                                    <small>Open the game</small>
                                <?php endif; ?>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if (count($waitingList) > 0): ?>
            <h2 class="sub-title">Waiting for a spot</h2>
            <div class="wait-cards">
                <?php foreach ($waitingList as $waitingRow): ?>
                    <a class="panel wait-card" href="<?= page_link('game.php?id=' . $waitingRow['SessionID']) ?>">
                        <span class="wait-card__place">#<?= (int) $waitingRow['PlaceInLine'] ?></span>
                        <div>
                            <b><?= safe_text($waitingRow['SessionTitle']) ?></b>
                            <p class="muted"><?= safe_text($waitingRow['VenueName']) ?>, <?= safe_text(show_date($waitingRow['SessionDate'])) ?>, <?= show_time($waitingRow['StartsAt']) ?></p>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
            <p class="field-help">When a spot frees up, the first person in line gets it automatically and the game moves up into your list.</p>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
