<?php
require 'config.php';
if (!isset($_SESSION['admin_logged'])) {
    header('Location: index.php');
    exit;
}

$from_month = $_GET['from_month'] ?? date('m');
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $to_month = (int)$_POST['to_month'];
    $confirm = isset($_POST['confirm']) ? true : false;

    // Prevent accidental overwrites unless confirmed
    if ($from_month == 1 && $to_month != 1 && !$confirm) {
        $message = "⚠️ You are copying JANUARY template to month {$to_month}. This will overwrite any existing template for that month. <br>
                    <form method='post' style='display:inline;'>
                        <input type='hidden' name='to_month' value='{$to_month}'>
                        <input type='hidden' name='confirm' value='1'>
                        <button type='submit' class='btn' style='background:#dc2626; color:white;'>✓ Confirm Copy Anyway</button>
                        <a href='admin_templates.php' class='btn'>Cancel</a>
                    </form>";
        include 'admin_header.php';
        exit;
    }

    // Check if source month has items
    $src_items = $pdo->prepare("SELECT item_text, display_order FROM template_items WHERE month=? ORDER BY display_order");
    $src_items->execute([$from_month]);
    $items = $src_items->fetchAll();

    if (empty($items)) {
        $message = "❌ Source month has no items to copy.";
    } else {
        try {
            // Delete target month's template if exists
            $pdo->prepare("DELETE FROM month_templates WHERE month=?")->execute([$to_month]);
            $pdo->prepare("INSERT INTO month_templates (month) VALUES (?)")->execute([$to_month]);

            // Copy items
            $insert = $pdo->prepare("INSERT INTO template_items (month, item_text, display_order) VALUES (?,?,?)");
            foreach ($items as $item) {
                $insert->execute([$to_month, $item['item_text'], $item['display_order']]);
            }

            $_SESSION['message'] = "✅ Copied from " . date('F', mktime(0, 0, 0, $from_month, 1)) . " to " . date('F', mktime(0, 0, 0, $to_month, 1));
            header("Location: admin_templates.php?month=$to_month");
            exit;
        } catch (PDOException $e) {
            $message = "❌ Error: " . $e->getMessage();
        }
    }
}

$months = [
    1 => 'January',
    2 => 'February',
    3 => 'March',
    4 => 'April',
    5 => 'May',
    6 => 'June',
    7 => 'July',
    8 => 'August',
    9 => 'September',
    10 => 'October',
    11 => 'November',
    12 => 'December'
];
?>
<!DOCTYPE html>
<html>

<head>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <title>Copy Template</title>
</head>

<body>
    <div class="container">
        <h2>📋 Copy Template</h2>
        <?php if ($message): ?>
            <div class="message" style="background: #fee2e2; color: #991b1b;"><?= $message ?></div>
        <?php endif; ?>

        <p><strong>From:</strong> <?= $months[$from_month] ?></p>

        <?php if (!isset($_POST['to_month']) || $message == ''): ?>
            <form method="post">
                <div class="form-group" style="margin: 20px 0;">
                    <label><strong>Copy to month:</strong></label>
                    <select name="to_month" required style="padding: 10px; margin-left: 10px; border-radius: 8px; border: 1px solid #cbd5e1;">
                        <?php foreach ($months as $num => $name): ?>
                            <?php if ($num != $from_month): ?>
                                <option value="<?= $num ?>"><?= $name ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>

                <?php if ($from_month == 1): ?>
                    <div style="background: #fef3c7; padding: 15px; border-radius: 8px; margin: 15px 0; border-left: 4px solid #f59e0b;">
                        ⚠️ <strong>Warning:</strong> You are copying the <strong>JANUARY</strong> template.
                        This will overwrite the destination month's template. Other months will NOT be automatically affected.
                    </div>
                <?php endif; ?>

                <div class="action-bar">
                    <button type="submit" class="btn royal">Copy Template</button>
                    <a href="admin_templates.php?month=<?= $from_month ?>" class="btn">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>
</body>

</html>