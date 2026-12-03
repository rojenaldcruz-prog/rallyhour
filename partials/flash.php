<?php
$waitingMessages = take_messages();
?>
<?php if (count($waitingMessages) > 0): ?>
    <div class="wrap messages">
        <?php foreach ($waitingMessages as $message): ?>
            <p class="message message--<?= safe_text($message['kind']) ?>" role="alert"><?= safe_text($message['text']) ?></p>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
