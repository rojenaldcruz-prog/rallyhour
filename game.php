<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$currentAccount = signed_in_account();
$isPlayer = $currentAccount !== null && $currentAccount['role'] === 'player';
$sessionId = (int) read_text($_GET, 'id');

$queryText = "SELECT g.SessionID, g.SessionTitle, g.Details, g.LevelRequired, g.SessionDate, g.StartsAt, g.EndsAt,
                     g.FeePerSpot, g.SpotLimit, g.StatusTypeID,
                     v.VenueID, v.VenueName, v.StreetAddress, v.City, v.PhotoFile, v.OwnerID, sp.SportName,
                     (SELECT STRING_AGG(c.CourtName, ', ') FROM GameSessionCourt gc JOIN Court c ON c.CourtID = gc.CourtID
                       WHERE gc.SessionID = g.SessionID) AS CourtNames
              FROM GameSession g
              JOIN Venue v  ON v.VenueID = g.VenueID
              JOIN Sport sp ON sp.SportID = g.SportID
              WHERE g.SessionID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
$game = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);

if (!$game) {
    http_response_code(404);
    $tabTitle = 'Game not found';
    require __DIR__ . '/partials/header.php';
    echo '<div class="wrap"><div class="empty" style="margin-top: 40px;">We could not find that game. <a class="link" href="' . page_link('games.php') . '">See all games</a></div></div>';
    require __DIR__ . '/partials/footer.php';
    exit();
}

$queryText = "SELECT su.SignupID, su.AccountID, su.SpotsTaken, a.FullName, a.PhotoFile, a.SkillLevel
              FROM SessionSignup su
              JOIN Account a ON a.AccountID = su.AccountID
              WHERE su.SessionID = ? AND su.StatusTypeID = 5
              ORDER BY su.SignedUpOn, su.SignupID";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
$playerList = [];
$spotsFilled = 0;
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $rowData['Guests'] = [];
    $playerList[$rowData['SignupID']] = $rowData;
    $spotsFilled += (int) $rowData['SpotsTaken'];
}
$queryText = "SELECT sg.SignupID, sg.GuestName
              FROM SignupGuest sg JOIN SessionSignup su ON su.SignupID = sg.SignupID
              WHERE su.SessionID = ? AND su.StatusTypeID = 5
              ORDER BY sg.GuestID";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $playerList[$rowData['SignupID']]['Guests'][] = $rowData['GuestName'];
}
$spotsLeft = max(0, (int) $game['SpotLimit'] - $spotsFilled);

$queryText = "SELECT w.AccountID, a.FullName FROM Waitlist w JOIN Account a ON a.AccountID = w.AccountID
              WHERE w.SessionID = ? ORDER BY w.QueuedOn, w.WaitlistID";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId]);
if ($queryResult === false) { show_db_error(); }
$waitList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $waitList[] = $rowData;
}

$mySignup = null;
$myWaitPosition = 0;
if ($isPlayer) {
    $queryText = "SELECT SignupID, SpotsTaken, AmountDue, SignupCode, StatusTypeID FROM SessionSignup WHERE SessionID = ? AND AccountID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sessionId, $currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    $mySignup = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if ($mySignup && (int) $mySignup['StatusTypeID'] !== 5) {
        $mySignup = null;
    }
    foreach ($waitList as $position => $waitingRow) {
        if ((int) $waitingRow['AccountID'] === $currentAccount['id']) {
            $myWaitPosition = $position + 1;
        }
    }
}

$startStamp = strtotime($game['SessionDate'] . ' ' . $game['StartsAt']);
$endStamp   = strtotime($game['SessionDate'] . ' ' . $game['EndsAt']);
$isCancelled = (int) $game['StatusTypeID'] === 2;
$isOver      = !$isCancelled && ((int) $game['StatusTypeID'] === 3 || $endStamp <= time());
$hasStarted  = $startStamp <= time();
$canLeave    = $mySignup && !$isCancelled && $startStamp - time() >= GAME_LEAVE_HOURS * 3600;
$isMyVenue   = $currentAccount !== null && (int) $game['OwnerID'] === $currentAccount['id'];

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];
$spotsWanted = (int) ($formValues['spots'] ?? 1);
$mostSpots = min(GAME_MAX_SPOTS, $spotsLeft);

function short_name($fullName)
{
    $nameParts = explode(' ', trim($fullName));
    $lastName = $nameParts[count($nameParts) - 1];
    if (count($nameParts) < 2 || !ctype_alpha(substr($lastName, 0, 1))) {
        return $fullName;
    }
    return $nameParts[0] . ' ' . mb_substr($nameParts[count($nameParts) - 1], 0, 1) . '.';
}

$tabTitle = $game['SessionTitle'];
$pageScript = 'js/game.js';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= page_link('games.php') ?>">Games</a> / <?= safe_text($game['SessionTitle']) ?></p>

    <div class="game">
        <div class="game__main">
            <h1 class="page-title"><?= safe_text($game['SessionTitle']) ?></h1>
            <div class="game__tags">
                <?php if ($isCancelled): ?>
                    <span class="tag tag--bad">Cancelled by the venue</span>
                <?php elseif ($isOver): ?>
                    <span class="tag">Finished</span>
                <?php elseif ($hasStarted): ?>
                    <span class="tag tag--accent">Playing now</span>
                <?php elseif ($spotsLeft === 0): ?>
                    <span class="tag tag--bad">Full</span>
                <?php else: ?>
                    <span class="tag tag--good"><?= $spotsLeft ?> of <?= (int) $game['SpotLimit'] ?> spots left</span>
                <?php endif; ?>
                <span class="tag"><?= safe_text(level_label($game['LevelRequired'])) ?></span>
                <span class="tag"><?= safe_text($game['SportName']) ?></span>
            </div>

            <div class="rail game__rail">
                <div class="slot">
                    <span class="slot__time"><?= show_hour($game['StartsAt']) ?></span>
                    <div class="card card--game">
                        <div>
                            <h4><?= safe_text(show_date($game['SessionDate'], 'l, F j')) ?></h4>
                            <p><?= show_time($game['StartsAt']) ?> - <?= show_time($game['EndsAt']) ?> &middot; <?= safe_text($game['CourtNames'] ?? '') ?></p>
                        </div>
                        <div class="card__side"><b><?= show_money($game['FeePerSpot']) ?></b><small>per spot, pay at the venue</small></div>
                    </div>
                </div>
                <div class="slot slot--quiet">
                    <span class="slot__time"><?= show_hour($game['EndsAt']) ?></span>
                    <p class="rail__empty">Game ends</p>
                </div>
            </div>

            <dl class="facts">
                <div><dt>Venue</dt><dd><a class="link" href="<?= page_link('court_venue.php?id=' . $game['VenueID']) ?>"><?= safe_text($game['VenueName']) ?></a></dd></div>
                <div><dt>Address</dt><dd><?= safe_text($game['StreetAddress']) ?>, <?= safe_text($game['City']) ?></dd></div>
                <?php if ($game['Details']): ?>
                    <div><dt>About</dt><dd><?= nl2br(safe_text($game['Details'])) ?></dd></div>
                <?php endif; ?>
            </dl>

            <section class="panel">
                <h2>Who's going <span class="muted">(<?= $spotsFilled ?> / <?= (int) $game['SpotLimit'] ?>)</span></h2>
                <?php if (count($playerList) === 0): ?>
                    <p class="muted">Nobody yet. Be the first!</p>
                <?php else: ?>
                    <ul class="roster">
                        <?php foreach ($playerList as $playerRow): ?>
                            <li class="roster__item">
                                <span class="face">
                                    <?php if ($playerRow['PhotoFile']): ?>
                                        <img src="<?= page_link($playerRow['PhotoFile']) ?>" alt="">
                                    <?php else: ?>
                                        <?= safe_text(mb_substr($playerRow['FullName'], 0, 1)) ?>
                                    <?php endif; ?>
                                </span>
                                <div>
                                    <b><?= safe_text($currentAccount === null ? short_name($playerRow['FullName']) : $playerRow['FullName']) ?></b>
                                    <?php if ($currentAccount !== null && $currentAccount['id'] === (int) $playerRow['AccountID']): ?><span class="tag tag--good">You</span><?php endif; ?>
                                    <p class="muted">
                                        <?= $playerRow['SkillLevel'] ? safe_text(level_label($playerRow['SkillLevel'])) : 'Level not set' ?>
                                        <?php if (count($playerRow['Guests']) > 0): ?>
                                            &middot; with <?= safe_text(implode(', ', $playerRow['Guests'])) ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <span class="roster__spots"><?= (int) $playerRow['SpotsTaken'] ?> spot<?= (int) $playerRow['SpotsTaken'] === 1 ? '' : 's' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?php if (count($waitList) > 0): ?>
                    <h3 class="roster__wait">Waitlist (<?= count($waitList) ?>)</h3>
                    <ol class="waitlist">
                        <?php foreach ($waitList as $waitingRow): ?>
                            <li><?= safe_text(short_name($waitingRow['FullName'])) ?></li>
                        <?php endforeach; ?>
                    </ol>
                <?php endif; ?>
            </section>
        </div>

        <aside class="game__side">
            <div class="panel" id="join">
                <?php if ($mySignup && !$isCancelled): ?>
                    <h2><?= $isOver ? 'You played this game' : "You're in!" ?></h2>
                    <p><?= (int) $mySignup['SpotsTaken'] ?> spot<?= (int) $mySignup['SpotsTaken'] === 1 ? '' : 's' ?> &middot; <?= show_money($mySignup['AmountDue']) ?> to pay at the venue</p>
                    <p class="muted game__code">Code <?= safe_text($mySignup['SignupCode']) ?></p>
                    <div class="form-actions">
                        <a class="btn btn--ink btn--sm" href="<?= page_link('receipt.php?code=' . urlencode($mySignup['SignupCode'])) ?>">Receipt</a>
                        <?php if ($canLeave): ?>
                            <form method="post" action="<?= page_link('process/leave_game_process.php') ?>" data-confirm="Leave this game? Your spots go to the waitlist.">
                                <?= form_token_field() ?>
                                <input type="hidden" name="session" value="<?= (int) $sessionId ?>">
                                <button class="btn btn--danger btn--sm" type="submit">Leave game</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if (!$canLeave && !$isOver && !$isCancelled): ?>
                        <p class="field-help">Less than <?= GAME_LEAVE_HOURS ?> hours to go, so you can't leave here any more. Please tell the venue if you can't come.</p>
                    <?php endif; ?>

                <?php elseif ($isCancelled): ?>
                    <h2>Cancelled</h2>
                    <p class="muted">The venue cancelled this game. <a class="link" href="<?= page_link('games.php') ?>">Find another game</a></p>

                <?php elseif ($isOver || $hasStarted): ?>
                    <h2><?= $isOver ? 'This game is over' : 'This game has started' ?></h2>
                    <p class="muted">Joining is closed. <a class="link" href="<?= page_link('games.php') ?>">Find another game</a></p>

                <?php elseif ($currentAccount === null): ?>
                    <h2>Join this game</h2>
                    <p class="muted"><?= show_money($game['FeePerSpot']) ?> per spot. Log in with a player account to join<?= $spotsLeft === 0 ? ' the waitlist' : '' ?>.</p>
                    <div class="form-actions">
                        <a class="btn btn--accent" href="<?= page_link('login.php?back=' . urlencode('game.php?id=' . $sessionId)) ?>">Log in</a>
                        <a class="btn btn--ghost" href="<?= page_link('signup.php') ?>">Sign up</a>
                    </div>

                <?php elseif (!$isPlayer): ?>
                    <h2>Players join here</h2>
                    <p class="muted">Manager accounts can't join games.</p>
                    <?php if ($isMyVenue): ?>
                        <a class="btn btn--ink btn--sm" href="<?= page_link('admin_game_form.php?id=' . $sessionId) ?>">Edit this game</a>
                    <?php endif; ?>

                <?php elseif ($myWaitPosition > 0): ?>
                    <h2>You're on the waitlist</h2>
                    <p>You are <b>number <?= $myWaitPosition ?></b> in line. When someone leaves, the first person in line gets the spot automatically and it shows in My schedule.</p>
                    <form method="post" action="<?= page_link('process/waitlist_leave_process.php') ?>">
                        <?= form_token_field() ?>
                        <input type="hidden" name="session" value="<?= (int) $sessionId ?>">
                        <button class="btn btn--ghost btn--sm" type="submit">Leave the waitlist</button>
                    </form>

                <?php elseif ($spotsLeft === 0): ?>
                    <h2>This game is full</h2>
                    <p class="muted">Join the waitlist (1 spot, for you). If a spot frees up, the first person in line gets it automatically.<?= count($waitList) > 0 ? ' ' . count($waitList) . ' waiting now.' : '' ?></p>
                    <form method="post" action="<?= page_link('process/waitlist_join_process.php') ?>">
                        <?= form_token_field() ?>
                        <input type="hidden" name="session" value="<?= (int) $sessionId ?>">
                        <button class="btn btn--accent btn--wide" type="submit">Join the waitlist</button>
                    </form>

                <?php else: ?>
                    <h2>Join this game</h2>
                    <form method="post" action="<?= page_link('process/join_game_process.php') ?>" class="join-form" data-fee="<?= (float) $game['FeePerSpot'] ?>">
                        <?= form_token_field() ?>
                        <input type="hidden" name="session" value="<?= (int) $sessionId ?>">
                        <div class="field">
                            <label for="spots">How many spots?</label>
                            <select class="select <?= isset($formErrors['spots']) ? 'has-error' : '' ?>" id="spots" name="spots">
                                <?php for ($spotNumber = 1; $spotNumber <= $mostSpots; $spotNumber++): ?>
                                    <option value="<?= $spotNumber ?>" <?= $spotsWanted === $spotNumber ? 'selected' : '' ?>>
                                        <?= $spotNumber === 1 ? '1 (just me)' : $spotNumber . ' (me + ' . ($spotNumber - 1) . ')' ?>
                                    </option>
                                <?php endfor; ?>
                            </select>
                            <?= error_text($formErrors, 'spots') ?>
                        </div>
                        <?php for ($guestNumber = 1; $guestNumber < GAME_MAX_SPOTS && $guestNumber < $mostSpots; $guestNumber++): ?>
                            <div class="field guest-field" data-guest="<?= $guestNumber ?>">
                                <label for="guest_<?= $guestNumber ?>">Friend <?= $guestNumber ?>'s name</label>
                                <input class="input <?= isset($formErrors['guest_' . $guestNumber]) ? 'has-error' : '' ?>" type="text" maxlength="100"
                                       id="guest_<?= $guestNumber ?>" name="guest_<?= $guestNumber ?>" value="<?= safe_text($formValues['guest_' . $guestNumber] ?? '') ?>">
                                <?= error_text($formErrors, 'guest_' . $guestNumber) ?>
                            </div>
                        <?php endfor; ?>
                        <p class="field-help guest-help">Only fill in the friends you bring (one per extra spot).</p>
                        <p class="join-form__total" id="join-total"><?= show_money($game['FeePerSpot'] * $spotsWanted) ?> to pay at the venue</p>
                        <button class="btn btn--accent btn--wide" type="submit">Join game</button>
                        <p class="field-help">You can leave until <?= GAME_LEAVE_HOURS ?> hours before the start.</p>
                    </form>
                <?php endif; ?>
            </div>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
