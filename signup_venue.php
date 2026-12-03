<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$currentAccount = signed_in_account();
if ($currentAccount !== null) {
    go_to(home_page_for($currentAccount['role']));
}

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];

$tabTitle = 'List your venue';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap auth">
    <div class="panel auth__box auth__box--wide">
        <h1 class="auth__title">List your venue</h1>
        <p class="muted auth__lead">Create your manager account and your venue. You can add your courts right after.</p>

        <form method="post" action="<?= page_link('process/signup_venue_process.php') ?>" enctype="multipart/form-data" novalidate>
            <?= form_token_field() ?>

            <h2 class="auth__part">1. You</h2>
            <div class="field">
                <label for="full_name">Your full name</label>
                <input class="input <?= isset($formErrors['full_name']) ? 'has-error' : '' ?>" id="full_name" name="full_name"
                       maxlength="100" autocomplete="name" required value="<?= safe_text($formValues['full_name'] ?? '') ?>">
                <?= error_text($formErrors, 'full_name') ?>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="email">Email (you log in with it)</label>
                    <input class="input <?= isset($formErrors['email']) ? 'has-error' : '' ?>" id="email" name="email" type="email"
                           maxlength="150" autocomplete="email" required value="<?= safe_text($formValues['email'] ?? '') ?>">
                    <?= error_text($formErrors, 'email') ?>
                </div>
                <div class="field">
                    <label for="mobile">Your mobile number <span class="muted">(optional)</span></label>
                    <input class="input <?= isset($formErrors['mobile']) ? 'has-error' : '' ?>" id="mobile" name="mobile" type="tel"
                           maxlength="20" autocomplete="tel" value="<?= safe_text($formValues['mobile'] ?? '') ?>">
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

            <h2 class="auth__part">2. Your venue</h2>
            <div class="field">
                <label for="venue_name">Venue name</label>
                <input class="input <?= isset($formErrors['venue_name']) ? 'has-error' : '' ?>" id="venue_name" name="venue_name"
                       maxlength="100" required value="<?= safe_text($formValues['venue_name'] ?? '') ?>">
                <?= error_text($formErrors, 'venue_name') ?>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="street_address">Street address</label>
                    <input class="input <?= isset($formErrors['street_address']) ? 'has-error' : '' ?>" id="street_address" name="street_address"
                           maxlength="200" required value="<?= safe_text($formValues['street_address'] ?? '') ?>">
                    <?= error_text($formErrors, 'street_address') ?>
                </div>
                <div class="field">
                    <label for="city">City</label>
                    <input class="input <?= isset($formErrors['city']) ? 'has-error' : '' ?>" id="city" name="city"
                           maxlength="60" placeholder="Bacoor, Cavite" required value="<?= safe_text($formValues['city'] ?? '') ?>">
                    <?= error_text($formErrors, 'city') ?>
                </div>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="opens_at">Opens at</label>
                    <input class="input <?= isset($formErrors['opens_at']) ? 'has-error' : '' ?>" id="opens_at" name="opens_at" type="time" step="3600"
                           required value="<?= safe_text($formValues['opens_at'] ?? '06:00') ?>">
                    <?= error_text($formErrors, 'opens_at') ?>
                </div>
                <div class="field">
                    <label for="closes_at">Closes at</label>
                    <input class="input <?= isset($formErrors['closes_at']) ? 'has-error' : '' ?>" id="closes_at" name="closes_at" type="time" step="3600"
                           required value="<?= safe_text($formValues['closes_at'] ?? '22:00') ?>">
                    <?= error_text($formErrors, 'closes_at') ?>
                </div>
            </div>
            <div class="field">
                <label for="contact_number">Venue contact number <span class="muted">(optional)</span></label>
                <input class="input <?= isset($formErrors['contact_number']) ? 'has-error' : '' ?>" id="contact_number" name="contact_number" type="tel"
                       maxlength="20" value="<?= safe_text($formValues['contact_number'] ?? '') ?>">
                <?= error_text($formErrors, 'contact_number') ?>
            </div>
            <div class="field">
                <label for="about">About the venue <span class="muted">(optional)</span></label>
                <textarea class="textarea <?= isset($formErrors['about']) ? 'has-error' : '' ?>" id="about" name="about" maxlength="1000"
                          placeholder="Indoor or outdoor, parking, what to bring..."><?= safe_text($formValues['about'] ?? '') ?></textarea>
                <?= error_text($formErrors, 'about') ?>
            </div>
            <div class="field">
                <label for="photo">Venue photo <span class="muted">(optional)</span></label>
                <input class="input input--file <?= isset($formErrors['photo']) ? 'has-error' : '' ?>" id="photo" name="photo" type="file"
                       accept="image/jpeg,image/png,image/webp">
                <?= isset($formErrors['photo']) ? error_text($formErrors, 'photo') : '<p class="field-help">JPG, PNG or WebP, up to 5 MB.</p>' ?>
            </div>

            <button class="btn btn--accent btn--wide" type="submit">Create account and venue</button>
        </form>

        <p class="auth__switch">Already listed? <a class="link" href="<?= page_link('login.php') ?>">Log in</a></p>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
