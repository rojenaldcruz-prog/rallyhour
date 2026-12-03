<?php
$pickedStart = $pickedStart ?? '';
?>
<div class="rail rail--hours">
    <?php foreach ($hourRows as $hourRow): ?>
        <?php if ($hourRow['state'] === 'free'): ?>
            <label class="slot slot--free">
                <span class="slot__time"><?= show_hour($hourRow['start']) ?></span>
                <input type="radio" name="start" value="<?= substr($hourRow['start'], 0, 5) ?>" data-hour="<?= (int) substr($hourRow['start'], 0, 2) ?>"
                       <?= substr($hourRow['start'], 0, 5) === $pickedStart ? 'checked' : '' ?>>
                <span class="hour-card">
                    <b>Free</b>
                    <span class="muted"><?= show_time($hourRow['start']) ?> - <?= show_time($hourRow['end']) ?></span>
                    <span class="hour-card__pick">Start here</span>
                </span>
            </label>
        <?php else: ?>
            <div class="slot slot--quiet">
                <span class="slot__time"><?= show_hour($hourRow['start']) ?></span>
                <div class="hour-card hour-card--<?= $hourRow['state'] === 'past' ? 'past' : safe_text($hourRow['kind']) ?>">
                    <b><?= safe_text($hourRow['label']) ?></b>
                    <span><?= show_time($hourRow['start']) ?> - <?= show_time($hourRow['end']) ?></span>
                </div>
            </div>
        <?php endif; ?>
    <?php endforeach; ?>
    <?php if (($freeHoursPerDay[$chosenDay] ?? 0) === 0): ?>
        <p class="rail__empty">No free hours that day. Try another court or day.</p>
    <?php endif; ?>
</div>
