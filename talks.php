<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Career Talks';
$user = current_user();
$isAdmin = is_admin();
$isCommittee = is_committee();

/* ============================================================
   HANDLE ACTIONS
   ============================================================ */

/* CREATE */
if (is_post() && ($_POST['action'] ?? '') === 'create' && ($isAdmin || $isCommittee)) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('career_talks', [
            'title'                => sanitize($_POST['title']),
            'description'          => sanitize($_POST['description']),
            'speaker_name'         => sanitize($_POST['speaker_name']),
            'speaker_title'        => sanitize($_POST['speaker_title']),
            'speaker_organization' => sanitize($_POST['speaker_organization']),
            'speaker_bio'          => sanitize($_POST['speaker_bio']),
            'department_id'        => (int)$_POST['department_id'] ?: null,
            'talk_date'            => $_POST['talk_date'],
            'duration_minutes'     => (int)$_POST['duration_minutes'],
            'venue'                => sanitize($_POST['venue']),
            'max_participants'     => (int)$_POST['max_participants'],
            'target_audience'      => sanitize($_POST['target_audience']),
            'topics_covered'       => sanitize($_POST['topics_covered'])
        ]);
        log_activity('talk_create', 'Career talk created');
        flash('success', 'Career talk scheduled!');
        redirect('talks.php');
    }
}

/* UPDATE */
if (is_post() && ($_POST['action'] ?? '') === 'update' && ($isAdmin || $isCommittee)) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('career_talks', [
            'title'                => sanitize($_POST['title']),
            'description'          => sanitize($_POST['description']),
            'speaker_name'         => sanitize($_POST['speaker_name']),
            'speaker_title'        => sanitize($_POST['speaker_title']),
            'speaker_organization' => sanitize($_POST['speaker_organization']),
            'speaker_bio'          => sanitize($_POST['speaker_bio']),
            'department_id'        => (int)$_POST['department_id'] ?: null,
            'talk_date'            => $_POST['talk_date'],
            'duration_minutes'     => (int)$_POST['duration_minutes'],
            'venue'                => sanitize($_POST['venue']),
            'max_participants'     => (int)$_POST['max_participants'],
            'target_audience'      => sanitize($_POST['target_audience']),
            'topics_covered'       => sanitize($_POST['topics_covered']),
            'status'               => sanitize($_POST['status'])
        ], ['id' => (int)$_POST['id']]);
        log_activity('talk_update', 'Career talk updated #' . (int)$_POST['id']);
        flash('success', 'Talk updated!');
        redirect('talks.php');
    }
}

/* DELETE */
if (isset($_GET['delete']) && $isAdmin) {
    db()->delete('career_talks', ['id' => (int)$_GET['delete']]);
    log_activity('talk_delete', 'Talk deleted #' . (int)$_GET['delete']);
    flash('success', 'Deleted.');
    redirect('talks.php');
}

/* REGISTER INTEREST */
if (is_post() && ($_POST['action'] ?? '') === 'register_interest') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $talkId = (int)$_POST['talk_id'];
        $talk = db()->fetchOne("SELECT * FROM career_talks WHERE id = ?", [$talkId]);
        if ($talk) {
            // Check current registrations
            $current = (int)(db()->fetchOne(
                "SELECT COUNT(*) c FROM career_talk_registrations WHERE talk_id = ?",
                [$talkId])['c'] ?? 0);
            if ($talk['max_participants'] > 0 && $current >= $talk['max_participants']) {
                flash('error', 'This talk is fully booked.');
            } else {
                // Get participant record
                $p = db()->fetchOne("SELECT id FROM participants WHERE user_id = ?", [$user['id']]);
                if ($p) {
                    try {
                        db()->insert('career_talk_registrations', [
                            'talk_id'        => $talkId,
                            'participant_id' => $p['id']
                        ]);
                        flash('success', 'You are registered for this talk!');
                    } catch (Exception $e) {
                        flash('error', 'You are already registered.');
                    }
                } else {
                    flash('error', 'Please complete your participant profile first.');
                }
            }
        }
        redirect('talks.php');
    }
}

/* ============================================================
   FILTERS
   ============================================================ */
$search   = sanitize($_GET['q'] ?? '');
$filterDept = (int)($_GET['dept'] ?? 0);
$filterWhen = sanitize($_GET['when'] ?? 'all'); // all|upcoming|past|today

$where  = [];
$params = [];
if ($search)      { $where[] = "(t.title LIKE ? OR t.speaker_name LIKE ? OR t.speaker_organization LIKE ?)";
                    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filterDept)  { $where[] = "t.department_id = ?"; $params[] = $filterDept; }
if ($filterWhen === 'upcoming') $where[] = "t.talk_date >= NOW()";
if ($filterWhen === 'past')     $where[] = "t.talk_date < NOW()";
if ($filterWhen === 'today')    $where[] = "DATE(t.talk_date) = CURDATE()";

$sql = "
    SELECT t.*, d.name dept_name, d.color_code AS dept_color,
        (SELECT COUNT(*) FROM career_talk_registrations r WHERE r.talk_id = t.id) AS reg_count
    FROM career_talks t
    LEFT JOIN departments d ON d.id = t.department_id
";
if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY t.talk_date " . ($filterWhen === 'past' ? 'DESC' : 'ASC');

$talks = db()->fetchAll($sql, $params);

/* ============================================================
   STATS
   ============================================================ */
$totalTalks     = db()->count('career_talks');
$upcomingTalks  = (int)(db()->fetchOne("SELECT COUNT(*) c FROM career_talks WHERE talk_date >= NOW()")['c'] ?? 0);
$pastTalks      = (int)(db()->fetchOne("SELECT COUNT(*) c FROM career_talks WHERE talk_date < NOW()")['c'] ?? 0);
$totalRegs      = (int)(db()->fetchOne("SELECT COUNT(*) c FROM career_talk_registrations")['c'] ?? 0);

/* Next upcoming talk */
$nextTalk = db()->fetchOne("
    SELECT t.*, d.name dept_name FROM career_talks t
    LEFT JOIN departments d ON d.id = t.department_id
    WHERE t.talk_date >= NOW()
    ORDER BY t.talk_date ASC LIMIT 1
");

/* Featured talks (soonest 3) */
$featuredTalks = db()->fetchAll("
    SELECT t.*, d.name dept_name,
        (SELECT COUNT(*) FROM career_talk_registrations r WHERE r.talk_id = t.id) reg_count
    FROM career_talks t
    LEFT JOIN departments d ON d.id = t.department_id
    WHERE t.talk_date >= NOW()
    ORDER BY t.talk_date ASC LIMIT 3
");

$depts = db()->fetchAll("SELECT id, name FROM departments ORDER BY name");

/* Status colors */
$statusMap = [
    'scheduled' => ['label' => 'Scheduled', 'color' => '#1B6B3A'],
    'ongoing'   => ['label' => 'Live Now',  'color' => '#C99A00'],
    'completed' => ['label' => 'Completed', 'color' => '#5A6B60'],
    'cancelled' => ['label' => 'Cancelled', 'color' => '#C0392B'],
];

include 'header.php';
?>

<!-- ============================================================
     UGENYA TVC TALK THEME — GREEN + YELLOW
     ============================================================ -->
<style>
:root {
  --ug-green:        #1B6B3A;
  --ug-green-dark:   #0F4D28;
  --ug-green-deep:   #0A331B;
  --ug-green-light:  #2E8B57;
  --ug-green-soft:   #E8F5EC;

  --ug-yellow:       #F2C200;
  --ug-yellow-dark:  #C99A00;
  --ug-yellow-light: #FFD93D;
  --ug-yellow-soft:  #FFF9E0;

  --primary:         var(--ug-green);
  --primary-dark:    var(--ug-green-dark);
  --accent:          var(--ug-yellow);
  --accent-2:        var(--ug-yellow-dark);
}

/* ============ HERO STRIP ============ */
.talk-hero-ug {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  border-radius: 20px;
  padding: 2rem;
  color: #fff;
  position: relative;
  overflow: hidden;
  margin-bottom: 1.5rem;
  box-shadow: 0 15px 40px rgba(27,107,58,.25);
}
.talk-hero-ug::before {
  content: '';
  position: absolute;
  top: -60px; right: -60px;
  width: 240px; height: 240px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.35), transparent 70%);
}
.talk-hero-ug > * { position: relative; z-index: 2; }
.talk-hero-ug h2 { font-weight: 800; margin-bottom: .35rem; }
.talk-hero-ug h2 .accent { color: var(--ug-yellow); }

/* ============ STAT CARDS ============ */
.stat-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.2rem;
  border-left: 5px solid var(--ug-green);
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  transition: all .3s ease;
  height: 100%;
  position: relative;
  overflow: hidden;
}
.stat-ug::after {
  content: '';
  position: absolute;
  top: -30px; right: -30px;
  width: 100px; height: 100px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.15), transparent 70%);
  transition: all .4s ease;
}
.stat-ug:hover {
  transform: translateY(-5px);
  box-shadow: 0 15px 35px rgba(27,107,58,.18);
  border-left-color: var(--ug-yellow);
}
.stat-ug.yellow { border-left-color: var(--ug-yellow); }
.stat-ug.yellow .stat-num-ug { color: var(--ug-yellow-dark); }
.stat-num-ug {
  font-size: 1.8rem;
  font-weight: 800;
  color: var(--ug-green);
  line-height: 1;
  letter-spacing: -.5px;
}
.stat-label-ug {
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: 1px;
  text-transform: uppercase;
  color: #5A6B60;
  margin-top: .35rem;
}

/* ============ TALK CARD ============ */
.talk-card-ug {
  background: #fff;
  border-radius: 18px;
  overflow: hidden;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  transition: all .3s ease;
  height: 100%;
  display: flex;
  flex-direction: column;
  border: 1px solid rgba(27,107,58,.06);
  position: relative;
}
.talk-card-ug::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 4px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow));
}
.talk-card-ug:hover {
  transform: translateY(-8px);
  box-shadow: 0 22px 50px rgba(27,107,58,.2);
  border-color: var(--ug-yellow);
}

.talk-head-ug {
  padding: 1.5rem 1.5rem 1rem;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  position: relative;
  overflow: hidden;
}
.talk-head-ug::after {
  content: '';
  position: absolute; inset: 0;
  background: radial-gradient(circle at 100% 0%, rgba(242,194,0,.3), transparent 60%);
  pointer-events: none;
}

.talk-avatar-lg {
  width: 56px; height: 56px;
  border-radius: 16px;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  display: grid; place-items: center;
  font-size: 1.4rem;
  font-weight: 800;
  box-shadow: 0 6px 15px rgba(242,194,0,.4);
  border: 2px solid rgba(255,255,255,.3);
  flex-shrink: 0;
}

.talk-chip-status {
  position: absolute;
  top: 1rem; right: 1rem;
  background: rgba(242,194,0,.95);
  color: var(--ug-green-deep);
  padding: .3rem .8rem;
  border-radius: 50px;
  font-size: .68rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: .4px;
  border: 1px solid rgba(255,255,255,.3);
  z-index: 3;
}

.talk-body-ug {
  padding: 1.3rem;
  flex: 1;
  display: flex;
  flex-direction: column;
}
.talk-body-ug h5 {
  font-weight: 700;
  color: var(--ug-green-dark);
  font-size: 1.05rem;
  margin-bottom: .5rem;
}

.talk-meta-ug {
  display: flex;
  align-items: center;
  gap: .4rem;
  font-size: .82rem;
  color: #5A6B60;
  margin: .3rem 0;
}
.talk-meta-ug i {
  color: var(--ug-yellow-dark);
  width: 14px;
  text-align: center;
}

/* Progress bar for seats */
.seats-bar-ug {
  height: 6px;
  background: var(--ug-green-soft);
  border-radius: 50px;
  overflow: hidden;
  margin-top: .4rem;
}
.seats-bar-ug > div {
  height: 100%;
  border-radius: 50px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow));
  transition: width .6s ease;
}

/* Badges */
.badge-ug {
  display: inline-flex;
  align-items: center;
  gap: .3rem;
  padding: .3rem .7rem;
  border-radius: 50px;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .3px;
  text-transform: uppercase;
}
.badge-ug-green  { background: var(--ug-green-soft);  color: var(--ug-green-dark); }
.badge-ug-yellow { background: var(--ug-yellow-soft); color: var(--ug-yellow-dark); }
.badge-ug-danger { background: #FEF2F2; color: #C0392B; }
.badge-ug-info   { background: #EAF2F8; color: #2471A3; }

/* Buttons */
.btn-ug-yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: none;
  border-radius: 10px;
  padding: .55rem 1.1rem;
  font-weight: 700;
  font-size: .88rem;
  transition: all .25s ease;
  box-shadow: 0 6px 16px rgba(242,194,0,.35);
}
.btn-ug-yellow:hover {
  transform: translateY(-2px);
  color: var(--ug-green-deep);
  box-shadow: 0 10px 22px rgba(242,194,0,.55);
}
.btn-ug-green {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border: none;
  border-radius: 10px;
  padding: .55rem 1.1rem;
  font-weight: 600;
  font-size: .88rem;
  transition: all .25s ease;
  box-shadow: 0 6px 16px rgba(27,107,58,.3);
}
.btn-ug-green:hover {
  transform: translateY(-2px);
  color: #fff;
  box-shadow: 0 10px 22px rgba(27,107,58,.45);
}
.btn-ug-outline {
  background: #fff;
  color: var(--ug-green);
  border: 1.5px solid var(--ug-green);
  border-radius: 10px;
  padding: .5rem 1rem;
  font-weight: 600;
  font-size: .82rem;
  transition: all .2s ease;
}
.btn-ug-outline:hover {
  background: var(--ug-green-soft);
  color: var(--ug-green-dark);
}

/* Filter bar */
.filter-bar-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1rem;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  margin-bottom: 1.5rem;
  border: 1px solid rgba(27,107,58,.06);
}

/* Next Talk ticker */
.next-talk-ug {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border-radius: 18px;
  padding: 1.25rem 1.5rem;
  margin-bottom: 1.5rem;
  position: relative;
  overflow: hidden;
  box-shadow: 0 12px 30px rgba(27,107,58,.25);
}
.next-talk-ug::before {
  content: '';
  position: absolute;
  top: -50px; right: -50px;
  width: 180px; height: 180px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.4), transparent 70%);
}
.next-talk-ug > * { position: relative; z-index: 2; }
.next-talk-ug .nt-label {
  font-size: .68rem;
  font-weight: 800;
  letter-spacing: 2px;
  text-transform: uppercase;
  color: var(--ug-yellow);
  margin-bottom: .3rem;
}
.next-talk-ug .nt-title {
  font-weight: 800;
  font-size: 1.15rem;
  line-height: 1.25;
}
.next-talk-ug .nt-speaker {
  font-size: .85rem;
  opacity: .9;
  margin-top: .25rem;
}

/* Empty state */
.empty-ug {
  text-align: center;
  padding: 4rem 1rem;
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
}
.empty-ug i {
  font-size: 4rem;
  color: var(--ug-green-soft);
  margin-bottom: 1rem;
}
.empty-ug h5 { color: var(--ug-green-dark); font-weight: 700; }
.empty-ug p { color: #5A6B60; font-size: .92rem; }

/* Modal */
.modal-content {
  border-radius: 20px;
  overflow: hidden;
  border-top: 5px solid var(--ug-yellow);
}
.modal-header {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border-bottom: none;
}
.modal-header .btn-close { filter: invert(1) brightness(2); }

/* Form controls */
.form-control, .form-select {
  border-radius: 10px;
  padding: .7rem 1rem;
  border: 1.5px solid #D8E5DC;
  transition: all .25s ease;
}
.form-control:focus, .form-select:focus {
  border-color: var(--ug-green);
  box-shadow: 0 0 0 4px rgba(27,107,58,.14);
  outline: none;
}
.form-label {
  font-weight: 600;
  font-size: .88rem;
  color: var(--ug-green-dark);
}

/* Mobile */
@media (max-width: 768px) {
  .talk-hero-ug { padding: 1.5rem 1.25rem; border-radius: 16px; }
  .talk-hero-ug h2 { font-size: 1.5rem; }
  .stat-num-ug { font-size: 1.45rem; }
  .talk-avatar-lg { width: 48px; height: 48px; font-size: 1.15rem; }
  .talk-body-ug { padding: 1.1rem; }
}
</style>

<div class="container py-5">

  <!-- ============ HERO STRIP ============ -->
  <div class="talk-hero-ug">
    <div class="row align-items-center g-3">
      <div class="col-md-8">
        <h2><i class="fas fa-microphone me-2"></i>Career <span class="accent">Talks</span></h2>
        <p class="mb-0" style="opacity:.9;">
          Learn from industry experts across sectors — students, staff and alumni welcome.
        </p>
      </div>
      <div class="col-md-4 text-md-end">
        <?php if ($isAdmin || $isCommittee): ?>
          <button class="btn-ug-yellow" data-bs-toggle="modal" data-bs-target="#addTalkModal">
            <i class="fas fa-plus me-1"></i>Schedule Talk
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ============ STATS ============ -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="stat-ug">
        <div class="stat-num-ug"><?= $totalTalks ?></div>
        <div class="stat-label-ug">Total Talks</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-ug yellow">
        <div class="stat-num-ug"><?= $upcomingTalks ?></div>
        <div class="stat-label-ug">Upcoming</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-ug">
        <div class="stat-num-ug"><?= $pastTalks ?></div>
        <div class="stat-label-ug">Completed</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-ug yellow">
        <div class="stat-num-ug"><?= $totalRegs ?></div>
        <div class="stat-label-ug">Registrations</div>
      </div>
    </div>
  </div>

  <!-- ============ NEXT TALK TICKER ============ -->
  <?php if ($nextTalk):
    $secs = strtotime($nextTalk['talk_date']) - time();
    $days = floor($secs / 86400);
    $hrs  = floor(($secs % 86400) / 3600);
    $mins = floor(($secs % 3600) / 60);
  ?>
    <div class="next-talk-ug">
      <div class="row align-items-center g-2">
        <div class="col-md-8">
          <div class="nt-label"><i class="fas fa-hourglass-half me-1"></i>Next Talk Starts In</div>
          <div class="nt-title"><?= e($nextTalk['title']) ?></div>
          <div class="nt-speaker">
            <i class="fas fa-user-tie me-1"></i><?= e($nextTalk['speaker_name']) ?>
            <?php if ($nextTalk['speaker_organization']): ?>
              · <?= e($nextTalk['speaker_organization']) ?>
            <?php endif; ?>
          </div>
        </div>
        <div class="col-md-4 text-md-end">
          <div class="d-flex justify-content-md-end gap-2 align-items-center">
            <div class="text-center">
              <div style="font-size:1.6rem;font-weight:800;color:var(--ug-yellow);"><?= $days ?></div>
              <small style="font-size:.62rem;text-transform:uppercase;letter-spacing:1px;opacity:.85;">Days</small>
            </div>
            <div class="text-center">
              <div style="font-size:1.6rem;font-weight:800;color:var(--ug-yellow);"><?= str_pad($hrs,2,'0',STR_PAD_LEFT) ?></div>
              <small style="font-size:.62rem;text-transform:uppercase;letter-spacing:1px;opacity:.85;">Hrs</small>
            </div>
            <div class="text-center">
              <div style="font-size:1.6rem;font-weight:800;color:var(--ug-yellow);"><?= str_pad($mins,2,'0',STR_PAD_LEFT) ?></div>
              <small style="font-size:.62rem;text-transform:uppercase;letter-spacing:1px;opacity:.85;">Min</small>
            </div>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============ FEATURED TALKS ============ -->
  <?php if ($featuredTalks && !$search && $filterWhen === 'all' && !$filterDept): ?>
    <div class="mb-4">
      <h5 class="fw-bold mb-3" style="color:var(--ug-green-dark);">
        <i class="fas fa-star me-2" style="color:var(--ug-yellow-dark);"></i>Featured Talks
      </h5>
      <div class="row g-3">
        <?php foreach ($featuredTalks as $f): ?>
          <div class="col-md-4">
            <div class="p-3 rounded-3 h-100"
                 style="background:var(--ug-green-soft);border-left:4px solid var(--ug-yellow);">
              <div class="badge-ug badge-ug-green mb-2" style="font-size:.62rem;">
                <i class="far fa-clock"></i><?= date('M j, g:i A', strtotime($f['talk_date'])) ?>
              </div>
              <div class="fw-bold mb-1" style="color:var(--ug-green-dark);font-size:.92rem;line-height:1.35;">
                <?= e($f['title']) ?>
              </div>
              <div class="small text-muted">
                <i class="fas fa-user-tie me-1" style="color:var(--ug-green);"></i><?= e($f['speaker_name']) ?>
              </div>
              <div class="small text-muted">
                <i class="fas fa-users me-1" style="color:var(--ug-green);"></i>
                <?= (int)$f['reg_count'] ?> registered
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============ FILTER BAR ============ -->
  <div class="filter-bar-ug">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-5">
        <label class="form-label small mb-1">Search</label>
        <div class="input-group">
          <span class="input-group-text" style="background:var(--ug-green-soft);border-color:#D8E5DC;border-right:none;">
            <i class="fas fa-search" style="color:var(--ug-green);"></i>
          </span>
          <input type="text" name="q" class="form-control" style="border-left:none;"
                 placeholder="Talk, speaker, organization..."
                 value="<?= e($search) ?>">
        </div>
      </div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Department</label>
        <select name="dept" class="form-select">
          <option value="">All departments</option>
          <?php foreach ($depts as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $filterDept == $d['id'] ? 'selected' : '' ?>>
              <?= e($d['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">When</label>
        <select name="when" class="form-select">
          <option value="all"      <?= $filterWhen==='all'      ? 'selected':'' ?>>All</option>
          <option value="upcoming" <?= $filterWhen==='upcoming' ? 'selected':'' ?>>Upcoming</option>
          <option value="today"    <?= $filterWhen==='today'    ? 'selected':'' ?>>Today</option>
          <option value="past"     <?= $filterWhen==='past'     ? 'selected':'' ?>>Past</option>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button class="btn-ug-green flex-grow-1">
          <i class="fas fa-filter me-1"></i>Apply
        </button>
        <?php if ($search || $filterDept || $filterWhen !== 'all'): ?>
          <a href="talks.php" class="btn-ug-outline" title="Clear">
            <i class="fas fa-times"></i>
          </a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- ============ RESULT COUNT ============ -->
  <div class="d-flex justify-content-between align-items-center mb-3 small text-muted">
    <div>
      Showing <strong style="color:var(--ug-green-dark);"><?= count($talks) ?></strong>
      talk<?= count($talks) === 1 ? '' : 's' ?>
    </div>
    <?php if ($search || $filterDept || $filterWhen !== 'all'): ?>
      <div><i class="fas fa-filter me-1" style="color:var(--ug-yellow-dark);"></i>Filtered</div>
    <?php endif; ?>
  </div>

  <!-- ============ TALK CARDS ============ -->
  <?php if ($talks): ?>
    <div class="row g-4">
      <?php foreach ($talks as $t):
        $isPast = strtotime($t['talk_date']) < time();
        $statusInfo = $statusMap[$t['status']] ?? $statusMap['scheduled'];
        if ($isPast && $t['status'] === 'scheduled') {
            $statusInfo = ['label' => 'Completed', 'color' => '#5A6B60'];
        }
        $seatPct = $t['max_participants'] > 0
            ? min(100, ($t['reg_count'] / $t['max_participants']) * 100)
            : 0;
        $initial = strtoupper(substr($t['speaker_name'] ?: 'S', 0, 1));
      ?>
        <div class="col-md-6 col-lg-4">
          <div class="talk-card-ug">

            <div class="talk-head-ug">
              <span class="talk-chip-status" style="background:<?= e($statusInfo['color']) ?>;color:#fff;">
                <?= e($statusInfo['label']) ?>
              </span>

              <div class="d-flex align-items-center gap-3">
                <div class="talk-avatar-lg"><?= $initial ?></div>
                <div>
                  <div class="fw-bold"><?= e($t['speaker_name']) ?></div>
                  <div style="font-size:.75rem;opacity:.85;">
                    <?= e($t['speaker_title'] ?: '') ?>
                    <?php if ($t['speaker_title'] && $t['speaker_organization']): ?> · <?php endif; ?>
                    <?= e($t['speaker_organization'] ?: '') ?>
                  </div>
                </div>
              </div>
            </div>

            <div class="talk-body-ug">
              <h5><?= e($t['title']) ?></h5>
              <p class="small text-muted flex-grow-1 mb-2">
                <?= e(mb_strimwidth($t['description'] ?? '', 0, 110, '…')) ?>
              </p>

              <div class="talk-meta-ug">
                <i class="far fa-calendar"></i>
                <?= date('D, M j, Y', strtotime($t['talk_date'])) ?>
              </div>
              <div class="talk-meta-ug">
                <i class="far fa-clock"></i>
                <?= date('g:i A', strtotime($t['talk_date'])) ?>
                · <?= (int)$t['duration_minutes'] ?> min
              </div>
              <div class="talk-meta-ug">
                <i class="fas fa-map-marker-alt"></i>
                <?= e($t['venue'] ?: 'TBD') ?>
              </div>
              <?php if ($t['dept_name']): ?>
                <div class="talk-meta-ug">
                  <i class="fas fa-building"></i>
                  <?= e($t['dept_name']) ?>
                </div>
              <?php endif; ?>

              <!-- Seats progress -->
              <div class="mt-2">
                <div class="d-flex justify-content-between small">
                  <span style="color:#5A6B60;">
                    <i class="fas fa-users me-1" style="color:var(--ug-green);"></i>
                    <?= (int)$t['reg_count'] ?>
                    <?php if ($t['max_participants'] > 0): ?>
                      / <?= (int)$t['max_participants'] ?>
                    <?php endif; ?>
                    registered
                  </span>
                  <?php if ($t['max_participants'] > 0):
                    $remaining = max(0, $t['max_participants'] - $t['reg_count']); ?>
                    <span style="color:<?= $remaining > 0 ? 'var(--ug-yellow-dark)' : '#C0392B' ?>;font-weight:700;">
                      <?= $remaining > 0 ? $remaining . ' seats left' : 'Full' ?>
                    </span>
                  <?php endif; ?>
                </div>
                <?php if ($t['max_participants'] > 0): ?>
                  <div class="seats-bar-ug">
                    <div style="width:<?= $seatPct ?>%"></div>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Actions -->
              <div class="d-flex gap-1 mt-3 pt-3 border-top">
                <?php if (!$isPast): ?>
                  <form method="post" class="flex-grow-1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="register_interest">
                    <input type="hidden" name="talk_id" value="<?= (int)$t['id'] ?>">
                    <button class="btn-ug-green w-100">
                      <i class="fas fa-check-circle me-1"></i>Register
                    </button>
                  </form>
                <?php else: ?>
                  <button class="btn-ug-outline flex-grow-1" disabled style="opacity:.6;cursor:not-allowed;">
                    <i class="fas fa-check me-1"></i>Completed
                  </button>
                <?php endif; ?>

                <button class="btn-ug-outline"
                        data-bs-toggle="modal" data-bs-target="#talkInfo<?= (int)$t['id'] ?>"
                        title="More info">
                  <i class="fas fa-info-circle"></i>
                </button>

                <?php if ($isAdmin || $isCommittee): ?>
                  <button class="btn-ug-outline"
                          data-bs-toggle="modal" data-bs-target="#editT<?= (int)$t['id'] ?>"
                          title="Edit">
                    <i class="fas fa-edit"></i>
                  </button>
                  <?php if ($isAdmin): ?>
                    <button class="btn-ug-outline"
                            style="color:#C0392B;border-color:#C0392B;"
                            onclick="confirmDelete('talks.php?delete=<?= (int)$t['id'] ?>','Delete this talk?')"
                            title="Delete">
                      <i class="fas fa-trash"></i>
                    </button>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <!-- ============ INFO MODAL ============ -->
        <div class="modal fade" id="talkInfo<?= (int)$t['id'] ?>" tabindex="-1">
          <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title">
                  <i class="fas fa-microphone me-2"></i><?= e($t['title']) ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <div class="d-flex align-items-center gap-3 mb-3 p-3 rounded-3"
                     style="background:var(--ug-green-soft);">
                  <div class="talk-avatar-lg"><?= $initial ?></div>
                  <div>
                    <div class="fw-bold" style="color:var(--ug-green-dark);">
                      <?= e($t['speaker_name']) ?>
                    </div>
                    <div class="small text-muted">
                      <?= e($t['speaker_title'] ?: '') ?>
                      <?php if ($t['speaker_organization']): ?>
                        · <?= e($t['speaker_organization']) ?>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>

                <?php if ($t['description']): ?>
                  <h6 class="fw-bold" style="color:var(--ug-green-dark);">About this talk</h6>
                  <p class="small"><?= nl2br(e($t['description'])) ?></p>
                <?php endif; ?>

                <?php if ($t['speaker_bio']): ?>
                  <h6 class="fw-bold mt-3" style="color:var(--ug-green-dark);">Speaker Bio</h6>
                  <p class="small"><?= nl2br(e($t['speaker_bio'])) ?></p>
                <?php endif; ?>

                <?php if ($t['topics_covered']): ?>
                  <h6 class="fw-bold mt-3" style="color:var(--ug-green-dark);">Topics Covered</h6>
                  <p class="small"><?= nl2br(e($t['topics_covered'])) ?></p>
                <?php endif; ?>

                <?php if ($t['target_audience']): ?>
                  <h6 class="fw-bold mt-3" style="color:var(--ug-green-dark);">Target Audience</h6>
                  <p class="small"><?= nl2br(e($t['target_audience'])) ?></p>
                <?php endif; ?>

                <div class="row g-2 mt-3 small">
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="far fa-calendar me-1" style="color:var(--ug-green);"></i>
                      <strong><?= date('l, M j, Y', strtotime($t['talk_date'])) ?></strong>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="far fa-clock me-1" style="color:var(--ug-green);"></i>
                      <strong><?= date('g:i A', strtotime($t['talk_date'])) ?></strong>
                      · <?= (int)$t['duration_minutes'] ?> min
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="fas fa-map-marker-alt me-1" style="color:var(--ug-green);"></i>
                      <strong><?= e($t['venue'] ?: 'TBD') ?></strong>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="fas fa-users me-1" style="color:var(--ug-green);"></i>
                      <strong><?= (int)$t['reg_count'] ?></strong> registered
                    </div>
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <?php if (!$isPast): ?>
                  <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="register_interest">
                    <input type="hidden" name="talk_id" value="<?= (int)$t['id'] ?>">
                    <button class="btn-ug-green">
                      <i class="fas fa-check-circle me-1"></i>Register for this Talk
                    </button>
                  </form>
                <?php endif; ?>
                <button class="btn-ug-outline" data-bs-dismiss="modal">Close</button>
              </div>
            </div>
          </div>
        </div>

        <!-- ============ EDIT MODAL ============ -->
        <?php if ($isAdmin || $isCommittee): ?>
        <div class="modal fade" id="editT<?= (int)$t['id'] ?>" tabindex="-1">
          <div class="modal-dialog modal-lg">
            <form method="post" class="modal-content">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
              <div class="modal-header">
                <h5 class="modal-title">
                  <i class="fas fa-edit me-2"></i>Edit: <?= e($t['title']) ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body row g-3">
                <div class="col-md-8">
                  <label class="form-label">Title *</label>
                  <input type="text" name="title" class="form-control" required value="<?= e($t['title']) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Date &amp; Time *</label>
                  <input type="datetime-local" name="talk_date" class="form-control"
                         value="<?= date('Y-m-d\TH:i', strtotime($t['talk_date'])) ?>" required>
                </div>
                <div class="col-12">
                  <label class="form-label">Description</label>
                  <textarea name="description" rows="2" class="form-control"><?= e($t['description']) ?></textarea>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Speaker Name *</label>
                  <input type="text" name="speaker_name" class="form-control" required value="<?= e($t['speaker_name']) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Speaker Title</label>
                  <input type="text" name="speaker_title" class="form-control" value="<?= e($t['speaker_title']) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Organization</label>
                  <input type="text" name="speaker_organization" class="form-control" value="<?= e($t['speaker_organization']) ?>">
                </div>
                <div class="col-12">
                  <label class="form-label">Speaker Bio</label>
                  <textarea name="speaker_bio" rows="2" class="form-control"><?= e($t['speaker_bio']) ?></textarea>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Department</label>
                  <select name="department_id" class="form-select">
                    <option value="">—</option>
                    <?php foreach ($depts as $d): ?>
                      <option value="<?= (int)$d['id'] ?>" <?= $t['department_id']==$d['id']?'selected':'' ?>>
                        <?= e($d['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Venue</label>
                  <input type="text" name="venue" class="form-control" value="<?= e($t['venue']) ?>">
                </div>
                <div class="col-md-3">
                  <label class="form-label">Duration (min)</label>
                  <input type="number" name="duration_minutes" class="form-control" value="<?= (int)$t['duration_minutes'] ?>">
                </div>
                <div class="col-md-3">
                  <label class="form-label">Max Participants</label>
                  <input type="number" name="max_participants" class="form-control" value="<?= (int)$t['max_participants'] ?>">
                </div>
                <div class="col-md-3">
                  <label class="form-label">Target Audience</label>
                  <input type="text" name="target_audience" class="form-control" value="<?= e($t['target_audience']) ?>">
                </div>
                <div class="col-md-3">
                  <label class="form-label">Status</label>
                  <select name="status" class="form-select">
                    <?php foreach (['scheduled','ongoing','completed','cancelled'] as $s): ?>
                      <option value="<?= $s ?>" <?= $t['status']==$s?'selected':'' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-12">
                  <label class="form-label">Topics Covered</label>
                  <textarea name="topics_covered" rows="2" class="form-control"><?= e($t['topics_covered']) ?></textarea>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn-ug-outline" data-bs-dismiss="modal">Cancel</button>
                <button class="btn-ug-yellow"><i class="fas fa-save me-1"></i>Save Changes</button>
              </div>
            </form>
          </div>
        </div>
        <?php endif; ?>

      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-ug">
      <i class="fas fa-microphone-slash"></i>
      <h5>No talks found</h5>
      <p>
        <?php if ($search || $filterDept || $filterWhen !== 'all'): ?>
          Try adjusting your filters or <a href="talks.php" style="color:var(--ug-green);">clear them</a>.
        <?php else: ?>
          No career talks scheduled yet. Check back soon!
        <?php endif; ?>
      </p>
      <?php if ($isAdmin || $isCommittee): ?>
        <button class="btn-ug-yellow mt-2" data-bs-toggle="modal" data-bs-target="#addTalkModal">
          <i class="fas fa-plus me-1"></i>Schedule First Talk
        </button>
      <?php endif; ?>
    </div>
  <?php endif; ?>

</div>

<!-- ============================================================
     ADD TALK MODAL
     ============================================================ -->
<?php if ($isAdmin || $isCommittee): ?>
<div class="modal fade" id="addTalkModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title">
          <i class="fas fa-microphone me-2"></i>Schedule Career Talk
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-8">
          <label class="form-label">Talk Title *</label>
          <input type="text" name="title" class="form-control" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Date &amp; Time *</label>
          <input type="datetime-local" name="talk_date" class="form-control" required>
        </div>
        <div class="col-12">
          <label class="form-label">Description</label>
          <textarea name="description" rows="2" class="form-control"></textarea>
        </div>
        <div class="col-md-4">
          <label class="form-label">Speaker Name *</label>
          <input type="text" name="speaker_name" class="form-control" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Speaker Title</label>
          <input type="text" name="speaker_title" class="form-control">
        </div>
        <div class="col-md-4">
          <label class="form-label">Organization</label>
          <input type="text" name="speaker_organization" class="form-control">
        </div>
        <div class="col-12">
          <label class="form-label">Speaker Bio</label>
          <textarea name="speaker_bio" rows="2" class="form-control"></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label">Department</label>
          <select name="department_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($depts as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Venue</label>
          <input type="text" name="venue" class="form-control">
        </div>
        <div class="col-md-4">
          <label class="form-label">Duration (min)</label>
          <input type="number" name="duration_minutes" class="form-control" value="60">
        </div>
        <div class="col-md-4">
          <label class="form-label">Max Participants</label>
          <input type="number" name="max_participants" class="form-control" value="100">
        </div>
        <div class="col-md-4">
          <label class="form-label">Target Audience</label>
          <input type="text" name="target_audience" class="form-control">
        </div>
        <div class="col-12">
          <label class="form-label">Topics Covered</label>
          <textarea name="topics_covered" rows="2" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-ug-outline" data-bs-dismiss="modal">Cancel</button>
        <button class="btn-ug-yellow">
          <i class="fas fa-check me-1"></i>Schedule Talk
        </button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>