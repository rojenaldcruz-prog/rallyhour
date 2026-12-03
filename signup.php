<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$currentAccount = signed_in_account();
if ($currentAccount !== null) {
    go_to(home_page_for($currentAccount['role']));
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
$pickedSports = [];
foreach ((array) ($formValues['sports'] ?? []) as $sportId) {
    $pickedSports[] = (int) $sportId;
}
$pickedLevel = (string) ($formValues['skill_level'] ?? '');

$skillLevels = ['beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced'];

$tabTitle = 'Sign up';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap auth">
    <div class="panel auth__box auth__box--wide">
        <h1 class="auth__title">Create your player account</h1>
        <p class="muted auth__lead">Book courts by the hour and join games. It takes a minute.</p>

        <form method="post" action="<?= page_link('process/signup_process.php') ?>" novalidate>
            <?= form_token_field() ?>

            <div class="field">
                <label for="full_name">Full name</label>
                <input class="input <?= isset($formErrors['full_name']) ? 'has-error' : '' ?>" id="full_name" name="full_name"
                       maxlength="100" autocomplete="name" required value="<?= safe_text($formValues['full_name'] ?? '') ?>">
                <?= error_text($formErrors, 'full_name') ?>
            </div>

            <div class="field-row">
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input <?= isset($formErrors['email']) ? 'has-error' : '' ?>" id="email" name="email" type="email"
                           maxlength="150" autocomplete="email" required value="<?= safe_text($formValues['email'] ?? '') ?>">
                    <?= error_text($formErrors, 'email') ?>
                </div>
                <div class="field">
                    <label for="mobile">Mobile number <span class="muted">(optional)</span></label>
                    <input class="input <?= isset($formErrors['mobile']) ? 'has-error' : '' ?>" id="mobile" name="mobile" type="tel"
                           maxlength="20" autocomplete="tel" placeholder="0917 123 4567" value="<?= safe_text($formValues['mobile'] ?? '') ?>">
                    <?= error_text($formErrors, 'mobile') ?>
                </div>
            </div>

            <div class="field-row">
                <div class="field">
                    <label for="password">Password</label>
                    <input class="input <?= isset($formErrors['password']) ? 'has-error' : '' ?>" id="password" name="password" type="password"
                           minlength="8" autocomplete="new-password" required>
                    <?= isset($formErrors['password']) ? error_text($formErrors, 'password') : '<p class="field-help">At least 8 characters.</p>' ?>
                </div>
                <div class="field">
                    <label for="password_again">Password again</label>
                    <input class="input <?= isset($formErrors['password_again']) ? 'has-error' : '' ?>" id="password_again" name="password_again"
                           type="password" autocomplete="new-password" required>
                    <?= error_text($formErrors, 'password_again') ?>
                </div>
            </div>

            <div class="field">
                <span class="label" id="level-label">Your level <span class="muted">(optional)</span></span>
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
                <span class="label" id="sports-label">Sports you play <span class="muted">(optional)</span></span>
                <div class="choices" role="group" aria-labelledby="sports-label">
                    <?php foreach ($sportList as $sportRow): ?>
                        <label class="choice">
                            <input type="checkbox" name="sports[]" value="<?= (int) $sportRow['SportID'] ?>"
                                <?= in_array((int) $sportRow['SportID'], $pickedSports) ? 'checked' : '' ?>>
                            <span><?= safe_text($sportRow['SportName']) ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <button class="btn btn--accent btn--wide" type="submit">Create account</button>
        </form>

        <p class="auth__switch">Already have an account? <a class="link" href="<?= page_link('login.php') ?>">Log in</a></p>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
