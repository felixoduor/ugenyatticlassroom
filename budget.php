<?php
require_once __DIR__ . '/functions.php';
require_login();
if (!is_admin() && !is_committee()) { flash('error', 'Access denied.'); redirect('dashboard.php'); }
$pageTitle = 'Budget Management';
$user = current_user();

/* ============================================================
   HANDLE ACTIONS
   ============================================================ */

/* --- CREATE --- */
if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $qty  = (int)($_POST['quantity'] ?? 1) ?: 1;
        $unit = (float)($_POST['unit_price'] ?? 0);
        $est  = (float)($_POST['estimated_cost'] ?? 0);
        if ($est <= 0 && $qty > 0 && $unit > 0) $est = $qty * $unit;

        db()->insert('budgets', [
            'category_id'    => (int)$_POST['category_id'] ?: null,
            'event_id'       => (int)$_POST['event_id'] ?: null,
            'item_name'      => sanitize($_POST['item_name']),
            'description'    => sanitize($_POST['description'] ?? ''),
            'estimated_cost' => $est,
            'actual_cost'    => (float)($_POST['actual_cost'] ?? 0),
            'quantity'       => $qty,
            'unit_price'     => $unit,
            'vendor'         => sanitize($_POST['vendor'] ?? ''),
            'status'         => sanitize($_POST['status'] ?? 'pending'),
            'notes'          => sanitize($_POST['notes'] ?? ''),
            'created_by'     => $user['id']
        ]);
        log_activity('create_budget', 'Budget item: ' . sanitize($_POST['item_name']));
        flash('success', 'Budget item added!');
        redirect('budget.php');
    }
}

/* --- UPDATE --- */
if (is_post() && ($_POST['action'] ?? '') === 'update') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $id  = (int)$_POST['id'];
        $qty = (int)($_POST['quantity'] ?? 1) ?: 1;
        $unit = (float)($_POST['unit_price'] ?? 0);
        $est = (float)($_POST['estimated_cost'] ?? 0);
        if ($est <= 0 && $qty > 0 && $unit > 0) $est = $qty * $unit;

        db()->update('budgets', [
            'category_id'    => (int)$_POST['category_id'] ?: null,
            'event_id'       => (int)$_POST['event_id'] ?: null,
            'item_name'      => sanitize($_POST['item_name']),
            'description'    => sanitize($_POST['description'] ?? ''),
            'estimated_cost' => $est,
            'actual_cost'    => (float)($_POST['actual_cost'] ?? 0),
            'quantity'       => $qty,
            'unit_price'     => $unit,
            'vendor'         => sanitize($_POST['vendor'] ?? ''),
            'status'         => sanitize($_POST['status'] ?? 'pending'),
            'notes'          => sanitize($_POST['notes'] ?? '')
        ], ['id' => $id]);
        log_activity('update_budget', "Updated budget #$id");
        flash('success', 'Budget item updated!');
        redirect('budget.php');
    }
}

/* --- QUICK STATUS --- */
if (is_post() && ($_POST['action'] ?? '') === 'status') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('budgets', [
            'status'      => sanitize($_POST['status']),
            'actual_cost' => (float)($_POST['actual_cost'] ?? 0)
        ], ['id' => (int)$_POST['id']]);
        flash('success', 'Status updated!');
        redirect('budget.php');
    }
}

/* --- BULK STATUS --- */
if (is_post() && ($_POST['action'] ?? '') === 'bulk_status') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $ids = array_map('intval', $_POST['ids'] ?? []);
        $newStatus = sanitize($_POST['bulk_status'] ?? '');
        if ($ids && in_array($newStatus, ['pending','approved','rejected','paid'], true)) {
            foreach ($ids as $id) {
                db()->update('budgets', ['status' => $newStatus], ['id' => $id]);
            }
            log_activity('bulk_budget_status', "Set " . count($ids) . " items to $newStatus");
            flash('success', count($ids) . " items marked as '$newStatus'.");
        }
        redirect('budget.php');
    }
}

/* --- DELETE --- */
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('budgets', ['id' => (int)$_GET['delete']]);
    log_activity('delete_budget', 'Deleted budget #' . (int)$_GET['delete']);
    flash('success', 'Deleted.');
    redirect('budget.php');
}

/* ============================================================
   FILTERS
   ============================================================ */
$filterCat    = (int)($_GET['cat']    ?? 0);
$filterEvent  = (int)($_GET['event']  ?? 0);
$filterStatus = sanitize($_GET['status'] ?? '');
$search       = sanitize($_GET['q'] ?? '');

$where = []; $params = [];
if ($filterCat)    { $where[] = "b.category_id = ?"; $params[] = $filterCat; }
if ($filterEvent)  { $where[] = "b.event_id = ?";    $params[] = $filterEvent; }
if ($filterStatus) { $where[] = "b.status = ?";      $params[] = $filterStatus; }
if ($search)       { $where[] = "(b.item_name LIKE ? OR b.vendor LIKE ? OR b.description LIKE ?)";
                     $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }

$sql = "
    SELECT b.*, c.name AS cat_name, c.color_code, e.title AS event_title
    FROM budgets b
    LEFT JOIN budget_categories c ON c.id = b.category_id
    LEFT JOIN events e ON e.id = b.event_id
";
if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY b.created_at DESC";

$items = db()->fetchAll($sql, $params);

/* ============================================================
   KPIs
   ============================================================ */
$totalEst  = array_sum(array_column($items, 'estimated_cost'));
$totalAct  = array_sum(array_column($items, 'actual_cost'));
$totalPaid = array_sum(array_map(fn($i) => $i['status']==='paid' ? $i['actual_cost'] : 0, $items));
$pct       = $totalEst > 0 ? ($totalAct / $totalEst) * 100 : 0;
$variance  = $totalEst - $totalAct;

/* Status breakdown */
$statusCounts  = ['pending'=>0, 'approved'=>0, 'rejected'=>0, 'paid'=>0];
$statusAmounts = ['pending'=>0, 'approved'=>0, 'rejected'=>0, 'paid'=>0];
foreach ($items as $b) {
    if (isset($statusCounts[$b['status']])) {
        $statusCounts[$b['status']]++;
        $statusAmounts[$b['status']] += (float)$b['estimated_cost'];
    }
}

/* Category breakdown */
$byCategory = [];
foreach ($items as $b) {
    $key = $b['cat_name'] ?: 'Uncategorized';
    $col = $b['color_code'] ?: '#1B6B3A';
    if (!isset($byCategory[$key])) $byCategory[$key] = ['est'=>0, 'act'=>0, 'color'=>$col];
    $byCategory[$key]['est'] += (float)$b['estimated_cost'];
    $byCategory[$key]['act'] += (float)$b['actual_cost'];
}

/* Status chart data */
$byStatus = ['pending'=>0, 'approved'=>0, 'rejected'=>0, 'paid'=>0];
foreach ($items as $b) {
    if (isset($byStatus[$b['status']])) $byStatus[$b['status']] += (float)$b['actual_cost'];
}

/* Events chart data */
$byEvent = [];
foreach ($items as $b) {
    if (!$b['event_title']) continue;
    if (!isset($byEvent[$b['event_title']])) $byEvent[$b['event_title']] = ['est'=>0, 'act'=>0];
    $byEvent[$b['event_title']]['est'] += (float)$b['estimated_cost'];
    $byEvent[$b['event_title']]['act'] += (float)$b['actual_cost'];
}

/* Top vendors */
$byVendor = [];
foreach ($items as $b) {
    if (!$b['vendor']) continue;
    if (!isset($byVendor[$b['vendor']])) $byVendor[$b['vendor']] = ['count'=>0, 'total'=>0];
    $byVendor[$b['vendor']]['count']++;
    $byVendor[$b['vendor']]['total'] += (float)$b['estimated_cost'];
}
arsort($byVendor);
$byVendor = array_slice($byVendor, 0, 5, true);

$cats   = db()->fetchAll("SELECT * FROM budget_categories ORDER BY name");
$events = db()->fetchAll("SELECT id, title FROM events ORDER BY start_datetime DESC");

/* Report reference number */
$reportRef = 'UTVC/BUD/' . date('Ymd') . '/' . strtoupper(substr(md5((string)time()), 0, 6));

/* Filter labels for the print header */
$filterLabels = [];
if ($filterCat) {
    $cn = db()->fetchOne("SELECT name FROM budget_categories WHERE id=?", [$filterCat]);
    $filterLabels[] = 'Category: ' . ($cn['name'] ?? '—');
}
if ($filterEvent) {
    $en = db()->fetchOne("SELECT title FROM events WHERE id=?", [$filterEvent]);
    $filterLabels[] = 'Event: ' . ($en['title'] ?? '—');
}
if ($filterStatus) $filterLabels[] = 'Status: ' . ucfirst($filterStatus);
if ($search)       $filterLabels[] = 'Search: "' . $search . '"';

/* Status meta */
$statusMeta = [
    'pending'  => ['color' => '#C99A00', 'icon' => 'fas fa-clock',           'label' => 'Pending'],
    'approved' => ['color' => '#2471A3', 'icon' => 'fas fa-check',           'label' => 'Approved'],
    'rejected' => ['color' => '#C0392B', 'icon' => 'fas fa-times',           'label' => 'Rejected'],
    'paid'     => ['color' => '#1B6B3A', 'icon' => 'fas fa-hand-holding-usd','label' => 'Paid'],
];

include 'header.php';
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<style>
/* ============================================================
   PRINT STYLES — Budget Report (A4, corner watermarks, footers)
   ============================================================ */
@media print {
    body * { visibility: hidden !important; }
    #printReport, #printReport * { visibility: visible !important; }

    #printReport {
        position: absolute !important;
        left: 0; top: 0;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    @page {
        size: A4 portrait;
        margin: 18mm 12mm 20mm 12mm;
    }

    html, body {
        background: #fff !important;
        color: #111 !important;
        font-size: 10pt !important;
        line-height: 1.4 !important;
    }

    * {
        box-shadow: none !important;
        text-shadow: none !important;
        border-radius: 0 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    /* ============================================================
       CORNER WATERMARKS
       ============================================================ */
    .print-watermark {
        display: block !important;
        position: fixed !important;
        inset: 0;
        pointer-events: none;
        z-index: 0;
    }

    /* Diagonal faded text */
    .print-watermark::before {
        content: 'UGENYA TVC · OFFICIAL BUDGET';
        position: fixed;
        top: 48%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-32deg);
        font-size: 55pt;
        font-weight: 900;
        color: rgba(27, 107, 58, 0.05);
        letter-spacing: 12px;
        white-space: nowrap;
        z-index: 0;
        pointer-events: none;
        font-family: 'Segoe UI', Arial, sans-serif;
    }

    /* Top-left circular crest */
    .print-corner-tl {
        position: fixed;
        top: 6mm;
        left: 8mm;
        width: 68px;
        height: 68px;
        border-radius: 50%;
        background: #0F4D28;
        color: #F2C200;
        display: flex !important;
        align-items: center;
        justify-content: center;
        font-weight: 900;
        font-size: 22pt;
        font-family: 'Segoe UI', Arial, sans-serif;
        border: 3px solid #F2C200;
        z-index: 9999;
    }

    /* Top-right reference tag */
    .print-corner-tr {
        position: fixed;
        top: 6mm;
        right: 8mm;
        text-align: right;
        z-index: 9999;
        font-family: 'Segoe UI', Arial, sans-serif;
    }
    .print-corner-tr .tag {
        background: #F2C200;
        color: #0F4D28;
        padding: 3px 10px;
        font-weight: 900;
        font-size: 8pt;
        letter-spacing: 2px;
        text-transform: uppercase;
        display: inline-block;
        border: 1.5px solid #0F4D28;
    }
    .print-corner-tr .ref {
        font-size: 7pt;
        color: #333;
        margin-top: 4px;
        letter-spacing: .5px;
        font-weight: 700;
    }
    .print-corner-tr .date {
        font-size: 7pt;
        color: #666;
    }

    /* Bottom per-page footer */
    .print-page-footer {
        position: fixed;
        bottom: 6mm;
        right: 10mm;
        left: 10mm;
        display: flex !important;
        justify-content: space-between;
        align-items: center;
        font-size: 7.5pt;
        color: #666;
        border-top: 1px solid #ccc;
        padding-top: 4px;
        z-index: 9999;
    }
    .print-page-footer .footer-left  { font-weight: 700; color: #0F4D28; }
    .print-page-footer .footer-center { font-style: italic; }
    .print-page-footer .footer-right  { font-weight: 700; }

    /* ============================================================
       REPORT HEADER
       ============================================================ */
    .print-header {
        display: block !important;
        border-bottom: 3px double #1B6B3A !important;
        padding-bottom: 12px !important;
        margin-bottom: 16px !important;
        margin-top: 4mm !important;
    }
    .print-header .header-row {
        display: flex !important;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
    }
    .print-header .college-name {
        font-size: 9pt;
        color: #666;
        letter-spacing: 3px;
        text-transform: uppercase;
        font-weight: 700;
    }
    .print-header h1 {
        font-size: 22pt !important;
        color: #0F4D28 !important;
        margin: 3px 0 4px 0 !important;
        font-weight: 900;
        letter-spacing: -0.5px;
    }
    .print-header .sub {
        font-size: 10.5pt !important;
        color: #333 !important;
        font-weight: 600;
    }
    .print-header .event-dates {
        font-size: 9pt;
        color: #C99A00;
        font-weight: 700;
        margin-top: 3px;
    }
    .print-header .meta-box {
        text-align: left;
        font-size: 8pt;
        color: #555;
        padding: 6px 10px;
        border: 1px solid #D8E5DC;
        background: #F1FAF4;
        min-width: 170px;
    }
    .print-header .meta-box .row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 2px;
    }
    .print-header .meta-box strong { color: #0F4D28; }
    .print-header .filter-info {
        margin-top: 10px;
        padding: 6px 10px;
        background: #FFF9E0;
        border-left: 3px solid #F2C200;
        font-size: 8.5pt;
        color: #333;
    }
    .print-header .filter-info strong { color: #0F4D28; }

    /* ============================================================
       KPI SUMMARY
       ============================================================ */
    .print-kpis {
        display: flex !important;
        gap: 8px !important;
        margin-bottom: 16px !important;
    }
    .print-kpi {
        flex: 1 !important;
        border: 1.5px solid #1B6B3A !important;
        padding: 8px 10px !important;
        text-align: center !important;
        background: #FAFDFA !important;
        page-break-inside: avoid !important;
    }
    .print-kpi .label {
        font-size: 7.5pt !important;
        text-transform: uppercase !important;
        letter-spacing: 1px !important;
        color: #555 !important;
        font-weight: 700;
    }
    .print-kpi .value {
        font-size: 12pt !important;
        font-weight: 900 !important;
        color: #0F4D28 !important;
        margin-top: 3px !important;
    }
    .print-kpi.utilisation .value { color: #C99A00; }
    .print-kpi.warn     { background: #FFF9E0 !important; border-color: #C99A00 !important; }
    .print-kpi.danger   { background: #FEF2F2 !important; border-color: #C0392B !important; }
    .print-kpi.danger .value { color: #C0392B !important; }

    /* ============================================================
       SECTION TITLES
       ============================================================ */
    .print-section-title {
        display: block !important;
        font-size: 10.5pt !important;
        font-weight: 900 !important;
        color: #0F4D28 !important;
        margin: 16px 0 8px 0 !important;
        padding: 5px 10px !important;
        border-bottom: 2px solid #1B6B3A !important;
        border-left: 5px solid #F2C200 !important;
        background: #F1FAF4 !important;
        text-transform: uppercase;
        letter-spacing: 1.5px;
        page-break-after: avoid !important;
    }

    /* ============================================================
       TABLES
       ============================================================ */
    .print-table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 8.5pt !important;
        page-break-inside: auto !important;
        margin-bottom: 12px !important;
    }
    .print-table thead { display: table-header-group !important; }
    .print-table tfoot { display: table-footer-group !important; }
    .print-table tr { page-break-inside: avoid !important; }
    .print-table th {
        background: #1B6B3A !important;
        color: #fff !important;
        padding: 6px 6px !important;
        border: 1px solid #0F4D28 !important;
        text-align: left !important;
        font-size: 8pt !important;
        text-transform: uppercase !important;
        letter-spacing: .5px !important;
        font-weight: 800;
    }
    .print-table td {
        padding: 5px 6px !important;
        border: 1px solid #ccc !important;
        vertical-align: top !important;
        color: #222;
    }
    .print-table tbody tr:nth-child(even) td { background: #FAFDFA !important; }
    .print-table .text-end { text-align: right !important; }
    .print-table .text-center { text-align: center !important; }
    .print-table tfoot td {
        background: #E8F5EC !important;
        font-weight: 900 !important;
        border: 1.5px solid #1B6B3A !important;
        color: #0F4D28 !important;
    }

    /* Status chips */
    .print-status {
        display: inline-block !important;
        padding: 2px 6px !important;
        font-size: 7pt !important;
        font-weight: 800 !important;
        border: 1px solid #999 !important;
        text-transform: uppercase !important;
        letter-spacing: .3px !important;
    }
    .print-status.pending  { background: #FFF9E0 !important; color: #8a6a00 !important; border-color: #C99A00 !important; }
    .print-status.approved { background: #EAF2F8 !important; color: #1d5a8a !important; border-color: #2471A3 !important; }
    .print-status.rejected { background: #FEF2F2 !important; color: #8B2919 !important; border-color: #C0392B !important; }
    .print-status.paid     { background: #E8F5EC !important; color: #0F4D28 !important; border-color: #1B6B3A !important; }

    /* Signature block */
    .print-signatures {
        display: flex !important;
        justify-content: space-between !important;
        margin-top: 40px !important;
        page-break-inside: avoid !important;
        gap: 20px !important;
    }
    .print-signatures > div {
        width: 30% !important;
        text-align: center !important;
        font-size: 8pt !important;
    }
    .print-signatures .sig-line {
        border-top: 1.5px solid #0F4D28 !important;
        padding-top: 5px !important;
        margin-top: 32px !important;
        font-weight: 800 !important;
        color: #0F4D28 !important;
    }
    .print-signatures .sig-title {
        font-size: 7pt !important;
        color: #666 !important;
        font-style: italic !important;
        margin-top: 2px !important;
    }
    .print-signatures .sig-date {
        font-size: 7pt !important;
        color: #999 !important;
        margin-top: 2px !important;
    }

    /* Remarks */
    .print-remarks {
        border: 1px solid #ccc !important;
        padding: 8px 10px !important;
        font-size: 8.5pt !important;
        color: #333 !important;
        background: #FAFDFA !important;
        min-height: 45px !important;
        page-break-inside: avoid !important;
    }

    /* Footer */
    .print-footer {
        display: block !important;
        margin-top: 16px !important;
        padding-top: 10px !important;
        border-top: 1px solid #ccc !important;
        font-size: 7.5pt !important;
        color: #666 !important;
        text-align: center !important;
        line-height: 1.6;
        page-break-inside: avoid !important;
    }
    .print-footer .footer-strong { color: #0F4D28 !important; font-weight: 800; }

    /* Hide screen-only elements */
    .no-print, canvas, .card-modern, .table-modern { display: none !important; }
}

/* Screen print-report hidden by default */
.print-report-screen { display: none; }
@media print { .print-report-screen { display: block !important; } }

/* Print preview modal */
.print-preview-modal .modal-dialog { max-width: 1100px; }
.print-preview-modal .modal-body {
    background: #f5f5f5;
    padding: 20px;
    max-height: 70vh;
    overflow-y: auto;
}
.print-preview-modal .preview-sheet {
    background: #fff;
    box-shadow: 0 4px 20px rgba(0,0,0,.15);
    padding: 30px 25px;
    max-width: 900px;
    margin: 0 auto;
    font-size: 11px;
}
</style>

<!-- ============================================================
     SCREEN VIEW
     ============================================================ -->
<div class="container py-5">

  <!-- HEADER -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon mb-0" style="background:linear-gradient(135deg,var(--accent),var(--accent-2))">
        <i class="fas fa-coins"></i>
      </div>
      <div>
        <h2 class="fw-bold mb-0">Budget Management</h2>
        <p class="text-muted mb-0 small">Track, approve, analyse &amp; print event expenditures</p>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#printPreviewModal">
        <i class="fas fa-eye me-1"></i>Preview Report
      </button>
      <button class="btn btn-outline-success" onclick="printBudgetReport()">
        <i class="fas fa-print me-1"></i>Print Report
      </button>
      <a href="budget.php?export=csv<?= $filterCat?'&cat='.$filterCat:'' ?><?= $filterEvent?'&event='.$filterEvent:'' ?><?= $filterStatus?'&status='.$filterStatus:'' ?><?= $search?'&q='.urlencode($search):'' ?>"
         class="btn btn-outline-secondary">
        <i class="fas fa-file-csv me-1"></i>CSV
      </a>
      <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addBudgetModal">
        <i class="fas fa-plus me-1"></i>Add Budget Item
      </button>
    </div>
  </div>

  <!-- KPI CARDS -->
  <div class="row g-4 mb-4">
    <div class="col-md-3 col-6">
      <div class="stat-card">
        <div class="stat-num"><?= money($totalEst) ?></div>
        <div class="stat-label">Estimated</div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card" style="border-left-color:var(--accent)">
        <div class="stat-num" style="color:var(--accent)"><?= money($totalAct) ?></div>
        <div class="stat-label">Actual Spent</div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card" style="border-left-color:var(--teal)">
        <div class="stat-num" style="color:var(--teal)"><?= money($totalPaid) ?></div>
        <div class="stat-label">Paid</div>
      </div>
    </div>
    <div class="col-md-3 col-6">
      <div class="stat-card" style="border-left-color:<?= $variance >= 0 ? 'var(--success)' : 'var(--danger)' ?>">
        <div class="stat-num" style="color:<?= $variance >= 0 ? 'var(--success)' : 'var(--danger)' ?>">
          <?= ($variance >= 0 ? '+' : '') . money($variance) ?>
        </div>
        <div class="stat-label">Variance</div>
      </div>
    </div>
  </div>

  <!-- Utilisation -->
  <div class="card-modern p-4 mb-4">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h6 class="fw-bold mb-0"><i class="fas fa-gauge-high me-2" style="color:var(--primary)"></i>Budget Utilisation</h6>
      <strong style="color:<?= $pct > 100 ? 'var(--danger)' : ($pct > 80 ? 'var(--warning)' : 'var(--primary)') ?>">
        <?= number_format($pct, 1) ?>%
      </strong>
    </div>
    <div class="progress progress-thin">
      <div class="progress-bar"
           style="width:<?= min(100, $pct) ?>%;
                  background:<?= $pct > 100 ? 'var(--danger)' : ($pct > 80 ? 'linear-gradient(90deg,var(--warning),var(--accent))' : 'linear-gradient(90deg,var(--primary),var(--teal))') ?>">
      </div>
    </div>
    <div class="small text-muted mt-2">
      <?= money($totalAct) ?> spent of <?= money($totalEst) ?> budgeted
      <?php if ($pct > 100): ?> · <span class="text-danger fw-bold">Over budget!</span><?php endif; ?>
    </div>
  </div>

  <!-- STATUS SUMMARY -->
  <div class="row g-3 mb-4">
    <?php foreach ($statusMeta as $key => $m): ?>
      <div class="col-6 col-md-3">
        <div class="card-modern p-3 h-100" style="border-left:4px solid <?= $m['color'] ?>">
          <div class="d-flex align-items-center justify-content-between">
            <div>
              <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:1px;color:#5A6B60;font-weight:600;">
                <?= $m['label'] ?>
              </div>
              <div style="font-size:1.15rem;font-weight:800;color:<?= $m['color'] ?>;line-height:1;">
                <?= money($statusAmounts[$key]) ?>
              </div>
              <div class="small text-muted"><?= $statusCounts[$key] ?> item<?= $statusCounts[$key] === 1 ? '' : 's' ?></div>
            </div>
            <div style="width:38px;height:38px;border-radius:10px;background:<?= $m['color'] ?>20;color:<?= $m['color'] ?>;display:grid;place-items:center;font-size:1rem;">
              <i class="<?= $m['icon'] ?>"></i>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- CHARTS -->
  <div class="row g-4 mb-4">
    <div class="col-lg-4">
      <div class="card-modern p-4 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-chart-pie me-2" style="color:var(--primary)"></i>Estimated by Category</h6>
        <div style="position:relative;height:260px"><canvas id="catChart"></canvas></div>
        <div class="mt-3 small text-muted text-center">Total: <?= money($totalEst) ?></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card-modern p-4 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-circle-notch me-2" style="color:var(--accent-2)"></i>By Status (Actual)</h6>
        <div style="position:relative;height:260px"><canvas id="statusChart"></canvas></div>
        <div class="mt-3 small text-muted text-center">Total items: <?= count($items) ?></div>
      </div>
    </div>
    <div class="col-lg-4">
      <div class="card-modern p-4 h-100">
        <h6 class="fw-bold mb-3"><i class="fas fa-chart-bar me-2" style="color:var(--teal)"></i>Top Events</h6>
        <div style="position:relative;height:260px"><canvas id="eventChart"></canvas></div>
        <div class="mt-3 small text-muted text-center">By estimated cost</div>
      </div>
    </div>
  </div>

  <!-- TOP VENDORS -->
  <?php if ($byVendor): ?>
  <div class="card-modern p-4 mb-4">
    <h6 class="fw-bold mb-3"><i class="fas fa-store me-2" style="color:var(--accent)"></i>Top Vendors by Estimated Cost</h6>
    <div class="row g-3">
      <?php foreach ($byVendor as $vendor => $info): ?>
        <div class="col-md-6 col-lg-4">
          <div class="d-flex align-items-center gap-3 p-3" style="background:var(--light-2);border-radius:12px;">
            <div style="width:42px;height:42px;border-radius:10px;background:linear-gradient(135deg,var(--primary),var(--accent-2));color:#fff;display:grid;place-items:center;font-weight:800;font-size:.9rem;">
              <?= strtoupper(substr($vendor, 0, 2)) ?>
            </div>
            <div class="flex-grow-1">
              <div class="fw-bold small"><?= e($vendor) ?></div>
              <div class="small text-muted"><?= $info['count'] ?> item<?= $info['count'] === 1 ? '' : 's' ?></div>
            </div>
            <div class="text-end">
              <div class="fw-bold" style="color:var(--primary);font-size:.85rem;"><?= money($info['total']) ?></div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <!-- FILTERS -->
  <div class="card-modern p-3 mb-4">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-3">
        <label class="form-label small mb-1">Search</label>
        <input type="text" name="q" class="form-control form-control-sm"
               placeholder="Item, vendor, description..." value="<?= e($search) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Category</label>
        <select name="cat" class="form-select form-select-sm">
          <option value="">All categories</option>
          <?php foreach ($cats as $c): ?>
            <option value="<?= (int)$c['id'] ?>" <?= $filterCat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Event</label>
        <select name="event" class="form-select form-select-sm">
          <option value="">All</option>
          <?php foreach ($events as $e): ?>
            <option value="<?= (int)$e['id'] ?>" <?= $filterEvent == $e['id'] ? 'selected' : '' ?>>
              <?= e(mb_strimwidth($e['title'], 0, 25, '…')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">All</option>
          <?php foreach (['pending','approved','rejected','paid'] as $s): ?>
            <option value="<?= $s ?>" <?= $filterStatus === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button class="btn btn-primary-custom text-white btn-sm flex-grow-1">
          <i class="fas fa-filter me-1"></i>Filter
        </button>
        <a href="budget.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-rotate"></i></a>
      </div>
    </form>
  </div>

  <!-- BULK ACTION FORM -->
  <form method="post" id="bulkForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="bulk_status">

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
      <div class="small text-muted">
        Showing <strong style="color:var(--primary)"><?= count($items) ?></strong>
        item<?= count($items) === 1 ? '' : 's' ?>
      </div>
      <div class="d-flex gap-2">
        <select name="bulk_status" class="form-select form-select-sm" style="width:auto;">
          <option value="">Bulk action...</option>
          <option value="approved">Mark Approved</option>
          <option value="rejected">Mark Rejected</option>
          <option value="paid">Mark Paid</option>
          <option value="pending">Mark Pending</option>
        </select>
        <button type="submit" class="btn btn-sm btn-outline-primary"
                onclick="return confirm('Apply bulk action to selected items?')">
          <i class="fas fa-check-double me-1"></i>Apply
        </button>
      </div>
    </div>

    <!-- MAIN TABLE -->
    <div class="table-responsive table-modern">
      <table class="table mb-0 align-middle">
        <thead>
          <tr>
            <th style="width:36px;"><input type="checkbox" id="selectAll"></th>
            <th>Item</th>
            <th>Category</th>
            <th>Event</th>
            <th class="text-end">Qty</th>
            <th class="text-end">Unit</th>
            <th class="text-end">Estimated</th>
            <th class="text-end">Actual</th>
            <th>Status</th>
            <th style="width:140px"></th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$items): ?>
            <tr><td colspan="10" class="text-center py-5 text-muted">
              <i class="fas fa-inbox fa-2x mb-2 d-block" style="opacity:.4"></i>
              No budget items match your filters.
            </td></tr>
          <?php endif; ?>

          <?php foreach ($items as $b): ?>
            <tr>
              <td><input type="checkbox" name="ids[]" value="<?= (int)$b['id'] ?>" class="row-check"></td>
              <td>
                <strong><?= e($b['item_name']) ?></strong>
                <?php if ($b['vendor']): ?>
                  <div class="small text-muted"><i class="fas fa-store me-1"></i><?= e($b['vendor']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($b['cat_name']): ?>
                  <span class="badge-soft" style="background:<?= e($b['color_code']) ?>22;color:<?= e($b['color_code']) ?>">
                    <?= e($b['cat_name']) ?>
                  </span>
                <?php else: ?>—<?php endif; ?>
              </td>
              <td class="small"><?= e($b['event_title'] ?: '—') ?></td>
              <td class="text-end"><?= (int)$b['quantity'] ?></td>
              <td class="text-end"><?= money($b['unit_price']) ?></td>
              <td class="text-end"><?= money($b['estimated_cost']) ?></td>
              <td class="text-end"><?= money($b['actual_cost']) ?></td>
              <td>
                <?php $cls = ['pending'=>'warning','approved'=>'info','rejected'=>'danger','paid'=>'success'][$b['status']] ?? 'info'; ?>
                <span class="badge-soft badge-<?= $cls ?>"><?= e($b['status']) ?></span>
              </td>
              <td>
                <div class="d-flex gap-1">
                  <button type="button" class="btn btn-sm btn-outline-primary"
                          data-bs-toggle="modal" data-bs-target="#editB<?= (int)$b['id'] ?>">
                    <i class="fas fa-edit"></i>
                  </button>
                  <button type="button" class="btn btn-sm btn-outline-warning"
                          data-bs-toggle="modal" data-bs-target="#quickB<?= (int)$b['id'] ?>">
                    <i class="fas fa-bolt"></i>
                  </button>
                  <?php if (is_admin()): ?>
                    <button type="button" class="btn btn-sm btn-outline-danger"
                            onclick="confirmDelete('budget.php?delete=<?= (int)$b['id'] ?>','Delete this budget item?')">
                      <i class="fas fa-trash"></i>
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>

        <?php if ($items): ?>
        <tfoot style="background:var(--light-2)">
          <tr>
            <th colspan="6" class="text-end">Total:</th>
            <th class="text-end"><?= money($totalEst) ?></th>
            <th class="text-end"><?= money($totalAct) ?></th>
            <th colspan="2"></th>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </form>
</div>

<!-- ============================================================
     EDIT / QUICK STATUS MODALS
     ============================================================ -->
<?php foreach ($items as $b): ?>
  <!-- EDIT MODAL -->
  <div class="modal fade" id="editB<?= (int)$b['id'] ?>" tabindex="-1">
    <div class="modal-dialog modal-lg">
      <form method="post" class="modal-content">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
        <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
          <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit: <?= e($b['item_name']) ?></h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body row g-3">
          <div class="col-md-8"><label class="form-label">Item Name *</label><input type="text" name="item_name" class="form-control" required value="<?= e($b['item_name']) ?>"></div>
          <div class="col-md-4"><label class="form-label">Vendor</label><input type="text" name="vendor" class="form-control" value="<?= e($b['vendor']) ?>"></div>
          <div class="col-md-6">
            <label class="form-label">Category</label>
            <select name="category_id" class="form-select">
              <option value="">—</option>
              <?php foreach ($cats as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= $b['category_id'] == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">Event</label>
            <select name="event_id" class="form-select">
              <option value="">—</option>
              <?php foreach ($events as $e): ?>
                <option value="<?= (int)$e['id'] ?>" <?= $b['event_id'] == $e['id'] ? 'selected' : '' ?>><?= e($e['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-3"><label class="form-label">Quantity</label><input type="number" name="quantity" class="form-control" min="1" value="<?= (int)$b['quantity'] ?>"></div>
          <div class="col-md-3"><label class="form-label">Unit Price</label><input type="number" step="0.01" name="unit_price" class="form-control" value="<?= e($b['unit_price']) ?>"></div>
          <div class="col-md-3"><label class="form-label">Estimated</label><input type="number" step="0.01" name="estimated_cost" class="form-control" value="<?= e($b['estimated_cost']) ?>"></div>
          <div class="col-md-3"><label class="form-label">Actual Cost</label><input type="number" step="0.01" name="actual_cost" class="form-control" value="<?= e($b['actual_cost']) ?>"></div>
          <div class="col-md-4">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['pending','approved','rejected','paid'] as $s): ?>
                <option value="<?= $s ?>" <?= $b['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-8"><label class="form-label">Description</label><input type="text" name="description" class="form-control" value="<?= e($b['description']) ?>"></div>
          <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control"><?= e($b['notes']) ?></textarea></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button class="btn btn-primary-custom text-white"><i class="fas fa-save me-1"></i>Save Changes</button>
        </div>
      </form>
    </div>
  </div>

  <!-- QUICK STATUS MODAL -->
  <div class="modal fade" id="quickB<?= (int)$b['id'] ?>" tabindex="-1">
    <div class="modal-dialog">
      <form method="post" class="modal-content">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="status">
        <input type="hidden" name="id" value="<?= (int)$b['id'] ?>">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fas fa-bolt me-2"></i>Quick Update</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['pending','approved','rejected','paid'] as $s): ?>
                <option value="<?= $s ?>" <?= $b['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">Actual Cost (KES)</label>
            <input type="number" step="0.01" name="actual_cost" class="form-control" value="<?= e($b['actual_cost']) ?>">
          </div>
        </div>
        <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save</button></div>
      </form>
    </div>
  </div>
<?php endforeach; ?>

<!-- ============================================================
     ADD MODAL
     ============================================================ -->
<div class="modal fade" id="addBudgetModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Budget Item</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-8"><label class="form-label">Item Name *</label><input type="text" name="item_name" class="form-control" required></div>
        <div class="col-md-4"><label class="form-label">Vendor</label><input type="text" name="vendor" class="form-control"></div>
        <div class="col-md-6">
          <label class="form-label">Category</label>
          <select name="category_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Event</label>
          <select name="event_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-3"><label class="form-label">Quantity</label><input type="number" name="quantity" id="addQty" class="form-control" value="1" min="1" oninput="autoCalc()"></div>
        <div class="col-md-3"><label class="form-label">Unit Price</label><input type="number" step="0.01" name="unit_price" id="addUnit" class="form-control" value="0" oninput="autoCalc()"></div>
        <div class="col-md-3"><label class="form-label">Estimated *</label><input type="number" step="0.01" name="estimated_cost" id="addEst" class="form-control" required value="0"><div class="small text-muted">Auto = Qty × Unit</div></div>
        <div class="col-md-3"><label class="form-label">Actual Cost</label><input type="number" step="0.01" name="actual_cost" class="form-control" value="0"></div>
        <div class="col-md-4">
          <label class="form-label">Status</label>
          <select name="status" class="form-select">
            <option value="pending">Pending</option>
            <option value="approved">Approved</option>
            <option value="rejected">Rejected</option>
            <option value="paid">Paid</option>
          </select>
        </div>
        <div class="col-md-8"><label class="form-label">Description</label><input type="text" name="description" class="form-control"></div>
        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control"></textarea></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary-custom text-white"><i class="fas fa-save me-1"></i>Save Item</button>
      </div>
    </form>
  </div>
</div>

<!-- ============================================================
     PRINT PREVIEW MODAL
     ============================================================ -->
<div class="modal fade print-preview-modal" id="printPreviewModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header" style="background:linear-gradient(135deg,#1B6B3A,#0F4D28);color:#fff">
        <h5 class="modal-title"><i class="fas fa-file-alt me-2"></i>Print Preview</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="preview-sheet">
          <div style="text-align:center;border-bottom:3px double #1B6B3A;padding-bottom:10px;margin-bottom:14px;">
            <div style="font-size:22px;font-weight:800;color:#0F4D28;">UGENYA TECHNICAL &amp; VOCATIONAL COLLEGE</div>
            <div style="font-size:13px;color:#333;margin-top:2px;">Career, Innovation &amp; Cultural Week 2026</div>
            <div style="font-size:11px;color:#666;margin-top:6px;">
              Budget Report · <?= date('d M Y, H:i') ?> · Ref: <?= e($reportRef) ?>
            </div>
          </div>
          <div style="font-size:11px;color:#333;padding:4px 0;text-align:center;margin-bottom:12px;">
            <?= count($items) ?> items · Estimated: <strong><?= money($totalEst) ?></strong> ·
            Actual: <strong><?= money($totalAct) ?></strong> ·
            Variance: <strong><?= ($variance >= 0 ? '+' : '') . money($variance) ?></strong>
          </div>
          <table style="width:100%;border-collapse:collapse;font-size:11px;">
            <thead>
              <tr style="background:#1B6B3A;color:#fff;">
                <th style="padding:5px;border:1px solid #0F4D28;text-align:left;">Item</th>
                <th style="padding:5px;border:1px solid #0F4D28;text-align:left;">Category</th>
                <th style="padding:5px;border:1px solid #0F4D28;text-align:right;">Est.</th>
                <th style="padding:5px;border:1px solid #0F4D28;text-align:right;">Actual</th>
                <th style="padding:5px;border:1px solid #0F4D28;text-align:center;">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($items as $b): ?>
                <tr>
                  <td style="padding:4px 5px;border:1px solid #ccc;"><?= e($b['item_name']) ?></td>
                  <td style="padding:4px 5px;border:1px solid #ccc;"><?= e($b['cat_name'] ?? '—') ?></td>
                  <td style="padding:4px 5px;border:1px solid #ccc;text-align:right;"><?= number_format((float)$b['estimated_cost']) ?></td>
                  <td style="padding:4px 5px;border:1px solid #ccc;text-align:right;"><?= number_format((float)$b['actual_cost']) ?></td>
                  <td style="padding:4px 5px;border:1px solid #ccc;text-align:center;text-transform:uppercase;font-size:9px;"><?= e($b['status']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <tr style="background:#E8F5EC;font-weight:800;">
                <td colspan="2" style="padding:5px;border:1px solid #1B6B3A;text-align:right;">TOTAL</td>
                <td style="padding:5px;border:1px solid #1B6B3A;text-align:right;"><?= number_format($totalEst) ?></td>
                <td style="padding:5px;border:1px solid #1B6B3A;text-align:right;"><?= number_format($totalAct) ?></td>
                <td style="padding:5px;border:1px solid #1B6B3A;"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn btn-primary-custom text-white" onclick="printBudgetReport()">
          <i class="fas fa-print me-1"></i>Print Now
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ============================================================
     PRINT-ONLY REPORT
     ============================================================ -->
<div id="printReport" class="print-report-screen">

  <!-- Corner watermarks + diagonal text -->
  <div class="print-watermark" aria-hidden="true">
    <div class="print-corner-tl">U</div>
    <div class="print-corner-tr">
      <div class="tag">OFFICIAL</div>
      <div class="ref">Ref: <?= e($reportRef) ?></div>
      <div class="date"><?= date('d M Y · H:i') ?></div>
    </div>
  </div>

  <!-- HEADER -->
  <div class="print-header">
    <div class="header-row">
      <div style="flex:1;">
        <div class="college-name">Ugenya Technical &amp; Vocational College</div>
        <h1>BUDGET REPORT</h1>
        <div class="sub">Career, Innovation &amp; Cultural Week 2026</div>
        <div class="event-dates">2<sup>nd</sup> – 7<sup>th</sup> November 2026 · Ugenya TVC Main Campus</div>
      </div>
      <div class="meta-box">
        <div class="row"><span>Reference</span><strong><?= e($reportRef) ?></strong></div>
        <div class="row"><span>Generated</span><strong><?= date('d M Y') ?></strong></div>
        <div class="row"><span>Time</span><strong><?= date('H:i') ?></strong></div>
        <div class="row"><span>By</span><strong><?= e($user['full_name']) ?></strong></div>
        <div class="row"><span>Role</span><strong><?= e($user['role']) ?></strong></div>
      </div>
    </div>

    <?php if ($filterLabels): ?>
      <div class="filter-info">
        <strong>Filters applied:</strong> <?= e(implode(' · ', $filterLabels)) ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- KPI SUMMARY -->
  <div class="print-kpis">
    <div class="print-kpi">
      <div class="label">Total Estimated</div>
      <div class="value"><?= money($totalEst) ?></div>
    </div>
    <div class="print-kpi">
      <div class="label">Total Actual</div>
      <div class="value"><?= money($totalAct) ?></div>
    </div>
    <div class="print-kpi <?= $variance < 0 ? 'danger' : '' ?>">
      <div class="label">Variance</div>
      <div class="value"><?= ($variance >= 0 ? '+' : '') . money($variance) ?></div>
    </div>
    <div class="print-kpi utilisation <?= $pct > 100 ? 'danger' : ($pct > 80 ? 'warn' : '') ?>">
      <div class="label">Utilisation</div>
      <div class="value"><?= number_format($pct, 1) ?>%</div>
    </div>
  </div>

  <!-- STATUS BREAKDOWN -->
  <div class="print-section-title">Status Breakdown</div>
  <table class="print-table">
    <thead>
      <tr>
        <th style="width:25%;">Status</th>
        <th class="text-center" style="width:15%;">Items</th>
        <th class="text-end" style="width:30%;">Estimated Amount</th>
        <th class="text-end" style="width:30%;">% of Budget</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($statusMeta as $key => $m):
        $pctOfTotal = $totalEst > 0 ? ($statusAmounts[$key] / $totalEst) * 100 : 0;
      ?>
      <tr>
        <td><span class="print-status <?= e($key) ?>"><?= e($m['label']) ?></span></td>
        <td class="text-center"><?= $statusCounts[$key] ?></td>
        <td class="text-end"><?= money($statusAmounts[$key]) ?></td>
        <td class="text-end"><?= number_format($pctOfTotal, 1) ?>%</td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td><strong>TOTAL</strong></td>
        <td class="text-center"><strong><?= count($items) ?></strong></td>
        <td class="text-end"><strong><?= money($totalEst) ?></strong></td>
        <td class="text-end"><strong>100.0%</strong></td>
      </tr>
    </tfoot>
  </table>

  <!-- CATEGORY BREAKDOWN -->
  <?php if ($byCategory): ?>
  <div class="print-section-title">Breakdown by Category</div>
  <table class="print-table">
    <thead>
      <tr>
        <th style="width:40%;">Category</th>
        <th class="text-end" style="width:20%;">Estimated</th>
        <th class="text-end" style="width:20%;">Actual</th>
        <th class="text-end" style="width:20%;">Variance</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($byCategory as $catName => $data):
        $catVariance = $data['est'] - $data['act'];
      ?>
      <tr>
        <td><strong><?= e($catName) ?></strong></td>
        <td class="text-end"><?= money($data['est']) ?></td>
        <td class="text-end"><?= money($data['act']) ?></td>
        <td class="text-end" style="color:<?= $catVariance >= 0 ? '#0F4D28' : '#C0392B' ?>;">
          <?= ($catVariance >= 0 ? '+' : '') . money($catVariance) ?>
        </td>
      </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr>
        <td><strong>GRAND TOTAL</strong></td>
        <td class="text-end"><strong><?= money($totalEst) ?></strong></td>
        <td class="text-end"><strong><?= money($totalAct) ?></strong></td>
        <td class="text-end"><strong><?= ($variance >= 0 ? '+' : '') . money($variance) ?></strong></td>
      </tr>
    </tfoot>
  </table>
  <?php endif; ?>

  <!-- TOP VENDORS -->
  <?php if ($byVendor): ?>
  <div class="print-section-title">Top Vendors</div>
  <table class="print-table">
    <thead>
      <tr>
        <th style="width:60%;">Vendor</th>
        <th class="text-center" style="width:15%;">Items</th>
        <th class="text-end" style="width:25%;">Total Estimated</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($byVendor as $vendor => $info): ?>
        <tr>
          <td><?= e($vendor) ?></td>
          <td class="text-center"><?= $info['count'] ?></td>
          <td class="text-end"><?= money($info['total']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>

  <!-- DETAILED ITEM LIST -->
  <div class="print-section-title">Detailed Budget Items (<?= count($items) ?>)</div>
  <table class="print-table">
    <thead>
      <tr>
        <th style="width:24px;">#</th>
        <th>Item</th>
        <th>Vendor</th>
        <th>Category</th>
        <th>Event</th>
        <th class="text-center" style="width:32px;">Qty</th>
        <th class="text-end" style="width:68px;">Unit</th>
        <th class="text-end" style="width:78px;">Estimated</th>
        <th class="text-end" style="width:78px;">Actual</th>
        <th class="text-center" style="width:58px;">Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if (!$items): ?>
        <tr><td colspan="10" class="text-center" style="padding:16px;">No items match the current filter.</td></tr>
      <?php else: ?>
        <?php $i = 1; foreach ($items as $b): ?>
          <tr>
            <td class="text-center"><?= $i++ ?></td>
            <td>
              <strong><?= e($b['item_name']) ?></strong>
              <?php if (!empty($b['description'])): ?>
                <div style="font-size:7.5pt;color:#666;margin-top:1px;"><?= e(mb_strimwidth($b['description'], 0, 90, '…')) ?></div>
              <?php endif; ?>
            </td>
            <td><?= e($b['vendor'] ?: '—') ?></td>
            <td><?= e($b['cat_name'] ?: '—') ?></td>
            <td><?= e($b['event_title'] ?: '—') ?></td>
            <td class="text-center"><?= (int)$b['quantity'] ?></td>
            <td class="text-end"><?= number_format((float)$b['unit_price'], 2) ?></td>
            <td class="text-end"><?= number_format((float)$b['estimated_cost'], 2) ?></td>
            <td class="text-end"><?= number_format((float)$b['actual_cost'], 2) ?></td>
            <td class="text-center"><span class="print-status <?= e($b['status']) ?>"><?= e($b['status']) ?></span></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <tfoot>
      <tr>
        <td colspan="7" class="text-end"><strong>GRAND TOTAL</strong></td>
        <td class="text-end"><strong><?= number_format($totalEst, 2) ?></strong></td>
        <td class="text-end"><strong><?= number_format($totalAct, 2) ?></strong></td>
        <td></td>
      </tr>
    </tfoot>
  </table>

  <!-- REMARKS -->
  <div class="print-section-title">Remarks</div>
  <div class="print-remarks">
    <?php
    $remarks = [];
    if ($pct > 100)      $remarks[] = "⚠️ Budget is OVER by " . money(abs($variance)) . " — requires immediate attention.";
    elseif ($pct > 80)   $remarks[] = "⚠️ Budget utilisation has reached " . number_format($pct, 1) . "% — monitor spending closely.";
    else                 $remarks[] = "✅ Budget is within acceptable limits (" . number_format($pct, 1) . "% utilised).";

    if ($statusCounts['pending'] > 0)  $remarks[] = "• " . $statusCounts['pending'] . " item(s) still pending approval.";
    if ($statusCounts['rejected'] > 0) $remarks[] = "• " . $statusCounts['rejected'] . " item(s) rejected — review required.";
    if ($statusCounts['paid'] > 0)     $remarks[] = "• " . $statusCounts['paid'] . " item(s) already paid.";

    echo implode('<br>', array_map('e', $remarks));
    ?>
  </div>

  <!-- SIGNATURES -->
  <div class="print-signatures">
    <div>
      <div class="sig-line">Prepared by</div>
      <div class="sig-title">Finance Officer</div>
      <div class="sig-date">Date: _____________</div>
    </div>
    <div>
      <div class="sig-line">Verified by</div>
      <div class="sig-title">Treasurer</div>
      <div class="sig-date">Date: _____________</div>
    </div>
    <div>
      <div class="sig-line">Approved by</div>
      <div class="sig-title">Principal</div>
      <div class="sig-date">Date: _____________</div>
    </div>
  </div>

  <!-- REPORT FOOTER -->
  <div class="print-footer">
    <div>
      <span class="footer-strong">Ugenya Technical &amp; Vocational College</span> ·
      Career, Innovation &amp; Cultural Week 2026 ·
      Report Ref: <span class="footer-strong"><?= e($reportRef) ?></span>
    </div>
    <div>
      System-generated report from the Ugenya TVC Event Management Portal ·
      Printed on <?= date('d M Y \a\t H:i') ?> by <?= e($user['full_name']) ?>
    </div>
    <div style="margin-top:3px;">
      <em>This document is confidential and intended for official use only.</em>
    </div>
  </div>

  <!-- PER-PAGE FOOTER -->
  <div class="print-page-footer">
    <div class="footer-left">UGENYA TVC · BUDGET REPORT</div>
    <div class="footer-center"><?= e($reportRef) ?></div>
    <div class="footer-right">Page <span class="pageNum">1</span></div>
  </div>
</div>

<!-- ============================================================
     SCRIPTS
     ============================================================ -->
<script>
(function () {
    Chart.defaults.font.family = "'Segoe UI', system-ui, -apple-system, sans-serif";
    Chart.defaults.font.size   = 12;
    Chart.defaults.color       = '#5A6B60';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.boxWidth      = 8;
    Chart.defaults.plugins.legend.labels.padding       = 14;

    const catLabels = <?= json_encode(array_keys($byCategory)) ?>;
    const catData   = <?= json_encode(array_map(fn($v) => $v['est'], $byCategory)) ?>;
    const catColors = <?= json_encode(array_map(fn($v) => $v['color'], $byCategory)) ?>;

    const statusLabels = ['Pending','Approved','Rejected','Paid'];
    const statusData   = <?= json_encode(array_values($byStatus)) ?>;
    const statusColors = ['#C99A00', '#2471A3', '#C0392B', '#1B6B3A'];

    const eventAll = <?= json_encode(array_map(fn($v) => $v['est'], $byEvent)) ?>;
    const eventSorted = Object.entries(eventAll).sort((a, b) => b[1] - a[1]).slice(0, 5);
    const eventLabels = eventSorted.map(e => e[0].length > 18 ? e[0].slice(0, 18) + '…' : e[0]);
    const eventData   = eventSorted.map(e => e[1]);

    const catCtx = document.getElementById('catChart');
    if (catCtx && catLabels.length) {
        new Chart(catCtx, {
            type: 'pie',
            data: { labels: catLabels, datasets: [{ data: catData, backgroundColor: catColors, borderColor: '#fff', borderWidth: 2, hoverOffset: 10 }] },
            options: {
                responsive: true, maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                                const pct = total > 0 ? ((ctx.parsed / total) * 100).toFixed(1) : 0;
                                return ` ${ctx.label}: ${pct}%`;
                            }
                        }
                    }
                }
            }
        });
    } else if (catCtx) {
        catCtx.parentElement.innerHTML = '<p class="text-muted small text-center mb-0">No category data</p>';
    }

    const statusCtx = document.getElementById('statusChart');
    if (statusCtx) {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: { labels: statusLabels, datasets: [{ data: statusData, backgroundColor: statusColors, borderColor: '#fff', borderWidth: 3, hoverOffset: 10 }] },
            options: { responsive: true, maintainAspectRatio: false, cutout: '62%', plugins: { legend: { position: 'bottom' } } }
        });
    }

    const eventCtx = document.getElementById('eventChart');
    if (eventCtx && eventLabels.length) {
        const gradient = eventCtx.getContext('2d').createLinearGradient(0, 0, 0, 260);
        gradient.addColorStop(0, '#1B6B3A');
        gradient.addColorStop(1, '#C99A00');

        new Chart(eventCtx, {
            type: 'bar',
            data: { labels: eventLabels, datasets: [{ label: 'Estimated', data: eventData, backgroundColor: gradient, borderRadius: 8, borderSkipped: false, maxBarThickness: 40 }] },
            options: {
                responsive: true, maintainAspectRatio: false, indexAxis: 'y',
                plugins: { legend: { display: false }, tooltip: { callbacks: { label: (ctx) => ' ' + ctx.parsed.x.toLocaleString() } } },
                scales: { x: { beginAtZero: true, grid: { color: '#ece7f5' } }, y: { grid: { display: false } } }
            }
        });
    } else if (eventCtx) {
        eventCtx.parentElement.innerHTML = '<p class="text-muted small text-center mb-0">No event data</p>';
    }

    window.autoCalc = function () {
        const qty  = parseFloat(document.getElementById('addQty').value)  || 0;
        const unit = parseFloat(document.getElementById('addUnit').value) || 0;
        const est  = document.getElementById('addEst');
        const computed = qty * unit;
        if (computed > 0) est.value = computed.toFixed(2);
    };
})();

/* Print function */
function printBudgetReport() {
    window.print();
}

/* Auto page numbering */
function updatePrintPageNumbers() {
    const content = document.getElementById('printReport');
    if (!content) return;

    const A4_HEIGHT_PX = 297 * 3.78;
    const MARGIN_PX    = 38 * 3.78;
    const USABLE_PX    = A4_HEIGHT_PX - MARGIN_PX;

    const totalPages = Math.max(1, Math.ceil(content.offsetHeight / USABLE_PX));
    document.querySelectorAll('.pageNum').forEach(el => {
        el.textContent = '1 of ' + totalPages;
    });
}
window.addEventListener('beforeprint', updatePrintPageNumbers);
document.addEventListener('DOMContentLoaded', updatePrintPageNumbers);

/* Select all */
document.addEventListener('DOMContentLoaded', function () {
    const selectAll = document.getElementById('selectAll');
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            document.querySelectorAll('.row-check').forEach(cb => cb.checked = this.checked);
        });
    }
});
</script>

<?php
/* ============================================================
   CSV EXPORT
   ============================================================ */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=budget_' . date('Ymd_His') . '.csv');
    $out = fopen('php://output', 'w');

    fputcsv($out, ['Ugenya TVC — Career, Innovation & Cultural Week 2026']);
    fputcsv($out, ['Budget Report']);
    fputcsv($out, ['Reference:', $reportRef]);
    fputcsv($out, ['Generated:', date('d M Y, H:i')]);
    fputcsv($out, ['Generated by:', $user['full_name']]);
    if ($filterLabels) fputcsv($out, ['Filters:', implode(' · ', $filterLabels)]);
    fputcsv($out, []);
    fputcsv($out, ['Item','Vendor','Category','Event','Qty','Unit Price','Estimated','Actual','Status','Created']);

    foreach ($items as $b) {
        fputcsv($out, [
            $b['item_name'], $b['vendor'], $b['cat_name'], $b['event_title'],
            $b['quantity'], $b['unit_price'], $b['estimated_cost'], $b['actual_cost'],
            $b['status'], $b['created_at']
        ]);
    }

    fputcsv($out, []);
    fputcsv($out, ['', '', '', '', '', 'TOTAL', $totalEst, $totalAct, '', '']);

    fclose($out);
    exit;
}

include 'footer.php';
?>