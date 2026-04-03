<?php
require 'config.php';

$tx = $_GET['tx'] ?? 'TX1';
$year = (int)($_GET['year'] ?? date('Y'));
$month = (int)($_GET['month'] ?? date('m'));

// Check if template exists
$stmt = $pdo->prepare("SELECT month FROM month_templates WHERE month=?");
$stmt->execute([$month]);
if (!$stmt->fetchColumn()) {
    die("No template found for " . date('F', mktime(0, 0, 0, $month, 1)));
}

// Load items for this month
$items = $pdo->prepare("SELECT * FROM template_items WHERE month=? ORDER BY display_order");
$items->execute([$month]);
$items = $items->fetchAll();

// Fetch logs
$logData = [];
$stmt = $pdo->prepare("SELECT item_id, week_num, completion_date, initials FROM maintenance_logs WHERE transmitter=? AND year=? AND month=?");
$stmt->execute([$tx, $year, $month]);
while ($row = $stmt->fetch()) {
    $logData[$row['item_id']][$row['week_num']] = [
        'date' => $row['completion_date'],
        'initials' => $row['initials']
    ];
}

// Fetch metadata
$metadata = [];
$stmt = $pdo->prepare("SELECT completed_by, notes FROM form_metadata WHERE transmitter = ? AND year = ? AND month = ?");
$stmt->execute([$tx, $year, $month]);
$metadata = $stmt->fetch();

$monthName = date('F', mktime(0, 0, 0, $month, 1));
?>
<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title><?= $tx ?> - <?= $monthName ?> <?= $year ?> Maintenance Report</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, Helvetica, sans-serif;
            background: white;
            padding: 20px;
        }

        .report-container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
        }

        .print-button {
            text-align: center;
            margin-bottom: 20px;
        }

        .print-button button {
            background: #1e3a8a;
            color: white;
            border: none;
            padding: 10px 30px;
            font-size: 16px;
            border-radius: 8px;
            cursor: pointer;
        }

        .print-button button:hover {
            background: #2563eb;
        }

        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid #1e3a8a;
        }

        .header h1 {
            color: #1e3a8a;
            font-size: 24px;
        }

        .header h2 {
            color: #333;
            font-size: 18px;
            margin-top: 8px;
        }

        .maintenance-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 30px;
            font-size: 11px;
        }

        .maintenance-table th {
            background: #1e3a8a;
            color: white;
            padding: 10px 8px;
            border: 1px solid #1e3a8a;
            text-align: center;
        }

        .maintenance-table td {
            border: 1px solid #cbd5e1;
            padding: 8px;
            vertical-align: top;
        }

        .item-text {
            font-weight: bold;
            background: #f0f4fc;
            width: 35%;
        }

        .week-cell {
            text-align: center;
            width: 16.25%;
        }

        .week-data {
            margin-bottom: 4px;
        }

        .empty-entry {
            color: #94a3b8;
            font-style: italic;
        }

        .footer-section {
            margin-top: 30px;
            padding: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        .footer-row {
            margin-bottom: 15px;
        }

        .footer-row strong {
            color: #1e3a8a;
            display: inline-block;
            width: 120px;
        }

        .signature-line {
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #cbd5e1;
            display: flex;
            justify-content: space-between;
        }

        .signature-item {
            width: 45%;
        }

        .signature-line-bottom {
            border-bottom: 1px solid #333;
            margin-top: 5px;
            padding-bottom: 25px;
            width: 100%;
        }

        .note-text {
            margin-top: 15px;
            font-size: 10px;
            color: #64748b;
            font-style: italic;
            text-align: center;
        }

        @media print {
            body {
                padding: 0;
                margin: 0;
            }

            .print-button {
                display: none;
            }

            .maintenance-table th {
                background: #1e3a8a !important;
                color: white !important;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .item-text {
                background: #f0f4fc !important;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }

            .footer-section {
                background: #f8fafc !important;
                print-color-adjust: exact;
                -webkit-print-color-adjust: exact;
            }
        }
    </style>
</head>

<body>
    <div class="report-container">
        <div class="print-button">
            <button onclick="window.print();">🖨️ Print / Save as PDF</button>
            <button onclick="window.close();" style="background: #6b7280; margin-left: 10px;">Close</button>
        </div>

        <div class="header">
            <h1>SCHEDULED MAINTENANCE</h1>
            <h2><?= $tx ?> · <?= $monthName ?> <?= $year ?></h2>
            <p>Please date and initial each time maintenance item is done</p>
        </div>

        <table class="maintenance-table" cellpadding="4" cellspacing="0">
            <thead>
                <tr>
                    <th style="width: 35%">Maintenance Item</th>
                    <th style="width: 16.25%">Week 1</th>
                    <th style="width: 16.25%">Week 2</th>
                    <th style="width: 16.25%">Week 3</th>
                    <th style="width: 16.25%">Week 4</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td class="item-text"><?= htmlspecialchars($item['item_text']) ?></td>
                        <?php for ($w = 1; $w <= 4; $w++):
                            $existing = $logData[$item['id']][$w] ?? null;
                        ?>
                            <td class="week-cell">
                                <?php if ($existing && ($existing['date'] || $existing['initials'])): ?>
                                    <div class="week-data"><strong>Date:</strong> <?= htmlspecialchars($existing['date']) ?></div>
                                    <div class="week-data"><strong>Initials:</strong> <?= htmlspecialchars($existing['initials']) ?></div>
                                <?php else: ?>
                                    <div class="empty-entry">— Not completed —</div>
                                <?php endif; ?>
                            </td>
                        <?php endfor; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="footer-section">
            <div class="footer-row">
                <strong>Completed By:</strong> <?= !empty($metadata['completed_by']) ? htmlspecialchars($metadata['completed_by']) : '_________________________' ?>
            </div>
            <div class="footer-row">
                <strong>Notes:</strong><br>
                <?= !empty($metadata['notes']) ? nl2br(htmlspecialchars($metadata['notes'])) : '_______________________________<br>_______________________________' ?>
            </div>
            <div class="signature-line">
                <div class="signature-item">
                    <strong>Technician Signature:</strong>
                    <div class="signature-line-bottom"></div>
                </div>
                <div class="signature-item">
                    <strong>Date:</strong>
                    <div class="signature-line-bottom"></div>
                </div>
            </div>
            <div class="note-text">
                *Please date and initial each time maintenance item is done.
            </div>
        </div>
    </div>

    <script>
        // Auto-trigger print dialog when page loads (optional)
        // window.print();
    </script>
</body>

</html>