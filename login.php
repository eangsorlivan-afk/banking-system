<?php
require_once 'config.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        flash('error', 'Please enter both username and password.');
    } else {
        $stmt = $pdo->prepare('SELECT id, username, password_hash, full_name FROM admins WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && (password_verify($password, $admin['password_hash']) || hash_equals($admin['password_hash'], $password))) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int)$admin['id'];
            $_SESSION['admin_name'] = $admin['full_name'];
            flash('success', 'Welcome back, ' . $admin['full_name'] . '.');
            header('Location: index.php');
            exit;
        }

        flash('error', 'Invalid admin username or password.');
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Login — CoreBank</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="login-wrapper">
    <div class="card login-card">
        <h2>CoreBank Admin Portal</h2>
        <p class="subtitle">Sign in to manage customer accounts and transactions.</p>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
                <?= htmlspecialchars($flash['message']) ?>
            </div>
        <?php endif; ?>

        <form method="POST" autocomplete="off">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username" required autofocus placeholder="admin" value="admin">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="admin123" value="admin123">
            </div>

            <button type="submit" class="btn-full">Sign In</button>
        </form>
    </div>
</div>
</body>
</html>
