<?php
/**
 * logout.php
 * ---------------------------------------------------------------------
 * Ends the session. Only accepts POST (the "Log out" button in the navbar)
 * so that a plain link or image on another site can't log you out.
 */

require __DIR__ . '/includes/bootstrap.php';

// Someone typed the URL directly (GET): just go back to the dashboard.
if (!is_post()) {
    redirect('dashboard.php');
}

verify_csrf();   // make sure the button really came from our page
logout_user();   // wipe the session data and its cookie

// The session is gone, so we can't use flash(); pass a flag in the URL instead.
redirect('login.php?logged_out=1');
