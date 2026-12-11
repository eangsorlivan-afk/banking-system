CREATE DATABASE IF NOT EXISTS sorlivan_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sorlivan_db;

CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(120) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS accounts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    account_number VARCHAR(20) NOT NULL UNIQUE,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(120) NOT NULL,
    account_type ENUM('Savings', 'Checking') NOT NULL DEFAULT 'Savings',
    balance DECIMAL(12, 2) NOT NULL DEFAULT 0.00,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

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
);

DELETE FROM admins WHERE username = 'admin';
INSERT INTO admins (username, password_hash, full_name) VALUES
('admin', '$2y$10$abcdefghijklmnopqrstuuEZ4tpXm4W5SeJkDbuNdfJ.CF0.Wc2V2', 'System Administrator');

INSERT IGNORE INTO accounts (account_number, full_name, email, account_type, balance) VALUES
('ACC-1001', 'Sokha Chan', 'sokha@example.com', 'Savings', 1500.00),
('ACC-1002', 'Dara Meas', 'dara@example.com', 'Checking', 850.00);
