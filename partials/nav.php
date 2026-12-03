<?php
$currentAccount = signed_in_account();
$currentPage = basename($_SERVER['SCRIPT_NAME']);
if (isset($navActive)) {
    $currentPage = $navActive;
}

if ($currentAccount === null) {
    $menuLinks = ['games.php' => 'Games', 'courts.php' => 'Courts'];
} elseif ($currentAccount['role'] === 'manager') {
    $menuLinks = [
        'admin_home.php'     => 'Today',
        'admin_games.php'    => 'Games',
        'admin_courts.php'   => 'Courts',
        'admin_rentals.php'  => 'Rentals',
        'admin_closures.php' => 'Closures',
        'admin_venue.php'    => 'Venue',
    ];
} else {
    $menuLinks = ['games.php' => 'Games', 'courts.php' => 'Courts', 'my_schedule.php' => 'My schedule'];
}

$logoLink = 'index.php';
if ($currentAccount !== null) {
    $logoLink = home_page_for($currentAccount['role']);
}
?>
<header class="topbar">
    <div class="wrap topbar__inner">
        <a class="logo" href="<?= page_link($logoLink) ?>"><i aria-hidden="true"></i>Rally Hour</a>

        <button class="menu-button" type="button" aria-expanded="false" aria-controls="main-menu" hidden>Menu</button>

        <nav class="topbar__menu" id="main-menu" aria-label="Main menu">
            <div class="topbar__links">
                <?php foreach ($menuLinks as $fileName => $linkText): ?>
                    <a href="<?= page_link($fileName) ?>" class="<?= $currentPage === $fileName ? 'is-here' : '' ?>"><?= safe_text($linkText) ?></a>
                <?php endforeach; ?>
            </div>

            <div class="topbar__account">
                <?php if ($currentAccount === null): ?>
                    <a href="<?= page_link('login.php') ?>">Log in</a>
                    <a class="btn btn--ink btn--sm" href="<?= page_link('signup.php') ?>">Sign up</a>
                <?php else: ?>
                    <a class="topbar__me" href="<?= page_link('account.php') ?>" title="My account">
                        <span class="face face--sm">
                            <?php if ($currentAccount['photo']): ?>
                                <img src="<?= page_link($currentAccount['photo']) ?>" alt="">
                            <?php else: ?>
                                <?= safe_text(mb_substr($currentAccount['name'], 0, 1)) ?>
                            <?php endif; ?>
                        </span>
                        <?= safe_text($currentAccount['name']) ?>
                    </a>
                    <form method="post" action="<?= page_link('process/logout_process.php') ?>">
                        <?= form_token_field() ?>
                        <button class="btn btn--ghost btn--sm" type="submit">Log out</button>
                    </form>
                <?php endif; ?>
            </div>
        </nav>
    </div>
</header>
