<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];

$showWhich = read_text($_GET, 'show');
if ($showWhich !== 'past' && $showWhich !== 'cancelled') {
    $showWhich = 'upcoming';
}
$hasEnded = "(g.SessionDate < CAST(GETDATE() AS DATE) OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt <= CAST(GETDATE() AS TIME)))";
if ($showWhich === 'upcoming') {
    $whereText = "g.StatusTypeID = 4 AND NOT $hasEnded";
    $orderText = "ORDER BY g.SessionDate, g.StartsAt";
} elseif ($showWhich === 'past') {
    $whereText = "(g.StatusTypeID = 3 OR (g.StatusTypeID = 4 AND $hasEnded))";
    $orderText = "ORDER BY g.SessionDate DESC, g.StartsAt DESC";
} else {
    $whereText = "g.StatusTypeID = 2";
    $orderText = "ORDER BY g.SessionDate DESC, g.StartsAt DESC";
}

$queryText = "SELECT g.SessionID, g.SessionTitle, g.LevelRequired, g.SessionDate, g.StartsAt, g.EndsAt, g.FeePerSpot, g.SpotLimit,
                     sp.SportName,
                     (SELECT STRING_AGG(c.CourtName, ', ') FROM GameSessionCourt gc JOIN Court c ON c.CourtID = gc.CourtID
                       WHERE gc.SessionID = g.SessionID) AS CourtNames,
                     (SELECT COALESCE(SUM(su.SpotsTaken), 0) FROM SessionSignup su
                       WHERE su.SessionID = g.SessionID AND su.StatusTypeID = 5) AS SpotsFilled,
                     (SELECT COUNT(*) FROM Waitlist w WHERE w.SessionID = g.SessionID) AS Waiting
              FROM GameSession g
              JOIN Sport sp ON sp.SportID = g.SportID
              WHERE g.VenueID = ? AND $whereText
              $orderText";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$gameList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $gameList[] = $rowData;
}

$queryText = "SELECT
                SUM(CASE WHEN g.StatusTypeID = 4 AND NOT $hasEnded THEN 1 ELSE 0 END) AS UpcomingCount,
                SUM(CASE WHEN g.StatusTypeID = 3 OR (g.StatusTypeID = 4 AND $hasEnded) THEN 1 ELSE 0 END) AS PastCount,
                SUM(CASE WHEN g.StatusTypeID = 2 THEN 1 ELSE 0 END) AS CancelledCount
              FROM GameSession g WHERE g.VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$listCounts = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$tabTitle = 'Games';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <div class="admin-head">
        <div>
            <h1 class="page-title">Games</h1>
            <p class="page-lead">Open games at <?= safe_text($venueRecord['VenueName']) ?>. Players join from the Games page.</p>
        </div>
        <a class="btn btn--accent btn--sm" href="<?= page_link('admin_game_form.php') ?>">New game</a>
    </div>

    <nav class="tabs" aria-label="Show">
        <a class="<?= $showWhich === 'upcoming' ? 'is-on' : '' ?>" href="<?= page_link('admin_games.php') ?>">Upcoming <span><?= (int) $listCounts['UpcomingCount'] ?></span></a>
        <a class="<?= $showWhich === 'past' ? 'is-on' : '' ?>" href="<?= page_link('admin_games.php?show=past') ?>">Past <span><?= (int) $listCounts['PastCount'] ?></span></a>
        <a class="<?= $showWhich === 'cancelled' ? 'is-on' : '' ?>" href="<?= page_link('admin_games.php?show=cancelled') ?>">Cancelled <span><?= (int) $listCounts['CancelledCount'] ?></span></a>
    </nav>

    <?php if (count($gameList) === 0): ?>
        <div class="empty">No <?= $showWhich ?> games.<?= $showWhich === 'upcoming' ? ' <a class="link" href="' . page_link('admin_game_form.php') . '">Plan one</a>' : '' ?></div>
    <?php else: ?>
        <div class="rail rail--days">
            <?php foreach ($gameList as $rowNumber => $game):
                $isFull = (int) $game['SpotsFilled'] >= (int) $game['SpotLimit'];
                $hasStarted = strtotime($game['SessionDate'] . ' ' . $game['StartsAt']) <= time();
            ?>
                <?php if ($rowNumber === 0 || $game['SessionDate'] !== $gameList[$rowNumber - 1]['SessionDate']): ?>
                    <p class="rail__day"><?= safe_text(show_date($game['SessionDate'], 'l, F j')) ?></p>
                <?php endif; ?>
                <div class="slot <?= $showWhich !== 'upcoming' ? 'slot--quiet' : '' ?>">
                    <span class="slot__time"><?= show_hour($game['StartsAt']) ?></span>
                    <div class="card admin-game">
                        <div>
                            <h4><?= safe_text($game['SessionTitle']) ?></h4>
                            <p><?= show_time($game['StartsAt']) ?> - <?= show_time($game['EndsAt']) ?> &middot; <?= safe_text($game['CourtNames'] ?? 'no courts') ?> &middot; <?= safe_text(level_label($game['LevelRequired'])) ?> <?= safe_text($game['SportName']) ?> &middot; <?= show_money($game['FeePerSpot']) ?>/spot</p>
                            <div class="admin-game__actions">
                                <a class="link" href="<?= page_link('game.php?id=' . $game['SessionID']) ?>">Players</a>
                                <?php if ($showWhich === 'upcoming' && !$hasStarted): ?>
                                    <a class="link" href="<?= page_link('admin_game_form.php?id=' . $game['SessionID']) ?>">Edit</a>
                                <?php endif; ?>
                                <a class="link" href="<?= page_link('admin_game_form.php?copy=' . $game['SessionID']) ?>">Copy to next week</a>
                                <?php if ($showWhich === 'upcoming' && !$hasStarted): ?>
                                    <form method="post" action="<?= page_link('process/admin_game_cancel_process.php') ?>"
                                          data-confirm="Cancel <?= safe_text($game['SessionTitle']) ?> on <?= safe_text(show_date($game['SessionDate'], 'M j')) ?>? The <?= (int) $game['SpotsFilled'] ?> players will see it as cancelled.">
                                        <?= form_token_field() ?>
                                        <input type="hidden" name="session" value="<?= (int) $game['SessionID'] ?>">
                                        <button class="link link--danger" type="submit">Cancel game</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="card__side">
                            <b><?= (int) $game['SpotsFilled'] ?> / <?= (int) $game['SpotLimit'] ?></b>
                            <?php if ($showWhich === 'cancelled'): ?>
                                <span class="tag tag--bad">Cancelled</span>
                            <?php elseif ($isFull): ?>
                                <small class="is-low">Full<?= (int) $game['Waiting'] > 0 ? ', ' . (int) $game['Waiting'] . ' waiting' : '' ?></small>
                            <?php else: ?>
                                <small>spots taken</small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
