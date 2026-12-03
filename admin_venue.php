<?php
require_once __DIR__ . '/config/connection.php';
require_once __DIR__ . '/config/functions.php';
require_once __DIR__ . '/config/security.php';

$venueRecord = manager_venue($dbConnection);

$formInput  = take_form_input();
$formErrors = $formInput['errors'];
$formValues = $formInput['values'];
$fieldValues = [
    'venue_name'     => $venueRecord['VenueName'],
    'street_address' => $venueRecord['StreetAddress'],
    'city'           => $venueRecord['City'],
    'opens_at'       => substr($venueRecord['OpensAt'], 0, 5),
    'closes_at'      => substr($venueRecord['ClosesAt'], 0, 5),
    'contact_number' => $venueRecord['ContactNumber'] ?? '',
    'about'          => $venueRecord['About'] ?? '',
];
foreach ($fieldValues as $fieldName => $savedValue) {
    if (isset($formValues[$fieldName]) && is_string($formValues[$fieldName])) {
        $fieldValues[$fieldName] = $formValues[$fieldName];
    }
}

$hourList = hour_choices('00:00:00', '23:00:00', true);

$tabTitle = 'Venue details';
require __DIR__ . '/partials/header.php';
?>

<div class="wrap">
    <div class="admin-head">
        <div>
            <h1 class="page-title">Venue details</h1>
            <p class="page-lead">What players see on your venue page.</p>
        </div>
        <a class="btn btn--ghost btn--sm" href="<?= page_link('court_venue.php?id=' . $venueRecord['VenueID']) ?>">See the venue page</a>
    </div>

    <form class="admin-split admin-split--photo" method="post" action="<?= page_link('process/admin_venue_save_process.php') ?>" enctype="multipart/form-data">
        <?= form_token_field() ?>

        <section class="panel venue-photo">
            <h2>Photo</h2>
            <img src="<?= safe_text(photo_link($venueRecord['PhotoFile'])) ?>" alt="<?= safe_text($venueRecord['VenueName']) ?>">
            <div class="field">
                <label for="photo">New photo <span class="muted">(JPG, PNG or WebP, up to 5 MB)</span></label>
                <input class="input input--file <?= isset($formErrors['photo']) ? 'has-error' : '' ?>" type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">
                <?= error_text($formErrors, 'photo') ?>
            </div>
            <?php if ($venueRecord['PhotoFile']): ?>
                <label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove the photo (show the default court picture)</label>
            <?php endif; ?>
        </section>

        <section class="panel">
            <h2>Details</h2>
            <div class="field">
                <label for="venue_name">Venue name</label>
                <input class="input <?= isset($formErrors['venue_name']) ? 'has-error' : '' ?>" id="venue_name" name="venue_name" maxlength="100" value="<?= safe_text($fieldValues['venue_name']) ?>">
                <?= error_text($formErrors, 'venue_name') ?>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="street_address">Street address</label>
                    <input class="input <?= isset($formErrors['street_address']) ? 'has-error' : '' ?>" id="street_address" name="street_address" maxlength="200" value="<?= safe_text($fieldValues['street_address']) ?>">
                    <?= error_text($formErrors, 'street_address') ?>
                </div>
                <div class="field">
                    <label for="city">City</label>
                    <input class="input <?= isset($formErrors['city']) ? 'has-error' : '' ?>" id="city" name="city" maxlength="60" value="<?= safe_text($fieldValues['city']) ?>">
                    <?= error_text($formErrors, 'city') ?>
                </div>
            </div>
            <div class="field-row">
                <div class="field">
                    <label for="opens_at">Opens at</label>
                    <select class="select <?= isset($formErrors['opens_at']) ? 'has-error' : '' ?>" id="opens_at" name="opens_at">
                        <?php foreach ($hourList as $timeValue => $timeText): ?>
                            <option value="<?= $timeValue ?>" <?= $fieldValues['opens_at'] === $timeValue ? 'selected' : '' ?>><?= $timeText ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= error_text($formErrors, 'opens_at') ?>
                </div>
                <div class="field">
                    <label for="closes_at">Closes at</label>
                    <select class="select <?= isset($formErrors['closes_at']) ? 'has-error' : '' ?>" id="closes_at" name="closes_at">
                        <?php foreach ($hourList as $timeValue => $timeText): ?>
                            <?php if ($timeValue !== '00:00'): ?>
                                <option value="<?= $timeValue ?>" <?= $fieldValues['closes_at'] === $timeValue ? 'selected' : '' ?>><?= $timeText ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                    <?= error_text($formErrors, 'closes_at') ?>
                </div>
            </div>
            <p class="field-help" style="margin: -8px 0 16px;">Hours can't be shortened past bookings, games or closed hours that are already planned.</p>
            <div class="field">
                <label for="contact_number">Contact number <span class="muted">(optional)</span></label>
                <input class="input <?= isset($formErrors['contact_number']) ? 'has-error' : '' ?>" id="contact_number" name="contact_number" maxlength="20" value="<?= safe_text($fieldValues['contact_number']) ?>">
                <?= error_text($formErrors, 'contact_number') ?>
            </div>
            <div class="field">
                <label for="about">About the venue <span class="muted">(optional)</span></label>
                <textarea class="textarea <?= isset($formErrors['about']) ? 'has-error' : '' ?>" id="about" name="about" maxlength="1000"><?= safe_text($fieldValues['about']) ?></textarea>
                <?= error_text($formErrors, 'about') ?>
            </div>
            <button class="btn btn--accent" type="submit">Save venue</button>
        </section>
    </form>
</div>

<?php require __DIR__ . '/partials/footer.php'; ?>
