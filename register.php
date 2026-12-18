<?php
/**
 * register.php
 * ---------------------------------------------------------------------
 * Sign-up form. Creates a user, hashes the password, adds starter
 * categories, logs the new user in and opens the dashboard.
 */

require __DIR__ . '/includes/bootstrap.php';
require_guest(); // already logged in? go to the dashboard instead

$errors = [];    // validation messages shown above the form
$name   = '';    // remember typed values so the form isn't emptied on error
$email  = '';

// ---------- Handle the submitted form ----------
if (is_post()) {
    verify_csrf();                              // reject forged submissions

    $name     = input('name');                  // trimmed text fields
    $email    = strtolower(input('email'));     // store emails in lower case
    $password = $_POST['password'] ?? '';       // passwords are NOT trimmed (spaces are allowed)
    $confirm  = $_POST['password_confirm'] ?? '';

    // Validate every field and collect all problems at once.
    if ($name === '' || mb_strlen($name) > 100) {
        $errors[] = 'Name is required (maximum 100 characters).';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!is_string($password) || strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The two passwords do not match.';
    }

    // Only hit the database if the basic checks passed.
    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ?'); // ? is filled in safely by execute()
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $errors[] = 'An account with this email already exists. Try logging in.';
        }
    }

    // Everything valid: create the account.
    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction(); // user + categories are saved together, or not at all

            $stmt = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)');
            // password_hash() makes a salted bcrypt hash; the plain password is never saved.
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);

            $userId = (int) $pdo->lastInsertId(); // the id MySQL just generated
            create_default_categories($userId);   // Rent, Utilities, Electronics...

            $pdo->commit();                       // make both inserts permanent
        } catch (PDOException $ex) {
            $pdo->rollBack();
            // 23000 = unique key broken: someone registered this email a split second earlier.
            if ($ex->getCode() !== '23000') {
                throw $ex;
            }
            $errors[] = 'An account with this email already exists. Try logging in.';
        }

        if (!$errors) {
            login_user($userId);                  // log them straight in
            flash('success', 'Welcome, ' . $name . '. Your account is ready.');
            redirect('dashboard.php');
        }
    }
}

// ---------- Show the page ----------
$pageTitle = 'Create account';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card">
    <div class="text-center mb-4">
        <i class="bi bi-journal-bookmark display-6" style="color:var(--ink)"></i>
        <h1 class="auth-brand mt-2"><?= e(APP_NAME) ?></h1>
        <p class="text-muted">Create your free account</p>
    </div>

    <div class="card">
        <div class="card-body p-4">
            <?php if ($errors): ?>
                <!-- List every validation problem -->
                <div class="alert alert-danger"><ul class="mb-0">
                    <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                </ul></div>
            <?php endif; ?>

            <form method="post" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label" for="name">Full name</label>
                    <input class="form-control" id="name" name="name" value="<?= e($name) ?>" maxlength="100" required autofocus>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="email">Email</label>
                    <input class="form-control" id="email" name="email" type="email" value="<?= e($email) ?>" maxlength="190" required>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" id="password" name="password" type="password" minlength="8" required>
                    <div class="form-text">At least 8 characters.</div>
                </div>
                <div class="mb-4">
                    <label class="form-label" for="password_confirm">Confirm password</label>
                    <input class="form-control" id="password_confirm" name="password_confirm" type="password" minlength="8" required>
                </div>
                <button class="btn btn-primary w-100" type="submit">Create account</button>
            </form>
        </div>
    </div>
    <p class="text-center mt-3">Already have an account? <a href="login.php">Log in</a></p>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
