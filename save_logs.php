<?php
require 'config.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

$tx = $_POST['tx'];
$year = (int)$_POST['year'];
$month = (int)$_POST['month'];
$dates = $_POST['date'] ?? [];
$initials = $_POST['initials'] ?? [];
$completed_by = trim($_POST['completed_by'] ?? '');
$notes = trim($_POST['notes'] ?? '');

// First save form metadata
try {
    $stmt = $pdo->prepare("INSERT INTO form_metadata (transmitter, year, month, completed_by, notes) 
                           VALUES (?, ?, ?, ?, ?) 
                           ON DUPLICATE KEY UPDATE completed_by = VALUES(completed_by), notes = VALUES(notes)");
    $stmt->execute([$tx, $year, $month, $completed_by, $notes]);
} catch (PDOException $e) {
    $_SESSION['message'] = "❌ Error saving form info: " . $e->getMessage();
    header("Location: maintenance_form.php?tx=$tx&year=$year&month=$month");
    exit;
}

// Then save individual log entries
$pdo->beginTransaction();
try {
    foreach ($dates as $item_id => $weeks) {
        foreach ($weeks as $week => $date) {
            $init = $initials[$item_id][$week] ?? null;
            if (empty($date) && empty($init)) {
                $stmt = $pdo->prepare("DELETE FROM maintenance_logs WHERE transmitter=? AND year=? AND month=? AND item_id=? AND week_num=?");
                $stmt->execute([$tx, $year, $month, $item_id, $week]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO maintenance_logs (transmitter, year, month, item_id, week_num, completion_date, initials) 
                                       VALUES (?,?,?,?,?,?,?) 
                                       ON DUPLICATE KEY UPDATE completion_date=?, initials=?");
                $stmt->execute([$tx, $year, $month, $item_id, $week, $date, $init, $date, $init]);
            }
        }
    }
    $pdo->commit();
    $_SESSION['message'] = "✅ All data saved for $tx - " . date('F Y', mktime(0, 0, 0, $month, 1, $year));
} catch (Exception $e) {
    $pdo->rollBack();
    $_SESSION['message'] = "❌ Error: " . $e->getMessage();
}
header("Location: maintenance_form.php?tx=$tx&year=$year&month=$month");
exit;
