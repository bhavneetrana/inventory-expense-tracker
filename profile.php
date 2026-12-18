<?php
/**
 * profile.php
 * ---------------------------------------------------------------------
 * Lets the logged-in user change their name and their password.
 * The page has two separate forms; a hidden "action" field tells them apart.
 */

require __DIR__ . '/includes/bootstrap.php';
require_login();

$user   = current_user();
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = input('action'); // "profile" or "password"

    // ---------- Form 1: update name ----------
    if ($action === 'profile') {
        $name = input('name');
        if ($name === '' || mb_strlen($name) > 100) {
            $errors[] = 'Name is required (maximum 100 characters).';
        } else {
            $stmt = db()->prepare('UPDATE users SET name = ? WHERE id = ?');
            $stmt->execute([$name, user_id()]);
            flash('success', 'Your name was updated.');
            redirect('profile.php'); // reload so the navbar shows the new name
        }
    }

    // ---------- Form 2: change password ----------
    if ($action === 'password') {
        $current = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password'] ?? '';
        $confirm = $_POST['new_password_confirm'] ?? '';

        // Read the stored hash so we can check the current password.
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([user_id()]);
        $hash = (string) $stmt->fetchColumn();

        if (!is_string($current) || !password_verify($current, $hash)) {
            $errors[] = 'Your current password is incorrect.';
        }
        if (!is_string($new) || strlen($new) < 8) {
            $errors[] = 'The new password must be at least 8 characters.';
        }
        if ($new !== $confirm) {
            $errors[] = 'The new passwords do not match.';
        }

        if (!$errors) {
            $stmt = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $stmt->execute([password_hash($new, PASSWORD_DEFAULT), user_id()]);
            session_regenerate_id(true); // new session id after a credential change
            flash('success', 'Your password was changed.');
            redirect('profile.php');
        }
    }
}

$pageTitle = 'Profile';
require __DIR__ . '/includes/header.php';
?>
<h1 class="h3 mb-4">Profile</h1>

<?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0">
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
    </ul></div>
<?php endif; ?>

<div class="row g-4">
    <!-- Account details -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">Account details</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="mb-3">
                        <label class="form-label" for="name">Name</label>
                        <input class="form-control" id="name" name="name" value="<?= e($user['name']) ?>" maxlength="100" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Email</label>
                        <!-- Email is the login id, so it is shown but not editable here -->
                        <input class="form-control" value="<?= e($user['email']) ?>" disabled>
                    </div>
                    <p class="text-muted small">Member since <?= e(date('d M Y', strtotime($user['created_at']))) ?></p>
                    <button class="btn btn-primary" type="submit">Save name</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Change password -->
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header bg-white fw-semibold">Change password</div>
            <div class="card-body">
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <div class="mb-3">
                        <label class="form-label" for="current_password">Current password</label>
                        <input class="form-control" id="current_password" name="current_password" type="password" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New password</label>
                        <input class="form-control" id="new_password" name="new_password" type="password" minlength="8" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="new_password_confirm">Confirm new password</label>
                        <input class="form-control" id="new_password_confirm" name="new_password_confirm" type="password" minlength="8" required>
                    </div>
                    <button class="btn btn-warning" type="submit">Change password</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
