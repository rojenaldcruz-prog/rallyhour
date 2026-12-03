<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueId = (int) read_text($_GET, 'id');

$queryText = "SELECT VenueID, VenueName, StreetAddress, City, About, ContactNumber, PhotoFile, OpensAt, ClosesAt
              FROM Venue WHERE VenueID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$venueRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

if (!$venueRecord) {
    http_response_code(404);
    $tabTitle = 'Venue not found';
    require __DIR__ . '/partials/header.php';
    echo '<div class="wrap"><div class="empty" style="margin-top: 40px;"><p>We could not find that venue.</p>'
       . '<p style="margin-top: 14px;"><a class="btn btn--ghost btn--sm" href="' . page_link('courts.php') . '">See all venues</a></p></div></div>';
    require __DIR__ . '/partials/footer.php';
    exit();
}

$queryText = "SELECT c.CourtID, c.CourtName, c.RatePerHour, sp.SportName
              FROM Court c JOIN Sport sp ON sp.SportID = c.SportID
              WHERE c.VenueID = ? AND c.IsOpen = 1
              ORDER BY c.CourtName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$courtList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $courtList[] = $rowData;
}

$freeTimes = next_free_times($dbConnection, [$venueRecord]);

$queryText = "SELECT TOP 6 g.SessionID, g.SessionTitle, g.LevelRequired, g.SessionDate, g.StartsAt, g.EndsAt,
                     g.FeePerSpot, g.SpotLimit, sp.SportName,
                     (SELECT COALESCE(SUM(su.SpotsTaken), 0) FROM SessionSignup su
                       WHERE su.SessionID = g.SessionID AND su.StatusTypeID = 5) AS SpotsFilled
              FROM GameSession g
              JOIN Sport sp ON sp.SportID = g.SportID
              WHERE g.VenueID = ? AND g.StatusTypeID = 4
                AND (g.SessionDate > CAST(GETDATE() AS DATE)
                     OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt > CAST(GETDATE() AS TIME)))
              ORDER BY g.SessionDate, g.StartsAt";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$gameList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $rowData['SpotsLeft'] = max(0, (int) $rowData['SpotLimit'] - (int) $rowData['SpotsFilled']);
    $gameList[] = $rowData;
}

$nowTime = date('H:i:s');
$isOpenNow = $nowTime >= $venueRecord['OpensAt'] && $nowTime < $venueRecord['ClosesAt'];

$callNumber = '';
$contactText = (string) $venueRecord['ContactNumber'];
for ($i = 0; $i < strlen($contactText); $i++) {
    if (ctype_digit($contactText[$i]) || ($contactText[$i] === '+' && $callNumber === '')) {
        $callNumber .= $contactText[$i];
    }
}

$currentAccount = signed_in_account();
$isPlayer = $currentAccount !== null && $currentAccount['role'] === 'player';
$isFavorite = false;
if ($isPlayer) {
    $queryText = "SELECT COUNT(*) AS Saved FROM FavoriteVenue WHERE AccountID = ? AND VenueID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id'], $venueId]);
    if ($queryResult === false) { show_db_error(); }
    $savedRow = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    $isFavorite = (int) $savedRow['Saved'] > 0;
}

$queryText = "SELECT rv.AccountID, rv.Stars, rv.Comment, rv.ReviewedOn, a.FullName
              FROM VenueReview rv JOIN Account a ON a.AccountID = rv.AccountID
              WHERE rv.VenueID = ?
              ORDER BY rv.ReviewedOn DESC, rv.ReviewID DESC";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$reviewList = [];
$starTotal = 0;
$myReview = null;
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $reviewList[] = $rowData;
    $starTotal += (int) $rowData['Stars'];
    if ($isPlayer && (int) $rowData['AccountID'] === $currentAccount['id']) {
        $myReview = $rowData;
    }
}
$averageStars = 0;
if (count($reviewList) > 0) {
    $averageStars = round($starTotal / count($reviewList), 1);
}
$canReview = $isPlayer && has_played_at($dbConnection, $currentAccount['id'], $venueId);

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];
$starsValue   = (int) ($formValues['stars'] ?? ($myReview ? $myReview['Stars'] : 0));
$commentValue = $formValues['comment'] ?? ($myReview ? (string) $myReview['Comment'] : '');
$showReviewForm = $canReview && (!$myReview || read_text($_GET, 'review') === 'edit' || count($formErrors) > 0);

$tabTitle = $venueRecord['VenueName'];
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <nav class="crumbs" aria-label="You are here">
        <a href="<?= page_link('courts.php') ?>">Courts</a> <span aria-hidden="true">/</span> <span aria-current="page"><?= safe_text($venueRecord['VenueName']) ?></span>
    </nav>

    <section class="venue-top">
        <div class="venue-top__photo">
            <img src="<?= safe_text(photo_link($venueRecord['PhotoFile'])) ?>" alt="<?= safe_text($venueRecord['VenueName']) ?>">
        </div>
        <div class="venue-top__info">
            <h1 class="page-title"><?= safe_text($venueRecord['VenueName']) ?></h1>
            <?php if ($venueRecord['About']): ?>
                <p class="page-lead"><?= nl2br(safe_text($venueRecord['About'])) ?></p>
            <?php endif; ?>

            <dl class="facts">
                <div><dt>Address</dt><dd><?= safe_text($venueRecord['StreetAddress']) ?>, <?= safe_text($venueRecord['City']) ?></dd></div>
                <div>
                    <dt>Hours</dt>
                    <dd>
                        <span class="dot <?= $isOpenNow ? 'dot--on' : '' ?>" aria-hidden="true"></span>
                        <?= $isOpenNow ? 'Open now' : 'Closed now' ?> &middot; <?= show_hour($venueRecord['OpensAt']) ?> - <?= show_hour($venueRecord['ClosesAt']) ?> daily
                    </dd>
                </div>
                <?php if ($venueRecord['ContactNumber']): ?>
                    <div><dt>Contact</dt><dd><a class="link" href="tel:<?= safe_text($callNumber) ?>"><?= safe_text($venueRecord['ContactNumber']) ?></a></dd></div>
                <?php endif; ?>
            </dl>

            <div class="venue-top__book">
                <?php if (count($courtList) > 0): ?>
                    <a class="btn btn--accent" href="<?= page_link('reserve.php?venue=' . $venueId) ?>">Book a court</a>
                    <?php if (isset($freeTimes[$venueId])): ?>
                        <span class="tag tag--good"><?= safe_text(free_time_text($freeTimes[$venueId])) ?></span>
                    <?php else: ?>
                        <span class="tag tag--bad">Fully booked this week</span>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="muted">This venue has not added its courts yet.</p>
                <?php endif; ?>
                <?php if ($isPlayer): ?>
                    <form method="post" action="<?= page_link('process/favorite_toggle_process.php') ?>">
                        <?= form_token_field() ?>
                        <input type="hidden" name="venue" value="<?= (int) $venueId ?>">
                        <input type="hidden" name="back" value="court_venue.php?id=<?= (int) $venueId ?>">
                        <button class="heart <?= $isFavorite ? 'is-on' : '' ?>" type="submit" aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
                                title="<?= $isFavorite ? 'Remove from favourites' : 'Add to favourites' ?>"><span aria-hidden="true"><?= $isFavorite ? '&#9829;' : '&#9825;' ?></span> <?= $isFavorite ? 'Saved' : 'Save' ?></button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if (count($courtList) > 0): ?>
        <section class="section">
            <div class="section__head"><h2>Courts</h2></div>
            <div class="court-chips">
                <?php foreach ($courtList as $courtRecord): ?>
                    <div class="court-chip">
                        <b><?= safe_text($courtRecord['CourtName']) ?></b>
                        <span class="muted"><?= safe_text($courtRecord['SportName']) ?></span>
                        <span class="court-chip__price"><?= show_money($courtRecord['RatePerHour']) ?><small>/hr</small></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="section">
        <div class="section__head">
            <h2>Upcoming games here</h2>
            <a class="link" href="<?= page_link('games.php?search=' . urlencode($venueRecord['VenueName'])) ?>">All games here</a>
        </div>
        <?php if (count($gameList) === 0): ?>
            <div class="empty">No games scheduled here yet.</div>
        <?php else: ?>
            <div class="rail rail--days">
                <?php foreach ($gameList as $gameIndex => $game): ?>
                    <?php if ($gameIndex === 0 || $game['SessionDate'] !== $gameList[$gameIndex - 1]['SessionDate']): ?>
                        <p class="rail__day"><?= safe_text(show_date($game['SessionDate'], 'l, F j')) ?></p>
                    <?php endif; ?>
                    <div class="slot">
                        <span class="slot__time"><?= show_hour($game['StartsAt']) ?></span>
                        <a class="card" href="<?= page_link('game.php?id=' . $game['SessionID']) ?>">
                            <div>
                                <h4><?= safe_text($game['SessionTitle']) ?></h4>
                                <p><?= safe_text(level_label($game['LevelRequired'])) ?> <?= safe_text($game['SportName']) ?>, until <?= show_time($game['EndsAt']) ?></p>
                            </div>
                            <div class="card__side">
                                <b><?= show_money($game['FeePerSpot']) ?></b>
                                <?php if ($game['SpotsLeft'] === 0): ?>
                                    <small class="is-low">Full, join the waitlist</small>
                                <?php elseif ($game['SpotsLeft'] <= 3): ?>
                                    <small class="is-low"><?= $game['SpotsLeft'] ?> spot<?= $game['SpotsLeft'] === 1 ? '' : 's' ?> left</small>
                                <?php else: ?>
                                    <small><?= $game['SpotsLeft'] ?> spots left</small>
                                <?php endif; ?>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <section class="section" id="reviews">
        <div class="section__head">
            <h2>Reviews</h2>
            <?php if (count($reviewList) > 0): ?>
                <p class="review-average"><span class="stars" aria-hidden="true"><?= star_text(round($averageStars)) ?></span> <b><?= number_format($averageStars, 1) ?></b> <span class="muted">from <?= count($reviewList) ?> player<?= count($reviewList) === 1 ? '' : 's' ?></span></p>
            <?php endif; ?>
        </div>

        <?php if ($showReviewForm): ?>
            <form class="panel review-form" method="post" action="<?= page_link('process/review_save_process.php') ?>">
                <?= form_token_field() ?>
                <input type="hidden" name="venue" value="<?= (int) $venueId ?>">
                <h3><?= $myReview ? 'Change your review' : 'You played here. How was it?' ?></h3>
                <fieldset class="star-pick">
                    <legend class="visually-hidden">Stars</legend>
                    <div class="choices">
                        <?php for ($starNumber = 5; $starNumber >= 1; $starNumber--): ?>
                            <label class="choice"><input type="radio" name="stars" value="<?= $starNumber ?>" <?= $starsValue === $starNumber ? 'checked' : '' ?>><span><?= star_text($starNumber) ?></span></label>
                        <?php endfor; ?>
                    </div>
                </fieldset>
                <?= error_text($formErrors, 'stars') ?>
                <div class="field">
                    <label for="comment">Comment <span class="muted">(optional)</span></label>
                    <textarea class="textarea <?= isset($formErrors['comment']) ? 'has-error' : '' ?>" id="comment" name="comment" maxlength="500" placeholder="Courts, lights, parking, staff..."><?= safe_text($commentValue) ?></textarea>
                    <?= error_text($formErrors, 'comment') ?>
                </div>
                <div class="form-actions">
                    <button class="btn btn--accent" type="submit"><?= $myReview ? 'Save review' : 'Post review' ?></button>
                    <?php if ($myReview): ?>
                        <a class="btn btn--ghost" href="<?= page_link('court_venue.php?id=' . $venueId) ?>#reviews">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        <?php elseif ($isPlayer && !$canReview): ?>
            <p class="muted review-note">You can review this venue after you play here (a court booking or a game).</p>
        <?php endif; ?>

        <?php if (count($reviewList) === 0): ?>
            <div class="empty">No reviews yet.</div>
        <?php else: ?>
            <div class="reviews">
                <?php foreach ($reviewList as $reviewRow):
                    $isMine = $myReview && (int) $reviewRow['AccountID'] === $currentAccount['id'];
                ?>
                    <article class="panel review <?= $isMine ? 'review--mine' : '' ?>">
                        <p class="stars" aria-label="<?= (int) $reviewRow['Stars'] ?> out of 5 stars"><?= star_text($reviewRow['Stars']) ?></p>
                        <?php if ($reviewRow['Comment']): ?>
                            <p><?= nl2br(safe_text($reviewRow['Comment'])) ?></p>
                        <?php endif; ?>
                        <p class="muted review__by"><?= safe_text($reviewRow['FullName']) ?> &middot; <?= safe_text(show_date($reviewRow['ReviewedOn'], 'M j, Y')) ?></p>
                        <?php if ($isMine && !$showReviewForm): ?>
                            <div class="review__actions">
                                <a class="link" href="<?= page_link('court_venue.php?id=' . $venueId . '&review=edit') ?>#reviews">Change</a>
                                <form method="post" action="<?= page_link('process/review_delete_process.php') ?>" data-confirm="Delete your review?">
                                    <?= form_token_field() ?>
                                    <input type="hidden" name="venue" value="<?= (int) $venueId ?>">
                                    <button class="link link--danger" type="submit">Delete</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>

