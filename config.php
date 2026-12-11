<?php
session_start();

$host = '127.0.0.1';
$db   = 'sorlivan_db';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO("mysql:host=$host;charset=$charset", $user, $pass, $options);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$db`");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admins (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            full_name VARCHAR(120) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS accounts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_number VARCHAR(20) NOT NULL UNIQUE,
            full_name VARCHAR(120) NOT NULL,
            email VARCHAR(120) NOT NULL,
            account_type ENUM('Savings', 'Checking') NOT NULL DEFAULT 'Savings',
            balance DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS transactions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            account_id INT NOT NULL,
            related_account_id INT NULL,
            tx_type ENUM('DEPOSIT', 'WITHDRAWAL', 'TRANSFER_IN', 'TRANSFER_OUT') NOT NULL,
            amount DECIMAL(12, 2) NOT NULL,
            description VARCHAR(255) DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_tx_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
            CONSTRAINT fk_tx_related FOREIGN KEY (related_account_id) REFERENCES accounts(id) ON DELETE SET NULL
        )
    ");

    $adminStmt = $pdo->prepare("SELECT id, password_hash FROM admins WHERE username = ? LIMIT 1");
    $adminStmt->execute(['admin']);
    $existingAdmin = $adminStmt->fetch();

    if (!$existingAdmin) {
        $defaultHash = password_hash('admin123', PASSWORD_DEFAULT);
        $insAdmin = $pdo->prepare("INSERT INTO admins (username, password_hash, full_name) VALUES (?, ?, ?)");
        $insAdmin->execute(['admin', $defaultHash, 'System Administrator']);
    } elseif (!password_verify('admin123', $existingAdmin['password_hash'])) {
        $repairedHash = password_hash('admin123', PASSWORD_DEFAULT);
        $updAdmin = $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?");
        $updAdmin->execute([$repairedHash, (int)$existingAdmin['id']]);
    }

    $accCheck = $pdo->query("SELECT COUNT(*) FROM accounts")->fetchColumn();
    if ((int)$accCheck === 0) {
        $pdo->exec("
            INSERT INTO accounts (account_number, full_name, email, account_type, balance) VALUES
            ('ACC-1001', 'Sokha Chan', 'sokha@example.com', 'Savings', 1500.00),
            ('ACC-1002', 'Dara Meas', 'dara@example.com', 'Checking', 850.00)
        ");
    }
} catch (PDOException $e) {
    die('Database connection failed: ' . htmlspecialchars($e->getMessage()));
}

function flash(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array {
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function require_admin(): void {
    if (empty($_SESSION['admin_id'])) {
        flash('error', 'Please log in as an administrator to access the system.');
        header('Location: login.php');
        exit;
    }
}
