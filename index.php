<?php require 'config.php'; ?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Maintenance Scheduler</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <div class="container">
        <header>
            <h1>📋 Scheduled Maintenance System</h1>
            <?php if (!isset($_SESSION['admin_logged'])): ?>
                <form method="post" class="admin-login">
                    <input type="password" name="admin_pass" placeholder="Admin password" required>
                    <button type="submit">Admin Login</button>
                </form>
            <?php else: ?>
                <div class="admin-bar">
                    <span>✅ Admin mode</span>
                    <!-- <a href="admin_templates.php" class="btn royal">📝 Manage Monthly Forms</a> -->
                    <a href="logout.php" class="btn">Logout</a>
                </div>
            <?php endif; ?>
        </header>

        <div class="year-selector">
            <form method="get">
                <label>Year: </label>
                <select name="year">
                    <?php $currentYear = date('Y');
                    for ($y = $currentYear - 1; $y <= $currentYear + 1; $y++): ?>
                        <option value="<?= $y ?>" <?= (($_GET['year'] ?? $currentYear) == $y) ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endfor; ?>
                </select>
                <button type="submit" class="btn royal">Switch</button>
            </form>
        </div>

        <?php
        $year = $_GET['year'] ?? date('Y');
        $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        $transmitters = ['TX1', 'TX2', 'TX3'];
        ?>

        <div class="dashboard">
            <?php foreach ($transmitters as $tx): ?>
                <div class="tx-card">
                    <h2><?= $tx ?></h2>
                    <div class="month-grid">
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <a href="maintenance_form.php?tx=<?= $tx ?>&year=<?= $year ?>&month=<?= $m ?>" class="month-link">
                                <?= $months[$m - 1] ?>
                            </a>
                        <?php endfor; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</body>

</html>