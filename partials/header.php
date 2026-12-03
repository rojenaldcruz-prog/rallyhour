<?php
$tabTitle  = $tabTitle ?? '';
$bodyClass = $bodyClass ?? '';
$fullTitle = 'Rally Hour';
if ($tabTitle !== '') {
    $fullTitle = $tabTitle . ' | Rally Hour';
}
?>
<!DOCTYPE html>
<html lang="en" class="no-js">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= safe_text($fullTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Sora:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= file_link('css/style.css') ?>">
</head>
<body class="<?= safe_text($bodyClass) ?>">

<?php require __DIR__ . '/nav.php'; ?>

<main class="page">
    <?php require __DIR__ . '/flash.php'; ?>
