<?php
require 'config.php';

$tx = $_GET['tx'] ?? 'TX1';
$year = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('m'));
$message = '';
$messageType = '';

// Check if user is admin
$isAdmin = isset($_SESSION['admin_logged']);

// IMPORTANT: Ensure month template exists before anything else
$stmt = $pdo->prepare("INSERT IGNORE INTO month_templates (month) VALUES (?)");
$stmt->execute([$month]);

// Handle AJAX requests for adding items
if ($isAdmin && isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'add_item') {
    header('Content-Type: application/json');
    $newItemText = trim($_POST['new_item_text'] ?? '');
    $targetMonth = (int)($_POST['month'] ?? $month); // Get the month from request

    if (empty($newItemText)) {
        echo json_encode(['success' => false, 'message' => 'Item text cannot be empty']);
        exit;
    }

    try {
        // Ensure the month template exists
        $stmt = $pdo->prepare("INSERT IGNORE INTO month_templates (month) VALUES (?)");
        $stmt->execute([$targetMonth]);

        // Get current max display_order for THIS month
        $stmt = $pdo->prepare("SELECT COALESCE(MAX(display_order), -1) FROM template_items WHERE month = ?");
        $stmt->execute([$targetMonth]);
        $maxOrder = $stmt->fetchColumn();

        // Insert the new item for this specific month
        $stmt = $pdo->prepare("INSERT INTO template_items (month, item_text, display_order) VALUES (?, ?, ?)");
        $stmt->execute([$targetMonth, $newItemText, $maxOrder + 1]);
        $newId = $pdo->lastInsertId();

        echo json_encode([
            'success' => true,
            'message' => 'Item added successfully to ' . date('F', mktime(0, 0, 0, $targetMonth, 1)) . ' template',
            'item_id' => $newId,
            'item_text' => htmlspecialchars($newItemText)
        ]);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

// Handle AJAX for editing items
if ($isAdmin && isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'edit_item') {
    header('Content-Type: application/json');
    $editItemId = (int)($_POST['edit_item_id'] ?? 0);
    $editItemText = trim($_POST['edit_item_text'] ?? '');

    if (empty($editItemText)) {
        echo json_encode(['success' => false, 'message' => 'Item text cannot be empty']);
        exit;
    }

    try {
        $stmt = $pdo->prepare("UPDATE template_items SET item_text = ? WHERE id = ? AND month = ?");
        $stmt->execute([$editItemText, $editItemId, $month]);

        echo json_encode([
            'success' => true,
            'message' => 'Item updated successfully for all ' . date('F', mktime(0, 0, 0, $month, 1)) . ' forms',
            'item_text' => htmlspecialchars($editItemText)
        ]);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

// Handle AJAX for deleting items
if ($isAdmin && isset($_POST['ajax_action']) && $_POST['ajax_action'] === 'delete_item') {
    header('Content-Type: application/json');
    $deleteItemId = (int)($_POST['delete_item_id'] ?? 0);

    try {
        // Check if item has any logs
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM maintenance_logs WHERE item_id = ?");
        $stmt->execute([$deleteItemId]);
        $logCount = $stmt->fetchColumn();

        if ($logCount > 0) {
            echo json_encode(['success' => false, 'message' => "Cannot delete: This item has $logCount maintenance log(s). Delete the logs first."]);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM template_items WHERE id = ? AND month = ?");
        $stmt->execute([$deleteItemId, $month]);

        echo json_encode(['success' => true, 'message' => 'Item deleted from ' . date('F', mktime(0, 0, 0, $month, 1)) . ' template']);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        exit;
    }
}

// Handle log entry delete
if (isset($_GET['delete_id']) && isset($_GET['week'])) {
    $deleteItemId = (int)$_GET['delete_id'];
    $deleteWeek = (int)$_GET['week'];

    try {
        $stmt = $pdo->prepare("DELETE FROM maintenance_logs WHERE transmitter=? AND year=? AND month=? AND item_id=? AND week_num=?");
        $stmt->execute([$tx, $year, $month, $deleteItemId, $deleteWeek]);
        $message = "✅ Log entry deleted successfully!";
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "❌ Error deleting: " . $e->getMessage();
        $messageType = "error";
    }
}

// Handle log entry edit/save
if (isset($_GET['edit_id']) && isset($_GET['edit_week']) && isset($_GET['edit_date']) && isset($_GET['edit_initials'])) {
    $editItemId = (int)$_GET['edit_id'];
    $editWeek = (int)$_GET['edit_week'];
    $editDate = $_GET['edit_date'];
    $editInitials = $_GET['edit_initials'];

    try {
        if (empty($editDate) && empty($editInitials)) {
            $stmt = $pdo->prepare("DELETE FROM maintenance_logs WHERE transmitter=? AND year=? AND month=? AND item_id=? AND week_num=?");
            $stmt->execute([$tx, $year, $month, $editItemId, $editWeek]);
            $message = "✅ Entry removed!";
        } else {
            $stmt = $pdo->prepare("INSERT INTO maintenance_logs (transmitter, year, month, item_id, week_num, completion_date, initials) 
                                   VALUES (?,?,?,?,?,?,?) 
                                   ON DUPLICATE KEY UPDATE completion_date=?, initials=?");
            $stmt->execute([$tx, $year, $month, $editItemId, $editWeek, $editDate, $editInitials, $editDate, $editInitials]);
            $message = "✅ Entry saved successfully!";
        }
        $messageType = "success";
    } catch (PDOException $e) {
        $message = "❌ Error saving: " . $e->getMessage();
        $messageType = "error";
    }
}

// Load items for THIS month (shared across all years for this month number)
$items = $pdo->prepare("SELECT * FROM template_items WHERE month = ? ORDER BY display_order");
$items->execute([$month]);
$items = $items->fetchAll();

// Fetch existing logs for this specific tx/year/month combination
$logData = [];
$stmt = $pdo->prepare("SELECT item_id, week_num, completion_date, initials FROM maintenance_logs WHERE transmitter=? AND year=? AND month=?");
$stmt->execute([$tx, $year, $month]);
while ($row = $stmt->fetch()) {
    $logData[$row['item_id']][$row['week_num']] = [
        'date' => $row['completion_date'],
        'initials' => $row['initials']
    ];
}

// Debug info (remove after testing)
$itemCount = count($items);
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
    <title><?= $tx ?> - <?= date('F Y', mktime(0, 0, 0, $month, 1, $year)) ?> Maintenance</title>
    <style>
        /* ... keep all existing styles ... */
        .week-cell {
            position: relative;
            min-width: 180px;
        }

        .week-inputs {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .week-inputs input {
            width: 100%;
            padding: 8px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.85rem;
        }

        .week-actions,
        .item-actions {
            display: flex;
            gap: 5px;
            margin-top: 8px;
            justify-content: center;
        }

        .item-actions {
            justify-content: flex-start;
        }

        .btn-small {
            padding: 4px 10px;
            font-size: 0.75rem;
            border-radius: 6px;
            cursor: pointer;
            font-family: 'Poppins', sans-serif;
            border: none;
            transition: 0.2s;
        }

        .btn-edit {
            background: #3b82f6;
            color: white;
        }

        .btn-edit:hover {
            background: #2563eb;
        }

        .btn-delete {
            background: #ef4444;
            color: white;
        }

        .btn-delete:hover {
            background: #dc2626;
        }

        .btn-save-inline {
            background: #10b981;
            color: white;
        }

        .btn-save-inline:hover {
            background: #059669;
        }

        .btn-cancel {
            background: #6b7280;
            color: white;
        }

        .btn-add-item {
            background: #8b5cf6;
            color: white;
        }

        .btn-add-item:hover {
            background: #7c3aed;
        }

        .edit-mode {
            background: #fef3c7;
        }

        .message {
            padding: 12px;
            border-radius: 12px;
            margin: 15px 0;
            animation: slideDown 0.3s ease;
        }

        .message.success {
            background: #dcfce7;
            color: #166534;
            border-left: 4px solid #10b981;
        }

        .message.error {
            background: #fee2e2;
            color: #991b1b;
            border-left: 4px solid #ef4444;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .inline-edit-form {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .inline-edit-form input,
        .inline-edit-form textarea {
            padding: 6px;
            border: 1px solid #3b82f6;
            border-radius: 6px;
            font-family: 'Poppins', monospace;
        }

        .action-buttons {
            display: flex;
            gap: 5px;
            justify-content: center;
        }

        .item-text {
            font-weight: 500;
            background: #f8fafc;
            vertical-align: top;
        }

        .item-edit-mode {
            background: #fef3c7;
        }

        .admin-badge {
            background: #1e3a8a;
            color: white;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
            margin-bottom: 15px;
        }

        .add-item-form {
            margin-top: 20px;
            padding: 15px;
            background: #f1f5f9;
            border-radius: 12px;
            display: flex;
            gap: 10px;
            align-items: flex-start;
        }

        .add-item-form input {
            flex: 1;
            padding: 10px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-family: 'Poppins', sans-serif;
            font-size: 14px;
        }

        .loading {
            opacity: 0.5;
            pointer-events: none;
        }

        .spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid #fff;
            border-radius: 50%;
            border-top-color: transparent;
            animation: spin 0.6s linear infinite;
        }

        @keyframes spin {
            to {
                transform: rotate(360deg);
            }
        }

        .info-badge {
            background: #e0e7ff;
            color: #1e3a8a;
            padding: 8px 15px;
            border-radius: 12px;
            font-size: 0.85rem;
            margin-bottom: 15px;
            display: inline-block;
        }
    </style>
</head>

<body>
    <div class="container wide">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <div>
                <h1><?= $tx ?> · <?= date('F Y', mktime(0, 0, 0, $month, 1, $year)) ?></h1>
                <div class="info-badge">
                    📋 Using template for <strong><?= date('F', mktime(0, 0, 0, $month, 1)) ?></strong> (shared across all years)
                    <?php if ($isAdmin): ?>
                        | Items: <?= $itemCount ?>
                    <?php endif; ?>
                </div>
                <?php if ($isAdmin): ?>
                    <div class="admin-badge">🔧 Admin Mode - Changes apply to ALL <?= date('F', mktime(0, 0, 0, $month, 1)) ?> forms (2025, 2026, 2027...)</div>
                <?php endif; ?>
            </div>
            <a href="index.php" class="btn">⬅ Back to Dashboard</a>
        </div>

        <div id="messageContainer">
            <?php if ($message): ?>
                <div class="message <?= $messageType ?>"><?= $message ?></div>
            <?php endif; ?>
        </div>

        <p><em>Click <strong>Edit</strong> to modify an entry, or <strong>Delete</strong> to remove it.</em></p>

        <form method="post" action="save_logs.php" id="mainForm">
            <input type="hidden" name="tx" value="<?= $tx ?>">
            <input type="hidden" name="year" value="<?= $year ?>">
            <input type="hidden" name="month" value="<?= $month ?>">

            <table class="maintenance-table" id="maintenanceTable">
                <thead>
                    <tr>
                        <th style="width: 35%">Maintenance Item</th>
                        <th>Week 1</th>
                        <th>Week 2</th>
                        <th>Week 3</th>
                        <th>Week 4</th>
                    </tr>
                </thead>
                <tbody id="tableBody">
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="5" style="text-align: center; padding: 40px; color: #64748b;">
                                No maintenance items for <?= date('F', mktime(0, 0, 0, $month, 1)) ?> yet.
                                <?php if ($isAdmin): ?>
                                    Use the form below to add items.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $item): ?>
                            <tr id="item_row_<?= $item['id'] ?>" data-item-id="<?= $item['id'] ?>">
                                <td class="item-text">
                                    <div id="item_view_<?= $item['id'] ?>">
                                        <span class="item-text-display"><?= htmlspecialchars($item['item_text']) ?></span>
                                        <?php if ($isAdmin): ?>
                                            <div class="item-actions">
                                                <button type="button" class="btn-small btn-edit" onclick="showItemEditForm(<?= $item['id'] ?>)">✏️ Edit Item</button>
                                                <button type="button" class="btn-small btn-delete" onclick="confirmDeleteItem(<?= $item['id'] ?>)">🗑️ Delete Item</button>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isAdmin): ?>
                                        <div id="item_edit_<?= $item['id'] ?>" style="display: none;">
                                            <div class="inline-edit-form">
                                                <textarea id="item_text_<?= $item['id'] ?>" rows="3" style="width: 100%; padding: 8px; border-radius: 8px; border: 1px solid #3b82f6; font-family: 'Poppins', monospace;"><?= htmlspecialchars($item['item_text']) ?></textarea>
                                                <div class="action-buttons" style="margin-top: 8px;">
                                                    <button type="button" class="btn-small btn-save-inline" onclick="saveItemEdit(<?= $item['id'] ?>)">💾 Save Item</button>
                                                    <button type="button" class="btn-small btn-cancel" onclick="cancelItemEdit(<?= $item['id'] ?>)">Cancel</button>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <?php for ($w = 1; $w <= 4; $w++):
                                    $existing = $logData[$item['id']][$w] ?? null;
                                ?>
                                    <td class="week-cell" id="cell_<?= $item['id'] ?>_<?= $w ?>">
                                        <div id="view_<?= $item['id'] ?>_<?= $w ?>" class="week-view">
                                            <?php if ($existing && ($existing['date'] || $existing['initials'])): ?>
                                                <div class="week-inputs">
                                                    <div><strong>Date:</strong> <?= htmlspecialchars($existing['date']) ?></div>
                                                    <div><strong>Initials:</strong> <?= htmlspecialchars($existing['initials']) ?></div>
                                                </div>
                                                <div class="week-actions">
                                                    <button type="button" class="btn-small btn-edit" onclick="showEditForm(<?= $item['id'] ?>, <?= $w ?>, '<?= htmlspecialchars($existing['date']) ?>', '<?= htmlspecialchars($existing['initials']) ?>')">✏️ Edit</button>
                                                    <button type="button" class="btn-small btn-delete" onclick="confirmDelete(<?= $item['id'] ?>, <?= $w ?>)">🗑️ Delete</button>
                                                </div>
                                            <?php else: ?>
                                                <div class="week-inputs">
                                                    <em style="color: #94a3b8;">No entry</em>
                                                </div>
                                                <div class="week-actions">
                                                    <button type="button" class="btn-small btn-edit" onclick="showEditForm(<?= $item['id'] ?>, <?= $w ?>, '', '')">➕ Add</button>
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <div id="edit_<?= $item['id'] ?>_<?= $w ?>" class="week-edit" style="display: none;">
                                            <div class="inline-edit-form">
                                                <input type="date" id="date_<?= $item['id'] ?>_<?= $w ?>" value="<?= htmlspecialchars($existing['date'] ?? '') ?>">
                                                <input type="text" id="initials_<?= $item['id'] ?>_<?= $w ?>" value="<?= htmlspecialchars($existing['initials'] ?? '') ?>" placeholder="Initials" maxlength="10">
                                                <div class="action-buttons">
                                                    <button type="button" class="btn-small btn-save-inline" onclick="saveEdit(<?= $item['id'] ?>, <?= $w ?>)">💾 Save</button>
                                                    <button type="button" class="btn-small btn-cancel" onclick="cancelEdit(<?= $item['id'] ?>, <?= $w ?>)">Cancel</button>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                <?php endfor; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($isAdmin): ?>
                <div class="add-item-form">
                    <input type="text" id="new_item_text" placeholder="Enter new maintenance item for <?= date('F', mktime(0, 0, 0, $month, 1)) ?>..." style="flex: 1;">
                    <button type="button" class="btn-add-item" id="addItemBtn" onclick="addNewItem()">➕ Add New Item</button>
                </div>
                <p style="font-size: 0.8rem; color: #64748b; margin-top: 8px;">
                    ⚡ Items added here will appear in ALL <?= date('F', mktime(0, 0, 0, $month, 1)) ?> forms (2025, 2026, 2027...)
                </p>
            <?php endif; ?>
            <?php
            // Load existing form metadata for this transmitter/year/month
            $metadata = [];
            $stmt = $pdo->prepare("SELECT completed_by, notes FROM form_metadata WHERE transmitter = ? AND year = ? AND month = ?");
            $stmt->execute([$tx, $year, $month]);
            $metadata = $stmt->fetch();
            ?>
            <div class="form-footer" style="margin-top: 30px; padding: 20px; background: #f8fafc; border-radius: 12px;">
                <div style="display: flex; gap: 30px; flex-wrap: wrap;">
                    <div style="flex: 1;">
                        <label style="display: block; font-weight: 600; margin-bottom: 8px; color: #1e3a8a;">Completed By:</label>
                        <input type="text" name="completed_by" value="<?= htmlspecialchars($metadata['completed_by'] ?? '') ?>"
                            style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-family: 'Poppins', sans-serif;">
                    </div>
                    <div style="flex: 2;">
                        <label style="display: block; font-weight: 600; margin-bottom: 8px; color: #1e3a8a;">Notes:</label>
                        <textarea name="notes" rows="3" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; font-family: 'Poppins', sans-serif;"><?= htmlspecialchars($metadata['notes'] ?? '') ?></textarea>
                    </div>
                </div>
                <p style="font-size: 0.8rem; color: #64748b; margin-top: 12px;"><em>*Please date and initial each time maintenance item is done.</em></p>
            </div>

            <div class="action-bar">
                <button type="submit" class="btn royal">💾 Save All Logs</button>
                <a href="download_pdf.php?tx=<?= $tx ?>&year=<?= $year ?>&month=<?= $month ?>" class="btn royal" target="_blank">📄 Download PDF</a>
                <a href="index.php" class="btn">Cancel</a>
            </div>
        </form>
    </div>

    <script>
        function showMessage(text, type) {
            const container = document.getElementById('messageContainer');
            const messageDiv = document.createElement('div');
            messageDiv.className = `message ${type}`;
            messageDiv.innerHTML = text;
            container.innerHTML = '';
            container.appendChild(messageDiv);

            setTimeout(() => {
                messageDiv.style.opacity = '0';
                setTimeout(() => messageDiv.remove(), 500);
            }, 5000);
        }

        function showEditForm(itemId, week, currentDate, currentInitials) {
            document.getElementById(`view_${itemId}_${week}`).style.display = 'none';
            document.getElementById(`edit_${itemId}_${week}`).style.display = 'block';
            document.getElementById(`cell_${itemId}_${week}`).classList.add('edit-mode');
        }

        function cancelEdit(itemId, week) {
            document.getElementById(`view_${itemId}_${week}`).style.display = 'block';
            document.getElementById(`edit_${itemId}_${week}`).style.display = 'none';
            document.getElementById(`cell_${itemId}_${week}`).classList.remove('edit-mode');
        }

        function saveEdit(itemId, week) {
            const dateValue = document.getElementById(`date_${itemId}_${week}`).value;
            const initialsValue = document.getElementById(`initials_${itemId}_${week}`).value;

            if (!dateValue || !initialsValue) {
                alert('Please fill in both date and initials');
                return false;
            }

            window.location.href = `maintenance_form.php?tx=<?= $tx ?>&year=<?= $year ?>&month=<?= $month ?>&edit_id=${itemId}&edit_week=${week}&edit_date=${encodeURIComponent(dateValue)}&edit_initials=${encodeURIComponent(initialsValue)}`;
        }

        function confirmDelete(itemId, week) {
            if (confirm('Are you sure you want to delete this maintenance log entry?')) {
                window.location.href = `maintenance_form.php?tx=<?= $tx ?>&year=<?= $year ?>&month=<?= $month ?>&delete_id=${itemId}&week=${week}`;
            }
        }

        function showItemEditForm(itemId) {
            document.getElementById(`item_view_${itemId}`).style.display = 'none';
            document.getElementById(`item_edit_${itemId}`).style.display = 'block';
            document.getElementById(`item_row_${itemId}`).classList.add('item-edit-mode');
        }

        function cancelItemEdit(itemId) {
            document.getElementById(`item_view_${itemId}`).style.display = 'block';
            document.getElementById(`item_edit_${itemId}`).style.display = 'none';
            document.getElementById(`item_row_${itemId}`).classList.remove('item-edit-mode');
        }

        async function saveItemEdit(itemId) {
            const itemText = document.getElementById(`item_text_${itemId}`).value;

            if (!itemText.trim()) {
                alert('Item text cannot be empty');
                return;
            }

            const btn = event.target;
            const originalText = btn.innerHTML;
            btn.innerHTML = '<span class="spinner"></span> Saving...';
            btn.disabled = true;

            try {
                const formData = new FormData();
                formData.append('ajax_action', 'edit_item');
                formData.append('edit_item_id', itemId);
                formData.append('edit_item_text', itemText);

                const response = await fetch('maintenance_form.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    document.querySelector(`#item_view_${itemId} .item-text-display`).innerHTML = result.item_text;
                    cancelItemEdit(itemId);
                    showMessage(result.message, 'success');
                } else {
                    showMessage(result.message, 'error');
                }
            } catch (error) {
                showMessage('Error: ' + error.message, 'error');
            } finally {
                btn.innerHTML = originalText;
                btn.disabled = false;
            }
        }

        async function confirmDeleteItem(itemId) {
            if (!confirm('⚠️ WARNING: This will remove the item from ALL ' + '<?= date('F', mktime(0, 0, 0, $month, 1)) ?>' + ' forms (past and future).\n\nAre you sure?')) {
                return;
            }

            const row = document.getElementById(`item_row_${itemId}`);
            row.style.opacity = '0.5';

            try {
                const formData = new FormData();
                formData.append('ajax_action', 'delete_item');
                formData.append('delete_item_id', itemId);

                const response = await fetch('maintenance_form.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    row.remove();
                    showMessage(result.message, 'success');
                    // Reload page to update item count
                    setTimeout(() => location.reload(), 1500);
                } else {
                    showMessage(result.message, 'error');
                    row.style.opacity = '1';
                }
            } catch (error) {
                showMessage('Error: ' + error.message, 'error');
                row.style.opacity = '1';
            }
        }

        async function addNewItem() {
            const input = document.getElementById('new_item_text');
            const newItemText = input.value.trim();
            const addBtn = document.getElementById('addItemBtn');
            const currentMonth = <?= $month ?>;

            if (!newItemText) {
                alert('Please enter a maintenance item');
                return;
            }

            const originalText = addBtn.innerHTML;
            addBtn.innerHTML = '<span class="spinner"></span> Adding...';
            addBtn.disabled = true;

            try {
                const formData = new FormData();
                formData.append('ajax_action', 'add_item');
                formData.append('new_item_text', newItemText);
                formData.append('month', currentMonth);

                const response = await fetch('maintenance_form.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    // Reload the page to show the new item properly
                    showMessage(result.message, 'success');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showMessage(result.message, 'error');
                }
            } catch (error) {
                showMessage('Error: ' + error.message, 'error');
            } finally {
                addBtn.innerHTML = originalText;
                addBtn.disabled = false;
            }
        }
    </script>
</body>

</html>