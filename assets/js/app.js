/**
 * assets/js/app.js
 * ---------------------------------------------------------------------
 * Asks "Are you sure?" before any form marked with data-confirm is submitted.
 * Example in PHP:  <form method="post" action="product_delete.php" data-confirm="Delete this product?">
 */

// Wait until the page's HTML has fully loaded.
document.addEventListener('DOMContentLoaded', function () {
    // Find every form that has a data-confirm attribute.
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        // Run this function whenever that form is submitted.
        form.addEventListener('submit', function (event) {
            // Show the browser's OK/Cancel box with the form's message.
            if (!window.confirm(form.dataset.confirm)) {
                // User pressed Cancel: stop the form from being sent.
                event.preventDefault();
            }
        });
    });
});
