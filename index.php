<?php
require_once 'config.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'tx') {
        $accountId = (int)($_POST['account_id'] ?? 0);
        $direction = $_POST['direction'] ?? '';
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $note = trim($_POST['description'] ?? '');

        if ($accountId <= 0 || $amount <= 0 || !in_array($direction, ['DEPOSIT', 'WITHDRAWAL'], true)) {
            flash('error', 'Please select an account, valid operation, and positive amount.');
        } else {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare('SELECT id, balance, account_number FROM accounts WHERE id = ? FOR UPDATE');
                $stmt->execute([$accountId]);
                $acc = $stmt->fetch();

                if (!$acc) {
                    throw new RuntimeException('Selected account does not exist.');
                }

                $currentBal = (float)$acc['balance'];
                if ($direction === 'WITHDRAWAL' && $currentBal < $amount) {
                    throw new RuntimeException('Insufficient funds for withdrawal.');
                }

                $newBal = $direction === 'DEPOSIT' ? $currentBal + $amount : $currentBal - $amount;
                $upd = $pdo->prepare('UPDATE accounts SET balance = ? WHERE id = ?');
                $upd->execute([$newBal, $accountId]);

                $desc = $note !== '' ? $note : ($direction === 'DEPOSIT' ? 'Cash deposit' : 'Cash withdrawal');
                $ins = $pdo->prepare(
                    'INSERT INTO transactions (account_id, tx_type, amount, description) VALUES (?, ?, ?, ?)'
                );
                $ins->execute([$accountId, $direction, $amount, $desc]);

                $pdo->commit();
                flash('success', ucfirst(strtolower($direction)) . ' of $' . number_format($amount, 2) . ' completed on ' . $acc['account_number'] . '.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash('error', $e->getMessage());
            }
        }
    } elseif ($action === 'transfer') {
        $fromId = (int)($_POST['from_account_id'] ?? 0);
        $toId = (int)($_POST['to_account_id'] ?? 0);
        $amount = round((float)($_POST['amount'] ?? 0), 2);
        $note = trim($_POST['description'] ?? '');

        if ($fromId <= 0 || $toId <= 0 || $fromId === $toId || $amount <= 0) {
            flash('error', 'Choose two different accounts and a positive transfer amount.');
        } else {
            try {
                $pdo->beginTransaction();

                $ids = [$fromId, $toId];
                sort($ids);
                $stmt = $pdo->prepare('SELECT id, account_number, balance FROM accounts WHERE id IN (?, ?) FOR UPDATE');
                $stmt->execute($ids);
                $rows = [];
                foreach ($stmt->fetchAll() as $r) {
                    $rows[(int)$r['id']] = $r;
                }

                if (!isset($rows[$fromId], $rows[$toId])) {
                    throw new RuntimeException('One or both accounts were not found.');
                }

                $fromBal = (float)$rows[$fromId]['balance'];
                if ($fromBal < $amount) {
                    throw new RuntimeException('Insufficient balance in source account.');
                }

                $toBal = (float)$rows[$toId]['balance'];
                $pdo->prepare('UPDATE accounts SET balance = ? WHERE id = ?')->execute([$fromBal - $amount, $fromId]);
                $pdo->prepare('UPDATE accounts SET balance = ? WHERE id = ?')->execute([$toBal + $amount, $toId]);

                $baseDesc = $note !== '' ? $note : 'Account transfer';
                $txStmt = $pdo->prepare(
                    'INSERT INTO transactions (account_id, related_account_id, tx_type, amount, description)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $txStmt->execute([$fromId, $toId, 'TRANSFER_OUT', $amount, $baseDesc . ' to ' . $rows[$toId]['account_number']]);
                $txStmt->execute([$toId, $fromId, 'TRANSFER_IN', $amount, $baseDesc . ' from ' . $rows[$fromId]['account_number']]);

                $pdo->commit();
                flash('success', 'Transferred $' . number_format($amount, 2) . ' from ' . $rows[$fromId]['account_number'] . ' to ' . $rows[$toId]['account_number'] . '.');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                flash('error', $e->getMessage());
            }
        }
    }

    header('Location: index.php');
    exit;
}

$accounts = $pdo->query('SELECT * FROM accounts ORDER BY id ASC')->fetchAll();
$transactions = $pdo->query(
    'SELECT t.*, a.account_number, a.full_name
     FROM transactions t
     JOIN accounts a ON t.account_id = a.id
     ORDER BY t.id DESC
     LIMIT 25'
)->fetchAll();

$totalLiquidity = 0.0;
$savingsBalance = 0.0;
$checkingBalance = 0.0;
foreach ($accounts as $a) {
    $bal = (float)$a['balance'];
    $totalLiquidity += $bal;
    if ($a['account_type'] === 'Savings') {
        $savingsBalance += $bal;
    } else {
        $checkingBalance += $bal;
    }
}

$txSummary = $pdo->query(
    'SELECT tx_type, COUNT(*) AS cnt, COALESCE(SUM(amount), 0) AS total_amt
     FROM transactions
     GROUP BY tx_type'
)->fetchAll();

$txVolume = [
    'DEPOSIT' => 0.0,
    'WITHDRAWAL' => 0.0,
    'TRANSFER_OUT' => 0.0,
    'TRANSFER_IN' => 0.0,
];
$totalTxCount = 0;
foreach ($txSummary as $row) {
    $txVolume[$row['tx_type']] = (float)$row['total_amt'];
    $totalTxCount += (int)$row['cnt'];
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Dashboard — CoreBank</title>
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<nav class="navbar">
    <div class="brand"><span class="brand-dot"></span>CoreBank System</div>
    <div>
        <a href="index.php" class="active">Dashboard</a>
        <a href="create_account.php">Open Account</a>
        <a href="logout.php" class="logout-link">Logout (<?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?>)</a>
    </div>
</nav>

<main class="container">
    <?php if ($flash): ?>
        <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>">
            <?= htmlspecialchars($flash['message']) ?>
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card">
            <span class="stat-label">Total Bank Liquidity</span>
            <span class="stat-value">$<?= number_format($totalLiquidity, 2) ?></span>
            <span class="stat-sub">Across <?= count($accounts) ?> active accounts</span>
        </div>
        <div class="stat-card stat-green">
            <span class="stat-label">Savings Pool</span>
            <span class="stat-value">$<?= number_format($savingsBalance, 2) ?></span>
            <span class="stat-sub"><?= $totalLiquidity > 0 ? round(($savingsBalance / $totalLiquidity) * 100, 1) : 0 ?>% of total funds</span>
        </div>
        <div class="stat-card stat-amber">
            <span class="stat-label">Checking Pool</span>
            <span class="stat-value">$<?= number_format($checkingBalance, 2) ?></span>
            <span class="stat-sub"><?= $totalLiquidity > 0 ? round(($checkingBalance / $totalLiquidity) * 100, 1) : 0 ?>% of total funds</span>
        </div>
        <div class="stat-card stat-purple">
            <span class="stat-label">Ledger Entries</span>
            <span class="stat-value"><?= $totalTxCount ?></span>
            <span class="stat-sub">Recorded ACID transactions</span>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Balance Distribution (Savings vs. Checking)</h2>
            <div class="chart-box">
                <canvas id="accountTypeChart"></canvas>
            </div>
        </div>

        <div class="card">
            <h2>Transaction Volume Breakdown ($)</h2>
            <div class="chart-box">
                <?php if ($totalTxCount > 0): ?>
                    <canvas id="txTypeChart"></canvas>
                <?php else: ?>
                    <p class="empty-chart">No transactions yet. Submit a deposit or transfer below to populate this pie chart.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="grid-2">
        <div class="card">
            <h2>Deposit / Withdrawal</h2>
            <form method="POST">
                <input type="hidden" name="action" value="tx">
                <div class="form-group">
                    <label for="tx_account">Account</label>
                    <select id="tx_account" name="account_id" required>
                        <option value="">-- Select Account --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>">
                                <?= htmlspecialchars($acc['account_number'] . ' — ' . $acc['full_name'] . ' ($' . number_format((float)$acc['balance'], 2) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="direction">Transaction Type</label>
                    <select id="direction" name="direction">
                        <option value="DEPOSIT">Deposit</option>
                        <option value="WITHDRAWAL">Withdrawal</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tx_amount">Amount ($)</label>
                    <input type="number" id="tx_amount" name="amount" step="0.01" min="0.01" required>
                </div>

                <div class="form-group">
                    <label for="tx_desc">Description (Optional)</label>
                    <input type="text" id="tx_desc" name="description" placeholder="e.g., ATM withdrawal">
                </div>

                <button type="submit">Submit Transaction</button>
            </form>
        </div>

        <div class="card">
            <h2>Transfer Funds</h2>
            <form method="POST">
                <input type="hidden" name="action" value="transfer">
                <div class="form-group">
                    <label for="from_acc">From Account</label>
                    <select id="from_acc" name="from_account_id" required>
                        <option value="">-- Source Account --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>">
                                <?= htmlspecialchars($acc['account_number'] . ' — ' . $acc['full_name'] . ' ($' . number_format((float)$acc['balance'], 2) . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="to_acc">To Account</label>
                    <select id="to_acc" name="to_account_id" required>
                        <option value="">-- Destination Account --</option>
                        <?php foreach ($accounts as $acc): ?>
                            <option value="<?= (int)$acc['id'] ?>">
                                <?= htmlspecialchars($acc['account_number'] . ' — ' . $acc['full_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tr_amount">Amount ($)</label>
                    <input type="number" id="tr_amount" name="amount" step="0.01" min="0.01" required>
                </div>

                <div class="form-group">
                    <label for="tr_desc">Memo (Optional)</label>
                    <input type="text" id="tr_desc" name="description" placeholder="e.g., Tuition split">
                </div>

                <button type="submit">Send Transfer</button>
            </form>
        </div>
    </div>

    <div class="card">
        <h2>Accounts Overview</h2>
        <table>
            <thead>
                <tr>
                    <th>Account No.</th>
                    <th>Holder Name</th>
                    <th>Email</th>
                    <th>Type</th>
                    <th>Balance</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($accounts as $acc): ?>
                <tr>
                    <td><?= htmlspecialchars($acc['account_number']) ?></td>
                    <td><?= htmlspecialchars($acc['full_name']) ?></td>
                    <td><?= htmlspecialchars($acc['email']) ?></td>
                    <td><?= htmlspecialchars($acc['account_type']) ?></td>
                    <td><strong>$<?= number_format((float)$acc['balance'], 2) ?></strong></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Recent Transactions</h2>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th>Amount</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($transactions as $tx): ?>
                <?php $isCredit = in_array($tx['tx_type'], ['DEPOSIT', 'TRANSFER_IN'], true); ?>
                <tr>
                    <td><?= htmlspecialchars($tx['created_at']) ?></td>
                    <td><?= htmlspecialchars($tx['account_number'] . ' (' . $tx['full_name'] . ')') ?></td>
                    <td>
                        <span class="badge <?= $isCredit ? 'badge-in' : 'badge-out' ?>">
                            <?= htmlspecialchars($tx['tx_type']) ?>
                        </span>
                    </td>
                    <td><?= ($isCredit ? '+' : '-') . '$' . number_format((float)$tx['amount'], 2) ?></td>
                    <td><?= htmlspecialchars($tx['description']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</main>

<script>
const accountCtx = document.getElementById('accountTypeChart');
if (accountCtx) {
    new Chart(accountCtx, {
        type: 'doughnut',
        data: {
            labels: ['Savings ($)', 'Checking ($)'],
            datasets: [{
                data: [<?= json_encode($savingsBalance) ?>, <?= json_encode($checkingBalance) ?>],
                backgroundColor: ['#10b981', '#0284c7'],
                borderColor: '#ffffff',
                borderWidth: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '62%',
            plugins: {
                legend: { position: 'right' }
            }
        }
    });
}

const txCtx = document.getElementById('txTypeChart');
if (txCtx) {
    new Chart(txCtx, {
        type: 'pie',
        data: {
            labels: ['Deposits', 'Withdrawals', 'Transfers Out', 'Transfers In'],
            datasets: [{
                data: [
                    <?= json_encode($txVolume['DEPOSIT']) ?>,
                    <?= json_encode($txVolume['WITHDRAWAL']) ?>,
                    <?= json_encode($txVolume['TRANSFER_OUT']) ?>,
                    <?= json_encode($txVolume['TRANSFER_IN']) ?>
                ],
                backgroundColor: ['#10b981', '#ef4444', '#f59e0b', '#6366f1'],
                borderColor: '#ffffff',
                borderWidth: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'right' }
            }
        }
    });
}
</script>
</body>
</html>
