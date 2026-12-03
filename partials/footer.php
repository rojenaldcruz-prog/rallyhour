<?php
$pageScript = $pageScript ?? '';
?>
</main>

<footer class="footer">
    <div class="wrap footer__inner">
        <div>
            <a class="logo" href="<?= page_link('index.php') ?>"><i aria-hidden="true"></i>Rally Hour</a>
            <p>Book a court by the hour or join a game. For pickleball and badminton venues in Cavite.</p>
        </div>
        <div class="footer__links">
            <a href="<?= page_link('games.php') ?>">Games</a>
            <a href="<?= page_link('courts.php') ?>">Courts</a>
            <a href="<?= page_link('signup_venue.php') ?>">List your venue</a>
        </div>
    </div>
    <p class="wrap footer__small">&copy; <?= date('Y') ?> Rally Hour</p>
</footer>

<script src="<?= file_link('js/main.js') ?>" defer></script>
<?php if ($pageScript !== ''): ?>
    <script src="<?= file_link($pageScript) ?>" defer></script>
<?php endif; ?>
</body>
</html>
