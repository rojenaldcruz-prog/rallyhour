<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];

$courtsText = read_text($_GET, 'courts');
$chosenDay  = read_text($_GET, 'day');
$startText  = read_text($_GET, 'start');
$hourCount  = (int) read_text($_GET, 'hours');
$editId     = (int) read_text($_GET, 'id');
$copyId     = (int) read_text($_GET, 'copy');
$courtList  = venue_court_list($dbConnection, $venueId, true);
$chosenNames = chosen_courts($courtsText, $courtList);

$backToStep1 = 'admin_game_form.php?courts=' . $courtsText . '&day=' . $chosenDay;
if ($editId > 0) {
    $backToStep1 .= '&id=' . $editId;
} elseif ($copyId > 0) {
    $backToStep1 .= '&copy=' . $copyId;
}

$timeCheck = check_manager_time($venueRecord, $chosenNames, $chosenDay, $startText, $hourCount);
if ($timeCheck['error'] === '') {
    foreach ($chosenNames as $courtId => $courtName) {
        $clashText = court_clash($dbConnection, $courtId, $chosenDay, $timeCheck['startTime'], $timeCheck['endTime'], false, $editId);
        if ($clashText !== '' && $timeCheck['error'] === '') {
            $timeCheck['error'] = $courtName . ' is not free: ' . $clashText . '.';
        }
    }
}
if ($timeCheck['error'] !== '') {
    add_message('error', $timeCheck['error']);
    go_to($backToStep1);
}

$sportId = 0;
$sportName = '';
foreach ($courtList as $courtRecord) {
    if (isset($chosenNames[(int) $courtRecord['CourtID']])) {
        if ($sportId !== 0 && $sportId !== (int) $courtRecord['SportID']) {
            add_message('error', 'All courts of a game must be for the same sport.');
            go_to($backToStep1);
        }
        $sportId = (int) $courtRecord['SportID'];
        $sportName = $courtRecord['SportName'];
    }
}

$fieldValues = ['title' => '', 'level' => 'all', 'fee' => '', 'spots' => (string) (count($chosenNames) * 4), 'details' => ''];
$spotsTaken = 0;
$sourceId = $editId > 0 ? $editId : $copyId;
if ($sourceId > 0) {
    $queryText = "SELECT SessionTitle, Details, LevelRequired, FeePerSpot, SpotLimit, SessionDate, StartsAt, StatusTypeID,
                         (SELECT COALESCE(SUM(SpotsTaken), 0) FROM SessionSignup su WHERE su.SessionID = g.SessionID AND su.StatusTypeID = 5) AS SpotsFilled
                  FROM GameSession g WHERE SessionID = ? AND VenueID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sourceId, $venueId]);
    if ($queryResult === false) { show_db_error(); }
    $sourceGame = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
    if (!$sourceGame) {
        add_message('error', 'We could not find that game.');
        go_to('admin_games.php');
    }
    if ($editId > 0 && ((int) $sourceGame['StatusTypeID'] !== 4 || strtotime($sourceGame['SessionDate'] . ' ' . $sourceGame['StartsAt']) <= time())) {
        add_message('error', 'Only scheduled games that have not started can be changed.');
        go_to('admin_games.php');
    }
    $fieldValues['title']   = $sourceGame['SessionTitle'];
    $fieldValues['level']   = $sourceGame['LevelRequired'];
    $fieldValues['fee']     = number_format((float) $sourceGame['FeePerSpot'], 2, '.', '');
    $fieldValues['spots']   = (string) $sourceGame['SpotLimit'];
    $fieldValues['details'] = $sourceGame['Details'] ?? '';
    if ($editId > 0) {
        $spotsTaken = (int) $sourceGame['SpotsFilled'];
    }
}
$formInput  = take_form_input();
$formErrors = $formInput['errors'];
foreach ($fieldValues as $fieldName => $startValue) {
    if (isset($formInput['values'][$fieldName]) && is_string($formInput['values'][$fieldName])) {
        $fieldValues[$fieldName] = $formInput['values'][$fieldName];
    }
}
if ($fieldValues['title'] === '') {
    $startHour = (int) substr($startText, 0, 2);
    $partOfDay = 'Evening';
    if ($startHour < 12) {
        $partOfDay = 'Morning';
    } elseif ($startHour < 17) {
        $partOfDay = 'Afternoon';
    }
    $fieldValues['title'] = show_date($chosenDay, 'l') . ' ' . $partOfDay . ' Game';
}

$pageHeading = $editId > 0 ? 'Change game' : 'New game';
$tabTitle = $pageHeading;
$navActive = 'admin_games.php';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= page_link('admin_games.php') ?>">Games</a> / <?= $pageHeading ?></p>
    <h1 class="page-title"><?= $pageHeading ?></h1>
    <p class="page-lead">Step 2 of 2: what kind of game it is.<?= $spotsTaken > 0 ? ' ' . $spotsTaken . ' spot' . ($spotsTaken === 1 ? ' is' : 's are') . ' already taken; players keep the price they joined with.' : '' ?></p>

    <div class="ticket">
        <div class="ticket__main">
            <p class="ticket__venue"><?= safe_text($venueRecord['VenueName']) ?></p>
            <dl class="ticket__facts">
                <div><dt>Courts</dt><dd><?= safe_text(implode(', ', $chosenNames)) ?> (<?= safe_text($sportName) ?>)</dd></div>
                <div><dt>Day</dt><dd><?= show_date($chosenDay, 'l, F j, Y') ?></dd></div>
                <div><dt>Time</dt><dd><?= show_time($timeCheck['startTime']) ?> - <?= show_time($timeCheck['endTime']) ?> (<?= $hourCount ?> hour<?= $hourCount === 1 ? '' : 's' ?>)</dd></div>
            </dl>
        </div>
        <div class="ticket__stub">
            <p class="muted">Courts are free</p>
            <a class="btn btn--ghost btn--sm" href="<?= page_link($backToStep1 . '&start=' . $startText . '&hours=' . $hourCount) ?>">Change time</a>
        </div>
    </div>

    <form class="panel game-details" method="post" action="<?= page_link('process/admin_game_save_process.php') ?>">
        <?= form_token_field() ?>
        <input type="hidden" name="session" value="<?= $editId ?>">
        <input type="hidden" name="copy" value="<?= $copyId ?>">
        <input type="hidden" name="day" value="<?= safe_text($chosenDay) ?>">
        <input type="hidden" name="start" value="<?= safe_text($startText) ?>">
        <input type="hidden" name="hours" value="<?= $hourCount ?>">
        <input type="hidden" name="courts" value="<?= safe_text(implode('-', array_keys($chosenNames))) ?>">

        <div class="field">
            <label for="title">Title</label>
            <input class="input <?= isset($formErrors['title']) ? 'has-error' : '' ?>" id="title" name="title" maxlength="100" value="<?= safe_text($fieldValues['title']) ?>">
            <?= error_text($formErrors, 'title') ?>
        </div>
        <div class="field">
            <span class="label">Level</span>
            <div class="choices">
                <?php foreach (['all', 'beginner', 'intermediate', 'advanced'] as $levelName): ?>
                    <label class="choice"><input type="radio" name="level" value="<?= $levelName ?>" <?= $fieldValues['level'] === $levelName ? 'checked' : '' ?>><span><?= level_label($levelName) ?></span></label>
                <?php endforeach; ?>
            </div>
            <?= error_text($formErrors, 'level') ?>
        </div>
        <div class="field-row">
            <div class="field">
                <label for="fee">Price per spot (₱)</label>
                <input class="input <?= isset($formErrors['fee']) ? 'has-error' : '' ?>" id="fee" name="fee" inputmode="decimal" value="<?= safe_text($fieldValues['fee']) ?>" placeholder="200">
                <?= error_text($formErrors, 'fee') ?>
            </div>
            <div class="field">
                <label for="spots">Spots</label>
                <input class="input <?= isset($formErrors['spots']) ? 'has-error' : '' ?>" id="spots" name="spots" type="number" min="1" max="100" value="<?= safe_text($fieldValues['spots']) ?>">
                <p class="field-help">About 4 players per court.</p>
                <?= error_text($formErrors, 'spots') ?>
            </div>
        </div>
        <div class="field">
            <label for="details">About this game <span class="muted">(optional)</span></label>
            <textarea class="textarea <?= isset($formErrors['details']) ? 'has-error' : '' ?>" id="details" name="details" maxlength="1000"><?= safe_text($fieldValues['details']) ?></textarea>
            <?= error_text($formErrors, 'details') ?>
        </div>
        <div class="form-actions">
            <button class="btn btn--accent" type="submit"><?= $editId > 0 ? 'Save changes' : 'Create game' ?></button>
            <a class="btn btn--ghost" href="<?= page_link('admin_games.php') ?>">Back to games</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
