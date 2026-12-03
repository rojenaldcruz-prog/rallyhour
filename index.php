<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$todayDate    = date('Y-m-d');
$tomorrowDate = date('Y-m-d', strtotime('+1 day'));

$queryText = "SELECT TOP 4 g.SessionID, g.SessionTitle, g.LevelRequired, g.SessionDate, g.StartsAt, g.FeePerSpot, g.SpotLimit,
                     v.VenueName,
                     (SELECT COALESCE(SUM(su.SpotsTaken), 0) FROM SessionSignup su
                       WHERE su.SessionID = g.SessionID AND su.StatusTypeID = 5) AS SpotsFilled
              FROM GameSession g
              JOIN Venue v ON v.VenueID = g.VenueID
              WHERE g.StatusTypeID = 4
                AND (g.SessionDate > CAST(GETDATE() AS DATE)
                     OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt > CAST(GETDATE() AS TIME)))
              ORDER BY g.SessionDate, g.StartsAt, g.SessionTitle";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$gameList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $rowData['SpotsLeft'] = max(0, (int) $rowData['SpotLimit'] - (int) $rowData['SpotsFilled']);

    $dayWord = show_date($rowData['SessionDate'], 'D');
    if ($rowData['SessionDate'] === $todayDate) {
        $dayWord = 'Today';
    } elseif ($rowData['SessionDate'] === $tomorrowDate) {
        $dayWord = 'Tmrw';
    }
    $rowData['RailLabel'] = $dayWord . ' ' . show_hour($rowData['StartsAt']);
    $gameList[] = $rowData;
}

$queryText = "SELECT v.VenueID, v.VenueName, v.StreetAddress, v.City, v.PhotoFile, v.OpensAt, v.ClosesAt,
                     (SELECT COUNT(*) FROM Court c WHERE c.VenueID = v.VenueID AND c.IsOpen = 1)          AS OpenCourts,
                     (SELECT MIN(c.RatePerHour) FROM Court c WHERE c.VenueID = v.VenueID AND c.IsOpen = 1) AS LowestRate,
                     (SELECT AVG(CAST(rv.Stars AS DECIMAL(4,2))) FROM VenueReview rv WHERE rv.VenueID = v.VenueID) AS AverageStars
              FROM Venue v
              ORDER BY v.VenueName";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$venueList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $venueList[] = $rowData;
}

$freeTimes = next_free_times($dbConnection, $venueList);

$queryText = "SELECT TOP 4 rv.Stars, rv.Comment, a.FullName, v.VenueName
              FROM VenueReview rv
              JOIN Account a ON a.AccountID = rv.AccountID
              JOIN Venue v   ON v.VenueID = rv.VenueID
              WHERE rv.Comment IS NOT NULL AND rv.Comment <> ''
              ORDER BY rv.ReviewedOn DESC, rv.ReviewID DESC";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$reviewList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $reviewList[] = $rowData;
}

$tabTitle = '';
require __DIR__ . '/partials/header.php';
?>

<section class="hero">
    <div class="wrap hero__grid">
        <div>
            <h1>Your next rally<br><span>starts on the hour.</span></h1>
            <p>Book a court by the hour, or join an open game and play with whoever shows up. Pay at the venue.</p>
            <form class="quick-search" action="<?= page_link('courts.php') ?>" method="get" role="search">
                <label class="visually-hidden" for="quick-search">Venue or city</label>
                <input id="quick-search" type="search" name="search" placeholder="Venue or city, e.g. Bacoor">
                <button class="btn btn--accent btn--sm" type="submit">Find a court</button>
            </form>
        </div>

        <div class="next">
            <div class="next__head">
                <h2>Happening next</h2>
                <a class="link" href="<?= page_link('games.php') ?>">All games</a>
            </div>
            <div class="rail">
                <?php if (count($gameList) === 0): ?>
                    <div class="slot slot--quiet">
                        <span class="slot__time">Soon</span>
                        <p class="rail__empty">No games planned yet. Book a court instead.</p>
                    </div>
                <?php endif; ?>

                <?php foreach ($gameList as $game): ?>
                    <div class="slot">
                        <span class="slot__time"><?= safe_text($game['RailLabel']) ?></span>
                        <a class="card" href="<?= page_link('game.php?id=' . $game['SessionID']) ?>">
                            <div>
                                <h3><?= safe_text($game['SessionTitle']) ?></h3>
                                <p><?= safe_text($game['VenueName']) ?>, <?= safe_text(strtolower(level_label($game['LevelRequired']))) ?></p>
                            </div>
                            <div class="card__side">
                                <b><?= show_money($game['FeePerSpot']) ?></b>
                                <?php if ($game['SpotsLeft'] === 0): ?>
                                    <small class="is-low">Full, waitlist</small>
                                <?php elseif ($game['SpotsLeft'] <= 3): ?>
                                    <small class="is-low"><?= $game['SpotsLeft'] ?> left</small>
                                <?php else: ?>
                                    <small><?= $game['SpotsLeft'] ?> left</small>
                                <?php endif; ?>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="wrap">
        <div class="section__head">
            <h2>Courts near you</h2>
            <a class="link" href="<?= page_link('courts.php') ?>">All venues</a>
        </div>
        <div class="venues">
            <?php foreach ($venueList as $venueRecord): ?>
                <a class="venue" href="<?= page_link('court_venue.php?id=' . $venueRecord['VenueID']) ?>">
                    <img src="<?= safe_text(photo_link($venueRecord['PhotoFile'])) ?>" alt="<?= safe_text($venueRecord['VenueName']) ?>" loading="lazy">
                    <h3><?= safe_text($venueRecord['VenueName']) ?></h3>
                    <p>
                        <?= safe_text($venueRecord['StreetAddress']) ?>, <?= safe_text($venueRecord['City']) ?>.
                        <?php if ($venueRecord['LowestRate'] === null): ?>
                            No courts open yet.
                        <?php else: ?>
                            <?= (int) $venueRecord['OpenCourts'] ?> court<?= (int) $venueRecord['OpenCourts'] === 1 ? '' : 's' ?> from <?= show_money($venueRecord['LowestRate']) ?>/hr
                        <?php endif; ?>
                    </p>
                    <div class="venue__tags">
                        <?php if (isset($freeTimes[$venueRecord['VenueID']])): ?>
                            <span class="tag tag--good"><?= safe_text(free_time_text($freeTimes[$venueRecord['VenueID']])) ?></span>
                        <?php endif; ?>
                        <?php if ($venueRecord['AverageStars'] !== null): ?>
                            <span class="tag">&#9733; <?= number_format((float) $venueRecord['AverageStars'], 1) ?></span>
                        <?php endif; ?>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if (count($reviewList) > 0): ?>
<section class="section">
    <div class="wrap">
        <div class="section__head">
            <h2>What players say</h2>
        </div>
        <div class="quotes">
            <?php foreach ($reviewList as $reviewRow): ?>
                <figure class="quote">
                    <span class="stars" aria-label="<?= (int) $reviewRow['Stars'] ?> out of 5 stars"><?= star_text($reviewRow['Stars']) ?></span>
                    <blockquote>"<?= safe_text($reviewRow['Comment']) ?>"</blockquote>
                    <figcaption><?= safe_text($reviewRow['FullName']) ?> · <?= safe_text($reviewRow['VenueName']) ?></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php require __DIR__ . '/partials/footer.php'; ?>
