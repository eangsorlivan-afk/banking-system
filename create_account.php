<?php
require_once 'config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $accountType = $_POST['account_type'] ?? 'Savings';
    $initialDeposit = (float)($_POST['initial_deposit'] ?? 0);

    if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Please enter a valid full name and email address.');
    } elseif (!in_array($accountType, ['Savings', 'Checking'], true)) {
        flash('error', 'Invalid account type selected.');
    } elseif ($initialDeposit < 0) {
        flash('error', 'Initial deposit cannot be negative.');
    } else {
        try {
            $pdo->beginTransaction();

            $accountNumber = 'ACC-' . random_int(1000, 9999);
            $stmt = $pdo->prepare(
                'INSERT INTO accounts (account_number, full_name, email, account_type, balance)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$accountNumber, $fullName, $email, $accountType, $initialDeposit]);
            $newId = (int)$pdo->lastInsertId();

            if ($initialDeposit > 0) {
                $txStmt = $pdo->prepare(
                    'INSERT INTO transactions (account_id, tx_type, amount, description)
                     VALUES (?, "DEPOSIT", ?, "Initial account opening deposit")'
                );
                $txStmt->execute([$newId, $initialDeposit]);
            }

            $pdo->commit();
            flash('success', "Account {$accountNumber} created for {$fullName}.");
            header('Location: index.php');
            exit;
        } catch (PDOException $e) {
            $pdo->rollBack();
            flash('error', 'Could not create account: ' . $e->getMessage());
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Open Account — CoreBank</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
<nav class="navbar">
    <div class="brand"><span class="brand-dot"></span>CoreBank System</div>
    <div>
        <a href="index.php">Dashboard</a>
        <a href="create_account.php" class="active">Open Account</a>
        <a href="logout.php" class="logout-link">Logout</a>
    </div>
</nav>

<main class="container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
            <?= htmlspecialchars($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="card" style="max-width: 540px; margin: 0 auto;">
        <h2>Open a New Bank Account</h2>
        <form method="POST">
            <div class="form-group">
                <label for="full_name">Customer Full Name</label>
                <input type="text" id="full_name" name="full_name" required placeholder="e.g., Pisey Sao">
            </div>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required placeholder="pisey@example.com">
            </div>

            <div class="form-group">
                <label for="account_type">Account Type</label>
                <select id="account_type" name="account_type">
                    <option value="Savings">Savings</option>
                    <option value="Checking">Checking</option>
                </select>
            </div>

            <div class="form-group">
                <label for="initial_deposit">Initial Deposit ($)</label>
                <input type="number" id="initial_deposit" name="initial_deposit" step="0.01" min="0" value="0.00">
            </div>

            <button type="submit">Create Account</button>
        </form>
    </div>
</main>
</body>
</html>
