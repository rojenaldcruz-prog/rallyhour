<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

must_sign_in();
$currentAccount = signed_in_account();
$receiptCode = read_text($_GET, 'code');

if (substr($receiptCode, 0, 5) === 'RH-G-') {
    $queryText = "SELECT su.SignupID, su.SignupCode, su.SpotsTaken, su.AmountDue, su.StatusTypeID, su.SignedUpOn, su.AccountID,
                         g.SessionID, g.SessionTitle, g.SessionDate, g.StartsAt, g.EndsAt, g.LevelRequired, g.StatusTypeID AS GameStatusID,
                         sp.SportName, v.VenueName, v.StreetAddress, v.City, v.OwnerID,
                         a.FullName AS PlayerName, a.EmailAddress AS PlayerEmail
                  FROM SessionSignup su
                  JOIN GameSession g ON g.SessionID = su.SessionID
                  JOIN Sport sp      ON sp.SportID = g.SportID
                  JOIN Venue v       ON v.VenueID = g.VenueID
                  JOIN Account a     ON a.AccountID = su.AccountID
                  WHERE su.SignupCode = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$receiptCode]);
    if ($queryResult === false) { show_db_error(); }
    $signupRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

    $isMine = $signupRecord && (int) $signupRecord['AccountID'] === $currentAccount['id'];
    $isMyVenue = $signupRecord && (int) $signupRecord['OwnerID'] === $currentAccount['id'];
    if (!$isMine && !$isMyVenue) {
        http_response_code(404);
        $tabTitle = 'Receipt not found';
        require __DIR__ . '/partials/header.php';
        echo '<div class="wrap"><div class="empty" style="margin-top: 40px;">We could not find that receipt.</div></div>';
        require __DIR__ . '/partials/footer.php';
        exit();
    }

    $queryText = "SELECT GuestName FROM SignupGuest WHERE SignupID = ? ORDER BY GuestID";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$signupRecord['SignupID']]);
    if ($queryResult === false) { show_db_error(); }
    $guestNames = [];
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $guestNames[] = $rowData['GuestName'];
    }
    $statusText = signup_status_text($signupRecord['StatusTypeID'], $signupRecord['GameStatusID'], $signupRecord['SessionDate'], $signupRecord['EndsAt']);
    $isVoid = $statusText === 'Left' || $statusText === 'Cancelled by venue';
    $statusTag = 'tag--good';
    if ($isVoid) {
        $statusTag = 'tag--bad';
    } elseif ($statusText === 'Played') {
        $statusTag = '';
    }

    $tabTitle = 'Receipt ' . $signupRecord['SignupCode'];
    require __DIR__ . '/partials/header.php';
    ?>
    <div class="wrap">
        <h1 class="page-title">Receipt</h1>
        <div class="ticket <?= $isVoid ? 'ticket--void' : '' ?>">
            <div class="ticket__main">
                <p class="ticket__brand"><span class="logo"><i aria-hidden="true"></i>Rally Hour</span> &middot; Open game</p>
                <p class="ticket__venue"><?= safe_text($signupRecord['SessionTitle']) ?></p>
                <p class="muted"><?= safe_text($signupRecord['VenueName']) ?>, <?= safe_text($signupRecord['StreetAddress']) ?>, <?= safe_text($signupRecord['City']) ?></p>
                <dl class="ticket__facts">
                    <div><dt>Game</dt><dd><?= safe_text(level_label($signupRecord['LevelRequired'])) ?> <?= safe_text($signupRecord['SportName']) ?></dd></div>
                    <div><dt>Day</dt><dd><?= show_date($signupRecord['SessionDate'], 'l, F j, Y') ?></dd></div>
                    <div><dt>Time</dt><dd><?= show_time($signupRecord['StartsAt']) ?> - <?= show_time($signupRecord['EndsAt']) ?></dd></div>
                    <div><dt>Spots</dt><dd><?= (int) $signupRecord['SpotsTaken'] ?><?= count($guestNames) > 0 ? ' (' . safe_text($signupRecord['PlayerName']) . ', ' . safe_text(implode(', ', $guestNames)) . ')' : '' ?></dd></div>
                    <div><dt>Player</dt><dd><?= safe_text($signupRecord['PlayerName']) ?><br><span class="muted"><?= safe_text($signupRecord['PlayerEmail']) ?></span></dd></div>
                    <div><dt>Joined on</dt><dd><?= show_date($signupRecord['SignedUpOn'], 'M j, Y g:i A') ?></dd></div>
                </dl>
            </div>
            <div class="ticket__stub">
                <span class="tag <?= $statusTag ?>"><?= safe_text($statusText) ?></span>
                <p class="muted ticket__label">Code</p>
                <p class="ticket__code"><?= safe_text($signupRecord['SignupCode']) ?></p>
                <p class="muted ticket__label">Total</p>
                <p class="ticket__total"><?= show_money($signupRecord['AmountDue']) ?></p>
                <p class="muted ticket__note"><?= $isVoid ? 'Nothing to pay' : 'Pay at the venue' ?></p>
            </div>
        </div>
        <div class="ticket-actions no-print">
            <button class="btn btn--ghost" type="button" data-print>Print</button>
            <a class="btn btn--ink" href="<?= page_link('game.php?id=' . $signupRecord['SessionID']) ?>">Open the game</a>
        </div>
        <?php if ($isMine && $statusText === 'Joined'): ?>
            <p class="field-help ticket-help no-print">To leave the game, open it. You can leave until <?= GAME_LEAVE_HOURS ?> hours before the start.</p>
        <?php endif; ?>
    </div>
    <?php
    require __DIR__ . '/partials/footer.php';
    exit();
}

$queryText = "SELECT r.RentalID, r.RentalCode, r.RentalDate, r.StartsAt, r.EndsAt, r.AmountDue, r.StatusTypeID, r.BookedOn, r.AccountID,
                     c.CourtName, c.RatePerHour, sp.SportName,
                     v.VenueID, v.VenueName, v.StreetAddress, v.City, v.ContactNumber, v.OwnerID,
                     a.FullName AS PlayerName, a.EmailAddress AS PlayerEmail
              FROM CourtRental r
              JOIN Court c   ON c.CourtID = r.CourtID
              JOIN Sport sp  ON sp.SportID = c.SportID
              JOIN Venue v   ON v.VenueID = c.VenueID
              JOIN Account a ON a.AccountID = r.AccountID
              WHERE r.RentalCode = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$receiptCode]);
if ($queryResult === false) { show_db_error(); }
$rentalRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

$isMine = $rentalRecord && (int) $rentalRecord['AccountID'] === $currentAccount['id'];
$isMyVenue = $rentalRecord && (int) $rentalRecord['OwnerID'] === $currentAccount['id'];
if (!$isMine && !$isMyVenue) {
    http_response_code(404);
    $tabTitle = 'Receipt not found';
    require __DIR__ . '/partials/header.php';
    echo '<div class="wrap"><div class="empty" style="margin-top: 40px;">We could not find that receipt.</div></div>';
    require __DIR__ . '/partials/footer.php';
    exit();
}

$statusText = rental_status_text($rentalRecord['StatusTypeID'], $rentalRecord['RentalDate'], $rentalRecord['EndsAt']);
$hourCount = (int) substr($rentalRecord['EndsAt'], 0, 2) - (int) substr($rentalRecord['StartsAt'], 0, 2);
$startStamp = strtotime($rentalRecord['RentalDate'] . ' ' . $rentalRecord['StartsAt']);
$canCancel = $isMine && $statusText === 'Confirmed' && $startStamp - time() >= RENTAL_CANCEL_HOURS * 3600;
$tooLate   = $isMine && $statusText === 'Confirmed' && !$canCancel;

$statusTag = 'tag--good';
if ($statusText === 'Cancelled') {
    $statusTag = 'tag--bad';
} elseif ($statusText === 'Completed') {
    $statusTag = '';
}

$tabTitle = 'Receipt ' . $rentalRecord['RentalCode'];
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Receipt</h1>

    <div class="ticket <?= $statusText === 'Cancelled' ? 'ticket--void' : '' ?>">
        <div class="ticket__main">
            <p class="ticket__brand"><span class="logo"><i aria-hidden="true"></i>Rally Hour</span> &middot; Court booking</p>
            <p class="ticket__venue"><?= safe_text($rentalRecord['VenueName']) ?></p>
            <p class="muted"><?= safe_text($rentalRecord['StreetAddress']) ?>, <?= safe_text($rentalRecord['City']) ?></p>
            <dl class="ticket__facts">
                <div><dt>Court</dt><dd><?= safe_text($rentalRecord['CourtName']) ?> (<?= safe_text($rentalRecord['SportName']) ?>)</dd></div>
                <div><dt>Day</dt><dd><?= show_date($rentalRecord['RentalDate'], 'l, F j, Y') ?></dd></div>
                <div><dt>Time</dt><dd><?= show_time($rentalRecord['StartsAt']) ?> - <?= show_time($rentalRecord['EndsAt']) ?> (<?= $hourCount ?> hour<?= $hourCount === 1 ? '' : 's' ?>)</dd></div>
                <div><dt>Player</dt><dd><?= safe_text($rentalRecord['PlayerName']) ?><br><span class="muted"><?= safe_text($rentalRecord['PlayerEmail']) ?></span></dd></div>
                <div><dt>Booked on</dt><dd><?= show_date($rentalRecord['BookedOn'], 'M j, Y g:i A') ?></dd></div>
            </dl>
        </div>
        <div class="ticket__stub">
            <span class="tag <?= $statusTag ?>"><?= $statusText ?></span>
            <p class="muted ticket__label">Code</p>
            <p class="ticket__code"><?= safe_text($rentalRecord['RentalCode']) ?></p>
            <p class="muted ticket__label">Total</p>
            <p class="ticket__total"><?= show_money($rentalRecord['AmountDue']) ?></p>
            <p class="muted ticket__note"><?= $statusText === 'Cancelled' ? 'Cancelled, nothing to pay' : 'Pay at the venue' ?></p>
        </div>
    </div>

    <div class="ticket-actions no-print">
        <button class="btn btn--ghost" type="button" data-print>Print</button>
        <?php if ($canCancel): ?>
            <form method="post" action="<?= page_link('process/cancel_reserve_process.php') ?>"
                  data-confirm="Cancel this booking on <?= safe_text(show_date($rentalRecord['RentalDate'], 'M j')) ?> at <?= safe_text(show_time($rentalRecord['StartsAt'])) ?>?">
                <?= form_token_field() ?>
                <input type="hidden" name="code" value="<?= safe_text($rentalRecord['RentalCode']) ?>">
                <button class="btn btn--danger" type="submit">Cancel booking</button>
            </form>
        <?php endif; ?>
    </div>
    <?php if ($canCancel): ?>
        <p class="field-help ticket-help no-print">You can cancel until <?= RENTAL_CANCEL_HOURS ?> hours before the start.</p>
    <?php elseif ($tooLate): ?>
        <p class="field-help ticket-help no-print">It is less than <?= RENTAL_CANCEL_HOURS ?> hours to the start, so it can't be cancelled here. Please call the venue<?= $rentalRecord['ContactNumber'] ? ' at ' . safe_text($rentalRecord['ContactNumber']) : '' ?>.</p>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
