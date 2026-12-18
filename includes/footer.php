<?php
/**
 * includes/footer.php
 * ---------------------------------------------------------------------
 * Bottom half of every page: closes <main>, loads JavaScript, ends the HTML.
 * A page can set $extraScripts (a string of <script> tags) before including this,
 * e.g. the dashboard adds its Chart.js code that way.
 */
?>
</main>

<footer class="text-center text-muted small py-3">
    <?= e(APP_NAME) ?>, built with PHP and MySQL
</footer>

<!-- Bootstrap's JavaScript (dropdowns, navbar toggle, closing alerts) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Our own small script (delete confirmations) -->
<script src="assets/js/app.js"></script>
<!-- Page-specific scripts, if the page defined any -->
<?= $extraScripts ?? '' ?>
</body>
</html>
