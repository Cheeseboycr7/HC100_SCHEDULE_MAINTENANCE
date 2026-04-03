<?php
require 'config.php';
if (!isset($_SESSION['admin_logged'])) {
    header('Location: index.php');
    exit;
}

$month = $_GET['month'] ?? date('m');
$message = '';

// Handle save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_template'])) {
    try {
        // Ensure template row exists for this month
        $stmt = $pdo->prepare("INSERT IGNORE INTO month_templates (month) VALUES (?)");
        $stmt->execute([$month]);

        // Update existing items
        if (isset($_POST['item_id']) && is_array($_POST['item_id'])) {
            foreach ($_POST['item_id'] as $order => $id) {
                if (!empty($id)) {
                    $text = $_POST['item_text'][$order] ?? '';
                    $stmt = $pdo->prepare("UPDATE template_items SET item_text=?, display_order=? WHERE id=? AND month=?");
                    $stmt->execute([$text, $order, $id, $month]);
                }
            }
        }

        // Add new items - FIXED VERSION (no subquery)
        if (!empty($_POST['new_item_text']) && is_array($_POST['new_item_text'])) {
            // Get current max display_order
            $stmt = $pdo->prepare("SELECT COALESCE(MAX(display_order), -1) FROM template_items WHERE month = ?");
            $stmt->execute([$month]);
            $maxOrder = $stmt->fetchColumn();

            foreach ($_POST['new_item_text'] as $newText) {
                if (trim($newText) !== '') {
                    $maxOrder++;
                    $stmt = $pdo->prepare("INSERT INTO template_items (month, item_text, display_order) VALUES (?, ?, ?)");
                    $stmt->execute([$month, trim($newText), $maxOrder]);
                }
            }
        }

        // Delete marked items
        if (!empty($_POST['delete_ids']) && is_array($_POST['delete_ids'])) {
            $ids = array_map('intval', $_POST['delete_ids']);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("DELETE FROM template_items WHERE id IN ($placeholders) AND month=?");
            $params = array_merge($ids, [$month]);
            $stmt->execute($params);
        }

        $message = "✅ Template for " . date('F', mktime(0, 0, 0, $month, 1)) . " saved. It will be used for all years.";
    } catch (PDOException $e) {
        $message = "❌ Error: " . $e->getMessage();
    }
}

// Load existing items for this month
$items = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM template_items WHERE month=? ORDER BY display_order");
    $stmt->execute([$month]);
    $items = $stmt->fetchAll();
} catch (PDOException $e) {
    // Table might be empty, that's fine
    $items = [];
}
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Edit Monthly Form (All Years)</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@latest/Sortable.min.js"></script>
    <!-- For PDF export -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js" integrity="sha512-GsLlZN/3F2ErC5ifS5QtgpiJtWd43JWSuIgh7mbzZ8zBps+dvLusV+eNQATqgA/HdeKFVgA5v3S/cIrLF7QnIg==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <!-- For Excel export (SheetJS) -->
    <script src="https://cdn.sheetjs.com/xlsx-0.20.2/package/dist/xlsx.full.min.js"></script>
    <style>
        .drag-handle-cell {
            cursor: grab;
            width: 40px;
            text-align: center;
            font-size: 1.2rem;
            user-select: none;
        }

        .drag-handle-cell:active {
            cursor: grabbing;
        }

        .items-table {
            width: 100%;
            border-collapse: collapse;
        }

        .items-table th,
        .items-table td {
            padding: 12px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }

        .items-table th {
            background: #f1f5f9;
            text-align: left;
        }

        .items-table textarea {
            width: 100%;
            padding: 8px;
            font-family: 'Poppins', monospace;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
        }

        .new-items {
            margin-top: 20px;
            padding: 20px;
            background: #f8fafc;
            border-radius: 12px;
        }

        .new-items textarea {
            width: 100%;
            margin: 8px 0;
            padding: 8px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: 'Poppins', monospace;
        }

        .action-bar {
            margin-top: 20px;
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .message {
            background: #dcfce7;
            color: #166534;
            padding: 12px;
            border-radius: 12px;
            margin: 15px 0;
        }

        .drag-handle-cell {
            cursor: grab;
            width: 40px;
            text-align: center;
            font-size: 1.2rem;
            user-select: none;
        }

        .drag-handle-cell:active {
            cursor: grabbing;
        }
    </style>
</head>

<body>
    <div class="container">
        <h1>✏️ Edit Maintenance Items for <?= date('F', mktime(0, 0, 0, $month, 1)) ?></h1>
        <p style="color: #1e3a8a; margin-bottom: 20px;"><strong>Note:</strong> Changes here apply to <strong>all years</strong> (2025, 2026, 2027...)</p>
        <a href="index.php" class="btn">⬅ Back to Dashboard</a>
        <?php if ($message): ?><div class="message"><?= $message ?></div><?php endif; ?>

        <form method="post">
            <div class="template-editor">
                <table class="items-table">
                    <thead>
                        <tr>
                            <th style="width: 50px">Order</th>
                            <th>Maintenance Item</th>
                            <th style="width: 80px">Delete</th>
                        </tr>
                    </thead>
                    <tbody id="sortable-items">
                        <?php foreach ($items as $idx => $item): ?>
                            <tr data-id="<?= $item['id'] ?>">
                                <td class="drag-handle-cell">☰ <input type="hidden" name="item_id[<?= $idx ?>]" value="<?= $item['id'] ?>"></td>
                                <td><textarea name="item_text[<?= $idx ?>]" rows="2" style="width:100%"><?= htmlspecialchars($item['item_text']) ?></textarea></td>
                                <td><input type="checkbox" name="delete_ids[]" value="<?= $item['id'] ?>"></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="new-items">
                    <h3>➕ Add New Items</h3>
                    <div id="new-items-container">
                        <textarea name="new_item_text[]" rows="2" placeholder="e.g., Check cooling fans"></textarea>
                    </div>
                    <button type="button" onclick="addNewItemField()" class="btn">+ Add another item</button>
                </div>
            </div>
            <div class="action-bar">
                <button type="submit" name="save_template" class="btn royal">💾 Save Template (for all years)</button>
            </div>
        </form>
    </div>
    <script>
        // Initialize Sortable if there are rows
        const tbody = document.getElementById('sortable-items');
        if (tbody && tbody.children.length > 0 && tbody.children[0].cells && tbody.children[0].cells.length > 1) {
            new Sortable(tbody, {
                handle: '.drag-handle-cell',
                animation: 150,
                onEnd: function() {
                    let rows = document.querySelectorAll('#sortable-items tr');
                    rows.forEach((row, newIndex) => {
                        let idInput = row.querySelector('input[name^="item_id"]');
                        if (idInput) idInput.name = `item_id[${newIndex}]`;
                        let textarea = row.querySelector('textarea[name^="item_text"]');
                        if (textarea) textarea.name = `item_text[${newIndex}]`;
                    });
                }
            });
        }

        function addNewItemField() {
            let container = document.getElementById('new-items-container');
            let newTextarea = document.createElement('textarea');
            newTextarea.name = 'new_item_text[]';
            newTextarea.rows = 2;
            newTextarea.placeholder = 'Another maintenance item';
            container.appendChild(newTextarea);
        }
        new Sortable(document.getElementById('sortable-items'), {
            handle: '.drag-handle-cell',
            animation: 150,
            onEnd: function() {
                // Rename all name attributes to maintain correct order on submit
                let rows = document.querySelectorAll('#sortable-items tr');
                rows.forEach((row, newIndex) => {
                    let idInput = row.querySelector('input[name^="item_id"]');
                    if (idInput) idInput.name = `item_id[${newIndex}]`;
                    let textarea = row.querySelector('textarea[name^="item_text"]');
                    if (textarea) textarea.name = `item_text[${newIndex}]`;
                });
            }
        });
    </script>
</body>

</html>