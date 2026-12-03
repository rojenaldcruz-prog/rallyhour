<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);
$venueId = $venueRecord['VenueID'];

$queryText = "SELECT c.CourtID, c.CourtName, c.RatePerHour, c.IsOpen, c.SportID, sp.SportName,
                     (SELECT COUNT(*) FROM CourtRental r WHERE r.CourtID = c.CourtID AND r.StatusTypeID = 1
                        AND r.RentalDate >= CAST(GETDATE() AS DATE)) AS UpcomingRentals,
                     (SELECT COUNT(*) FROM GameSessionCourt gc JOIN GameSession g ON g.SessionID = gc.SessionID
                       WHERE gc.CourtID = c.CourtID AND g.StatusTypeID = 4 AND g.SessionDate >= CAST(GETDATE() AS DATE)) AS UpcomingGames
              FROM Court c JOIN Sport sp ON sp.SportID = c.SportID
              WHERE c.VenueID = ?
              ORDER BY c.IsOpen DESC, c.CourtName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$venueId]);
if ($queryResult === false) { show_db_error(); }
$courtList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $courtList[] = $rowData;
}

$editId = (int) read_text($_GET, 'edit');
$editCourt = null;
foreach ($courtList as $courtRecord) {
    if ((int) $courtRecord['CourtID'] === $editId) {
        $editCourt = $courtRecord;
    }
}

$queryText = "SELECT SportID, SportName FROM Sport ORDER BY SportName";
$queryResult = sqlsrv_query($dbConnection, $queryText);
if ($queryResult === false) { show_db_error(); }
$sportList = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $sportList[] = $rowData;
}

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];
$nameValue  = $editCourt ? $editCourt['CourtName'] : '';
$sportValue = $editCourt ? (string) $editCourt['SportID'] : '';
$rateValue  = $editCourt ? number_format((float) $editCourt['RatePerHour'], 2, '.', '') : '';
if (count($formValues) > 0) {
    $nameValue  = $formValues['name'] ?? '';
    $sportValue = $formValues['sport'] ?? '';
    $rateValue  = $formValues['rate'] ?? '';
}

$tabTitle = 'Courts';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">Courts</h1>
    <p class="page-lead">The courts players can book at <?= safe_text($venueRecord['VenueName']) ?>. A closed court is hidden from players; its old bookings stay.</p>

    <div class="admin-split">
        <section class="panel court-admin-list">
            <?php if (count($courtList) === 0): ?>
                <p class="muted">No courts yet. Add your first one with the form.</p>
            <?php endif; ?>
            <?php foreach ($courtList as $courtRecord): ?>
                <div class="court-admin <?= $courtRecord['IsOpen'] ? '' : 'is-off' ?> <?= (int) $courtRecord['CourtID'] === $editId ? 'is-editing' : '' ?>">
                    <div class="court-admin__body">
                        <b><?= safe_text($courtRecord['CourtName']) ?></b>
                        <?php if (!$courtRecord['IsOpen']): ?><span class="tag tag--bad">Closed</span><?php endif; ?>
                        <p class="muted"><?= safe_text($courtRecord['SportName']) ?> &middot; <?= show_money($courtRecord['RatePerHour']) ?>/hr
                            &middot; <?= (int) $courtRecord['UpcomingRentals'] ?> booking<?= (int) $courtRecord['UpcomingRentals'] === 1 ? '' : 's' ?>, <?= (int) $courtRecord['UpcomingGames'] ?> game<?= (int) $courtRecord['UpcomingGames'] === 1 ? '' : 's' ?> coming up</p>
                    </div>
                    <div class="court-admin__actions">
                        <a class="btn btn--ghost btn--sm" href="<?= page_link('admin_courts.php?edit=' . $courtRecord['CourtID']) ?>">Change</a>
                        <form method="post" action="<?= page_link('process/admin_court_toggle_process.php') ?>">
                            <?= form_token_field() ?>
                            <input type="hidden" name="court" value="<?= (int) $courtRecord['CourtID'] ?>">
                            <button class="btn btn--ghost btn--sm" type="submit"><?= $courtRecord['IsOpen'] ? 'Close for booking' : 'Open again' ?></button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="panel" id="court-form">
            <h2><?= $editCourt ? 'Change ' . safe_text($editCourt['CourtName']) : 'Add a court' ?></h2>
            <form method="post" action="<?= page_link('process/admin_court_save_process.php') ?>">
                <?= form_token_field() ?>
                <input type="hidden" name="court" value="<?= $editCourt ? (int) $editCourt['CourtID'] : 0 ?>">
                <div class="field">
                    <label for="name">Court name</label>
                    <input class="input <?= isset($formErrors['name']) ? 'has-error' : '' ?>" id="name" name="name" maxlength="50" value="<?= safe_text($nameValue) ?>" placeholder="Court 4">
                    <?= error_text($formErrors, 'name') ?>
                </div>
                <div class="field">
                    <label for="sport">Sport</label>
                    <select class="select <?= isset($formErrors['sport']) ? 'has-error' : '' ?>" id="sport" name="sport">
                        <option value="">Choose</option>
                        <?php foreach ($sportList as $sportRow): ?>
                            <option value="<?= (int) $sportRow['SportID'] ?>" <?= $sportValue === (string) $sportRow['SportID'] ? 'selected' : '' ?>><?= safe_text($sportRow['SportName']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= error_text($formErrors, 'sport') ?>
                </div>
                <div class="field">
                    <label for="rate">Price per hour (₱)</label>
                    <input class="input <?= isset($formErrors['rate']) ? 'has-error' : '' ?>" id="rate" name="rate" inputmode="decimal" value="<?= safe_text($rateValue) ?>" placeholder="350">
                    <p class="field-help">New prices apply to new bookings only.</p>
                    <?= error_text($formErrors, 'rate') ?>
                </div>
                <div class="form-actions">
                    <button class="btn btn--accent" type="submit"><?= $editCourt ? 'Save changes' : 'Add court' ?></button>
                    <?php if ($editCourt): ?>
                        <a class="btn btn--ghost" href="<?= page_link('admin_courts.php') ?>">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
