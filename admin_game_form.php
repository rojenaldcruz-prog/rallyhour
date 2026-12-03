<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];
$todayDate = date('Y-m-d');
$lastDay = date('Y-m-d', strtotime('+' . ADMIN_DAYS_AHEAD . ' days'));
$courtList = venue_court_list($dbConnection, $venueId, true);

$editId = (int) read_text($_GET, 'id');
$copyId = (int) read_text($_GET, 'copy');
$sourceId = $editId > 0 ? $editId : $copyId;
$sourceGame = null;
if ($sourceId > 0) {
    $queryText = "SELECT SessionID, SessionDate, StartsAt, EndsAt, StatusTypeID FROM GameSession WHERE SessionID = ? AND VenueID = ?";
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
    $sourceGame['CourtsText'] = '';
    $queryText = "SELECT CourtID FROM GameSessionCourt WHERE SessionID = ?";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$sourceId]);
    if ($queryResult === false) { show_db_error(); }
    while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
        $sourceGame['CourtsText'] .= ($sourceGame['CourtsText'] === '' ? '' : '-') . $rowData['CourtID'];
    }
}

$courtsText = read_text($_GET, 'courts');
if ($courtsText === '' && $sourceGame) {
    $courtsText = $sourceGame['CourtsText'];
}
$chosenNames = chosen_courts($courtsText, $courtList);
if (count($chosenNames) === 0 && count($courtList) > 0) {
    $chosenNames = [(int) $courtList[0]['CourtID'] => $courtList[0]['CourtName']];
}
$sportOfCourt = [];
foreach ($courtList as $courtRecord) {
    $sportOfCourt[(int) $courtRecord['CourtID']] = (int) $courtRecord['SportID'];
}
$chosenSport = 0;
foreach ($chosenNames as $courtId => $courtName) {
    if ($chosenSport === 0) {
        $chosenSport = $sportOfCourt[$courtId];
    } elseif ($sportOfCourt[$courtId] !== $chosenSport) {
        unset($chosenNames[$courtId]);
    }
}

$chosenDay = read_text($_GET, 'day');
if (!is_real_date($chosenDay) || $chosenDay < $todayDate || $chosenDay > $lastDay) {
    $chosenDay = $todayDate;
    if ($sourceGame) {
        $chosenDay = $sourceGame['SessionDate'];
        if ($copyId > 0) {
            $chosenDay = date('Y-m-d', strtotime($sourceGame['SessionDate'] . ' +7 days'));
        }
        if ($chosenDay < $todayDate || $chosenDay > $lastDay) {
            $chosenDay = $todayDate;
        }
    }
}

$freeHoursPerDay = [];
$hourRows = [];
if (count($chosenNames) > 0) {
    $stripStart = strip_first_day($chosenDay, $todayDate, $lastDay);
    $railData = hour_rail($dbConnection, $chosenNames, $stripStart, DAY_STRIP_DAYS, $chosenDay, $venueRecord['OpensAt'], $venueRecord['ClosesAt'], $editId);
    $freeHoursPerDay = $railData['freePerDay'];
    $hourRows = $railData['rows'];
}
$mostHours = (int) substr($venueRecord['ClosesAt'], 0, 2) - (int) substr($venueRecord['OpensAt'], 0, 2);
$pickedStart = read_text($_GET, 'start');
$pickedHours = (int) read_text($_GET, 'hours');
if ($pickedStart === '' && $sourceGame) {
    $pickedStart = substr($sourceGame['StartsAt'], 0, 5);
    $pickedHours = (int) substr($sourceGame['EndsAt'], 0, 2) - (int) substr($sourceGame['StartsAt'], 0, 2);
}
if ($pickedHours < 1 || $pickedHours > $mostHours) {
    $pickedHours = 2;
}

function game_pick_link($courtIds, $dayDate, $editId, $copyId)
{
    $link = 'admin_game_form.php?courts=' . implode('-', $courtIds) . '&day=' . $dayDate;
    if ($editId > 0) {
        $link .= '&id=' . $editId;
    } elseif ($copyId > 0) {
        $link .= '&copy=' . $copyId;
    }
    return page_link($link);
}

$pageHeading = 'New game';
if ($editId > 0) {
    $pageHeading = 'Change game';
} elseif ($copyId > 0) {
    $pageHeading = 'New game (copy)';
}

$tabTitle = $pageHeading;
$navActive = 'admin_games.php';
$pageScript = 'js/reserve.js';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <p class="crumbs"><a href="<?= page_link('admin_games.php') ?>">Games</a> / <?= $pageHeading ?></p>
    <h1 class="page-title"><?= $pageHeading ?></h1>
    <p class="page-lead">Step 1 of 2: the courts and the time. Click a court to add it to the game or take it out.</p>

    <?php if (count($courtList) === 0): ?>
        <div class="empty">Add a court first. <a class="link" href="<?= page_link('admin_courts.php') ?>">Courts</a></div>
    <?php else: ?>

        <div class="court-pick" role="group" aria-label="Courts">
            <?php foreach ($courtList as $courtRecord):
                $courtId = (int) $courtRecord['CourtID'];
                $isChosen = isset($chosenNames[$courtId]);
                $nextIds = [];
                if ($isChosen) {
                    foreach ($chosenNames as $otherId => $otherName) {
                        if ($otherId !== $courtId) {
                            $nextIds[] = $otherId;
                        }
                    }
                    if (count($nextIds) === 0) {
                        $nextIds = [$courtId];
                    }
                } elseif ($sportOfCourt[$courtId] === $chosenSport) {
                    foreach ($chosenNames as $otherId => $otherName) {
                        $nextIds[] = $otherId;
                    }
                    $nextIds[] = $courtId;
                } else {
                    $nextIds = [$courtId];
                }
            ?>
                <a class="court-pick__item <?= $isChosen ? 'is-on' : '' ?>" href="<?= game_pick_link($nextIds, $chosenDay, $editId, $copyId) ?>" aria-pressed="<?= $isChosen ? 'true' : 'false' ?>">
                    <b><?= $isChosen ? '&#10003; ' : '' ?><?= safe_text($courtRecord['CourtName']) ?></b>
                    <span><?= safe_text($courtRecord['SportName']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <nav class="date-strip" aria-label="Day">
            <?php foreach ($freeHoursPerDay as $dayDate => $freeCount):
                $isChosen = $dayDate === $chosenDay;
            ?>
                <a class="date-strip__day <?= $isChosen ? 'is-on' : '' ?> <?= $freeCount === 0 ? 'is-full' : '' ?>"
                   href="<?= game_pick_link(array_keys($chosenNames), $dayDate, $editId, $copyId) ?>" <?= $isChosen ? 'aria-current="date"' : '' ?>>
                    <small><?= $dayDate === $todayDate ? 'Today' : show_date($dayDate, 'D') ?></small>
                    <b><?= show_date($dayDate, 'j') ?></b>
                    <small><?= $freeCount === 0 ? 'Full' : $freeCount . ' free' ?></small>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
        $jumpPage = 'admin_game_form.php';
        $jumpKeep = ['courts' => implode('-', array_keys($chosenNames))];
        if ($editId > 0) {
            $jumpKeep['id'] = $editId;
        } elseif ($copyId > 0) {
            $jumpKeep['copy'] = $copyId;
        }
        $jumpMin = $todayDate;
        $jumpMax = $lastDay;
        require __DIR__ . '/partials/day_jump.php';
        ?>

        <form class="reserve" method="get" action="<?= page_link('admin_game_details.php') ?>" data-max-hours="<?= $mostHours ?>">
            <input type="hidden" name="courts" value="<?= safe_text(implode('-', array_keys($chosenNames))) ?>">
            <input type="hidden" name="day" value="<?= safe_text($chosenDay) ?>">
            <?php if ($editId > 0): ?><input type="hidden" name="id" value="<?= $editId ?>"><?php endif; ?>
            <?php if ($copyId > 0): ?><input type="hidden" name="copy" value="<?= $copyId ?>"><?php endif; ?>

            <div class="reserve__day">
                <h2 class="reserve__title"><?= safe_text(implode(', ', $chosenNames)) ?>, <?= show_date($chosenDay, 'l, F j') ?></h2>
                <p class="muted reserve__hint">Click a free hour to start the game, then choose how long it runs.</p>
                <?php require __DIR__ . '/partials/hour_rail.php'; ?>
            </div>

            <aside class="panel reserve__side">
                <h2>The game</h2>
                <div class="field">
                    <label for="hours">How long?</label>
                    <select class="select" id="hours" name="hours">
                        <?php for ($hourCount = 1; $hourCount <= $mostHours; $hourCount++): ?>
                            <option value="<?= $hourCount ?>" <?= $hourCount === $pickedHours ? 'selected' : '' ?>><?= $hourCount ?> hour<?= $hourCount === 1 ? '' : 's' ?></option>
                        <?php endfor; ?>
                    </select>
                </div>
                <p class="reserve__summary" id="booking-summary" aria-live="polite">Pick a start time on the left.</p>
                <button class="btn btn--accent btn--wide" type="submit" id="review-button">Next: game details</button>
                <p class="field-help">Nothing is saved yet. Title, level, price and spots come next.</p>
            </aside>
        </form>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
