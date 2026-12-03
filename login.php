<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$currentAccount = signed_in_account();
if ($currentAccount !== null) {
    go_to(home_page_for($currentAccount['role']));
}

$backPage = read_text($_GET, 'back');
if ($backPage !== '' && strpos($backPage, '://') === false && substr($backPage, 0, 1) !== '/' && strpos($backPage, '\\') === false) {
    $_SESSION['back_after_login'] = SITE_ROOT . $backPage;
}

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];

$tabTitle = 'Log in';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap auth">
    <div class="panel auth__box">
        <h1 class="auth__title">Welcome back</h1>
        <p class="muted auth__lead">Log in to book courts and join games.</p>

        <?= error_text($formErrors, 'login') ?>

        <form method="post" action="<?= page_link('process/login_process.php') ?>" novalidate>
            <?= form_token_field() ?>

            <div class="field">
                <label for="email">Email</label>
                <input class="input <?= isset($formErrors['email']) ? 'has-error' : '' ?>" id="email" name="email" type="email"
                       autocomplete="email" required value="<?= safe_text($formValues['email'] ?? '') ?>">
                <?= error_text($formErrors, 'email') ?>
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input class="input <?= isset($formErrors['password']) ? 'has-error' : '' ?>" id="password" name="password" type="password"
                       autocomplete="current-password" required>
                <?= error_text($formErrors, 'password') ?>
            </div>

            <button class="btn btn--accent btn--wide" type="submit">Log in</button>
        </form>

        <p class="auth__switch">New here? <a class="link" href="<?= page_link('signup.php') ?>">Create a player account</a></p>
        <p class="auth__switch">Run a venue? <a class="link" href="<?= page_link('signup_venue.php') ?>">List your venue</a></p>
    </div>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
