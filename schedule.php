<?php
require_once __DIR__ . '/functions.php';
$pageTitle = 'Schedule';

/* ============================================================
   HANDLE .ICS CALENDAR DOWNLOAD
   ============================================================ */
if (isset($_GET['ics'])) {
    $id   = (int)$_GET['ics'];
    $type = $_GET['type'] ?? 'event';

    $item = null;
    if ($type === 'event') {
        $item = db()->fetchOne("SELECT title, description, venue, start_datetime, end_datetime FROM events WHERE id = ?", [$id]);
    } elseif ($type === 'talk') {
        $item = db()->fetchOne("SELECT title, description, venue, talk_date AS start_datetime, DATE_ADD(talk_date, INTERVAL duration_minutes MINUTE) AS end_datetime FROM career_talks WHERE id = ?", [$id]);
    } elseif ($type === 'culture') {
        $item = db()->fetchOne("SELECT title, description, venue, performance_date AS start_datetime, DATE_ADD(performance_date, INTERVAL duration_minutes MINUTE) AS end_datetime FROM cultural_performances WHERE id = ?", [$id]);
    }

    if ($item) {
        header('Content-Type: text/calendar; charset=utf-8');
        header('Content-Disposition: attachment; filename="event-' . $id . '.ics"');

        $dtStart = date('Ymd\THis', strtotime($item['start_datetime']));
        $dtEnd   = date('Ymd\THis', strtotime($item['end_datetime'] ?? $item['start_datetime']));

        echo "BEGIN:VCALENDAR\r\n";
        echo "VERSION:2.0\r\n";
        echo "PRODID:-//Ugenya TVC//Career Week 2026//EN\r\n";
        echo "CALSCALE:GREGORIAN\r\n";
        echo "METHOD:PUBLISH\r\n";
        echo "BEGIN:VEVENT\r\n";
        echo "UID:" . uniqid() . "@ugenyatvc.ac.ke\r\n";
        echo "DTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\n";
        echo "DTSTART;TZID=Africa/Nairobi:" . $dtStart . "\r\n";
        echo "DTEND;TZID=Africa/Nairobi:" . $dtEnd . "\r\n";
        echo "SUMMARY:" . str_replace(["\r","\n",","], ['','','\\,'], $item['title']) . "\r\n";
        if (!empty($item['description'])) {
            echo "DESCRIPTION:" . str_replace(["\r","\n",","], ['','','\\,'], strip_tags($item['description'])) . "\r\n";
        }
        if (!empty($item['venue'])) {
            echo "LOCATION:" . str_replace(["\r","\n",","], ['','','\\,'], $item['venue']) . "\r\n";
        }
        echo "END:VEVENT\r\n";
        echo "END:VCALENDAR\r\n";
        exit;
    }
    // If not found, fall through to page load
}

/* ============================================================
   COMBINE ALL SCHEDULE ITEMS
   ============================================================ */

/* --- Events --- */
$events = db()->fetchAll("
    SELECT
        e.id                AS id,
        e.title             AS title,
        e.description       AS description,
        e.venue             AS venue,
        e.start_datetime    AS start_datetime,
        e.end_datetime      AS end_datetime,
        'event'             AS `typ`,
        COALESCE(c.color_code, '#1B6B3A') AS color_code,
        COALESCE(c.icon, 'fas fa-calendar-check') AS icon,
        c.name              AS cat_name,
        d.name              AS dept_name
    FROM events e
    LEFT JOIN event_categories c ON c.id = e.category_id
    LEFT JOIN departments d ON d.id = e.department_id
    ORDER BY e.start_datetime ASC
");

/* --- Career Talks --- */
$talks = db()->fetchAll("
    SELECT
        t.id                AS id,
        t.title             AS title,
        t.description       AS description,
        t.venue             AS venue,
        t.talk_date         AS start_datetime,
        DATE_ADD(t.talk_date, INTERVAL t.duration_minutes MINUTE) AS end_datetime,
        'talk'              AS `typ`,
        '#2471A3'           AS color_code,
        'fas fa-microphone' AS icon,
        CONCAT('Speaker: ', t.speaker_name) AS cat_name,
        d.name              AS dept_name
    FROM career_talks t
    LEFT JOIN departments d ON d.id = t.department_id
    ORDER BY t.talk_date ASC
");

/* --- Cultural Performances --- */
$perfs = db()->fetchAll("
    SELECT
        p.id                AS id,
        p.title             AS title,
        p.description       AS description,
        p.venue             AS venue,
        p.performance_date  AS start_datetime,
        DATE_ADD(p.performance_date, INTERVAL p.duration_minutes MINUTE) AS end_datetime,
        'culture'           AS `typ`,
        '#C99A00'           AS color_code,
        'fas fa-music'      AS icon,
        p.category          AS cat_name,
        d.name              AS dept_name
    FROM cultural_performances p
    LEFT JOIN departments d ON d.id = p.department_id
    WHERE p.performance_date IS NOT NULL
    ORDER BY p.performance_date ASC
");

/* --- Skill Sessions --- */
$skillSessions = [];
try {
    $skillSessions = db()->fetchAll("
        SELECT
            ss.id           AS id,
            s.name          AS title,
            s.description   AS description,
            ss.venue        AS venue,
            ss.session_date AS start_datetime,
            DATE_ADD(ss.session_date, INTERVAL ss.duration_minutes MINUTE) AS end_datetime,
            'skill'         AS `typ`,
            '#E67E22'       AS color_code,
            'fas fa-tools'  AS icon,
            s.category      AS cat_name,
            d.name          AS dept_name
        FROM skill_sessions ss
        LEFT JOIN skills s ON s.id = ss.skill_id
        LEFT JOIN departments d ON d.id = s.department_id
        WHERE ss.status IN ('scheduled','ongoing')
        ORDER BY ss.session_date ASC
    ");
} catch (Throwable $e) {
    $skillSessions = [];
}

/* --- Merge & sort --- */
$all = array_merge($events, $talks, $perfs, $skillSessions);
usort($all, fn($a, $b) => strtotime($a['start_datetime']) - strtotime($b['start_datetime']));

/* ============================================================
   FILTERS (from GET)
   ============================================================ */
$filterType = sanitize($_GET['type'] ?? '');
$filterDay  = sanitize($_GET['day'] ?? '');
$search     = sanitize($_GET['q'] ?? '');

if ($filterType || $search) {
    $all = array_filter($all, function ($it) use ($filterType, $search) {
        if ($filterType && $it['typ'] !== $filterType) return false;
        if ($search) {
            $haystack = strtolower(($it['title'] ?? '') . ' ' . ($it['venue'] ?? '') . ' ' . ($it['cat_name'] ?? '') . ' ' . ($it['dept_name'] ?? ''));
            if (strpos($haystack, strtolower($search)) === false) return false;
        }
        return true;
    });
    $all = array_values($all);
}

/* ============================================================
   BUCKET BY DAY (2 Nov → 7 Nov 2026)
   ============================================================ */
$days = [];
for ($d = 2; $d <= 7; $d++) {
    $days[sprintf('2026-11-%02d', $d)] = [];
}

$unscheduled = [];
foreach ($all as $item) {
    if (empty($item['start_datetime'])) {
        $unscheduled[] = $item;
        continue;
    }
    $date = date('Y-m-d', strtotime($item['start_datetime']));
    if (isset($days[$date])) $days[$date][] = $item;
}

/* If filtering by day, hide other days */
if ($filterDay && isset($days[$filterDay])) {
    foreach ($days as $d => $items) {
        if ($d !== $filterDay) $days[$d] = [];
    }
}

/* ============================================================
   STATS
   ============================================================ */
$totalActivities = count($all);
$typeCounts = ['event' => 0, 'talk' => 0, 'culture' => 0, 'skill' => 0];
foreach ($all as $it) {
    if (isset($typeCounts[$it['typ']])) $typeCounts[$it['typ']]++;
}

/* Next upcoming activity */
$nextActivity = null;
$now = time();
foreach ($all as $it) {
    if (strtotime($it['start_datetime']) > $now) {
        $nextActivity = $it;
        break;
    }
}

/* ============================================================
   TYPE META
   ============================================================ */
$typeMeta = [
    'event'   => ['label' => 'Event',   'icon' => 'fas fa-calendar-check', 'color' => '#1B6B3A'],
    'talk'    => ['label' => 'Talk',    'icon' => 'fas fa-microphone',     'color' => '#2471A3'],
    'culture' => ['label' => 'Culture', 'icon' => 'fas fa-music',          'color' => '#C99A00'],
    'skill'   => ['label' => 'Skill',   'icon' => 'fas fa-tools',          'color' => '#E67E22'],
];

/* Event reference for print */
$reportRef = 'UTVC/PROG/' . date('Ymd') . '/' . strtoupper(substr(md5((string)time()), 0, 6));

include 'header.php';
?>

<!-- ============================================================
     PRINT STYLES
     ============================================================ -->
<style>
@media print {
    body * { visibility: hidden !important; }
    #printSchedule, #printSchedule * { visibility: visible !important; }

    #printSchedule {
        position: absolute !important;
        left: 0; top: 0;
        width: 100% !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    @page {
        size: A4 portrait;
        margin: 16mm 12mm 18mm 12mm;
    }

    html, body {
        background: #fff !important;
        color: #111 !important;
        font-size: 10pt !important;
        line-height: 1.35 !important;
    }

    * {
        box-shadow: none !important;
        text-shadow: none !important;
        border-radius: 0 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    /* Corner watermarks */
    .print-watermark {
        display: block !important;
        position: fixed !important;
        inset: 0;
        pointer-events: none;
        z-index: 0;
    }
    .print-watermark::before {
        content: 'UGENYA TVC · OFFICIAL PROGRAMME';
        position: fixed;
        top: 48%;
        left: 50%;
        transform: translate(-50%, -50%) rotate(-32deg);
        font-size: 52pt;
        font-weight: 900;
        color: rgba(27, 107, 58, 0.05);
        letter-spacing: 12px;
        white-space: nowrap;
        z-index: 0;
        pointer-events: none;
        font-family: 'Segoe UI', Arial, sans-serif;
    }
    .print-corner-tl {
        position: fixed;
        top: 5mm;
        left: 7mm;
        width: 66px; height: 66px;
        border-radius: 50%;
        background: #0F4D28;
        color: #F2C200;
        display: flex !important;
        align-items: center;
        justify-content: center;
        font-weight: 900;
        font-size: 22pt;
        border: 3px solid #F2C200;
        z-index: 9999;
    }
    .print-corner-tr {
        position: fixed;
        top: 5mm; right: 7mm;
        text-align: right;
        z-index: 9999;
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
        font-weight: 700;
    }
    .print-corner-tr .date {
        font-size: 7pt;
        color: #666;
    }
    .print-page-footer {
        position: fixed;
        bottom: 5mm;
        right: 10mm; left: 10mm;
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

    /* Header */
    .print-header {
        display: block !important;
        border-bottom: 3px double #1B6B3A !important;
        padding-bottom: 10px !important;
        margin-bottom: 12px !important;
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
        font-size: 20pt !important;
        color: #0F4D28 !important;
        margin: 3px 0 3px 0 !important;
        font-weight: 900;
    }
    .print-header .sub {
        font-size: 10pt !important;
        color: #333 !important;
        font-weight: 600;
    }
    .print-header .event-dates {
        font-size: 9pt;
        color: #C99A00;
        font-weight: 700;
        margin-top: 2px;
    }
    .print-header .meta-box {
        text-align: left;
        font-size: 8pt;
        color: #555;
        padding: 5px 9px;
        border: 1px solid #D8E5DC;
        background: #F1FAF4;
        min-width: 170px;
    }
    .print-header .meta-box .row {
        display: flex; justify-content: space-between;
        gap: 10px; margin-bottom: 2px;
    }
    .print-header .meta-box strong { color: #0F4D28; }

    /* KPI bar */
    .print-kpis {
        display: flex !important;
        gap: 6px !important;
        margin-bottom: 12px !important;
    }
    .print-kpi {
        flex: 1 !important;
        border: 1.5px solid #1B6B3A !important;
        padding: 6px 8px !important;
        text-align: center !important;
        background: #FAFDFA !important;
    }
    .print-kpi .label {
        font-size: 7pt !important;
        text-transform: uppercase !important;
        letter-spacing: .8px !important;
        color: #555 !important;
        font-weight: 700;
    }
    .print-kpi .value {
        font-size: 12pt !important;
        font-weight: 900 !important;
        color: #0F4D28 !important;
    }

    /* Section title */
    .print-section-title {
        display: block !important;
        font-size: 10.5pt !important;
        font-weight: 900 !important;
        color: #0F4D28 !important;
        margin: 12px 0 6px 0 !important;
        padding: 5px 10px !important;
        border-bottom: 2px solid #1B6B3A !important;
        border-left: 5px solid #F2C200 !important;
        background: #F1FAF4 !important;
        text-transform: uppercase;
        letter-spacing: 1.5px;
        page-break-after: avoid !important;
    }

    /* Day blocks */
    .print-day {
        page-break-inside: avoid !important;
        margin-bottom: 12px !important;
    }
    .print-day-header {
        display: flex !important;
        align-items: center;
        gap: 10px;
        padding: 4px 8px !important;
        background: #0F4D28 !important;
        color: #fff !important;
        margin-bottom: 4px !important;
    }
    .print-day-header .day-date {
        font-size: 11pt;
        font-weight: 900;
        color: #F2C200;
    }
    .print-day-header .day-name {
        font-size: 10pt;
        font-weight: 700;
    }
    .print-day-header .day-count {
        margin-left: auto;
        font-size: 8pt;
        color: #FFD93D;
    }

    /* Activity table */
    .print-table {
        width: 100% !important;
        border-collapse: collapse !important;
        font-size: 8pt !important;
        margin-bottom: 6px !important;
    }
    .print-table thead { display: table-header-group !important; }
    .print-table tr { page-break-inside: avoid !important; }
    .print-table th {
        background: #1B6B3A !important;
        color: #fff !important;
        padding: 4px 6px !important;
        border: 1px solid #0F4D28 !important;
        text-align: left !important;
        font-size: 7.5pt !important;
        text-transform: uppercase !important;
        letter-spacing: .3px !important;
        font-weight: 800;
    }
    .print-table td {
        padding: 4px 6px !important;
        border: 1px solid #ccc !important;
        vertical-align: top !important;
        color: #222;
        font-size: 8pt !important;
    }
    .print-table tbody tr:nth-child(even) td { background: #FAFDFA !important; }
    .print-table .text-center { text-align: center !important; }
    .print-table .text-end { text-align: right !important; }

    .print-type-chip {
        display: inline-block;
        padding: 1px 6px;
        font-size: 6.5pt;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .3px;
        border: 1px solid #999;
    }
    .print-type-chip.event   { background: #E8F5EC; color: #0F4D28; border-color: #1B6B3A; }
    .print-type-chip.talk    { background: #EAF2F8; color: #2471A3; border-color: #2471A3; }
    .print-type-chip.culture { background: #FFF9E0; color: #8a6a00; border-color: #C99A00; }
    .print-type-chip.skill   { background: #FFF4E6; color: #A0522D; border-color: #E67E22; }

    /* Footer */
    .print-footer {
        display: block !important;
        margin-top: 14px !important;
        padding-top: 8px !important;
        border-top: 1px solid #ccc !important;
        font-size: 7.5pt !important;
        color: #666 !important;
        text-align: center !important;
        line-height: 1.5;
        page-break-inside: avoid !important;
    }
    .print-footer .footer-strong { color: #0F4D28 !important; font-weight: 800; }

    /* Hide screen-only */
    .no-print, canvas, .card-modern { display: none !important; }
}

.print-report-screen { display: none; }
@media print { .print-report-screen { display: block !important; } }
</style>

<div class="container py-5">

  <!-- ============ HEADER ============ -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon mb-0" style="background:linear-gradient(135deg,#1B6B3A,#C99A00)">
        <i class="fas fa-calendar-alt"></i>
      </div>
      <div>
        <h2 class="fw-bold mb-0">Event Schedule</h2>
        <p class="text-muted mb-0 small">Full 6-day programme · 2<sup>nd</sup> – 7<sup>th</sup> November 2026</p>
      </div>
    </div>
    <div class="d-flex gap-2 flex-wrap no-print">
      <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#printPreviewSchedule">
        <i class="fas fa-eye me-1"></i>Preview
      </button>
      <button class="btn btn-outline-success" onclick="window.print()">
        <i class="fas fa-print me-1"></i>Print
      </button>
      <a href="?ics=1" class="btn btn-outline-primary" onclick="event.preventDefault();downloadFullIcs();">
        <i class="fas fa-calendar-plus me-1"></i>Subscribe
      </a>
    </div>
  </div>

  <!-- ============ STATS STRIP ============ -->
  <div class="row g-3 mb-4 no-print">
    <div class="col-6 col-md-3">
      <div class="stat-card" style="border-left-color:#1B6B3A">
        <div class="stat-num" style="color:#1B6B3A"><?= $totalActivities ?></div>
        <div class="stat-label">Total Activities</div>
      </div>
    </div>
    <?php foreach ($typeMeta as $key => $m): ?>
      <div class="col-6 col-md-3 col-lg-2">
        <div class="stat-card" style="border-left-color:<?= $m['color'] ?>">
          <div class="stat-num" style="color:<?= $m['color'] ?>;font-size:1.5rem"><?= $typeCounts[$key] ?></div>
          <div class="stat-label"><?= $m['label'] ?>s</div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- ============ NEXT UP BANNER ============ -->
  <?php if ($nextActivity):
    $secs = strtotime($nextActivity['start_datetime']) - time();
    $dh = floor($secs / 86400);
    $hh = floor(($secs % 86400) / 3600);
    $mm = floor(($secs % 3600) / 60);
    $meta = $typeMeta[$nextActivity['typ']] ?? ['label' => 'Activity', 'icon' => 'fas fa-circle', 'color' => '#1B6B3A'];
  ?>
  <div class="no-print mb-4" style="background:linear-gradient(135deg,#1B6B3A,#0F4D28);border-radius:18px;padding:1.5rem;color:#fff;position:relative;overflow:hidden;box-shadow:0 15px 40px rgba(27,107,58,.25);">
    <div style="position:absolute;top:-60px;right:-60px;width:220px;height:220px;border-radius:50%;background:radial-gradient(circle,rgba(242,194,0,.4),transparent 70%);"></div>
    <div class="row align-items-center g-3" style="position:relative;z-index:2;">
      <div class="col-md-8">
        <div style="font-size:.68rem;font-weight:800;letter-spacing:2px;text-transform:uppercase;color:#F2C200;margin-bottom:.25rem;">
          <i class="fas fa-hourglass-half me-1"></i>Next Up
        </div>
        <div style="font-weight:800;font-size:1.2rem;line-height:1.3;">
          <i class="<?= e($meta['icon']) ?> me-2" style="color:#F2C200"></i>
          <?= e($nextActivity['title']) ?>
        </div>
        <div style="font-size:.85rem;opacity:.9;margin-top:.35rem;">
          <i class="fas fa-map-marker-alt me-1"></i><?= e($nextActivity['venue'] ?: 'TBD') ?>
          · <i class="far fa-clock ms-1 me-1"></i><?= date('l, M j · g:i A', strtotime($nextActivity['start_datetime'])) ?>
        </div>
      </div>
      <div class="col-md-4 text-md-end">
        <div class="d-inline-flex gap-2">
          <div class="text-center" style="background:rgba(242,194,0,.2);border:1px solid rgba(242,194,0,.5);border-radius:10px;padding:.5rem .8rem;min-width:60px;">
            <div style="font-size:1.4rem;font-weight:800;color:#F2C200;"><?= $dh ?></div>
            <div style="font-size:.6rem;text-transform:uppercase;letter-spacing:1px;">Days</div>
          </div>
          <div class="text-center" style="background:rgba(242,194,0,.2);border:1px solid rgba(242,194,0,.5);border-radius:10px;padding:.5rem .8rem;min-width:60px;">
            <div style="font-size:1.4rem;font-weight:800;color:#F2C200;"><?= str_pad($hh, 2, '0', STR_PAD_LEFT) ?></div>
            <div style="font-size:.6rem;text-transform:uppercase;letter-spacing:1px;">Hrs</div>
          </div>
          <div class="text-center" style="background:rgba(242,194,0,.2);border:1px solid rgba(242,194,0,.5);border-radius:10px;padding:.5rem .8rem;min-width:60px;">
            <div style="font-size:1.4rem;font-weight:800;color:#F2C200;"><?= str_pad($mm, 2, '0', STR_PAD_LEFT) ?></div>
            <div style="font-size:.6rem;text-transform:uppercase;letter-spacing:1px;">Min</div>
          </div>
        </div>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ============ FILTERS ============ -->
  <div class="card-modern p-3 mb-4 no-print">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-4">
        <label class="form-label small mb-1">Search</label>
        <div class="input-group input-group-sm">
          <span class="input-group-text" style="background:#E8F5EC;border-color:#D8E5DC;border-right:none;">
            <i class="fas fa-search" style="color:#1B6B3A"></i>
          </span>
          <input type="text" name="q" class="form-control" style="border-left:none;"
                 placeholder="Title, venue, department..." value="<?= e($search) ?>">
        </div>
      </div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Type</label>
        <select name="type" class="form-select form-select-sm">
          <option value="">All types</option>
          <?php foreach ($typeMeta as $key => $m): ?>
            <option value="<?= $key ?>" <?= $filterType === $key ? 'selected' : '' ?>>
              <?= e($m['label']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Day</label>
        <select name="day" class="form-select form-select-sm">
          <option value="">All days</option>
          <?php foreach ($days as $d => $items):
            $ts = strtotime($d);
          ?>
            <option value="<?= $d ?>" <?= $filterDay === $d ? 'selected' : '' ?>>
              <?= date('D, M j', $ts) ?> (<?= count($items) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button class="btn btn-sm flex-grow-1" style="background:#1B6B3A;color:#fff;font-weight:600;">
          <i class="fas fa-filter me-1"></i>Apply
        </button>
        <?php if ($filterType || $filterDay || $search): ?>
          <a href="schedule.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-times"></i></a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- ============ LEGEND ============ -->
  <div class="mb-3 no-print">
    <div class="d-flex flex-wrap gap-2 align-items-center">
      <span class="small text-muted me-2">Filter by type:</span>
      <?php foreach ($typeMeta as $key => $m): ?>
        <a href="?type=<?= $key ?><?= $filterDay ? '&day='.$filterDay : '' ?><?= $search ? '&q='.urlencode($search) : '' ?>"
           class="badge-soft text-decoration-none"
           style="background:<?= $m['color'] ?>15;color:<?= $m['color'] ?>;border:1px solid <?= $m['color'] ?>40;<?= $filterType === $key ? 'box-shadow:0 0 0 2px '.$m['color'].'40;' : '' ?>">
          <i class="<?= $m['icon'] ?> me-1"></i><?= $m['label'] ?>
          <span style="opacity:.7;margin-left:.2rem">(<?= $typeCounts[$key] ?>)</span>
        </a>
      <?php endforeach; ?>
      <?php if ($filterType || $filterDay || $search): ?>
        <a href="schedule.php" class="badge-soft text-decoration-none" style="background:#FEF2F2;color:#C0392B;border:1px solid #C0392B40;">
          <i class="fas fa-times me-1"></i>Clear filters
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- ============ DAY CARDS ============ -->
  <div class="row g-4">
    <?php foreach ($days as $date => $items):
      $ts      = strtotime($date);
      $dayName = date('l', $ts);
      $dayNum  = date('d', $ts);
      $dayMon  = date('M', $ts);
      $isToday = date('Y-m-d') === $date;

      /* Skip empty days when filtering by day */
      if ($filterDay && $date !== $filterDay) continue;
    ?>
      <div class="col-lg-6">
        <div class="card-modern h-100" style="<?= $isToday ? 'border:2px solid #F2C200;box-shadow:0 15px 40px rgba(242,194,0,.2);' : '' ?>">
          <div class="card-body">

            <!-- Day Header -->
            <div class="d-flex align-items-center gap-3 mb-3 pb-3 border-bottom" style="border-color:#E8F5EC !important;">
              <div style="width:64px;height:64px;border-radius:16px;background:linear-gradient(135deg,#1B6B3A,#0F4D28);color:#fff;display:grid;place-items:center;text-align:center;line-height:1.1;box-shadow:0 8px 20px rgba(27,107,58,.25);border-bottom:3px solid #F2C200;">
                <div>
                  <div style="font-size:1.5rem;font-weight:800"><?= $dayNum ?></div>
                  <div style="font-size:.65rem;text-transform:uppercase;letter-spacing:1px"><?= $dayMon ?></div>
                </div>
              </div>
              <div class="flex-grow-1">
                <h5 class="fw-bold mb-0" style="color:#0F4D28;">
                  <?= $dayName ?>
                  <?php if ($isToday): ?>
                    <span class="badge-soft ms-2" style="background:#FFF9E0;color:#C99A00;border:1px solid #C99A0040;">
                      <i class="fas fa-star me-1"></i>Today
                    </span>
                  <?php endif; ?>
                </h5>
                <div class="small text-muted">
                  <?= count($items) ?> <?= count($items) === 1 ? 'activity' : 'activities' ?>
                </div>
              </div>
            </div>

            <!-- Activities -->
            <?php if ($items): ?>
              <div class="schedule-timeline">
                <?php foreach ($items as $it):
                  $meta = $typeMeta[$it['typ']] ?? ['label' => ucfirst($it['typ']), 'icon' => 'fas fa-circle', 'color' => '#6c757d'];
                ?>
                  <div class="d-flex gap-3 py-3 border-bottom align-items-start schedule-item">
                    <div style="min-width:82px;font-weight:800;color:<?= e($it['color_code']) ?>;font-size:.85rem;font-variant-numeric:tabular-nums;">
                      <?= date('g:i A', strtotime($it['start_datetime'])) ?>
                    </div>
                    <div class="flex-grow-1">
                      <div class="fw-semibold" style="font-size:.93rem;color:#0F4D28;"><?= e($it['title']) ?></div>
                      <div class="text-muted" style="font-size:.76rem;">
                        <i class="fas fa-map-marker-alt me-1" style="color:#C99A00"></i><?= e($it['venue'] ?: 'TBD') ?>
                        <?php if (!empty($it['end_datetime'])): ?>
                          · <i class="far fa-clock ms-1 me-1" style="color:#C99A00"></i><?= date('g:i A', strtotime($it['end_datetime'])) ?>
                        <?php endif; ?>
                      </div>
                      <?php if (!empty($it['dept_name'])): ?>
                        <div class="text-muted" style="font-size:.72rem;">
                          <i class="fas fa-building me-1" style="color:#C99A00"></i><?= e($it['dept_name']) ?>
                        </div>
                      <?php endif; ?>
                    </div>
                    <div class="d-flex flex-column align-items-end gap-1">
                      <span class="badge-soft"
                            style="background:<?= e($it['color_code']) ?>20;color:<?= e($it['color_code']) ?>;white-space:nowrap;font-size:.65rem;">
                        <i class="<?= e($meta['icon']) ?> me-1"></i><?= e($meta['label']) ?>
                      </span>
                      <a href="?ics=<?= (int)$it['id'] ?>&type=<?= e($it['typ']) ?>"
                         class="text-decoration-none"
                         title="Add to calendar"
                         style="font-size:.7rem;color:#5A6B60;">
                        <i class="far fa-calendar-plus"></i>
                      </a>
                    </div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="text-center py-4">
                <i class="fas fa-calendar-day fa-2x text-muted mb-2" style="opacity:.4"></i>
                <p class="text-muted small mb-0">No activities scheduled.</p>
              </div>
            <?php endif; ?>

          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- ============ UNSCHEDULED ============ -->
  <?php if ($unscheduled): ?>
  <div class="card-modern p-4 mt-4 no-print">
    <h5 class="fw-bold mb-3" style="color:#C99A00;">
      <i class="fas fa-clock me-2"></i>Unscheduled Activities (<?= count($unscheduled) ?>)
    </h5>
    <p class="small text-muted mb-3">These activities don't have a start time yet.</p>
    <div class="row g-2">
      <?php foreach ($unscheduled as $it): ?>
        <div class="col-md-6">
          <div class="p-2 rounded" style="background:#FFF9E0;border-left:3px solid #C99A00;">
            <div class="fw-semibold small"><?= e($it['title']) ?></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

</div>

<!-- ============================================================
     PRINT PREVIEW MODAL
     ============================================================ -->
<div class="modal fade" id="printPreviewSchedule" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header" style="background:linear-gradient(135deg,#1B6B3A,#0F4D28);color:#fff">
        <h5 class="modal-title"><i class="fas fa-file-alt me-2"></i>Print Preview</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body" style="background:#f5f5f5;padding:20px;">
        <div style="background:#fff;padding:25px;max-width:800px;margin:0 auto;font-size:11px;box-shadow:0 4px 20px rgba(0,0,0,.15);">
          <div style="text-align:center;border-bottom:3px double #1B6B3A;padding-bottom:10px;margin-bottom:14px;">
            <div style="font-size:20px;font-weight:800;color:#0F4D28;">UGENYA TECHNICAL &amp; VOCATIONAL COLLEGE</div>
            <div style="font-size:12px;color:#333;">Career, Innovation &amp; Cultural Week 2026</div>
            <div style="font-size:10px;color:#666;margin-top:4px;">Programme · <?= date('d M Y') ?> · Ref: <?= e($reportRef) ?></div>
          </div>
          <?php foreach ($days as $date => $items):
            if ($filterDay && $date !== $filterDay) continue;
            if (!$items) continue;
            $ts = strtotime($date);
          ?>
            <div style="background:#0F4D28;color:#fff;padding:5px 10px;margin:10px 0 6px;font-weight:700;font-size:10.5px;">
              <span style="color:#F2C200;font-weight:800;"><?= date('d M', $ts) ?></span>
              · <?= date('l', $ts) ?>
              · <span style="font-size:9px;opacity:.85;"><?= count($items) ?> activities</span>
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:10px;">
              <thead>
                <tr style="background:#F1FAF4;">
                  <th style="padding:4px;border:1px solid #D8E5DC;text-align:left;width:70px;">Time</th>
                  <th style="padding:4px;border:1px solid #D8E5DC;text-align:left;">Activity</th>
                  <th style="padding:4px;border:1px solid #D8E5DC;text-align:left;width:120px;">Venue</th>
                  <th style="padding:4px;border:1px solid #D8E5DC;text-align:center;width:70px;">Type</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $it): ?>
                  <tr>
                    <td style="padding:4px;border:1px solid #D8E5DC;font-weight:700;"><?= date('g:i A', strtotime($it['start_datetime'])) ?></td>
                    <td style="padding:4px;border:1px solid #D8E5DC;"><?= e($it['title']) ?></td>
                    <td style="padding:4px;border:1px solid #D8E5DC;"><?= e($it['venue'] ?: 'TBD') ?></td>
                    <td style="padding:4px;border:1px solid #D8E5DC;text-align:center;text-transform:uppercase;font-size:8px;"><?= e($it['typ']) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
        <button type="button" class="btn text-white" style="background:#1B6B3A;" onclick="window.print()">
          <i class="fas fa-print me-1"></i>Print Now
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ============================================================
     PRINT-ONLY REPORT
     ============================================================ -->
<div id="printSchedule" class="print-report-screen">

  <!-- Corner watermarks -->
  <div class="print-watermark" aria-hidden="true">
    <div class="print-corner-tl">U</div>
    <div class="print-corner-tr">
      <div class="tag">PROGRAMME</div>
      <div class="ref">Ref: <?= e($reportRef) ?></div>
      <div class="date"><?= date('d M Y · H:i') ?></div>
    </div>
  </div>

  <!-- Header -->
  <div class="print-header">
    <div class="header-row">
      <div style="flex:1;">
        <div class="college-name">Ugenya Technical &amp; Vocational College</div>
        <h1>EVENT PROGRAMME</h1>
        <div class="sub">Career, Innovation &amp; Cultural Week 2026</div>
        <div class="event-dates">2<sup>nd</sup> – 7<sup>th</sup> November 2026 · Ugenya TVC Main Campus</div>
      </div>
      <div class="meta-box">
        <div class="row"><span>Reference</span><strong><?= e($reportRef) ?></strong></div>
        <div class="row"><span>Generated</span><strong><?= date('d M Y') ?></strong></div>
        <div class="row"><span>Time</span><strong><?= date('H:i') ?></strong></div>
        <div class="row"><span>By</span><strong><?= e(current_user()['full_name'] ?? 'System') ?></strong></div>
      </div>
    </div>
  </div>

  <!-- KPI Bar -->
  <div class="print-kpis">
    <div class="print-kpi">
      <div class="label">Total Activities</div>
      <div class="value"><?= $totalActivities ?></div>
    </div>
    <?php foreach ($typeMeta as $key => $m): ?>
      <div class="print-kpi">
        <div class="label"><?= e($m['label']) ?>s</div>
        <div class="value" style="color:<?= $m['color'] ?> !important;"><?= $typeCounts[$key] ?></div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Day-by-day schedule -->
  <div class="print-section-title">Full Programme</div>

  <?php foreach ($days as $date => $items):
    if ($filterDay && $date !== $filterDay) continue;
    if (!$items) continue;
    $ts = strtotime($date);
  ?>
    <div class="print-day">
      <div class="print-day-header">
        <span class="day-date"><?= date('d M', $ts) ?></span>
        <span class="day-name"><?= date('l', $ts) ?></span>
        <span class="day-count"><?= count($items) ?> activit<?= count($items) === 1 ? 'y' : 'ies' ?></span>
      </div>
      <table class="print-table">
        <thead>
          <tr>
            <th style="width:75px;">Time</th>
            <th>Activity</th>
            <th style="width:120px;">Venue</th>
            <th style="width:100px;">Department</th>
            <th class="text-center" style="width:65px;">Type</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><strong><?= date('g:i A', strtotime($it['start_datetime'])) ?></strong></td>
              <td><strong><?= e($it['title']) ?></strong></td>
              <td><?= e($it['venue'] ?: 'TBD') ?></td>
              <td><?= e($it['dept_name'] ?: '—') ?></td>
              <td class="text-center">
                <span class="print-type-chip <?= e($it['typ']) ?>"><?= e($it['typ']) ?></span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endforeach; ?>

  <!-- Footer -->
  <div class="print-footer">
    <div>
      <span class="footer-strong">Ugenya Technical &amp; Vocational College</span> ·
      Career, Innovation &amp; Cultural Week 2026 ·
      Ref: <span class="footer-strong"><?= e($reportRef) ?></span>
    </div>
    <div>
      System-generated programme · Printed <?= date('d M Y \a\t H:i') ?>
    </div>
    <div style="margin-top:3px;">
      <em>Confidential — for official use only.</em>
    </div>
  </div>

  <!-- Per-page footer -->
  <div class="print-page-footer">
    <div class="footer-left">UGENYA TVC · EVENT PROGRAMME</div>
    <div style="font-style:italic;"><?= e($reportRef) ?></div>
    <div style="font-weight:700;">Page <span id="pgNum">1</span></div>
  </div>
</div>

<!-- ============================================================
     SCRIPTS
     ============================================================ -->
<script>
/* ============================================================
   DOWNLOAD FULL ICS (all activities)
   ============================================================ */
function downloadFullIcs() {
    // Build ICS from PHP data via embedded JSON
    const items = <?= json_encode(array_map(fn($it) => [
        'title'   => $it['title'],
        'start'   => $it['start_datetime'],
        'end'     => $it['end_datetime'],
        'venue'   => $it['venue'],
        'type'    => $it['typ'],
    ], $all)) ?>;

    let ics = 'BEGIN:VCALENDAR\r\n';
    ics += 'VERSION:2.0\r\n';
    ics += 'PRODID:-//Ugenya TVC//Career Week 2026//EN\r\n';
    ics += 'CALSCALE:GREGORIAN\r\n';
    ics += 'METHOD:PUBLISH\r\n';
    ics += 'X-WR-CALNAME:Ugenya TVC Career Week 2026\r\n';

    items.forEach(function (it, i) {
        if (!it.start) return;

        const dtStart = formatIcsDate(it.start);
        const dtEnd   = formatIcsDate(it.end || it.start);

        ics += 'BEGIN:VEVENT\r\n';
        ics += 'UID:' + Date.now() + '-' + i + '@ugenyatvc.ac.ke\r\n';
        ics += 'DTSTAMP:' + formatIcsDate(new Date().toISOString()) + '\r\n';
        ics += 'DTSTART;TZID=Africa/Nairobi:' + dtStart + '\r\n';
        ics += 'DTEND;TZID=Africa/Nairobi:' + dtEnd + '\r\n';
        ics += 'SUMMARY:' + escapeIcs(it.title || '') + '\r\n';
        if (it.venue) ics += 'LOCATION:' + escapeIcs(it.venue) + '\r\n';
        ics += 'CATEGORIES:' + escapeIcs(it.type || 'event') + '\r\n';
        ics += 'END:VEVENT\r\n';
    });

    ics += 'END:VCALENDAR\r\n';

    const blob = new Blob([ics], { type: 'text/calendar' });
    const url  = URL.createObjectURL(blob);
    const a    = document.createElement('a');
    a.href     = url;
    a.download = 'ugenyatvc-career-week-2026.ics';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    URL.revokeObjectURL(url);
}

function formatIcsDate(input) {
    const d = new Date(String(input).replace(' ', 'T'));
    const pad = n => String(n).padStart(2, '0');
    return d.getFullYear() + pad(d.getMonth()+1) + pad(d.getDate())
         + 'T' + pad(d.getHours()) + pad(d.getMinutes()) + pad(d.getSeconds());
}

function escapeIcs(s) {
    return String(s).replace(/\\/g, '\\\\').replace(/\n/g, '\\n').replace(/,/g, '\\,').replace(/;/g, '\\;');
}

/* ============================================================
   AUTO PAGE NUMBERING FOR PRINT
   ============================================================ */
window.addEventListener('beforeprint', function () {
    const c = document.getElementById('printSchedule');
    if (!c) return;
    const totalPages = Math.max(1, Math.ceil(c.offsetHeight / (297 * 3.78 - 30 * 3.78)));
    const el = document.getElementById('pgNum');
    if (el) el.textContent = '1 of ' + totalPages;
});
</script>

<style>
/* Local enhancement for schedule rows */
.schedule-item { transition: background .2s ease, padding-left .2s ease; border-color: #F1FAF4 !important; }
.schedule-item:hover { background: #F1FAF4; padding-left: 8px; border-radius: 8px; }
.schedule-item:last-child { border-bottom: none !important; }
</style>

<?php include 'footer.php'; ?>