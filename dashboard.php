<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Dashboard';
$user = current_user();
$isAdmin = is_admin();
$isCommittee = is_committee();
$isParticipant = !$isAdmin && !$isCommittee;

/* ============================================================
   STATS
   ============================================================ */
$stats = [
    'events'       => db()->count('events'),
    'participants' => db()->count('participants'),
    'innovations'  => db()->count('innovations'),
    'talks'        => db()->count('career_talks'),
    'skills'       => db()->count('skills'),
    'sponsors'     => db()->count('sponsors'),
    'tasks'        => db()->count('tasks'),
    'budget_total' => (float)(db()->fetchOne("SELECT IFNULL(SUM(estimated_cost),0) t FROM budgets")['t'] ?? 0),
    'budget_spent' => (float)(db()->fetchOne("SELECT IFNULL(SUM(actual_cost),0) t FROM budgets")['t'] ?? 0),
    'users'        => db()->count('users'),
];

/* Personal stats */
$myRegistrations = 0;
$myNotifications = 0;
$myTasksCount = 0;
$myInnovations = 0;
$myCertificates = 0;

if ($isParticipant) {
    $myRegistrations = (int)(db()->fetchOne(
        "SELECT COUNT(*) c FROM event_registrations r
         LEFT JOIN participants p ON p.id = r.participant_id
         WHERE p.user_id = ?", [$user['id']])['c'] ?? 0);
    $myInnovations = (int)(db()->fetchOne(
        "SELECT COUNT(*) c FROM innovations WHERE innovator_id = ?", [$user['id']])['c'] ?? 0);
    $myCertificates = (int)(db()->fetchOne(
        "SELECT COUNT(*) c FROM certificates c
         LEFT JOIN participants p ON p.id = c.participant_id
         WHERE p.user_id = ?", [$user['id']])['c'] ?? 0);
}
if ($isAdmin || $isCommittee) {
    $myTasksCount = (int)(db()->fetchOne(
        "SELECT COUNT(*) c FROM tasks WHERE assigned_to = ? AND status IN ('pending','in_progress')",
        [$user['id']])['c'] ?? 0);
}
$myNotifications = (int)(db()->fetchOne(
    "SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND is_read = 0",
    [$user['id']])['c'] ?? 0);

/* ============================================================
   DATA QUERIES
   ============================================================ */
$upcomingEvents = db()->fetchAll("
    SELECT e.*, c.name cat_name, c.color_code, c.icon cat_icon
    FROM events e
    LEFT JOIN event_categories c ON c.id = e.category_id
    WHERE e.start_datetime >= NOW()
    ORDER BY e.start_datetime ASC LIMIT 5
");

$recentAct = db()->fetchAll("
    SELECT a.*, u.full_name
    FROM activity_log a
    LEFT JOIN users u ON u.id = a.user_id
    ORDER BY a.created_at DESC LIMIT 8
");

$myUpcomingTalks = db()->fetchAll("
    SELECT t.*, d.name dept_name FROM career_talks t
    LEFT JOIN departments d ON d.id = t.department_id
    WHERE t.talk_date >= NOW()
    ORDER BY t.talk_date ASC LIMIT 3
");

$recentNotifs = db()->fetchAll("
    SELECT * FROM notifications WHERE user_id = ?
    ORDER BY created_at DESC LIMIT 4", [$user['id']]);

$myTasks = ($isAdmin || $isCommittee) ? db()->fetchAll("
    SELECT * FROM tasks WHERE assigned_to = ?
    AND status IN ('pending','in_progress')
    ORDER BY FIELD(priority,'urgent','high','normal','low'), due_date ASC
    LIMIT 5", [$user['id']]) : [];

$myUpcomingRegs = $isParticipant ? db()->fetchAll("
    SELECT r.*, e.title, e.start_datetime, e.venue, e.id AS event_id
    FROM event_registrations r
    LEFT JOIN participants p ON p.id = r.participant_id
    LEFT JOIN events e ON e.id = r.event_id
    WHERE p.user_id = ? AND e.start_datetime >= NOW()
    ORDER BY e.start_datetime ASC LIMIT 4", [$user['id']]) : [];

$topInnovations = db()->fetchAll("
    SELECT i.*, u.full_name innovator,
        (SELECT COUNT(*) FROM innovation_votes v WHERE v.innovation_id = i.id) votes
    FROM innovations i
    LEFT JOIN users u ON u.id = i.innovator_id
    WHERE i.status IN ('approved','winner')
    ORDER BY votes DESC LIMIT 3
");

$announcements = db()->fetchAll("
    SELECT * FROM announcements WHERE is_published = 1
    AND (expiry_date IS NULL OR expiry_date >= CURDATE())
    ORDER BY priority DESC, publish_date DESC LIMIT 3
");

/* Reminders — events starting in next 48 hours */
$urgentReminders = db()->fetchAll("
    SELECT id, title, start_datetime, venue, 'event' AS kind
    FROM events
    WHERE start_datetime BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 48 HOUR)
    UNION
    SELECT id, title, talk_date AS start_datetime, venue, 'talk' AS kind
    FROM career_talks
    WHERE talk_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 48 HOUR)
    ORDER BY start_datetime ASC LIMIT 5
");

$cd = get_event_countdown();
$budgetPct = $stats['budget_total'] > 0 ? ($stats['budget_spent'] / $stats['budget_total']) * 100 : 0;

/* Greeting based on time of day */
$hour = (int)date('G');
if ($hour < 12)       $greeting = 'Good morning';
elseif ($hour < 17)   $greeting = 'Good afternoon';
else                  $greeting = 'Good evening';

include 'header.php';
?>

<!-- ============================================================
     UGENYA TVC THEME — GREEN + YELLOW (Mobile-First)
     ============================================================ -->
<style>
:root {
  --utvc-green:       #1B6B3A;
  --utvc-green-dark:  #0F4D28;
  --utvc-green-deep:  #0A331B;
  --utvc-green-light: #2E8B57;
  --utvc-green-soft:  #E8F5EC;

  --utvc-yellow:       #F2C200;
  --utvc-yellow-dark:  #C99A00;
  --utvc-yellow-light: #FFD93D;
  --utvc-yellow-soft:  #FFF9E0;

  --primary:         var(--utvc-green);
  --primary-dark:    var(--utvc-green-dark);
  --primary-soft:    var(--utvc-green-soft);
  --accent:          var(--utvc-yellow);
  --accent-2:        var(--utvc-yellow-dark);
}

/* ============================================================
   GLOBAL MOBILE RESET
   ============================================================ */
*, *::before, *::after { box-sizing: border-box; }

html {
  -webkit-text-size-adjust: 100%;
  text-size-adjust: 100%;
  overflow-x: hidden;
  scroll-behavior: smooth;
}

body {
  overflow-x: hidden;
  margin: 0;
}

img, canvas, video { max-width: 100%; height: auto; }

/* Container tweaks */
.container,
.container-fluid {
  max-width: 100%;
  padding-left: 12px;
  padding-right: 12px;
}

/* ============== AVATAR ============== */
.utvc-avatar {
  width: 64px; height: 64px;
  border-radius: 18px;
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  color: #fff;
  display: grid; place-items: center;
  font-size: 1.7rem;
  font-weight: 800;
  box-shadow: 0 10px 25px rgba(27,107,58,.30);
  border: 3px solid var(--utvc-yellow);
  flex-shrink: 0;
}

/* ============== STAT CARDS ============== */
.utvc-stat {
  background: #fff;
  border-radius: 16px;
  padding: 1.15rem;
  border-left: 5px solid var(--utvc-green);
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  transition: all .3s ease;
  height: 100%;
  position: relative;
  overflow: hidden;
  min-height: 92px;
}
.utvc-stat::after {
  content: '';
  position: absolute;
  top: -30px; right: -30px;
  width: 100px; height: 100px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.15), transparent 70%);
  transition: all .4s ease;
  pointer-events: none;
}
.utvc-stat:hover {
  transform: translateY(-4px);
  box-shadow: 0 15px 35px rgba(27,107,58,.18);
  border-left-color: var(--utvc-yellow);
}
.utvc-stat-num {
  font-size: 1.7rem;
  font-weight: 800;
  line-height: 1;
  letter-spacing: -.5px;
  color: var(--utvc-green);
  font-variant-numeric: tabular-nums;
  word-break: break-word;
}
.utvc-stat-label {
  font-size: .68rem;
  font-weight: 600;
  letter-spacing: .8px;
  text-transform: uppercase;
  color: #5A6B60;
  margin-top: .35rem;
}
.utvc-stat-icon {
  width: 44px; height: 44px;
  border-radius: 12px;
  display: grid; place-items: center;
  font-size: 1rem;
  color: #fff;
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  box-shadow: 0 6px 15px rgba(27,107,58,.25);
  flex-shrink: 0;
}
.utvc-stat.yellow .utvc-stat-icon {
  background: linear-gradient(135deg, var(--utvc-yellow), var(--utvc-yellow-dark));
  color: var(--utvc-green-dark);
  box-shadow: 0 6px 15px rgba(242,194,0,.35);
}
.utvc-stat.yellow { border-left-color: var(--utvc-yellow); }
.utvc-stat.yellow .utvc-stat-num { color: var(--utvc-yellow-dark); }

/* ============== WELCOME BANNER ============== */
.utvc-banner {
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  color: #fff;
  border-radius: 20px;
  padding: 1.5rem;
  position: relative;
  overflow: hidden;
  box-shadow: 0 15px 40px rgba(27,107,58,.25);
}
.utvc-banner::before {
  content: '';
  position: absolute;
  top: -60px; right: -60px;
  width: 220px; height: 220px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.35), transparent 70%);
  pointer-events: none;
}
.utvc-banner > * { position: relative; z-index: 2; }
.utvc-banner .btn-light {
  background: var(--utvc-yellow);
  border: none;
  color: var(--utvc-green-dark);
  font-weight: 700;
  min-height: 42px;
  padding: .5rem 1.1rem;
}
.utvc-banner .btn-light:hover {
  background: var(--utvc-yellow-light);
  color: var(--utvc-green-dark);
}

/* ============== BUTTONS ============== */
.utvc-btn-primary,
.utvc-btn-yellow,
.utvc-btn-outline {
  min-height: 44px;
  padding: .6rem 1.1rem;
  border-radius: 12px;
  font-weight: 600;
  font-size: .9rem;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: .35rem;
  text-decoration: none;
  transition: all .25s ease;
  white-space: nowrap;
}

.utvc-btn-primary {
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  color: #fff !important;
  border: none;
  box-shadow: 0 6px 18px rgba(27,107,58,.25);
}
.utvc-btn-primary:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 24px rgba(27,107,58,.35);
  color: #fff;
}

.utvc-btn-yellow {
  background: linear-gradient(135deg, var(--utvc-yellow), var(--utvc-yellow-dark));
  color: var(--utvc-green-dark) !important;
  border: none;
  font-weight: 700;
  box-shadow: 0 6px 18px rgba(242,194,0,.35);
}
.utvc-btn-yellow:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 24px rgba(242,194,0,.5);
  color: var(--utvc-green-dark);
}

.utvc-btn-outline {
  background: #fff;
  color: var(--utvc-green) !important;
  border: 1.5px solid var(--utvc-green);
}
.utvc-btn-outline:hover {
  background: var(--utvc-green-soft);
  transform: translateY(-2px);
  color: var(--utvc-green-dark);
}

/* ============== CARD TITLES ============== */
.utvc-card-title {
  font-weight: 700;
  color: var(--utvc-green-dark);
  display: flex;
  align-items: center;
  gap: .5rem;
  font-size: .98rem;
  margin-bottom: 0;
}
.utvc-card-title i { color: var(--utvc-yellow-dark); }

/* Override card-modern padding for mobile */
.card-modern {
  border-radius: 16px !important;
  overflow: visible !important;
}
.card-modern.p-4 {
  padding: 1.1rem !important;
}

/* ============== COUNTDOWN ============== */
.utvc-countdown {
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  color: #fff;
  border-radius: 20px;
  padding: 1.4rem 1rem;
  text-align: center;
  position: relative;
  overflow: hidden;
  box-shadow: 0 15px 40px rgba(27,107,58,.25);
}
.utvc-countdown::before {
  content: '';
  position: absolute; inset: 0;
  background:
    radial-gradient(circle at 20% 80%, rgba(242,194,0,.25), transparent 50%),
    radial-gradient(circle at 80% 20%, rgba(242,194,0,.18), transparent 50%);
  pointer-events: none;
}
.utvc-countdown > * { position: relative; z-index: 2; }
.utvc-countdown .cd-num {
  font-size: 1.9rem;
  font-weight: 800;
  color: var(--utvc-yellow);
  font-variant-numeric: tabular-nums;
  text-shadow: 0 2px 10px rgba(0,0,0,.2);
  line-height: 1;
}
.utvc-countdown small {
  color: rgba(255,255,255,.85);
  font-size: .68rem;
  text-transform: uppercase;
  letter-spacing: 1px;
}

/* ============== EVENT ITEM ============== */
.utvc-event-item {
  padding: .75rem 0;
  border-bottom: 1px solid var(--utvc-green-soft);
  display: flex;
  align-items: center;
  gap: .75rem;
}
.utvc-event-item:last-child { border-bottom: none; }
.utvc-event-date {
  width: 54px; height: 54px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  color: #fff;
  display: grid; place-items: center;
  text-align: center;
  line-height: 1.1;
  flex-shrink: 0;
  font-weight: 800;
  box-shadow: 0 6px 15px rgba(27,107,58,.25);
  border-bottom: 3px solid var(--utvc-yellow);
}

/* ============== PROGRESS ============== */
.utvc-progress {
  height: 8px;
  border-radius: 50px;
  background: var(--utvc-green-soft);
  overflow: hidden;
}
.utvc-progress > div {
  height: 100%;
  border-radius: 50px;
  background: linear-gradient(90deg, var(--utvc-green), var(--utvc-yellow));
  transition: width .6s ease;
}

/* ============== QUICK ACTIONS ============== */
.utvc-quick-btn {
  display: flex;
  align-items: center;
  gap: .6rem;
  width: 100%;
  padding: .7rem 1rem;
  border-radius: 12px;
  background: #fff;
  border: 1.5px solid var(--utvc-green-soft);
  color: var(--utvc-green-dark);
  font-weight: 600;
  text-decoration: none;
  transition: all .2s ease;
  font-size: .88rem;
  min-height: 44px;
}
.utvc-quick-btn:hover {
  background: var(--utvc-green);
  color: #fff;
  border-color: var(--utvc-green);
  transform: translateX(3px);
  box-shadow: 0 6px 18px rgba(27,107,58,.25);
}
.utvc-quick-btn:hover i { color: var(--utvc-yellow); }
.utvc-quick-btn i {
  color: var(--utvc-green);
  transition: color .2s ease;
  width: 20px;
  text-align: center;
  flex-shrink: 0;
}
.utvc-quick-btn.dark {
  background: linear-gradient(135deg, var(--utvc-green), var(--utvc-green-dark));
  color: #fff;
  border-color: var(--utvc-green-dark);
}
.utvc-quick-btn.dark i { color: var(--utvc-yellow); }
.utvc-quick-btn.dark:hover {
  background: linear-gradient(135deg, var(--utvc-yellow), var(--utvc-yellow-dark));
  color: var(--utvc-green-dark);
  border-color: var(--utvc-yellow-dark);
}
.utvc-quick-btn.dark:hover i { color: var(--utvc-green-dark); }

/* ============== BADGES ============== */
.utvc-badge-green {
  background: var(--utvc-green-soft);
  color: var(--utvc-green-dark);
  padding: .25rem .65rem;
  border-radius: 50px;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .3px;
  text-transform: uppercase;
  display: inline-flex;
  align-items: center;
  gap: .25rem;
}
.utvc-badge-yellow {
  background: var(--utvc-yellow-soft);
  color: var(--utvc-yellow-dark);
  padding: .25rem .65rem;
  border-radius: 50px;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .3px;
  text-transform: uppercase;
  display: inline-flex;
  align-items: center;
  gap: .25rem;
}

/* ============== REMINDER BANNER ============== */
.utvc-reminder-banner {
  background: linear-gradient(135deg, var(--utvc-yellow), var(--utvc-yellow-dark));
  color: var(--utvc-green-dark);
  border-radius: 14px;
  padding: .85rem 1rem;
  display: flex;
  align-items: center;
  gap: .65rem;
  margin-bottom: 1rem;
  box-shadow: 0 10px 30px rgba(242,194,0,.35);
  position: relative;
  overflow: hidden;
  cursor: pointer;
  transition: transform .2s ease;
}
.utvc-reminder-banner:active { transform: scale(.98); }
.utvc-reminder-banner::before {
  content: '';
  position: absolute;
  top: -40px; right: -40px;
  width: 120px; height: 120px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(255,255,255,.25), transparent 70%);
  pointer-events: none;
}
.utvc-reminder-icon {
  width: 40px; height: 40px;
  border-radius: 11px;
  background: var(--utvc-green-dark);
  color: var(--utvc-yellow);
  display: grid; place-items: center;
  font-size: 1.05rem;
  flex-shrink: 0;
}

/* ============== TASK ROW ============== */
.utvc-task-row {
  display: flex;
  align-items: center;
  gap: .55rem;
  padding: .55rem 0;
  border-bottom: 1px solid var(--utvc-green-soft);
  font-size: .82rem;
}
.utvc-task-row:last-child { border-bottom: none; }
.utvc-task-prio {
  width: 6px; height: 6px;
  border-radius: 50%;
  flex-shrink: 0;
}
.utvc-task-prio.urgent { background: #C0392B; }
.utvc-task-prio.high   { background: #E67E22; }
.utvc-task-prio.normal { background: var(--utvc-green); }
.utvc-task-prio.low    { background: #7F8C8D; }

/* ============== ANNOUNCEMENT ============== */
.utvc-announcement {
  padding: .8rem .9rem;
  border-radius: 12px;
  background: var(--utvc-green-soft);
  border-left: 4px solid var(--utvc-yellow);
  margin-bottom: .55rem;
}
.utvc-announcement:last-child { margin-bottom: 0; }
.utvc-announcement.urgent { background: #FEF2F2; border-left-color: #C0392B; }
.utvc-announcement.high   { background: #FFF7ED; border-left-color: #E67E22; }
.utvc-announcement-title {
  font-weight: 700;
  color: var(--utvc-green-dark);
  font-size: .86rem;
  margin-bottom: .2rem;
}
.utvc-announcement-body {
  font-size: .78rem;
  color: #5A6B60;
  line-height: 1.45;
}

/* ============== INNOVATION CARD ============== */
.utvc-inno-card {
  padding: .85rem;
  border-radius: 12px;
  background: #fff;
  border: 1px solid var(--utvc-green-soft);
  transition: all .2s ease;
  height: 100%;
}
.utvc-inno-card:hover {
  border-color: var(--utvc-yellow);
  box-shadow: 0 10px 25px rgba(242,194,0,.15);
  transform: translateY(-3px);
}

/* ============== FLOATING ACTION BUTTON ============== */
.utvc-fab {
  position: fixed;
  bottom: 20px; right: 20px;
  width: 54px; height: 54px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--utvc-yellow), var(--utvc-yellow-dark));
  color: var(--utvc-green-dark);
  display: grid; place-items: center;
  font-size: 1.35rem;
  box-shadow: 0 10px 30px rgba(242,194,0,.5);
  z-index: 999;
  border: 3px solid #fff;
  transition: transform .25s ease;
  cursor: pointer;
}
.utvc-fab:active { transform: scale(.95); }

/* ============================================================
   TABLET / MOBILE BREAKPOINTS
   ============================================================ */
@media (max-width: 991px) {
  .container.py-5 {
    padding-top: 1.25rem !important;
    padding-bottom: 2.5rem !important;
  }
}

@media (max-width: 768px) {
  /* Header */
  h2 { font-size: 1.3rem; }
  .utvc-avatar {
    width: 52px; height: 52px;
    font-size: 1.35rem;
    border-radius: 14px;
    border-width: 2.5px;
  }
  .utvc-stat {
    padding: .95rem .75rem;
    border-radius: 14px;
    min-height: 84px;
  }
  .utvc-stat-num { font-size: 1.35rem; }
  .utvc-stat-label { font-size: .62rem; letter-spacing: .5px; }
  .utvc-stat-icon {
    width: 38px; height: 38px;
    font-size: .9rem;
    border-radius: 10px;
  }

  .utvc-countdown { padding: 1.1rem .75rem; }
  .utvc-countdown .cd-num { font-size: 1.5rem; }
  .utvc-countdown small { font-size: .6rem; }

  .utvc-event-item { gap: .6rem; padding: .65rem 0; }
  .utvc-event-date { width: 48px; height: 48px; }
  .utvc-event-date > div > div:first-child { font-size: 1rem !important; }
  .utvc-event-date > div > div:last-child { font-size: .62rem !important; }

  .card-modern { border-radius: 14px !important; }
  .card-modern.p-4 { padding: .95rem !important; }

  .utvc-btn-primary,
  .utvc-btn-yellow,
  .utvc-btn-outline {
    padding: .55rem .95rem;
    font-size: .82rem;
    min-height: 42px;
  }
  .btn-light, .btn-outline-light {
    padding: .5rem .95rem;
    font-size: .82rem;
    min-height: 42px;
  }

  .utvc-badge-green,
  .utvc-badge-yellow {
    font-size: .58rem;
    padding: .22rem .55rem;
  }

  .utvc-reminder-banner { padding: .75rem .85rem; }
  .utvc-reminder-icon { width: 36px; height: 36px; font-size: .95rem; }

  .utvc-quick-btn {
    padding: .65rem .85rem;
    font-size: .85rem;
    min-height: 42px;
  }

  .utvc-card-title { font-size: .92rem; }

  .utvc-announcement { padding: .7rem .8rem; }
  .utvc-announcement-title { font-size: .82rem; }
  .utvc-announcement-body { font-size: .75rem; }

  .utvc-inno-card { padding: .75rem; }

  /* Reduce row gutters on mobile */
  .row.g-3 { --bs-gutter-x: .6rem; --bs-gutter-y: .6rem; }
  .row.g-4 { --bs-gutter-x: .75rem; --bs-gutter-y: .75rem; }

  /* Header action buttons wrap nicely */
  .d-flex.gap-2.flex-wrap { gap: .35rem !important; }

  /* Welcome banner */
  .utvc-banner { padding: 1.25rem; border-radius: 16px; }
  .utvc-banner h5 { font-size: 1rem; }
  .utvc-banner p { font-size: .85rem !important; }

  /* FAB */
  .utvc-fab {
    width: 50px; height: 50px;
    font-size: 1.2rem;
    bottom: 16px; right: 16px;
  }
}

@media (max-width: 480px) {
  .container {
    padding-left: .75rem !important;
    padding-right: .75rem !important;
  }

  .utvc-avatar {
    width: 46px; height: 46px;
    font-size: 1.15rem;
    border-radius: 12px;
  }
  h2 { font-size: 1.15rem; }

  .utvc-stat-num { font-size: 1.2rem; }
  .utvc-stat-icon {
    width: 34px; height: 34px;
    font-size: .82rem;
  }
  .utvc-stat { min-height: 76px; padding: .85rem .7rem; }

  .utvc-countdown .cd-num { font-size: 1.3rem; }
  .utvc-countdown small { font-size: .55rem; letter-spacing: .6px; }

  .utvc-btn-primary,
  .utvc-btn-yellow,
  .utvc-btn-outline {
    padding: .5rem .8rem;
    font-size: .78rem;
    min-height: 40px;
  }

  /* Header: stack buttons */
  .d-flex.gap-2.flex-wrap { width: 100%; }
  .d-flex.gap-2.flex-wrap > * { flex: 1 1 calc(50% - .35rem); min-width: 0; }
  .d-flex.gap-2.flex-wrap > *:only-child { flex: 1 1 100%; }

  .utvc-card-title { font-size: .88rem; }
  .card-modern.p-4 { padding: .85rem !important; }

  /* Row gutters tighter */
  .row.g-3 { --bs-gutter-x: .5rem; --bs-gutter-y: .5rem; }

  /* Small viewport tweaks */
  .utvc-event-item { gap: .5rem; }
  .utvc-event-date { width: 44px; height: 44px; }
}

/* ============================================================
   SAFE AREA (iPhone notch / Android gesture bar)
   ============================================================ */
@supports (padding: max(0px)) {
  .container.py-5 {
    padding-left: max(1rem, env(safe-area-inset-left)) !important;
    padding-right: max(1rem, env(safe-area-inset-right)) !important;
  }
  .utvc-fab {
    bottom: max(16px, env(safe-area-inset-bottom));
    right: max(16px, env(safe-area-inset-right));
  }
}

/* ============================================================
   REDUCED MOTION
   ============================================================ */
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: .01ms !important;
    transition-duration: .01ms !important;
    scroll-behavior: auto !important;
  }
}

/* Prevent text overflow everywhere */
* { word-wrap: break-word; overflow-wrap: break-word; }

/* Prevent horizontal scroll from sticky elements */
.site-main { overflow-x: hidden; }
</style>

<div class="container py-5">

  <!-- ============================================================
       URGENT REMINDERS (48H WINDOW)
       ============================================================ -->
  <?php if (!empty($urgentReminders)): ?>
    <?php foreach (array_slice($urgentReminders, 0, 2) as $r):
      $hoursUntil = (int)round((strtotime($r['start_datetime']) - time()) / 3600);
    ?>
      <div class="utvc-reminder-banner"
           onclick="Swal.fire({
             title: 'Reminder!',
             html: '<strong><?= e($r['title']) ?></strong><br><small>Starts in <?= $hoursUntil ?> hour<?= $hoursUntil === 1 ? '' : 's' ?><br>Venue: <?= e($r['venue'] ?: 'TBD') ?></small>',
             icon: 'info',
             confirmButtonText: 'Got it!',
             confirmButtonColor: '#1B6B3A'
           })">
        <div class="utvc-reminder-icon">
          <i class="fas fa-bell"></i>
        </div>
        <div class="flex-grow-1">
          <div style="font-weight:700;font-size:.88rem;line-height:1.3;">
            Reminder: <?= e($r['title']) ?>
          </div>
          <div style="font-size:.75rem;opacity:.85;">
            <i class="far fa-clock me-1"></i>
            <strong><?= $hoursUntil ?></strong> hour<?= $hoursUntil === 1 ? '' : 's' ?>
            · <?= e($r['kind'] === 'talk' ? 'Career Talk' : 'Event') ?>
          </div>
        </div>
        <i class="fas fa-chevron-right" style="opacity:.7;"></i>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <!-- ============================================================
       WELCOME HEADER
       ============================================================ -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="utvc-avatar">
        <?= strtoupper(substr($user['full_name'] ?: 'U', 0, 1)) ?>
      </div>
      <div>
        <div style="font-size:.68rem;color:#8A9A90;font-weight:600;text-transform:uppercase;letter-spacing:1px;">
          <?= $greeting ?>
        </div>
        <h2 class="fw-bold mb-0" style="color:var(--utvc-green-dark);font-size:1.4rem;">
          <?= e(explode(' ', $user['full_name'])[0]) ?> 👋
        </h2>
        <div class="mt-1">
          <span class="utvc-badge-green"><?= e($user['role']) ?></span>
          <?php if ($myNotifications > 0): ?>
            <a href="notifications.php" class="text-decoration-none">
              <span class="utvc-badge-yellow ms-1">
                <i class="fas fa-bell me-1"></i><?= $myNotifications ?>
              </span>
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <div class="d-flex gap-2 flex-wrap">
      <?php if ($isAdmin || $isCommittee): ?>
        <a href="events.php" class="utvc-btn-primary">
          <i class="fas fa-plus"></i><span class="d-none d-sm-inline ms-1">New Event</span>
        </a>
        <a href="reports.php" class="utvc-btn-outline">
          <i class="fas fa-chart-line"></i><span class="d-none d-sm-inline ms-1">Reports</span>
        </a>
      <?php else: ?>
        <a href="events.php" class="utvc-btn-primary">
          <i class="fas fa-calendar-plus"></i><span class="d-none d-sm-inline ms-1">Browse</span>
        </a>
        <a href="innovations.php" class="utvc-btn-yellow">
          <i class="fas fa-lightbulb"></i><span class="d-none d-sm-inline ms-1">Innovate</span>
        </a>
      <?php endif; ?>

      <?php if ($isAdmin): ?>
        <a href="admin.php" class="utvc-btn-yellow">
          <i class="fas fa-shield-halved"></i><span class="d-none d-sm-inline ms-1">Admin</span>
        </a>
      <?php endif; ?>
    </div>
  </div>

  <!-- ============================================================
       WELCOME BANNER (participants)
       ============================================================ -->
  <?php if ($isParticipant): ?>
    <div class="utvc-banner mb-4">
      <div class="row align-items-center g-3">
        <div class="col-md-8">
          <h5 class="fw-bold mb-1" style="font-size:1rem;">
            <i class="fas fa-star me-2" style="color:var(--utvc-yellow)"></i>
            You're part of Ugenya TVC Career Week!
          </h5>
          <p class="mb-0" style="opacity:.92;font-size:.85rem;">
            <strong style="color:var(--utvc-yellow)"><?= $myRegistrations ?></strong> registration<?= $myRegistrations === 1 ? '' : 's' ?>
            · <strong style="color:var(--utvc-yellow)"><?= $myInnovations ?></strong> innovation<?= $myInnovations === 1 ? '' : 's' ?>
            · <strong style="color:var(--utvc-yellow)"><?= $myCertificates ?></strong> certificate<?= $myCertificates === 1 ? '' : 's' ?>
          </p>
        </div>
        <div class="col-md-4 text-md-end">
          <a href="events.php" class="btn btn-light fw-bold me-1">
            <i class="fas fa-compass me-1"></i>Explore
          </a>
          <a href="notifications.php" class="btn btn-outline-light">
            <i class="fas fa-bell"></i>
          </a>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       STATS GRID
       ============================================================ -->
  <div class="row g-3 mb-4">
    <?php
    $cards = [
        ['Events',       $stats['events'],       'fas fa-calendar',     'events.php',          'green'],
        ['Participants', $stats['participants'], 'fas fa-user-friends', 'participants.php',    'yellow'],
        ['Innovations',  $stats['innovations'],  'fas fa-lightbulb',    'innovations.php',     'green'],
        ['Career Talks', $stats['talks'],        'fas fa-microphone',   'talks.php',           'yellow'],
        ['Skills',       $stats['skills'],       'fas fa-tools',        'skills.php',          'green'],
        ['Sponsors',     $stats['sponsors'],     'fas fa-handshake',    'sponsors.php',        'yellow'],
        ['Users',        $stats['users'],        'fas fa-users',        $isAdmin ? 'admin.php?tab=users' : '#', 'green'],
        ['Tasks',        $stats['tasks'],        'fas fa-list-check',   'tasks.php',           'yellow'],
    ];
    foreach ($cards as $c): ?>
      <div class="col-6 col-md-4 col-lg-3">
        <a href="<?= e($c[3]) ?>" class="text-decoration-none">
          <div class="utvc-stat <?= $c[4] === 'yellow' ? 'yellow' : '' ?>">
            <div class="d-flex align-items-center justify-content-between gap-2">
              <div>
                <div class="utvc-stat-num"><?= (int)$c[1] ?></div>
                <div class="utvc-stat-label"><?= e($c[0]) ?></div>
              </div>
              <div class="utvc-stat-icon">
                <i class="<?= e($c[2]) ?>"></i>
              </div>
            </div>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- ============================================================
       MAIN GRID
       ============================================================ -->
  <div class="row g-4">

    <!-- LEFT COLUMN -->
    <div class="col-lg-8">

      <!-- Countdown (mobile) -->
      <div class="utvc-countdown mb-4 d-lg-none">
        <h6 class="text-uppercase small mb-2"
            style="color:var(--utvc-yellow);letter-spacing:1.5px;font-weight:700;font-size:.68rem;">
          Event Starts In
        </h6>
        <div class="d-flex justify-content-center gap-2" id="countdown-mobile"
             data-target="<?= e(EVENT_START) ?>">
          <div><div class="cd-num cd-days">--</div><small>Days</small></div>
          <div><div class="cd-num cd-hours">--</div><small>Hrs</small></div>
          <div><div class="cd-num cd-minutes">--</div><small>Min</small></div>
          <div><div class="cd-num cd-seconds">--</div><small>Sec</small></div>
        </div>
      </div>

      <!-- ANNOUNCEMENTS -->
      <?php if ($announcements): ?>
        <div class="card-modern p-4 mb-4">
          <h5 class="utvc-card-title mb-3">
            <i class="fas fa-bullhorn"></i>Latest Announcements
          </h5>
          <?php foreach ($announcements as $a): ?>
            <div class="utvc-announcement <?= e($a['priority']) ?>">
              <div class="utvc-announcement-title">
                <?php if ($a['priority'] === 'urgent'): ?>
                  <i class="fas fa-exclamation-circle me-1"></i>
                <?php elseif ($a['priority'] === 'high'): ?>
                  <i class="fas fa-exclamation-triangle me-1"></i>
                <?php endif; ?>
                <?= e($a['title']) ?>
              </div>
              <div class="utvc-announcement-body">
                <?= e(mb_strimwidth($a['content'], 0, 140, '…')) ?>
              </div>
              <div style="font-size:.68rem;color:#8A9A90;margin-top:.3rem;">
                <?= time_ago($a['publish_date']) ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Upcoming Events -->
      <div class="card-modern p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="utvc-card-title mb-0">
            <i class="fas fa-calendar-day"></i>Upcoming Events
          </h5>
          <a href="events.php" class="small text-decoration-none" style="color:var(--utvc-green);font-size:.78rem;">
            View all <i class="fas fa-arrow-right ms-1"></i>
          </a>
        </div>

        <?php if ($upcomingEvents): foreach ($upcomingEvents as $e): ?>
          <div class="utvc-event-item">
            <div class="utvc-event-date">
              <div>
                <div style="font-size:1.25rem"><?= date('d', strtotime($e['start_datetime'])) ?></div>
                <div style="font-size:.65rem;text-transform:uppercase"><?= date('M', strtotime($e['start_datetime'])) ?></div>
              </div>
            </div>
            <div class="flex-grow-1 min-width-0">
              <div class="fw-bold text-truncate" style="color:var(--utvc-green-dark);font-size:.9rem;">
                <?= e($e['title']) ?>
              </div>
              <div class="small text-muted" style="font-size:.75rem;">
                <i class="fas fa-map-marker-alt me-1" style="color:var(--utvc-yellow-dark)"></i><?= e($e['venue'] ?: 'TBD') ?>
              </div>
              <div class="small text-muted" style="font-size:.75rem;">
                <i class="far fa-clock me-1" style="color:var(--utvc-yellow-dark)"></i><?= date('g:i A', strtotime($e['start_datetime'])) ?>
              </div>
            </div>
            <span class="utvc-badge-green d-none d-md-inline-flex flex-shrink-0"><?= e($e['cat_name'] ?? 'General') ?></span>
          </div>
        <?php endforeach; else: ?>
          <p class="text-muted mb-0 small">No upcoming events.</p>
        <?php endif; ?>
      </div>

      <!-- My Registrations -->
      <?php if ($isParticipant && $myUpcomingRegs): ?>
        <div class="card-modern p-4 mb-4">
          <h5 class="utvc-card-title mb-3">
            <i class="fas fa-ticket-alt"></i>Your Registrations
          </h5>
          <div class="row g-2">
            <?php foreach ($myUpcomingRegs as $r): ?>
              <div class="col-md-6">
                <div class="p-3 rounded h-100" style="background:var(--utvc-green-soft);border-left:4px solid var(--utvc-yellow);">
                  <div class="fw-bold small" style="color:var(--utvc-green-dark);font-size:.85rem;">
                    <?= e($r['title']) ?>
                  </div>
                  <div class="text-muted" style="font-size:.72rem;margin-top:.25rem;">
                    <i class="far fa-clock me-1"></i><?= date('M j, g:i A', strtotime($r['start_datetime'])) ?>
                  </div>
                  <div class="text-muted" style="font-size:.72rem;">
                    <i class="fas fa-map-marker-alt me-1"></i><?= e($r['venue'] ?: 'TBD') ?>
                  </div>
                  <span class="utvc-badge-green mt-2" style="font-size:.6rem;">
                    <?= e($r['status']) ?>
                  </span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- My Tasks -->
      <?php if (($isAdmin || $isCommittee) && $myTasks): ?>
        <div class="card-modern p-4 mb-4">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="utvc-card-title mb-0">
              <i class="fas fa-list-check"></i>Your Tasks
            </h5>
            <a href="tasks.php" class="small text-decoration-none" style="color:var(--utvc-green);font-size:.78rem;">
              View all <i class="fas fa-arrow-right ms-1"></i>
            </a>
          </div>
          <?php foreach ($myTasks as $t): ?>
            <div class="utvc-task-row">
              <span class="utvc-task-prio <?= e($t['priority']) ?>"></span>
              <div class="flex-grow-1 min-width-0">
                <div class="text-truncate" style="font-weight:600;color:var(--utvc-green-dark);font-size:.83rem;">
                  <?= e($t['title']) ?>
                </div>
                <?php if ($t['due_date']): ?>
                  <div style="font-size:.68rem;color:#8A9A90;">
                    <i class="far fa-clock me-1"></i>Due <?= date('M j, g:i A', strtotime($t['due_date'])) ?>
                  </div>
                <?php endif; ?>
              </div>
              <span class="utvc-badge-yellow flex-shrink-0" style="font-size:.58rem;">
                <?= e($t['priority']) ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Career Talks -->
      <?php if ($myUpcomingTalks && $isParticipant): ?>
      <div class="card-modern p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="utvc-card-title mb-0">
            <i class="fas fa-microphone"></i>Career Talks for You
          </h5>
          <a href="talks.php" class="small text-decoration-none" style="color:var(--utvc-green);font-size:.78rem;">
            View all <i class="fas fa-arrow-right ms-1"></i>
          </a>
        </div>
        <div class="row g-2">
          <?php foreach ($myUpcomingTalks as $t): ?>
            <div class="col-md-4 col-12">
              <div class="p-3 rounded h-100"
                   style="background:var(--utvc-green-soft); border-left:4px solid var(--utvc-yellow);">
                <div class="fw-bold mb-1" style="color:var(--utvc-green-dark);font-size:.85rem;line-height:1.3;">
                  <?= e($t['title']) ?>
                </div>
                <div class="text-muted" style="font-size:.72rem">
                  <i class="fas fa-user-tie me-1" style="color:var(--utvc-green)"></i><?= e($t['speaker_name']) ?>
                </div>
                <div class="text-muted" style="font-size:.72rem">
                  <i class="far fa-clock me-1" style="color:var(--utvc-green)"></i><?= date('M j, g:i A', strtotime($t['talk_date'])) ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

      <!-- Top Innovations -->
      <?php if ($topInnovations): ?>
        <div class="card-modern p-4 mb-4">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="utvc-card-title mb-0">
              <i class="fas fa-lightbulb"></i>Top Innovations
            </h5>
            <a href="innovations.php" class="small text-decoration-none" style="color:var(--utvc-green);font-size:.78rem;">
              View all <i class="fas fa-arrow-right ms-1"></i>
            </a>
          </div>
          <div class="row g-2">
            <?php foreach ($topInnovations as $i): ?>
              <div class="col-md-4 col-12">
                <div class="utvc-inno-card">
                  <div class="fw-bold" style="color:var(--utvc-green-dark);font-size:.85rem;line-height:1.3;">
                    <?= e($i['title']) ?>
                  </div>
                  <div class="text-muted" style="font-size:.7rem;margin-top:.3rem;">
                    <i class="fas fa-user me-1"></i><?= e($i['innovator']) ?>
                  </div>
                  <div class="d-flex justify-content-between align-items-center mt-2">
                    <span class="utvc-badge-yellow" style="font-size:.6rem;">
                      <i class="fas fa-thumbs-up me-1"></i><?= (int)$i['votes'] ?>
                    </span>
                    <span class="utvc-badge-green" style="font-size:.6rem;">
                      <?= e($i['status']) ?>
                    </span>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Activity / Notifications -->
      <?php if ($isAdmin || $isCommittee): ?>
        <div class="card-modern p-4">
          <h5 class="utvc-card-title mb-3">
            <i class="fas fa-bell"></i>Recent Activity
          </h5>
          <?php foreach ($recentAct as $a): ?>
            <div class="d-flex gap-2 py-2 border-bottom small">
              <i class="fas fa-circle mt-1 flex-shrink-0" style="font-size:.45rem;color:var(--utvc-yellow-dark)"></i>
              <div class="flex-grow-1 min-width-0">
                <div style="font-size:.78rem;line-height:1.4;">
                  <strong style="color:var(--utvc-green-dark)"><?= e($a['full_name'] ?? 'System') ?></strong> — <?= e($a['action']) ?>
                </div>
                <div class="text-muted" style="font-size:.72rem;"><?= e($a['description']) ?> · <?= time_ago($a['created_at']) ?></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$recentAct): ?>
            <p class="text-muted small mb-0">No activity yet.</p>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="card-modern p-4">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="utvc-card-title mb-0">
              <i class="fas fa-bell"></i>Your Notifications
            </h5>
            <a href="notifications.php" class="small text-decoration-none" style="color:var(--utvc-green);font-size:.78rem;">
              View all <i class="fas fa-arrow-right ms-1"></i>
            </a>
          </div>
          <?php foreach ($recentNotifs as $n): ?>
            <div class="d-flex gap-2 py-2 border-bottom small align-items-start">
              <div class="flex-shrink-0" style="width:34px;height:34px;border-radius:9px;background:linear-gradient(135deg,var(--utvc-yellow),var(--utvc-yellow-dark));display:grid;place-items:center;color:var(--utvc-green-dark);font-size:.85rem;">
                <i class="fas fa-bell"></i>
              </div>
              <div class="flex-grow-1 min-width-0">
                <div class="fw-semibold" style="color:var(--utvc-green-dark);font-size:.82rem;"><?= e($n['title']) ?></div>
                <div class="text-muted" style="font-size:.72rem;line-height:1.4;"><?= e($n['message']) ?></div>
                <div style="font-size:.66rem;color:#8A9A90;margin-top:.2rem;"><?= time_ago($n['created_at']) ?></div>
              </div>
              <?php if (!$n['is_read']): ?>
                <span class="utvc-badge-yellow flex-shrink-0" style="font-size:.55rem;">New</span>
              <?php endif; ?>
            </div>
          <?php endforeach; ?>
          <?php if (!$recentNotifs): ?>
            <p class="text-muted small mb-0">No notifications yet.</p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

    </div>

    <!-- RIGHT COLUMN -->
    <div class="col-lg-4">

      <!-- Countdown (desktop only) -->
      <div class="utvc-countdown mb-4 d-none d-lg-block">
        <h6 class="text-uppercase small mb-3"
            style="color:var(--utvc-yellow);letter-spacing:1.5px;font-weight:700;">
          Event Starts In
        </h6>
        <div class="d-flex justify-content-center gap-3" id="countdown"
             data-target="<?= e(EVENT_START) ?>">
          <div><div class="cd-num cd-days">--</div><small>Days</small></div>
          <div><div class="cd-num cd-hours">--</div><small>Hrs</small></div>
          <div><div class="cd-num cd-minutes">--</div><small>Min</small></div>
          <div><div class="cd-num cd-seconds">--</div><small>Sec</small></div>
        </div>
        <div class="small mt-3" style="color:rgba(255,255,255,.85);">
          <i class="fas fa-calendar me-1" style="color:var(--utvc-yellow)"></i>
          2 – 7 November 2026
        </div>
      </div>

      <!-- Budget -->
      <?php if ($isAdmin || $isCommittee): ?>
        <div class="card-modern p-4 mb-4">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="utvc-card-title mb-0">
              <i class="fas fa-coins"></i>Budget
            </h5>
            <a href="budget.php" class="small text-decoration-none" style="color:var(--utvc-green);font-size:.78rem;">
              Manage
            </a>
          </div>
          <div class="d-flex justify-content-between small mb-1" style="font-size:.8rem;">
            <span>Spent</span>
            <strong style="color:var(--utvc-green-dark)"><?= money($stats['budget_spent']) ?></strong>
          </div>
          <div class="d-flex justify-content-between small mb-2" style="font-size:.8rem;">
            <span>Estimated</span>
            <strong style="color:var(--utvc-green-dark)"><?= money($stats['budget_total']) ?></strong>
          </div>
          <div class="utvc-progress">
            <div style="width:<?= min(100, $budgetPct) ?>%"></div>
          </div>
          <div class="text-center small text-muted mt-2" style="font-size:.72rem;">
            <?= number_format($budgetPct, 1) ?>% used
          </div>
        </div>
      <?php endif; ?>

      <!-- Quick Actions -->
      <div class="card-modern p-4 mb-4">
        <h5 class="utvc-card-title mb-3">
          <i class="fas fa-bolt"></i>Quick Actions
        </h5>
        <div class="d-grid gap-2">

          <?php if ($isAdmin): ?>
            <a href="admin.php" class="utvc-quick-btn dark">
              <i class="fas fa-shield-halved"></i>Admin Center
            </a>
          <?php endif; ?>

          <?php if ($isAdmin || $isCommittee): ?>
            <a href="budget.php" class="utvc-quick-btn">
              <i class="fas fa-coins"></i>Manage Budget
            </a>
            <a href="committee.php" class="utvc-quick-btn">
              <i class="fas fa-users-gear"></i>Committee
            </a>
            <a href="reports.php" class="utvc-quick-btn">
              <i class="fas fa-chart-line"></i>Reports
            </a>
            <a href="tasks.php" class="utvc-quick-btn">
              <i class="fas fa-list-check"></i>Tasks
              <?php if ($myTasksCount > 0): ?>
                <span class="ms-auto utvc-badge-yellow" style="font-size:.58rem;">
                  <?= $myTasksCount ?>
                </span>
              <?php endif; ?>
            </a>
          <?php endif; ?>

          <a href="participants.php" class="utvc-quick-btn">
            <i class="fas fa-user-friends"></i>
            <?= ($isAdmin || $isCommittee) ? 'Participants' : 'My Registration' ?>
          </a>
          <a href="innovations.php" class="utvc-quick-btn">
            <i class="fas fa-lightbulb"></i>Innovations
          </a>
          <a href="schedule.php" class="utvc-quick-btn">
            <i class="fas fa-clock"></i>Full Schedule
          </a>
          <a href="feedback.php" class="utvc-quick-btn">
            <i class="fas fa-comments"></i>Feedback
          </a>
          <a href="settings.php" class="utvc-quick-btn">
            <i class="fas fa-cog"></i>Settings
          </a>
        </div>
      </div>

      <!-- Event Facts -->
      <div class="card-modern p-4">
        <h5 class="utvc-card-title mb-3">
          <i class="fas fa-info-circle"></i>Event Facts
        </h5>
        <div class="small">
          <div class="d-flex justify-content-between py-2 border-bottom" style="font-size:.82rem;">
            <span class="text-muted"><i class="fas fa-calendar me-1" style="color:var(--utvc-green)"></i>Dates</span>
            <strong>2 – 7 Nov 2026</strong>
          </div>
          <div class="d-flex justify-content-between py-2 border-bottom" style="font-size:.82rem;">
            <span class="text-muted"><i class="fas fa-clock me-1" style="color:var(--utvc-green)"></i>Duration</span>
            <strong>6 days</strong>
          </div>
          <div class="d-flex justify-content-between py-2 border-bottom" style="font-size:.82rem;">
            <span class="text-muted"><i class="fas fa-map-marker-alt me-1" style="color:var(--utvc-green)"></i>Venue</span>
            <strong>Ugenya TVC</strong>
          </div>
          <div class="d-flex justify-content-between py-2" style="font-size:.82rem;">
            <span class="text-muted"><i class="fas fa-users me-1" style="color:var(--utvc-green)"></i>Registered</span>
            <strong><?= (int)$stats['participants'] ?></strong>
          </div>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- Floating Action Button -->
<div class="utvc-fab" onclick="utvcQuickActions()" title="Quick Actions">
  <i class="fas fa-bolt"></i>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    /* ---------- COUNTDOWN ---------- */
    function initCountdownFor(id) {
        const el = document.getElementById(id);
        if (!el) return;
        const target = new Date(el.dataset.target.replace(' ', 'T')).getTime();
        if (isNaN(target)) return;

        const daysEl    = el.querySelector('.cd-days');
        const hoursEl   = el.querySelector('.cd-hours');
        const minutesEl = el.querySelector('.cd-minutes');
        const secondsEl = el.querySelector('.cd-seconds');
        const pad = (n) => String(n).padStart(2, '0');

        function tick() {
            const diff = target - Date.now();
            if (diff <= 0) {
                el.innerHTML = '<div class="w-100 text-center" style="color:var(--utvc-yellow);font-weight:700;">🎉 Event is LIVE</div>';
                return;
            }
            const d = Math.floor(diff / 86400000);
            const h = Math.floor((diff % 86400000) / 3600000);
            const m = Math.floor((diff % 3600000) / 60000);
            const s = Math.floor((diff % 60000) / 1000);
            if (daysEl)    daysEl.textContent    = pad(d);
            if (hoursEl)   hoursEl.textContent   = pad(h);
            if (minutesEl) minutesEl.textContent = pad(m);
            if (secondsEl) secondsEl.textContent = pad(s);
        }
        tick();
        setInterval(tick, 1000);
    }
    initCountdownFor('countdown');
    initCountdownFor('countdown-mobile');

    /* ---------- REMINDER POPUP ---------- */
    <?php if (!empty($urgentReminders)):
        $first = $urgentReminders[0];
        $hoursUntil = (int)round((strtotime($first['start_datetime']) - time()) / 3600);
    ?>
    setTimeout(function () {
        Swal.fire({
            title: '⏰ Upcoming Reminder',
            html: `
              <div style="text-align:left;padding:.5rem 0;">
                <div style="font-weight:700;color:#0F4D28;font-size:1.05rem;margin-bottom:.5rem;">
                  <?= addslashes(e($first['title'])) ?>
                </div>
                <div style="color:#5A6B60;font-size:.85rem;">
                  <div style="margin-bottom:.3rem;">
                    <i class="far fa-clock me-2" style="color:#C99A00"></i>
                    Starts in <strong><?= $hoursUntil ?> hour<?= $hoursUntil === 1 ? '' : 's' ?></strong>
                  </div>
                  <div style="margin-bottom:.3rem;">
                    <i class="fas fa-map-marker-alt me-2" style="color:#C99A00"></i>
                    <?= addslashes(e($first['venue'] ?: 'TBD')) ?>
                  </div>
                </div>
              </div>
            `,
            icon: 'info',
            confirmButtonText: 'Got it!',
            confirmButtonColor: '#1B6B3A',
            showCancelButton: true,
            cancelButtonText: 'Later',
            cancelButtonColor: '#8A9A90',
            timer: 15000,
            timerProgressBar: true
        });
    }, 3000);
    <?php endif; ?>

});

/* ---------- QUICK ACTIONS FAB ---------- */
function utvcQuickActions() {
    Swal.fire({
        title: 'Quick Actions',
        html: `
          <div style="display:grid;gap:.5rem;text-align:left;">
            <a href="events.php" style="padding:.7rem 1rem;border-radius:10px;background:#E8F5EC;color:#0F4D28;text-decoration:none;font-weight:600;">
              <i class="fas fa-calendar me-2"></i>Browse Events
            </a>
            <a href="innovations.php" style="padding:.7rem 1rem;border-radius:10px;background:#FFF9E0;color:#0F4D28;text-decoration:none;font-weight:600;">
              <i class="fas fa-lightbulb me-2"></i>Submit Innovation
            </a>
            <a href="schedule.php" style="padding:.7rem 1rem;border-radius:10px;background:#E8F5EC;color:#0F4D28;text-decoration:none;font-weight:600;">
              <i class="fas fa-clock me-2"></i>View Schedule
            </a>
            <a href="feedback.php" style="padding:.7rem 1rem;border-radius:10px;background:#FFF9E0;color:#0F4D28;text-decoration:none;font-weight:600;">
              <i class="fas fa-comments me-2"></i>Give Feedback
            </a>
            <a href="notifications.php" style="padding:.7rem 1rem;border-radius:10px;background:#E8F5EC;color:#0F4D28;text-decoration:none;font-weight:600;">
              <i class="fas fa-bell me-2"></i>Notifications
            </a>
          </div>
        `,
        showConfirmButton: false,
        showCloseButton: true,
        width: 360,
        padding: '1rem'
    });
}
</script>

<?php include 'footer.php'; ?>