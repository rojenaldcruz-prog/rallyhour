<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$currentAccount = signed_in_account();
$todayDate = date('Y-m-d');

$searchText = read_text($_GET, 'search');
$sportId    = (int) read_text($_GET, 'sport');
$levelWanted = read_text($_GET, 'level');
if (!in_array($levelWanted, ['beginner', 'intermediate', 'advanced'])) {
    $levelWanted = '';
}
$viewMode = read_text($_GET, 'view');
if ($viewMode !== 'venue') {
    $viewMode = 'date';
}
$lastStart = date('Y-m-d', strtotime('+8 weeks'));
$weekStart = read_text($_GET, 'from');
if (!is_real_date($weekStart) || $weekStart < $todayDate || $weekStart > $lastStart) {
    $weekStart = $todayDate;
}
$weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 days'));

$queryText = "SELECT g.SessionID, g.SessionTitle, g.LevelRequired, g.SessionDate, g.StartsAt, g.EndsAt, g.FeePerSpot, g.SpotLimit,
                     v.VenueID, v.VenueName, v.City, sp.SportName,
                     (SELECT COALESCE(SUM(su.SpotsTaken), 0) FROM SessionSignup su
                       WHERE su.SessionID = g.SessionID AND su.StatusTypeID = 5) AS SpotsFilled
              FROM GameSession g
              JOIN Venue v  ON v.VenueID = g.VenueID
              JOIN Sport sp ON sp.SportID = g.SportID
              WHERE g.StatusTypeID = 4
                AND g.SessionDate BETWEEN ? AND ?
                AND (g.SessionDate > CAST(GETDATE() AS DATE)
                     OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt > CAST(GETDATE() AS TIME)))";
$queryValues = [$weekStart, $weekEnd];

if ($searchText !== '') {
    $queryText .= " AND (g.SessionTitle LIKE ? OR v.VenueName LIKE ? OR v.City LIKE ?)";
    $queryValues[] = like_pattern($searchText);
    $queryValues[] = like_pattern($searchText);
    $queryValues[] = like_pattern($searchText);
}
if ($sportId > 0) {
    $queryText .= " AND g.SportID = ?";
    $queryValues[] = $sportId;
}
if ($levelWanted !== '') {
    $queryText .= " AND (g.LevelRequired = ? OR g.LevelRequired = 'all')";
    $queryValues[] = $levelWanted;
}
if ($viewMode === 'venue') {
    $queryText .= " ORDER BY v.VenueName, g.SessionDate, g.StartsAt";
} else {
    $queryText .= " ORDER BY g.SessionDate, g.StartsAt, v.VenueName";
}
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) { show_db_error(); }

$gameList = [];
$gamesByDay = [];
$gamesByVenue = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $rowData['SpotsLeft'] = max(0, (int) $rowData['SpotLimit'] - (int) $rowData['SpotsFilled']);
    $gameList[] = $rowData;
    $gamesByDay[$rowData['SessionDate']][] = $rowData;
    $gamesByVenue[$rowData['VenueID']][] = $rowData;
}

$joinedGames = [];
$waitingGames = [];
if ($currentAccount !== null && $currentAccount['role'] === 'player') {
    $queryText = "SELECT SessionID FROM SessionSignup WHERE AccountID = ? AND StatusTypeID = 5";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $joinedGames[$rowData['SessionID']] = true;
    }
    $queryText = "SELECT SessionID FROM Waitlist WHERE AccountID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $waitingGames[$rowData['SessionID']] = true;
    }
}

$queryText = "SELECT SportID, SportName FROM Sport ORDER BY SportName";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$sportList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $sportList[] = $rowData;
}

function games_link($fromDate, $view, $searchText, $sportId, $levelWanted)
{
    $link = 'games.php?from=' . $fromDate . '&view=' . $view;
    if ($searchText !== '') {
        $link .= '&search=' . urlencode($searchText);
    }
    if ($sportId > 0) {
        $link .= '&sport=' . $sportId;
    }
    if ($levelWanted !== '') {
        $link .= '&level=' . $levelWanted;
    }
    return $link;
}
$previousWeek = date('Y-m-d', strtotime($weekStart . ' -7 days'));
if ($previousWeek < $todayDate) {
    $previousWeek = $todayDate;
}
$nextWeek = date('Y-m-d', strtotime($weekStart . ' +7 days'));

$tabTitle = 'Games';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Open games</h1>
    <p class="page-lead">Join a game on your own or with friends. Pay at the venue. When a game is full, join the waitlist and you get the next free spot.</p>

    <form class="finder finder--games" method="get" action="<?= page_link('games.php') ?>" data-auto-send>
        <input type="hidden" name="from" value="<?= safe_text($weekStart) ?>">
        <label class="visually-hidden" for="search">Search</label>
        <input class="input" type="search" id="search" name="search" value="<?= safe_text($searchText) ?>" placeholder="Game, venue or city">
        <label class="visually-hidden" for="sport">Sport</label>
        <select class="select" id="sport" name="sport">
            <option value="0">All sports</option>
            <?php foreach ($sportList as $sportRow): ?>
                <option value="<?= (int) $sportRow['SportID'] ?>" <?= $sportId === (int) $sportRow['SportID'] ? 'selected' : '' ?>><?= safe_text($sportRow['SportName']) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="level">Level</label>
        <select class="select" id="level" name="level">
            <option value="">Any level</option>
            <?php foreach (['beginner', 'intermediate', 'advanced'] as $levelName): ?>
                <option value="<?= $levelName ?>" <?= $levelWanted === $levelName ? 'selected' : '' ?>><?= level_label($levelName) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="visually-hidden" for="view">Show</label>
        <select class="select" id="view" name="view">
            <option value="date" <?= $viewMode === 'date' ? 'selected' : '' ?>>By day</option>
            <option value="venue" <?= $viewMode === 'venue' ? 'selected' : '' ?>>By venue</option>
        </select>
        <button class="btn btn--ink" type="submit">Search</button>
    </form>

    <div class="week-nav">
        <?php if ($weekStart > $todayDate): ?>
            <a class="btn btn--ghost btn--sm" href="<?= page_link(games_link($previousWeek, $viewMode, $searchText, $sportId, $levelWanted)) ?>">&larr; Earlier</a>
        <?php else: ?>
            <span class="btn btn--ghost btn--sm" aria-disabled="true" style="opacity: .4;">&larr; Earlier</span>
        <?php endif; ?>
        <p class="week-nav__title">
            <?= safe_text(show_date($weekStart, 'M j')) ?> - <?= safe_text(show_date($weekEnd, 'M j')) ?>
            <span class="muted">&middot; <?= count($gameList) ?> game<?= count($gameList) === 1 ? '' : 's' ?></span>
        </p>
        <?php if ($nextWeek <= $lastStart): ?>
            <a class="btn btn--ghost btn--sm" href="<?= page_link(games_link($nextWeek, $viewMode, $searchText, $sportId, $levelWanted)) ?>">Later &rarr;</a>
        <?php endif; ?>
    </div>

    <?php
    function game_slot($game, $joinedGames, $waitingGames, $showDay)
    {
        ?>
        <div class="slot">
            <span class="slot__time"><?= show_hour($game['StartsAt']) ?></span>
            <a class="card" href="<?= page_link('game.php?id=' . $game['SessionID']) ?>">
                <div>
                    <h4><?= safe_text($game['SessionTitle']) ?></h4>
                    <p>
                        <?php if ($showDay): ?><?= safe_text(show_date($game['SessionDate'])) ?>, <?php else: ?><?= safe_text($game['VenueName']) ?>, <?php endif; ?>
                        <?= safe_text(level_label($game['LevelRequired'])) ?> <?= safe_text($game['SportName']) ?>, until <?= show_time($game['EndsAt']) ?>
                    </p>
                </div>
                <div class="card__side">
                    <b><?= show_money($game['FeePerSpot']) ?></b>
                    <?php if (isset($joinedGames[$game['SessionID']])): ?>
                        <span class="tag tag--good">You're in</span>
                    <?php elseif (isset($waitingGames[$game['SessionID']])): ?>
                        <span class="tag tag--accent">On the waitlist</span>
                    <?php elseif ($game['SpotsLeft'] === 0): ?>
                        <small class="is-low">Full, join the waitlist</small>
                    <?php elseif ($game['SpotsLeft'] <= 3): ?>
                        <small class="is-low"><?= $game['SpotsLeft'] ?> spot<?= $game['SpotsLeft'] === 1 ? '' : 's' ?> left</small>
                    <?php else: ?>
                        <small><?= $game['SpotsLeft'] ?> spots left</small>
                    <?php endif; ?>
                </div>
            </a>
        </div>
        <?php
    }
    ?>

    <?php if ($viewMode === 'date'): ?>
        <div class="rail rail--days games-week">
            <?php for ($dayNumber = 0; $dayNumber < 7; $dayNumber++):
                $dayDate = date('Y-m-d', strtotime($weekStart . ' +' . $dayNumber . ' days'));
                $dayName = show_date($dayDate, 'l, F j');
                if ($dayDate === $todayDate) {
                    $dayName = 'Today, ' . show_date($dayDate, 'F j');
                }
            ?>
                <p class="rail__day"><?= safe_text($dayName) ?></p>
                <?php if (empty($gamesByDay[$dayDate])): ?>
                    <div class="slot slot--quiet"><p class="rail__empty">No games<?= ($searchText !== '' || $sportId > 0 || $levelWanted !== '') ? ' that match' : '' ?>.</p></div>
                <?php else: ?>
                    <?php foreach ($gamesByDay[$dayDate] as $game) { game_slot($game, $joinedGames, $waitingGames, false); } ?>
                <?php endif; ?>
            <?php endfor; ?>
        </div>
    <?php else: ?>
        <?php if (count($gamesByVenue) === 0): ?>
            <div class="empty">No games this week<?= ($searchText !== '' || $sportId > 0 || $levelWanted !== '') ? ' that match your search' : '' ?>. Try the next week.</div>
        <?php endif; ?>
        <?php foreach ($gamesByVenue as $venueGames): ?>
            <section class="games-venue">
                <div class="section__head">
                    <h2 class="games-venue__name"><?= safe_text($venueGames[0]['VenueName']) ?> <span class="muted"><?= safe_text($venueGames[0]['City']) ?></span></h2>
                    <a class="link" href="<?= page_link('court_venue.php?id=' . $venueGames[0]['VenueID']) ?>">Venue details</a>
                </div>
                <div class="rail">
                    <?php foreach ($venueGames as $game) { game_slot($game, $joinedGames, $waitingGames, true); } ?>
                </div>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
