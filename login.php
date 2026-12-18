<?php
/**
 * login.php
 * ---------------------------------------------------------------------
 * Checks email + password and starts a logged-in session.
 */

require __DIR__ . '/includes/bootstrap.php';
require_guest(); // logged-in users don't need this page

$error = '';
$email = '';

if (is_post()) {
    verify_csrf();

    $email    = strtolower(input('email'));
    $password = $_POST['password'] ?? '';

    // Too many wrong passwords recently? Refuse before even checking this one.
    if (login_is_locked($email)) {
        $error = 'Too many failed attempts. Wait ' . LOGIN_WINDOW_MINUTES . ' minutes, then try again.';
    } else {
        // Look up the account by email.
        $stmt = db()->prepare('SELECT id, name, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch(); // false if no such email

        // Unknown email? Still run password_verify on a dummy hash so the reply takes
        // the same time either way (otherwise response time would reveal which emails exist).
        if (!$user) {
            password_verify('dummy', '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
        }

        // password_verify() hashes the typed password the same way and compares safely.
        if ($user && is_string($password) && password_verify($password, $user['password_hash'])) {

            // If PHP's default hashing got stronger since this hash was made, upgrade it now.
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $upd = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $upd->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }

            clear_failed_logins($email);                   // start the counter fresh
            login_user((int) $user['id']);                 // store the id in the session
            flash('success', 'Welcome back, ' . $user['name'] . '.');
            redirect('dashboard.php');
        }

        record_failed_login($email);                       // count this failure

        // Same message for "wrong email" and "wrong password" so attackers
        // can't find out which emails have accounts.
        $error = 'Incorrect email or password.';
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card">
    <div class="text-center mb-4">
        <i class="bi bi-journal-bookmark display-6" style="color:var(--ink)"></i>
        <h1 class="auth-brand mt-2"><?= e(APP_NAME) ?></h1>
        <p class="text-muted">Track your stock and spending in one place</p>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <?php if ($error): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php elseif (query('logged_out') === '1'): ?>
                <!-- logout.php sends us here with ?logged_out=1 -->
                <div class="alert alert-info">You have been logged out.</div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" id="email" name="email" type="email" value="<?= e($email) ?>" required autofocus>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" id="password" name="password" type="password" required>
                </div>
                <button class="btn btn-primary w-100" type="submit">Log in</button>
            </form>
        </div>
    </div>
    <p class="text-center mt-3">New here? <a href="register.php">Create an account</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
