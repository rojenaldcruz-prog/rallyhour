<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$searchText  = read_text($_GET, 'search');
$chosenCity  = read_text($_GET, 'city');
$chosenSport = (int) read_text($_GET, 'sport');
$sortOrder   = read_text($_GET, 'sort');
if (!in_array($sortOrder, ['name', 'price', 'free'])) {
    $sortOrder = 'name';
}

$queryText = "SELECT DISTINCT City FROM Venue ORDER BY City";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$cityList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $cityList[] = $rowData['City'];
}

$queryText = "SELECT DISTINCT sp.SportID, sp.SportName
              FROM Sport sp JOIN Court c ON c.SportID = sp.SportID AND c.IsOpen = 1
              ORDER BY sp.SportName";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$sportList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $sportList[] = $rowData;
}

$whereParts  = [];
$queryValues = [];
if ($searchText !== '') {
    $searchPattern = like_pattern($searchText);
    $whereParts[] = "(v.VenueName LIKE ? OR v.StreetAddress LIKE ? OR v.City LIKE ?
                      OR EXISTS (SELECT 1 FROM Court cs WHERE cs.VenueID = v.VenueID AND cs.IsOpen = 1 AND cs.CourtName LIKE ?))";
    $queryValues[] = $searchPattern;
    $queryValues[] = $searchPattern;
    $queryValues[] = $searchPattern;
    $queryValues[] = $searchPattern;
}
if ($chosenCity !== '') {
    $whereParts[] = "v.City = ?";
    $queryValues[] = $chosenCity;
}
if ($chosenSport > 0) {
    $whereParts[] = "EXISTS (SELECT 1 FROM Court cp WHERE cp.VenueID = v.VenueID AND cp.IsOpen = 1 AND cp.SportID = ?)";
    $queryValues[] = $chosenSport;
}
$whereText = '';
if (count($whereParts) > 0) {
    $whereText = 'WHERE ' . implode(' AND ', $whereParts);
}

$orderText = 'ORDER BY v.VenueName';
if ($sortOrder === 'price') {
    $orderText = 'ORDER BY CASE WHEN MIN(c.RatePerHour) IS NULL THEN 1 ELSE 0 END, MIN(c.RatePerHour), v.VenueName';
}

$queryText = "SELECT v.VenueID, v.VenueName, v.StreetAddress, v.City, v.PhotoFile, v.OpensAt, v.ClosesAt,
                     COUNT(c.CourtID)   AS OpenCourts,
                     MIN(c.RatePerHour) AS LowestRate,
                     (SELECT STRING_AGG(sn.SportName, ', ') FROM
                         (SELECT DISTINCT s2.SportName FROM Court c2 JOIN Sport s2 ON s2.SportID = c2.SportID
                          WHERE c2.VenueID = v.VenueID AND c2.IsOpen = 1) sn) AS SportNames,
                     (SELECT COUNT(*) FROM GameSession g
                       WHERE g.VenueID = v.VenueID AND g.StatusTypeID = 4
                         AND (g.SessionDate > CAST(GETDATE() AS DATE)
                              OR (g.SessionDate = CAST(GETDATE() AS DATE) AND g.EndsAt > CAST(GETDATE() AS TIME)))) AS UpcomingGames,
                     (SELECT AVG(CAST(rv.Stars AS DECIMAL(4,2))) FROM VenueReview rv WHERE rv.VenueID = v.VenueID) AS AverageStars,
                     (SELECT COUNT(*) FROM VenueReview rv WHERE rv.VenueID = v.VenueID) AS ReviewCount
              FROM Venue v
              LEFT JOIN Court c ON c.VenueID = v.VenueID AND c.IsOpen = 1
              $whereText
              GROUP BY v.VenueID, v.VenueName, v.StreetAddress, v.City, v.PhotoFile, v.OpensAt, v.ClosesAt
              $orderText";
$queryResult = sqlsrv_query($dbConnection, $queryText, $queryValues);
if ($queryResult === false) { show_db_error(); }
$venueList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $venueList[] = $rowData;
}

$freeTimes = next_free_times($dbConnection, $venueList);

if ($sortOrder === 'free') {
    $sortedVenues = [];
    foreach ($venueList as $venueRecord) {
        $sortKey = '9999';
        if (isset($freeTimes[$venueRecord['VenueID']])) {
            $sortKey = $freeTimes[$venueRecord['VenueID']]['date'] . ' ' . $freeTimes[$venueRecord['VenueID']]['hour'];
        }
        $sortKey .= '|' . $venueRecord['VenueName'] . '|' . $venueRecord['VenueID'];
        $sortedVenues[$sortKey] = $venueRecord;
    }
    ksort($sortedVenues);
    $venueList = [];
    foreach ($sortedVenues as $venueRecord) {
        $venueList[] = $venueRecord;
    }
}

$currentAccount = signed_in_account();
$favoriteVenues = [];
if ($currentAccount !== null && $currentAccount['role'] === 'player') {
    $queryText = "SELECT VenueID FROM FavoriteVenue WHERE AccountID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $favoriteVenues[$rowData['VenueID']] = true;
    }
    $favoritesFirst = [];
    $otherVenues = [];
    foreach ($venueList as $venueRecord) {
        if (isset($favoriteVenues[$venueRecord['VenueID']])) {
            $favoritesFirst[] = $venueRecord;
        } else {
            $otherVenues[] = $venueRecord;
        }
    }
    $venueList = $favoritesFirst;
    foreach ($otherVenues as $venueRecord) {
        $venueList[] = $venueRecord;
    }
}
$backToList = 'courts.php';
if (($_SERVER['QUERY_STRING'] ?? '') !== '') {
    $backToList .= '?' . $_SERVER['QUERY_STRING'];
}

$nowTime = date('H:i:s');
$isFiltered = $searchText !== '' || $chosenCity !== '' || $chosenSport > 0;

$tabTitle = 'Find a court';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Find a court</h1>

    <form class="finder" method="get" action="<?= page_link('courts.php') ?>" role="search" data-auto-send>
        <label class="visually-hidden" for="search">Search</label>
        <input class="input finder__search" id="search" name="search" type="search" maxlength="100"
               placeholder="Venue, court, address or city" value="<?= safe_text($searchText) ?>">

        <label class="visually-hidden" for="city">City</label>
        <select class="select" id="city" name="city">
            <option value="">All cities</option>
            <?php foreach ($cityList as $cityName): ?>
                <option value="<?= safe_text($cityName) ?>" <?= $cityName === $chosenCity ? 'selected' : '' ?>><?= safe_text($cityName) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="visually-hidden" for="sport">Sport</label>
        <select class="select" id="sport" name="sport">
            <option value="0">All sports</option>
            <?php foreach ($sportList as $sportRow): ?>
                <option value="<?= (int) $sportRow['SportID'] ?>" <?= (int) $sportRow['SportID'] === $chosenSport ? 'selected' : '' ?>><?= safe_text($sportRow['SportName']) ?></option>
            <?php endforeach; ?>
        </select>

        <label class="visually-hidden" for="sort">Sort by</label>
        <select class="select" id="sort" name="sort">
            <option value="name"  <?= $sortOrder === 'name' ? 'selected' : '' ?>>Sort: A to Z</option>
            <option value="price" <?= $sortOrder === 'price' ? 'selected' : '' ?>>Sort: Lowest price</option>
            <option value="free"  <?= $sortOrder === 'free' ? 'selected' : '' ?>>Sort: Free soonest</option>
        </select>

        <button class="btn btn--accent" type="submit">Search</button>
    </form>

    <div class="finder__count">
        <p class="muted"><?= count($venueList) ?> venue<?= count($venueList) === 1 ? '' : 's' ?><?= $isFiltered ? ' found' : '' ?></p>
        <?php if ($isFiltered): ?>
            <a class="link" href="<?= page_link('courts.php') ?>">Clear filters</a>
        <?php endif; ?>
    </div>

    <?php if (count($venueList) === 0): ?>
        <div class="empty">
            <p>No venues match your search.</p>
            <p style="margin-top: 14px;"><a class="btn btn--ghost btn--sm" href="<?= page_link('courts.php') ?>">Show all venues</a></p>
        </div>
    <?php endif; ?>

    <div class="venue-list">
        <?php foreach ($venueList as $venueRecord):
            $isOpenNow = $nowTime >= $venueRecord['OpensAt'] && $nowTime < $venueRecord['ClosesAt'];
            $venueLink = page_link('court_venue.php?id=' . $venueRecord['VenueID']);
        ?>
            <article class="venue-row">
                <a class="venue-row__photo" href="<?= $venueLink ?>" tabindex="-1" aria-hidden="true">
                    <img src="<?= safe_text(photo_link($venueRecord['PhotoFile'])) ?>" alt="" loading="lazy">
                </a>

                <div class="venue-row__body">
                    <h2><a href="<?= $venueLink ?>"><?= safe_text($venueRecord['VenueName']) ?></a></h2>
                    <p class="muted"><?= safe_text($venueRecord['StreetAddress']) ?>, <?= safe_text($venueRecord['City']) ?></p>

                    <p class="venue-row__hours">
                        <span class="dot <?= $isOpenNow ? 'dot--on' : '' ?>" aria-hidden="true"></span>
                        <?= $isOpenNow ? 'Open now' : 'Closed now' ?>
                        <span class="muted">&middot; <?= show_hour($venueRecord['OpensAt']) ?> - <?= show_hour($venueRecord['ClosesAt']) ?> daily</span>
                    </p>

                    <div class="venue-row__tags">
                        <?php if (isset($freeTimes[$venueRecord['VenueID']])): ?>
                            <span class="tag tag--good"><?= safe_text(free_time_text($freeTimes[$venueRecord['VenueID']])) ?></span>
                        <?php elseif ((int) $venueRecord['OpenCourts'] > 0): ?>
                            <span class="tag tag--bad">Fully booked this week</span>
                        <?php endif; ?>
                        <span class="tag"><?= (int) $venueRecord['OpenCourts'] ?> court<?= (int) $venueRecord['OpenCourts'] === 1 ? '' : 's' ?></span>
                        <?php if ($venueRecord['SportNames']): ?>
                            <span class="tag"><?= safe_text($venueRecord['SportNames']) ?></span>
                        <?php endif; ?>
                        <?php if ((int) $venueRecord['ReviewCount'] > 0): ?>
                            <span class="tag tag--stars">&#9733; <?= number_format((float) $venueRecord['AverageStars'], 1) ?> (<?= (int) $venueRecord['ReviewCount'] ?>)</span>
                        <?php endif; ?>
                        <?php if ((int) $venueRecord['UpcomingGames'] > 0): ?>
                            <span class="tag tag--accent"><?= (int) $venueRecord['UpcomingGames'] ?> upcoming game<?= (int) $venueRecord['UpcomingGames'] === 1 ? '' : 's' ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="venue-row__side">
                    <?php if ($venueRecord['LowestRate'] !== null): ?>
                        <p class="venue-row__price"><?= show_money($venueRecord['LowestRate']) ?><small>/hr</small></p>
                        <p class="muted venue-row__from">starting price</p>
                    <?php else: ?>
                        <p class="muted">Courts coming soon</p>
                    <?php endif; ?>
                    <a class="btn btn--ink btn--sm" href="<?= $venueLink ?>">View venue</a>
                    <?php if ($currentAccount !== null && $currentAccount['role'] === 'player'):
                        $isFavorite = isset($favoriteVenues[$venueRecord['VenueID']]);
                    ?>
                        <form method="post" action="<?= page_link('process/favorite_toggle_process.php') ?>">
                            <?= form_token_field() ?>
                            <input type="hidden" name="venue" value="<?= (int) $venueRecord['VenueID'] ?>">
                            <input type="hidden" name="back" value="<?= safe_text($backToList) ?>">
                            <button class="heart <?= $isFavorite ? 'is-on' : '' ?>" type="submit" aria-pressed="<?= $isFavorite ? 'true' : 'false' ?>"
                                    title="<?= $isFavorite ? 'Remove from favourites' : 'Add to favourites' ?>"><span aria-hidden="true"><?= $isFavorite ? '&#9829;' : '&#9825;' ?></span> <?= $isFavorite ? 'Saved' : 'Save' ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
