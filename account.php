<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

must_sign_in();
$currentAccount = signed_in_account();
$isPlayer = $currentAccount['role'] === 'player';

$queryText = "SELECT a.AccountID, a.FullName, a.EmailAddress, a.MobileNumber, a.PhotoFile, a.SkillLevel, a.JoinedOn, r.RoleName
              FROM Account a
              JOIN Role r ON r.RoleID = a.RoleID
              WHERE a.AccountID = ?";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$accountRecord = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
if (!$accountRecord) {
    sign_out();
    add_message('error', 'Please log in again.');
    go_to('login.php');
}

$queryText = "SELECT s.SportID, s.SportName,
                     CASE WHEN acs.AccountID IS NULL THEN 0 ELSE 1 END AS IsLiked
              FROM Sport s
              LEFT JOIN AccountSport acs ON acs.SportID = s.SportID AND acs.AccountID = ?
              ORDER BY s.SportName";
$queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
if ($queryResult === false) { show_db_error(); }
$sportList = [];
$likedSportNames = [];
while ($rowData = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC)) {
    $sportList[] = $rowData;
    if ((int) $rowData['IsLiked'] === 1) {
        $likedSportNames[] = $rowData['SportName'];
    }
}

$managedVenue = null;
if (!$isPlayer) {
    $queryText = "SELECT TOP 1 VenueID, VenueName, City FROM Venue WHERE OwnerID = ? ORDER BY VenueID";
    $queryResult = sqlsrv_query($dbConnection, $queryText, [$currentAccount['id']]);
    if ($queryResult === false) { show_db_error(); }
    $managedVenue = sqlsrv_fetch_array($queryResult, SQLSRV_FETCH_ASSOC);
}

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];
$sentForm   = (string) ($formValues['which_form'] ?? '');

function field_value($formValues, $sentForm, $thisForm, $fieldName, $savedValue)
{
    if ($sentForm === $thisForm && isset($formValues[$fieldName])) {
        return safe_text($formValues[$fieldName]);
    }
    return safe_text($savedValue ?? '');
}

$pickedLevel = $accountRecord['SkillLevel'] ?? '';
if ($sentForm === 'play') {
    $pickedLevel = (string) ($formValues['skill_level'] ?? '');
}
$skillLevels = ['beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced'];

$tabTitle = 'My account';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <h1 class="page-title">My account</h1>
    <p class="page-lead">Your details stay private. Other players only see your name, photo and level on game rosters.</p>

    <div class="account">
        <aside class="panel account__card">
            <span class="face face--lg">
                <?php if ($accountRecord['PhotoFile']): ?>
                    <img src="<?= page_link($accountRecord['PhotoFile']) ?>" alt="">
                <?php else: ?>
                    <?= safe_text(mb_substr($accountRecord['FullName'], 0, 1)) ?>
                <?php endif; ?>
            </span>
            <h2><?= safe_text($accountRecord['FullName']) ?></h2>
            <p class="muted"><?= safe_text($accountRecord['EmailAddress']) ?></p>
            <div class="account__tags">
                <span class="tag tag--accent"><?= safe_text($accountRecord['RoleName']) ?></span>
                <?php if ($isPlayer): ?>
                    <span class="tag"><?= $accountRecord['SkillLevel'] ? safe_text(ucfirst($accountRecord['SkillLevel'])) : 'Level not set' ?></span>
                    <?php foreach ($likedSportNames as $sportName): ?>
                        <span class="tag"><?= safe_text($sportName) ?></span>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <?php if ($managedVenue): ?>
                <p class="account__venue">Manager of <b><?= safe_text($managedVenue['VenueName']) ?></b>, <?= safe_text($managedVenue['City']) ?>
                    <br><a class="link" href="<?= page_link('admin_venue.php') ?>">Edit venue details</a></p>
            <?php endif; ?>
            <p class="muted account__since">Member since <?= show_date($accountRecord['JoinedOn'], 'F Y') ?></p>
        </aside>

        <div class="account__forms">
            <section class="panel" id="photo">
                <h2>Photo</h2>
                <form method="post" action="<?= page_link('process/update_photo_process.php') ?>" enctype="multipart/form-data" novalidate>
                    <?= form_token_field() ?>
                    <div class="field">
                        <label for="photo_file">Choose a new photo</label>
                        <input class="input input--file <?= isset($formErrors['photo']) ? 'has-error' : '' ?>" id="photo_file" name="photo"
                               type="file" accept="image/jpeg,image/png,image/webp">
                        <?= isset($formErrors['photo']) ? error_text($formErrors, 'photo') : '<p class="field-help">JPG, PNG or WebP, up to 2 MB.</p>' ?>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn--ink btn--sm" type="submit" name="save_photo" value="1">Save photo</button>
                        <?php if ($accountRecord['PhotoFile']): ?>
                            <button class="btn btn--ghost btn--sm" type="submit" name="remove_photo" value="1">Remove photo</button>
                        <?php endif; ?>
                    </div>
                </form>
            </section>

            <section class="panel" id="details">
                <h2>Details</h2>
                <form method="post" action="<?= page_link('process/update_details_process.php') ?>" novalidate>
                    <?= form_token_field() ?>
                    <input type="hidden" name="which_form" value="details">
                    <div class="field">
                        <label for="full_name">Full name</label>
                        <input class="input <?= isset($formErrors['full_name']) ? 'has-error' : '' ?>" id="full_name" name="full_name" maxlength="100"
                               autocomplete="name" required value="<?= field_value($formValues, $sentForm, 'details', 'full_name', $accountRecord['FullName']) ?>">
                        <?= error_text($formErrors, 'full_name') ?>
                    </div>
                    <div class="field-row">
                        <div class="field">
                            <label for="email">Email</label>
                            <input class="input <?= isset($formErrors['email']) ? 'has-error' : '' ?>" id="email" name="email" type="email" maxlength="150"
                                   autocomplete="email" required value="<?= field_value($formValues, $sentForm, 'details', 'email', $accountRecord['EmailAddress']) ?>">
                            <?= error_text($formErrors, 'email') ?>
                        </div>
                        <div class="field">
                            <label for="mobile">Mobile number <span class="muted">(optional)</span></label>
                            <input class="input <?= isset($formErrors['mobile']) ? 'has-error' : '' ?>" id="mobile" name="mobile" type="tel" maxlength="20"
                                   autocomplete="tel" value="<?= field_value($formValues, $sentForm, 'details', 'mobile', $accountRecord['MobileNumber']) ?>">
                            <?= error_text($formErrors, 'mobile') ?>
                        </div>
                    </div>
                    <button class="btn btn--ink btn--sm" type="submit">Save details</button>
                </form>
            </section>

            <?php if ($isPlayer): ?>
                <section class="panel" id="play">
                    <h2>Play style</h2>
                    <form method="post" action="<?= page_link('process/update_play_process.php') ?>" novalidate>
                        <?= form_token_field() ?>
                        <input type="hidden" name="which_form" value="play">
                        <div class="field">
                            <span class="label" id="level-label">Your level</span>
                            <div class="choices" role="radiogroup" aria-labelledby="level-label">
                                <?php foreach ($skillLevels as $levelValue => $levelText): ?>
                                    <label class="choice">
                                        <input type="radio" name="skill_level" value="<?= $levelValue ?>" <?= $pickedLevel === $levelValue ? 'checked' : '' ?>>
                                        <span><?= $levelText ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <?= error_text($formErrors, 'skill_level') ?>
                        </div>
                        <div class="field">
                            <span class="label" id="sports-label">Sports you play</span>
                            <div class="choices" role="group" aria-labelledby="sports-label">
                                <?php foreach ($sportList as $sportRow): ?>
                                    <label class="choice">
                                        <input type="checkbox" name="sports[]" value="<?= (int) $sportRow['SportID'] ?>" <?= (int) $sportRow['IsLiked'] === 1 ? 'checked' : '' ?>>
                                        <span><?= safe_text($sportRow['SportName']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <button class="btn btn--ink btn--sm" type="submit">Save play style</button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="panel" id="password">
                <h2>Password</h2>
                <form method="post" action="<?= page_link('process/update_password_process.php') ?>" novalidate>
                    <?= form_token_field() ?>
                    <div class="field">
                        <label for="current_password">Current password</label>
                        <input class="input <?= isset($formErrors['current_password']) ? 'has-error' : '' ?>" id="current_password" name="current_password"
                               type="password" autocomplete="current-password" required>
                        <?= error_text($formErrors, 'current_password') ?>
                    </div>
                    <div class="field-row">
                        <div class="field">
                            <label for="new_password">New password</label>
                            <input class="input <?= isset($formErrors['new_password']) ? 'has-error' : '' ?>" id="new_password" name="new_password"
                                   type="password" minlength="8" autocomplete="new-password" required>
                            <?= isset($formErrors['new_password']) ? error_text($formErrors, 'new_password') : '<p class="field-help">At least 8 characters.</p>' ?>
                        </div>
                        <div class="field">
                            <label for="new_password_again">New password again</label>
                            <input class="input <?= isset($formErrors['new_password_again']) ? 'has-error' : '' ?>" id="new_password_again" name="new_password_again"
                                   type="password" autocomplete="new-password" required>
                            <?= error_text($formErrors, 'new_password_again') ?>
                        </div>
                    </div>
                    <button class="btn btn--ink btn--sm" type="submit">Change password</button>
                </form>
            </section>
        </div>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
