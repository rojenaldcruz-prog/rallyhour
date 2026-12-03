<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

must_be('player');
$currentAccount = signed_in_account();

$queryText = "SELECT v.VenueID, v.VenueName, v.StreetAddress, v.City, v.PhotoFile, v.OpensAt, v.ClosesAt, f.SavedOn,
                     (SELECT MIN(c.RatePerHour) FROM Court c WHERE c.VenueID = v.VenueID AND c.IsOpen = 1) AS LowestRate,
                     (SELECT COUNT(*) FROM GameSession g
                       WHERE g.VenueID = v.VenueID AND g.StatusTypeID = 4
                         AND (g.SessionDate > CAST(GETDATE() AS DATE)
                              OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt > CAST(GETDATE() AS TIME)))) AS UpcomingGames
              FROM FavoriteVenue f
              JOIN Venue v ON v.VenueID = f.VenueID
              WHERE f.AccountID = ?
              ORDER BY f.SavedOn DESC, v.VenueName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$venueList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $venueList[] = $rowData;
}

$freeTimes = next_free_times($dbConnection, $venueList);

$tabTitle = 'Favourite venues';
$navActive = 'my_schedule.php';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">My schedule</h1>
    <nav class="subnav" aria-label="My pages">
        <a href="<?= page_link('my_schedule.php') ?>">Coming up</a>
        <a href="<?= page_link('my_history.php') ?>">History</a>
        <a class="is-here" href="<?= page_link('my_favorites.php') ?>">Favourite venues</a>
    </nav>

    <?php if (count($venueList) === 0): ?>
        <div class="empty">
            <p>No favourites yet. Tap the heart on a venue to keep it here and see it first on Find a court.</p>
            <p style="margin-top: 14px;"><a class="btn btn--ghost btn--sm" href="<?= page_link('courts.php') ?>">Find a court</a></p>
        </div>
    <?php endif; ?>

    <div class="venue-list">
        <?php foreach ($venueList as $venueRecord):
            $venueLink = page_link('court_venue.php?id=' . $venueRecord['VenueID']);
        ?>
            <article class="venue-row">
                <a class="venue-row__photo" href="<?= $venueLink ?>" tabindex="-1" aria-hidden="true">
                    <img src="<?= safe_text(photo_link($venueRecord['PhotoFile'])) ?>" alt="" loading="lazy">
                </a>
                <div class="venue-row__body">
                    <h2><a href="<?= $venueLink ?>"><?= safe_text($venueRecord['VenueName']) ?></a></h2>
                    <p class="muted"><?= safe_text($venueRecord['StreetAddress']) ?>, <?= safe_text($venueRecord['City']) ?> &middot; <?= show_hour($venueRecord['OpensAt']) ?> - <?= show_hour($venueRecord['ClosesAt']) ?></p>
                    <div class="venue-row__tags" style="margin-top: 10px;">
                        <?php if (isset($freeTimes[$venueRecord['VenueID']])): ?>
                            <span class="tag tag--good"><?= safe_text(free_time_text($freeTimes[$venueRecord['VenueID']])) ?></span>
                        <?php elseif ($venueRecord['LowestRate'] !== null): ?>
                            <span class="tag tag--bad">Fully booked this week</span>
                        <?php endif; ?>
                        <?php if ((int) $venueRecord['UpcomingGames'] > 0): ?>
                            <a class="tag tag--accent" href="<?= page_link('games.php?search=' . urlencode($venueRecord['VenueName'])) ?>"><?= (int) $venueRecord['UpcomingGames'] ?> upcoming game<?= (int) $venueRecord['UpcomingGames'] === 1 ? '' : 's' ?></a>
                        <?php endif; ?>
                        <span class="tag">Saved <?= safe_text(show_date($venueRecord['SavedOn'], 'M j')) ?></span>
                    </div>
                </div>
                <div class="venue-row__side">
                    <?php if ($venueRecord['LowestRate'] !== null): ?>
                        <p class="venue-row__price"><?= show_money($venueRecord['LowestRate']) ?><small>/hr</small></p>
                        <a class="btn btn--accent btn--sm" href="<?= page_link('reserve.php?venue=' . $venueRecord['VenueID']) ?>">Book a court</a>
                    <?php endif; ?>
                    <form method="post" action="<?= page_link('process/favorite_toggle_process.php') ?>">
                        <?= form_token_field() ?>
                        <input type="hidden" name="venue" value="<?= (int) $venueRecord['VenueID'] ?>">
                        <input type="hidden" name="back" value="my_favorites.php">
                        <button class="heart is-on" type="submit" aria-pressed="true" title="Remove from favourites"><span aria-hidden="true">&#9829;</span> Saved</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
