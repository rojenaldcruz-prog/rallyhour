<?php
?>
<form class="day-jump" method="get" action="<?= page_link($jumpPage) ?>" data-auto-send>
    <?php foreach ($jumpKeep as $keepName => $keepValue): ?>
        <input type="hidden" name="<?= safe_text($keepName) ?>" value="<?= safe_text($keepValue) ?>">
    <?php endforeach; ?>
    <label for="jump-day">Go to a day</label>
    <input class="input" type="date" id="jump-day" name="day" value="<?= safe_text($chosenDay) ?>" min="<?= safe_text($jumpMin) ?>" max="<?= safe_text($jumpMax) ?>">
    <span class="muted day-jump__note">up to <?= safe_text(show_date($jumpMax, 'M j, Y')) ?></span>
    <noscript><button class="btn btn--ghost btn--sm" type="submit">Go</button></noscript>
</form>
