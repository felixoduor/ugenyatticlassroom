<?php
require_once __DIR__ . '/functions.php';
$pageTitle = 'Home';

/* ============================================================
   STATS
   ============================================================ */
$stats = [
    'events'       => db()->count('events'),
    'participants' => db()->count('participants'),
    'innovations'  => db()->count('innovations'),
    'departments'  => db()->count('departments'),
    'talks'        => db()->count('career_talks'),
    'skills'       => db()->count('skills'),
    'sponsors'     => db()->count('sponsors'),
];

/* ============================================================
   FETCH DATA
   ============================================================ */
$featured = db()->fetchAll("
    SELECT e.*, c.name AS cat_name, c.color_code, c.icon AS cat_icon
    FROM events e
    LEFT JOIN event_categories c ON c.id = e.category_id
    ORDER BY e.is_featured DESC, e.start_datetime ASC
    LIMIT 6
");

$talks = db()->fetchAll("
    SELECT t.* FROM career_talks t
    WHERE t.talk_date >= NOW()
    ORDER BY t.talk_date ASC LIMIT 4
");

$topInnovations = db()->fetchAll("
    SELECT i.*, u.full_name AS innovator,
        (SELECT COUNT(*) FROM innovation_votes v WHERE v.innovation_id = i.id) AS votes
    FROM innovations i
    LEFT JOIN users u ON u.id = i.innovator_id
    WHERE i.status IN ('approved','winner','submitted')
    ORDER BY votes DESC, i.submission_date DESC LIMIT 3
");

$departmentsList = db()->fetchAll("
    SELECT d.*, (SELECT COUNT(*) FROM participants p WHERE p.department_id = d.id) AS pc
    FROM departments d WHERE d.is_active = 1
    ORDER BY d.name LIMIT 8
");

$sponsorsList = db()->fetchAll("
    SELECT s.* FROM sponsors s
    ORDER BY FIELD(s.sponsorship_level,'platinum','gold','silver','bronze','partner'),
             s.amount_pledged DESC
");

$sponsorsByTier = ['platinum'=>[], 'gold'=>[], 'silver'=>[], 'bronze'=>[], 'partner'=>[]];
foreach ($sponsorsList as $sp) {
    $lvl = $sp['sponsorship_level'] ?: 'partner';
    if (isset($sponsorsByTier[$lvl])) $sponsorsByTier[$lvl][] = $sp;
}

$sponsorTierMeta = [
    'platinum' => ['label' => 'Platinum', 'color' => '#7B68EE', 'icon' => 'fas fa-gem',       'bg' => '#F0EDFF'],
    'gold'     => ['label' => 'Gold',     'color' => '#C99A00', 'icon' => 'fas fa-crown',     'bg' => '#FFF9E0'],
    'silver'   => ['label' => 'Silver',   'color' => '#7F8C8D', 'icon' => 'fas fa-medal',     'bg' => '#F4F6F7'],
    'bronze'   => ['label' => 'Bronze',   'color' => '#A0522D', 'icon' => 'fas fa-award',     'bg' => '#FBE9E0'],
    'partner'  => ['label' => 'Partner',  'color' => '#1B6B3A', 'icon' => 'fas fa-handshake', 'bg' => '#E8F5EC'],
];

$totalPledged  = array_sum(array_column($sponsorsList, 'amount_pledged'));
$totalReceived = array_sum(array_column($sponsorsList, 'amount_received'));

/* ============================================================
   SCHEDULE
   ============================================================ */
$scheduleEvents = db()->fetchAll("
    SELECT e.id AS id, e.title AS title, e.venue AS venue,
        e.start_datetime AS start_datetime, e.end_datetime AS end_datetime,
        'event' AS `typ`, COALESCE(c.color_code, '#1B6B3A') AS color_code
    FROM events e
    LEFT JOIN event_categories c ON c.id = e.category_id
    ORDER BY e.start_datetime ASC
");

$scheduleTalks = db()->fetchAll("
    SELECT t.id AS id, t.title AS title, t.venue AS venue,
        t.talk_date AS start_datetime,
        DATE_ADD(t.talk_date, INTERVAL t.duration_minutes MINUTE) AS end_datetime,
        'talk' AS `typ`, '#2471A3' AS color_code
    FROM career_talks t
    ORDER BY t.talk_date ASC
");

$schedulePerfs = db()->fetchAll("
    SELECT p.id AS id, p.title AS title, p.venue AS venue,
        p.performance_date AS start_datetime,
        DATE_ADD(p.performance_date, INTERVAL p.duration_minutes MINUTE) AS end_datetime,
        'culture' AS `typ`, '#C99A00' AS color_code
    FROM cultural_performances p
    WHERE p.performance_date IS NOT NULL
    ORDER BY p.performance_date ASC
");

$scheduleAll = array_merge($scheduleEvents, $scheduleTalks, $schedulePerfs);
usort($scheduleAll, fn($a, $b) => strtotime($a['start_datetime']) - strtotime($b['start_datetime']));

$scheduleDays = [];
for ($d = 2; $d <= 7; $d++) {
    $scheduleDays[sprintf('2026-11-%02d', $d)] = [];
}
foreach ($scheduleAll as $item) {
    if (empty($item['start_datetime'])) continue;
    $date = date('Y-m-d', strtotime($item['start_datetime']));
    if (isset($scheduleDays[$date])) $scheduleDays[$date][] = $item;
}

/* ============================================================
   ANNOUNCEMENTS + REMINDER
   ============================================================ */
$announcements = db()->fetchAll("
    SELECT a.* FROM announcements a
    WHERE a.is_published = 1
    AND (a.expiry_date IS NULL OR a.expiry_date >= CURDATE())
    ORDER BY a.priority DESC, a.publish_date DESC LIMIT 3
");

$urgentReminder = db()->fetchOne("
    SELECT id, title, start_datetime, venue, 'event' AS kind FROM events
    WHERE start_datetime BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 72 HOUR)
    UNION
    SELECT id, title, talk_date AS start_datetime, venue, 'talk' AS kind FROM career_talks
    WHERE talk_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 72 HOUR)
    ORDER BY start_datetime ASC LIMIT 1
");

$cd = get_event_countdown();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title><?= e(SITE_NAME) ?> — Career, Innovation &amp; Cultural Week</title>
<meta name="description" content="Ugenya TVC Career, Innovation & Cultural Week — 2nd to 7th November 2026. Organized by the Office of Research and Innovations, Career Services and the Dean's Office.">
<meta name="theme-color" content="#1B6B3A">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="style.css">

<style>
/* ============================================================
   UGENYA TVC — GREEN + YELLOW (ORGANIZER EDITION)
   ============================================================ */
:root {
  --ug-green:        #1B6B3A;
  --ug-green-dark:   #0F4D28;
  --ug-green-deep:   #0A331B;
  --ug-green-light:  #2E8B57;
  --ug-green-soft:   #E8F5EC;
  --ug-green-mist:   #F1FAF4;

  --ug-yellow:       #F2C200;
  --ug-yellow-dark:  #C99A00;
  --ug-yellow-light: #FFD93D;
  --ug-yellow-soft:  #FFF9E0;
}

/* ============================================================
   GLOBAL RESET
   ============================================================ */
*, *::before, *::after {
  box-sizing: border-box;
  -webkit-tap-highlight-color: transparent;
}

html {
  -webkit-text-size-adjust: 100%;
  text-size-adjust: 100%;
  overflow-x: hidden;
  scroll-behavior: smooth;
  max-width: 100vw;
}

body {
  overflow-x: hidden;
  margin: 0;
  min-height: 100vh;
  min-height: 100dvh;
  font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
  max-width: 100vw;
  position: relative;
}

.site-main { overflow-x: hidden; max-width: 100vw; }

img, canvas, video, svg { max-width: 100%; height: auto; display: block; }

.container,
.container-fluid {
  max-width: 100%;
  padding-left: 14px;
  padding-right: 14px;
  margin-left: auto;
  margin-right: auto;
}

* { word-wrap: break-word; overflow-wrap: break-word; }

.row {
  margin-left: 0 !important;
  margin-right: 0 !important;
  max-width: 100%;
}
.row > * {
  padding-left: calc(var(--bs-gutter-x) * 0.5);
  padding-right: calc(var(--bs-gutter-x) * 0.5);
  min-width: 0;
}

/* ============================================================
   AURORA BACKGROUND (desktop only — disabled on mobile)
   ============================================================ */
body.ug-event-theme { position: relative; }

body.ug-event-theme::before {
  content: '';
  position: fixed;
  inset: -20%;
  z-index: -2;
  background:
    radial-gradient(ellipse 60% 50% at 20% 30%, rgba(242,194,0,.18), transparent 60%),
    radial-gradient(ellipse 50% 50% at 80% 20%, rgba(46,139,87,.22), transparent 60%),
    radial-gradient(ellipse 60% 40% at 50% 90%, rgba(27,107,58,.16), transparent 60%);
  filter: blur(50px);
  pointer-events: none;
}

/* ============================================================
   SPA NAVIGATION
   ============================================================ */
.spa-section { display: none; animation: spaFade .35s ease; }
.spa-section.active { display: block; }
@keyframes spaFade {
  from { opacity: 0; transform: translateY(8px); }
  to   { opacity: 1; transform: translateY(0); }
}
.navbar .nav-link.active {
  background: rgba(242,194,0,.22);
  color: var(--ug-yellow) !important;
}
.navbar .nav-link.active::after { width: 45%; }

/* ============================================================
   HERO
   ============================================================ */
.hero-ug {
  position: relative;
  background:
    radial-gradient(900px 600px at 85% 15%, rgba(242,194,0,.30), transparent 55%),
    radial-gradient(700px 500px at 10% 90%, rgba(242,194,0,.15), transparent 55%),
    linear-gradient(135deg, #0A331B 0%, #0F4D28 40%, #1B6B3A 75%, #2E8B57 100%);
  color: #fff;
  padding: 4.5rem 0 5.5rem;
  overflow: hidden;
  isolation: isolate;
  width: 100%;
}
.hero-ug::after {
  content: '';
  position: absolute;
  bottom: 0; left: 0; right: 0;
  height: 70px;
  background: linear-gradient(to top, var(--ug-green-mist), transparent);
  pointer-events: none;
}
.hero-ug > * { position: relative; z-index: 2; }

.hero-date-ribbon-ug {
  position: absolute;
  right: 4%;
  top: 14%;
  z-index: 3;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  padding: .95rem 1.15rem;
  border-radius: 16px;
  box-shadow: 0 20px 50px rgba(242,194,0,.5);
  transform: rotate(-6deg);
  text-align: center;
  font-weight: 800;
  min-width: 120px;
  border: 2px solid rgba(255,255,255,.3);
}
.hero-date-ribbon-ug .m { font-size: .68rem; text-transform: uppercase; letter-spacing: 1.5px; opacity: .85; }
.hero-date-ribbon-ug .d { font-size: 1.9rem; line-height: 1; margin: .15rem 0; }
.hero-date-ribbon-ug .y { font-size: .72rem; letter-spacing: 1px; }

/* ---- Hero Event Logo (Organizer) ---- */
.hero-event-logo {
  display: inline-flex;
  align-items: center;
  gap: .7rem;
  background: rgba(255,255,255,.10);
  border: 1.5px solid rgba(242,194,0,.5);
  padding: .55rem .95rem;
  border-radius: 50px;
  margin-bottom: .75rem;
  backdrop-filter: blur(12px);
  max-width: 100%;
}
.hero-event-logo .ev-icon {
  width: 36px; height: 36px;
  border-radius: 10px;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  display: grid; place-items: center;
  font-size: 1rem;
  box-shadow: 0 6px 16px rgba(242,194,0,.45);
  flex-shrink: 0;
}
.hero-event-logo .ev-text { display: flex; flex-direction: column; line-height: 1.15; min-width: 0; }
.hero-event-logo .ev-text strong { font-size: .85rem; color: #fff; letter-spacing: .3px; white-space: nowrap; }
.hero-event-logo .ev-text small {
  font-size: .62rem;
  color: var(--ug-yellow);
  letter-spacing: 1.5px;
  font-weight: 700;
  text-transform: uppercase;
  white-space: nowrap;
}

/* ---- Organizer line ---- */
.hero-org-ug {
  display: inline-flex;
  align-items: center;
  gap: .45rem;
  font-size: clamp(.72rem, 2.9vw, .85rem);
  color: #fff;
  background: rgba(242,194,0,.14);
  border: 1px solid rgba(242,194,0,.45);
  padding: .5rem 1rem;
  border-radius: 12px;
  margin-bottom: 1.15rem;
  line-height: 1.45;
  backdrop-filter: blur(10px);
  flex-wrap: wrap;
  max-width: 100%;
  letter-spacing: .2px;
  font-weight: 600;
}
.hero-org-ug i {
  color: var(--ug-yellow);
  font-size: .9em;
  flex-shrink: 0;
}
.hero-org-ug .org-role {
  color: var(--ug-yellow);
  font-weight: 800;
  letter-spacing: 1.5px;
  text-transform: uppercase;
  font-size: .82em;
  margin-right: .15rem;
}
.hero-org-ug .org-sep {
  color: rgba(255,255,255,.55);
  font-weight: 400;
  margin: 0 .1rem;
}

/* ---- Hero Badge ---- */
.hero-badge-ug {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  background: rgba(242,194,0,.2);
  border: 1.5px solid rgba(242,194,0,.6);
  color: var(--ug-yellow);
  padding: .4rem .9rem;
  border-radius: 50px;
  font-size: .75rem;
  font-weight: 700;
  letter-spacing: .4px;
  backdrop-filter: blur(12px);
  margin-bottom: 1rem;
  max-width: 100%;
}

.hero-ug h1 {
  font-size: clamp(1.65rem, 7vw, 3.8rem);
  font-weight: 800;
  line-height: 1.12;
  letter-spacing: -.4px;
  margin-bottom: .95rem;
  text-shadow: 0 4px 30px rgba(0,0,0,.35);
  word-wrap: break-word;
}
.hero-ug h1 .accent-yellow { color: var(--ug-yellow); }

.hero-slogan-ug {
  display: inline-flex;
  align-items: center;
  gap: .6rem;
  background: linear-gradient(135deg, rgba(242,194,0,.18), rgba(242,194,0,.08));
  border: 1.5px solid rgba(242,194,0,.5);
  border-radius: 12px;
  padding: .65rem 1rem;
  margin: .35rem 0 1.25rem;
  font-size: clamp(.82rem, 3.4vw, 1.1rem);
  font-weight: 700;
  letter-spacing: .4px;
  color: #fff;
  line-height: 1.4;
  backdrop-filter: blur(10px);
  box-shadow: 0 8px 24px rgba(0,0,0,.2);
  max-width: 100%;
}
.hero-slogan-ug i { color: var(--ug-yellow); font-size: .7em; opacity: .85; flex-shrink: 0; }
.hero-slogan-ug span { position: relative; z-index: 2; word-wrap: break-word; }
.hero-slogan-ug em {
  font-style: normal;
  color: var(--ug-yellow);
  font-weight: 800;
  padding: 0 .1rem;
}

.hero-ug .lead {
  font-size: clamp(.95rem, 3.5vw, 1.15rem);
  opacity: .95;
  max-width: 640px;
  line-height: 1.6;
}

.hero-actions-ug { margin-top: 1.6rem; display: flex; gap: .7rem; flex-wrap: wrap; }

/* ============================================================
   BUTTONS
   ============================================================ */
.btn-ug-yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: none;
  border-radius: 12px;
  padding: .7rem 1.3rem;
  font-weight: 700;
  font-size: clamp(.85rem, 3.2vw, 1.05rem);
  box-shadow: 0 8px 24px rgba(242,194,0,.45);
  transition: transform .2s ease, box-shadow .2s ease;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: .45rem;
  min-height: 46px;
  white-space: nowrap;
}
.btn-ug-yellow:hover {
  transform: translateY(-2px);
  box-shadow: 0 14px 32px rgba(242,194,0,.65);
  color: var(--ug-green-deep);
}

.btn-ug-outline {
  background: rgba(255,255,255,.08);
  color: #fff;
  border: 2px solid rgba(255,255,255,.55);
  border-radius: 12px;
  padding: .7rem 1.3rem;
  font-weight: 600;
  font-size: clamp(.85rem, 3.2vw, 1.05rem);
  backdrop-filter: blur(10px);
  transition: background .2s ease, transform .2s ease, border-color .2s ease, color .2s ease;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: .45rem;
  min-height: 46px;
  white-space: nowrap;
}
.btn-ug-outline:hover {
  background: rgba(242,194,0,.15);
  border-color: var(--ug-yellow);
  color: var(--ug-yellow);
  transform: translateY(-2px);
}

/* ============================================================
   COUNTDOWN
   ============================================================ */
.countdown-ug {
  display: flex;
  gap: .65rem;
  flex-wrap: wrap;
  margin-top: 1.8rem;
  max-width: 100%;
}
.cd-box-ug {
  background: rgba(242,194,0,.14);
  border: 1.5px solid rgba(242,194,0,.5);
  border-radius: 14px;
  padding: .75rem .85rem;
  min-width: 70px;
  flex: 1 1 0;
  max-width: 100px;
  text-align: center;
  box-shadow: 0 8px 32px rgba(0,0,0,.25);
}
.cd-num-ug {
  font-size: clamp(1.35rem, 5.5vw, 2.3rem);
  font-weight: 800;
  line-height: 1;
  color: var(--ug-yellow);
  font-variant-numeric: tabular-nums;
  text-shadow: 0 2px 20px rgba(242,194,0,.6);
}
.cd-label-ug {
  font-size: clamp(.55rem, 2.2vw, .72rem);
  text-transform: uppercase;
  letter-spacing: 1.2px;
  color: rgba(255,255,255,.9);
  margin-top: .3rem;
  font-weight: 600;
}

.hero-icon-ug {
  font-size: clamp(6rem, 20vw, 14rem);
  line-height: 1;
  filter: drop-shadow(0 30px 60px rgba(0,0,0,.4));
}
.hero-icon-ug i {
  background: linear-gradient(135deg, var(--ug-yellow) 30%, var(--ug-yellow-light) 70%);
  -webkit-background-clip: text;
  -webkit-text-fill-color: transparent;
  background-clip: text;
}

/* ============================================================
   STATS STRIP
   ============================================================ */
.stats-strip-ug {
  padding: 2.75rem 0;
  background: linear-gradient(180deg, var(--ug-green-mist), #fff);
  position: relative;
}
.stats-strip-ug::before {
  content: '';
  position: absolute;
  top: 0; left: 50%;
  transform: translateX(-50%);
  width: 80px; height: 4px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow));
  border-radius: 4px;
}
.stat-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.1rem .8rem;
  border-left: 5px solid var(--ug-green);
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  height: 100%;
  text-align: center;
}
.stat-num-ug {
  font-size: clamp(1.35rem, 5vw, 2.2rem);
  font-weight: 800;
  color: var(--ug-green);
  line-height: 1;
  letter-spacing: -.5px;
  font-variant-numeric: tabular-nums;
}
.stat-num-ug.yellow { color: var(--ug-yellow-dark); }
.stat-label-ug {
  font-size: clamp(.62rem, 2.4vw, .8rem);
  text-transform: uppercase;
  letter-spacing: .8px;
  color: #5A6B60;
  margin-top: .4rem;
  font-weight: 600;
}

/* ============================================================
   SECTIONS
   ============================================================ */
.section-ug {
  padding: 3.5rem 0;
  position: relative;
}
.section-ug.alt-bg {
  background: linear-gradient(135deg, var(--ug-green-mist), var(--ug-green-soft));
}

.section-title-ug {
  font-size: clamp(1.4rem, 5.5vw, 2.1rem);
  font-weight: 800;
  letter-spacing: -.3px;
  color: var(--ug-green-dark);
  margin-bottom: .5rem;
  display: inline-block;
  padding: 0 .35rem;
  word-wrap: break-word;
}
.section-title-ug .accent-yellow { color: var(--ug-yellow-dark); }
.section-sub-ug {
  color: #5A6B60;
  font-size: clamp(.85rem, 3.2vw, 1.02rem);
  margin-bottom: 2rem;
}
.title-divider-ug {
  width: 70px;
  height: 4px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow));
  border-radius: 4px;
  margin: .75rem auto 0;
}

/* ============================================================
   EVENT CARDS
   ============================================================ */
.event-ug {
  background: #fff;
  border-radius: 16px;
  overflow: hidden;
  box-shadow: 0 6px 24px rgba(27,107,58,.08);
  height: 100%;
  display: flex;
  flex-direction: column;
  border: 1px solid rgba(27,107,58,.06);
  transition: transform .25s ease, box-shadow .25s ease;
}
.event-ug:hover {
  transform: translateY(-4px);
  box-shadow: 0 18px 40px rgba(27,107,58,.15);
}
.event-head-ug {
  padding: 1.25rem 1.25rem .95rem;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  position: relative;
  overflow: hidden;
  border-bottom: 4px solid var(--ug-yellow);
}
.event-head-ug.cat-1 { background: linear-gradient(135deg,#1B6B3A,#0F4D28); }
.event-head-ug.cat-2 { background: linear-gradient(135deg,#2E8B57,#1B6B3A); }
.event-head-ug.cat-3 { background: linear-gradient(135deg,#F2C200,#C99A00); color:#0A331B; }
.event-head-ug.cat-4 { background: linear-gradient(135deg,#C0392B,#8B2919); }
.event-head-ug.cat-5 { background: linear-gradient(135deg,#2C7A8C,#1B5C6E); }
.event-head-ug.cat-6 { background: linear-gradient(135deg,#F2C200,#B8860B); color:#0A331B; }
.event-head-ug.cat-7 { background: linear-gradient(135deg,#0F4D28,#1B6B3A); }

.event-date-chip-ug {
  position: absolute;
  top: .85rem; right: .85rem;
  background: rgba(242,194,0,.95);
  color: var(--ug-green-deep);
  padding: .3rem .65rem;
  border-radius: 8px;
  font-size: .68rem;
  font-weight: 700;
  z-index: 2;
  border: 1px solid rgba(255,255,255,.35);
}

.event-body-ug { padding: 1.15rem; flex: 1; display: flex; flex-direction: column; }
.event-body-ug h5 {
  font-weight: 700;
  margin-bottom: .5rem;
  font-size: 1rem;
  color: var(--ug-green-dark);
  line-height: 1.3;
}
.event-meta-ug {
  display: flex;
  gap: .65rem;
  font-size: .78rem;
  color: #5A6B60;
  margin: .25rem 0;
  align-items: center;
  flex-wrap: wrap;
}
.event-meta-ug i { color: var(--ug-yellow-dark); margin-right: .3rem; width: 13px; text-align: center; }

.badge-ug {
  display: inline-flex;
  align-items: center;
  gap: .25rem;
  padding: .3rem .65rem;
  border-radius: 50px;
  font-size: .65rem;
  font-weight: 700;
  letter-spacing: .3px;
  text-transform: uppercase;
  white-space: nowrap;
}
.badge-ug-green  { background: var(--ug-green-soft);  color: var(--ug-green-dark); }
.badge-ug-yellow { background: var(--ug-yellow-soft); color: var(--ug-yellow-dark); }
.badge-ug-danger { background: #FEF2F2; color: #C0392B; }

/* ============================================================
   FEATURE CARDS
   ============================================================ */
.feature-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.35rem;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  height: 100%;
  border: 1px solid rgba(27,107,58,.06);
  transition: transform .25s ease, box-shadow .25s ease;
}
.feature-ug:hover {
  transform: translateY(-3px);
  box-shadow: 0 16px 36px rgba(27,107,58,.14);
}
.feature-icon-ug {
  width: 54px; height: 54px;
  border-radius: 15px;
  display: grid; place-items: center;
  font-size: 1.3rem;
  color: #fff;
  margin-bottom: .85rem;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  box-shadow: 0 8px 20px rgba(27,107,58,.3);
  flex-shrink: 0;
}
.feature-icon-ug.yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  box-shadow: 0 8px 20px rgba(242,194,0,.4);
}
.feature-ug h5 { font-weight: 700; color: var(--ug-green-dark); margin-bottom: .4rem; font-size: .98rem; line-height: 1.3; }
.feature-ug p { color: #5A6B60; font-size: .85rem; margin-bottom: 0; line-height: 1.5; }

/* ============================================================
   TALK CARDS
   ============================================================ */
.talk-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.15rem;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  height: 100%;
  border-top: 4px solid var(--ug-yellow);
  transition: transform .25s ease, box-shadow .25s ease;
}
.talk-ug:hover {
  transform: translateY(-3px);
  box-shadow: 0 16px 36px rgba(27,107,58,.14);
}
.talk-avatar-ug {
  width: 46px; height: 46px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  display: grid; place-items: center;
  font-size: 1.05rem;
  flex-shrink: 0;
  box-shadow: 0 6px 15px rgba(27,107,58,.25);
  border: 2px solid var(--ug-yellow);
}

/* ============================================================
   ANNOUNCEMENT
   ============================================================ */
.ann-ug {
  padding: .85rem .95rem;
  border-radius: 12px;
  background: var(--ug-green-soft);
  border-left: 4px solid var(--ug-yellow);
  margin-bottom: .65rem;
}
.ann-ug.urgent { background: #FEF2F2; border-left-color: #C0392B; }
.ann-ug.high   { background: #FFF7ED; border-left-color: #E67E22; }
.ann-title-ug { font-weight: 700; color: var(--ug-green-dark); font-size: .85rem; margin-bottom: .2rem; line-height: 1.35; }
.ann-body-ug { font-size: .78rem; color: #5A6B60; line-height: 1.5; }

/* ============================================================
   DEPARTMENT CHIP
   ============================================================ */
.dept-chip-ug {
  display: flex;
  align-items: center;
  gap: .65rem;
  padding: .85rem;
  border-radius: 14px;
  background: #fff;
  border: 1px solid rgba(27,107,58,.1);
  text-decoration: none;
  color: inherit;
  height: 100%;
  transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
}
.dept-chip-ug:hover {
  border-color: var(--ug-yellow);
  transform: translateY(-2px);
  box-shadow: 0 10px 25px rgba(242,194,0,.2);
}
.dept-icon-ug {
  width: 40px; height: 40px;
  border-radius: 10px;
  display: grid; place-items: center;
  color: #fff;
  font-size: .95rem;
  flex-shrink: 0;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
}

/* ============================================================
   SPONSORS
   ============================================================ */
.sponsors-ug {
  position: relative;
  background:
    radial-gradient(900px 500px at 50% 0%, rgba(242,194,0,.08), transparent 60%),
    linear-gradient(135deg, #FAFDFA, #F1FAF4);
  overflow: hidden;
}
.sponsor-kpis-ug {
  display: flex;
  gap: .75rem;
  justify-content: center;
  flex-wrap: wrap;
  margin-bottom: 2rem;
}
.sponsor-kpi-ug {
  background: #fff;
  border-radius: 14px;
  padding: .85rem 1rem;
  border-left: 5px solid var(--ug-yellow);
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  min-width: 130px;
  flex: 1 1 130px;
  max-width: 220px;
  text-align: center;
}
.sponsor-kpi-ug .n { font-size: 1.35rem; font-weight: 800; color: var(--ug-green); line-height: 1.1; word-wrap: break-word; }
.sponsor-kpi-ug .l { font-size: .65rem; text-transform: uppercase; letter-spacing: .8px; color: #5A6B60; margin-top: .3rem; font-weight: 600; }

.sponsor-tier-ug { margin-bottom: 2.5rem; }
.sponsor-tier-head {
  display: flex;
  align-items: center;
  gap: .5rem;
  margin-bottom: 1.1rem;
  padding-bottom: .55rem;
  border-bottom: 2px dashed rgba(27,107,58,.15);
  flex-wrap: wrap;
}
.sponsor-tier-head .badge {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  padding: .35rem .75rem;
  border-radius: 50px;
  font-size: .65rem;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: .6px;
  white-space: nowrap;
}
.sponsor-tier-head .count { margin-left: auto; font-size: .65rem; color: #5A6B60; font-weight: 600; }

.sponsor-card-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.1rem;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  border: 1px solid rgba(27,107,58,.06);
  height: 100%;
  display: flex;
  flex-direction: column;
  gap: .7rem;
  text-align: center;
  transition: transform .25s ease, box-shadow .25s ease;
}
.sponsor-card-ug:hover {
  transform: translateY(-4px);
  box-shadow: 0 18px 40px rgba(27,107,58,.16);
}
.sponsor-canvas-wrap-ug {
  width: 96px; height: 96px;
  margin: 0 auto;
  border-radius: 16px;
  background: linear-gradient(135deg, #FAFDFA, #E8F5EC);
  display: grid;
  place-items: center;
  box-shadow: inset 0 0 0 2px rgba(27,107,58,.06);
}
.sponsor-card-ug canvas { width: 78px; height: 78px; border-radius: 10px; }
.sponsor-card-ug .sc-name { font-weight: 800; color: var(--ug-green-dark); font-size: .92rem; line-height: 1.3; word-wrap: break-word; }
.sponsor-card-ug .sc-contact { font-size: .72rem; color: #5A6B60; line-height: 1.5; word-wrap: break-word; }
.sponsor-card-ug .sc-contact i { color: var(--ug-yellow-dark); width: 14px; }
.sponsor-card-ug .sc-amount {
  padding-top: .6rem;
  border-top: 1px dashed rgba(27,107,58,.15);
  display: flex;
  justify-content: space-between;
  gap: .4rem;
  font-size: .68rem;
}
.sponsor-card-ug .sc-amount span { color: #5A6B60; display: block; }
.sponsor-card-ug .sc-amount strong { color: var(--ug-green); font-weight: 800; display: block; margin-top: .15rem; font-size: .78rem; }

/* ============================================================
   SCHEDULE
   ============================================================ */
.schedule-day-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.1rem;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  border: 1px solid rgba(27,107,58,.06);
  height: 100%;
}
.schedule-day-head {
  display: flex;
  align-items: center;
  gap: .7rem;
  padding-bottom: .6rem;
  margin-bottom: .6rem;
  border-bottom: 2px solid var(--ug-green-soft);
}
.schedule-day-date {
  width: 52px; height: 52px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  display: grid; place-items: center;
  text-align: center;
  line-height: 1.1;
  font-weight: 800;
  border-bottom: 3px solid var(--ug-yellow);
  flex-shrink: 0;
}
.schedule-item-ug {
  padding: .6rem 0;
  border-bottom: 1px dashed rgba(27,107,58,.15);
  display: flex;
  gap: .6rem;
  align-items: flex-start;
}
.schedule-item-ug:last-child { border-bottom: none; }
.schedule-item-time {
  min-width: 62px;
  font-weight: 700;
  font-size: .75rem;
  font-variant-numeric: tabular-nums;
  flex-shrink: 0;
}

/* ============================================================
   CTA
   ============================================================ */
.cta-ug {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  border-radius: 20px;
  padding: 2.75rem 1.5rem;
  color: #fff;
  text-align: center;
  position: relative;
  overflow: hidden;
  box-shadow: 0 20px 50px rgba(27,107,58,.35);
}
.cta-ug > * { position: relative; z-index: 2; }
.cta-ug h2 { font-weight: 800; font-size: clamp(1.3rem, 5vw, 2rem); margin-bottom: .6rem; word-wrap: break-word; }
.cta-ug p { opacity: .92; font-size: clamp(.85rem, 3.2vw, 1.05rem); margin-bottom: 1.5rem; word-wrap: break-word; }

/* ============================================================
   SAFE AREA
   ============================================================ */
@supports (padding: max(0px)) {
  .container {
    padding-left: max(14px, env(safe-area-inset-left)) !important;
    padding-right: max(14px, env(safe-area-inset-right)) !important;
  }
}

/* ============================================================
   MOBILE — TABLET ≤ 992px
   ============================================================ */
@media (max-width: 992px) {
  .section-ug { padding: 2.75rem 0; }
  .hero-ug { padding: 3.5rem 0 4.5rem; }
  .hero-icon-ug { font-size: 8rem; }
  .hero-date-ribbon-ug { display: none; }
}

/* ============================================================
   MOBILE — PHONE ≤ 768px
   ============================================================ */
@media (max-width: 768px) {
  body.ug-event-theme::before { display: none !important; }

  .hero-ug { padding: 2.75rem 0 3.5rem; }
  .hero-event-logo { margin-bottom: .85rem; }
  .hero-event-logo .ev-icon { width: 32px; height: 32px; font-size: .9rem; border-radius: 9px; }
  .hero-event-logo .ev-text strong { font-size: .78rem; }
  .hero-event-logo .ev-text small { font-size: .58rem; }

  .hero-org-ug {
    font-size: .72rem;
    padding: .45rem .8rem;
    gap: .35rem;
    margin-bottom: 1rem;
  }
  .hero-org-ug .org-role { font-size: .78em; letter-spacing: 1px; }

  .hero-slogan-ug { font-size: .82rem; padding: .55rem .85rem; gap: .45rem; }
  .hero-slogan-ug i { display: none; }
  .hero-badge-ug { font-size: .7rem; padding: .35rem .75rem; }
  .hero-actions-ug { gap: .5rem; }
  .btn-ug-yellow,
  .btn-ug-outline { padding: .65rem 1.05rem; font-size: .88rem; min-height: 44px; }
  .cd-box-ug { min-width: 62px; padding: .65rem .5rem; border-radius: 12px; flex: 1 1 0; }
  .cd-num-ug { font-size: 1.5rem; }
  .cd-label-ug { font-size: .55rem; letter-spacing: .8px; }
  .section-ug { padding: 2.25rem 0; }
  .section-title-ug { font-size: 1.5rem; }
  .section-sub-ug { font-size: .88rem; margin-bottom: 1.5rem; }
  .stat-ug { padding: .9rem .6rem; }
  .feature-ug { padding: 1.1rem; }
  .event-body-ug { padding: 1rem; }
  .talk-ug { padding: 1rem; }
  .ann-ug { padding: .7rem .8rem; }
  .dept-chip-ug { padding: .75rem; }
  .sponsor-card-ug { padding: .9rem; }
  .sponsor-canvas-wrap-ug { width: 82px; height: 82px; }
  .sponsor-card-ug canvas { width: 64px; height: 64px; }
  .sponsor-kpi-ug { min-width: 110px; padding: .7rem .85rem; }
  .sponsor-kpi-ug .n { font-size: 1.15rem; }
  .sponsor-kpi-ug .l { font-size: .58rem; }
  .schedule-day-ug { padding: 1rem; }
  .schedule-day-date { width: 46px; height: 46px; }
  .cta-ug { padding: 2rem 1.15rem; border-radius: 18px; }
}

/* ============================================================
   MOBILE — SMALL PHONE ≤ 480px
   ============================================================ */
@media (max-width: 480px) {
  .container,
  .container-fluid { padding-left: 12px !important; padding-right: 12px !important; }
  .hero-ug { padding: 2.25rem 0 3rem; }
  .hero-actions-ug { flex-direction: column; align-items: stretch; margin-top: 1.25rem; }
  .hero-actions-ug .btn-ug-yellow,
  .hero-actions-ug .btn-ug-outline { width: 100%; justify-content: center; font-size: .85rem; }
  .hero-slogan-ug { display: block; font-size: .78rem; padding: .55rem .75rem; text-align: center; line-height: 1.5; }
  .cd-box-ug { min-width: 0; padding: .55rem .4rem; border-radius: 10px; }
  .cd-num-ug { font-size: 1.25rem; }
  .cd-label-ug { font-size: .5rem; letter-spacing: .5px; }
  .countdown-ug { gap: .35rem; margin-top: 1.25rem; }

  .hero-event-logo { padding: .45rem .75rem; gap: .55rem; margin-bottom: .75rem; }
  .hero-event-logo .ev-icon { width: 28px; height: 28px; font-size: .8rem; border-radius: 8px; }
  .hero-event-logo .ev-text strong { font-size: .72rem; }
  .hero-event-logo .ev-text small { font-size: .52rem; letter-spacing: 1px; }

  .hero-org-ug {
    font-size: .68rem;
    padding: .4rem .7rem;
    gap: .3rem;
    line-height: 1.5;
  }
  .hero-org-ug .org-role {
    display: block;
    width: 100%;
    margin-bottom: .15rem;
    font-size: .72em;
  }

  .hero-badge-ug { font-size: .65rem; padding: .3rem .65rem; }

  .section-ug { padding: 1.85rem 0; }
  .section-title-ug { font-size: 1.35rem; }

  .stat-ug { padding: .8rem .5rem; border-radius: 12px; border-left-width: 4px; }
  .stat-num-ug { font-size: 1.2rem; }
  .stat-label-ug { font-size: .55rem; letter-spacing: .4px; }

  .feature-ug { padding: 1rem; }
  .feature-icon-ug { width: 46px; height: 46px; font-size: 1.1rem; border-radius: 12px; margin-bottom: .7rem; }
  .feature-ug h5 { font-size: .9rem; }
  .feature-ug p { font-size: .78rem; }

  .event-ug { border-radius: 14px; }
  .event-head-ug { padding: 1rem 1rem .75rem; }
  .event-body-ug { padding: .9rem; }
  .event-body-ug h5 { font-size: .92rem; }
  .event-date-chip-ug { padding: .25rem .5rem; font-size: .6rem; top: .7rem; right: .7rem; }
  .event-meta-ug { font-size: .72rem; }

  .talk-ug { padding: .9rem; }
  .talk-avatar-ug { width: 40px; height: 40px; font-size: .9rem; border-radius: 10px; }

  .badge-ug { font-size: .58rem; padding: .25rem .55rem; }

  .ann-ug { padding: .65rem .75rem; border-left-width: 3px; }
  .ann-title-ug { font-size: .78rem; }
  .ann-body-ug { font-size: .72rem; }

  .dept-chip-ug { padding: .7rem; gap: .55rem; }
  .dept-icon-ug { width: 36px; height: 36px; font-size: .85rem; border-radius: 9px; }

  .sponsor-card-ug { padding: .85rem; gap: .55rem; border-radius: 14px; }
  .sponsor-canvas-wrap-ug { width: 74px; height: 74px; border-radius: 14px; }
  .sponsor-card-ug canvas { width: 58px; height: 58px; }
  .sponsor-card-ug .sc-name { font-size: .85rem; }
  .sponsor-card-ug .sc-contact { font-size: .68rem; }
  .sponsor-card-ug .sc-amount { font-size: .62rem; }
  .sponsor-card-ug .sc-amount strong { font-size: .72rem; }

  .sponsor-kpi-ug { min-width: 45%; max-width: none; padding: .65rem .75rem; flex: 1 1 calc(50% - .5rem); }
  .sponsor-kpi-ug .n { font-size: 1.05rem; }
  .sponsor-kpi-ug .l { font-size: .55rem; }

  .sponsor-tier-head { gap: .35rem; }
  .sponsor-tier-head .badge { font-size: .58rem; padding: .3rem .6rem; }
  .sponsor-tier-head .count { font-size: .58rem; }

  .schedule-day-ug { padding: .9rem; border-radius: 14px; }
  .schedule-day-date { width: 42px; height: 42px; border-radius: 10px; }
  .schedule-item-ug { gap: .5rem; padding: .5rem 0; }
  .schedule-item-time { min-width: 54px; font-size: .7rem; }

  .cta-ug { padding: 1.75rem 1rem; border-radius: 16px; }
  .cta-ug h2 { font-size: 1.25rem; }
  .cta-ug p { font-size: .82rem; margin-bottom: 1.25rem; }

  .btn-ug-yellow,
  .btn-ug-outline { padding: .6rem .95rem; font-size: .82rem; min-height: 42px; }

  .title-divider-ug { height: 3px; width: 55px; }
}

/* ============================================================
   EXTRA SMALL PHONE ≤ 360px
   ============================================================ */
@media (max-width: 360px) {
  .container { padding-left: 10px !important; padding-right: 10px !important; }
  .hero-ug h1 { font-size: 1.45rem; }
  .hero-slogan-ug { font-size: .72rem; padding: .5rem .6rem; }
  .cd-num-ug { font-size: 1.1rem; }
  .cd-label-ug { font-size: .45rem; }
  .section-title-ug { font-size: 1.2rem; }
  .stat-num-ug { font-size: 1.05rem; }
  .stat-label-ug { font-size: .5rem; }
}

/* ============================================================
   REDUCED MOTION
   ============================================================ */
@media (prefers-reduced-motion: reduce) {
  *, *::before, *::after {
    animation-duration: .01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: .01ms !important;
    scroll-behavior: auto !important;
  }
}
</style>
</head>
<body class="ug-event-theme">

<?php include 'header.php'; ?>

<main class="site-main">

<!-- ============================================================
     SECTION: HOME
     ============================================================ -->
<section id="section-home" class="spa-section active" data-section="home">

  <div class="hero-ug">

    <div class="hero-date-ribbon-ug" aria-hidden="true">
      <div class="m">Save the Date</div>
      <div class="d">02–07</div>
      <div class="y">NOV 2026</div>
    </div>

    <div class="container">
      <div class="row align-items-center g-4">
        <div class="col-lg-7">

          <!-- Logo with ORGANIZER label -->
          <div class="hero-event-logo">
            <div class="ev-icon"><i class="fas fa-graduation-cap"></i></div>
            <div class="ev-text">
              <strong>Ugenya TVC</strong>
              <small>Organizer</small>
            </div>
          </div>

          <!-- Full organizer names -->
          <div class="hero-org-ug">
            <i class="fas fa-university"></i>
            <span class="org-role">Organized by</span>
            <span>Office of Research &amp; Innovations</span>
            <span class="org-sep">·</span>
            <span>Career Services</span>
            <span class="org-sep">·</span>
            <span>Dean's Office</span>
          </div>

          <div>
            <span class="hero-badge-ug">
              <i class="fas fa-star"></i>
              2<sup>nd</sup> – 7<sup>th</sup> November 2026
            </span>
          </div>

          <h1>Career, <span class="accent-yellow">Innovation</span><br>&amp; Cultural Week</h1>

          <div class="hero-slogan-ug">
            <i class="fas fa-quote-left"></i>
            <span>Shape Your Skills. <em>Ignite Innovation.</em> Celebrate Culture.</span>
            <i class="fas fa-quote-right"></i>
          </div>

          <p class="lead">
            Six days of career talks, hands-on skills, groundbreaking innovations and vibrant cultural celebrations — all at Ugenya Technical &amp; Vocational College.
          </p>

          <div class="hero-actions-ug">
            <a href="register.php" class="btn-ug-yellow"><span><i class="fas fa-user-plus me-1"></i>Register Now</span></a>
            <a href="javascript:void(0)" class="btn-ug-outline spa-jump" data-target="events"><i class="fas fa-calendar me-1"></i>View Events</a>
          </div>

          <div id="countdown" class="countdown-ug" data-target="<?= e(EVENT_START) ?>">
            <div class="cd-box-ug"><div class="cd-num-ug cd-days">--</div><div class="cd-label-ug">Days</div></div>
            <div class="cd-box-ug"><div class="cd-num-ug cd-hours">--</div><div class="cd-label-ug">Hours</div></div>
            <div class="cd-box-ug"><div class="cd-num-ug cd-minutes">--</div><div class="cd-label-ug">Minutes</div></div>
            <div class="cd-box-ug"><div class="cd-num-ug cd-seconds">--</div><div class="cd-label-ug">Seconds</div></div>
          </div>

        </div>
        <div class="col-lg-5 text-center d-none d-lg-block">
          <div class="hero-icon-ug"><i class="fas fa-graduation-cap"></i></div>
        </div>
      </div>
    </div>
  </div>

  <div class="stats-strip-ug">
    <div class="container">
      <div class="row g-2 g-md-3">
        <?php
        $statsStrip = [
            ['Events',       $stats['events'],       false],
            ['Participants', $stats['participants'], true],
            ['Innovations',  $stats['innovations'],  false],
            ['Career Talks', $stats['talks'],        true],
            ['Skills',       $stats['skills'],       false],
            ['Departments',  $stats['departments'],  true],
        ];
        foreach ($statsStrip as $s): ?>
          <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-ug">
              <div class="stat-num-ug <?= $s[2] ? 'yellow' : '' ?>"><?= number_format($s[1]) ?></div>
              <div class="stat-label-ug"><?= e($s[0]) ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <?php if ($announcements): ?>
  <div class="section-ug" style="padding-bottom:0;">
    <div class="container">
      <div class="row"><div class="col-lg-10 mx-auto">
        <?php foreach ($announcements as $a): ?>
          <div class="ann-ug <?= e($a['priority']) ?>">
            <div class="ann-title-ug">
              <?php if ($a['priority']==='urgent'): ?><i class="fas fa-exclamation-circle me-1"></i>
              <?php elseif ($a['priority']==='high'): ?><i class="fas fa-exclamation-triangle me-1"></i>
              <?php else: ?><i class="fas fa-bullhorn me-1"></i><?php endif; ?>
              <?= e($a['title']) ?>
            </div>
            <div class="ann-body-ug"><?= e($a['content']) ?></div>
          </div>
        <?php endforeach; ?>
      </div></div>
    </div>
  </div>
  <?php endif; ?>

  <div class="section-ug alt-bg">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">What to <span class="accent-yellow">Expect</span></h2>
        <p class="section-sub-ug">Everything you need to grow your career &amp; showcase your talent</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>
      <div class="row g-3 g-md-4">
        <?php
        $features = [
            ['fas fa-microphone', 'Career Talks',     'Industry experts share insights on careers, opportunities and trends.', 'green'],
            ['fas fa-lightbulb',  'Innovation Expo',  'Showcase groundbreaking projects and compete for exciting prizes.',     'yellow'],
            ['fas fa-tools',      'Skills Showcase',  'Hands-on workshops in tech, business, hospitality, fashion and more.',  'green'],
            ['fas fa-music',      'Cultural Night',   'Celebrate our heritage through music, dance, drama and fashion.',       'yellow'],
            ['fas fa-trophy',     'Competitions',     'Compete in sports, quizzes and skill challenges.',                     'green'],
            ['fas fa-handshake',  'Networking',       'Meet employers, mentors and alumni.',                                  'yellow'],
        ];
        foreach ($features as $f): ?>
          <div class="col-md-6 col-lg-4">
            <div class="feature-ug">
              <div class="feature-icon-ug <?= $f[3]==='yellow'?'yellow':'' ?>"><i class="<?= e($f[0]) ?>"></i></div>
              <h5><?= e($f[1]) ?></h5>
              <p><?= e($f[2]) ?></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="section-ug">
    <div class="container">
      <div class="cta-ug">
        <h2>Ready to be part of the week?</h2>
        <p>Register today and reserve your spot at the biggest career, innovation &amp; cultural event at Ugenya TVC.</p>
        <a href="register.php" class="btn-ug-yellow"><span><i class="fas fa-user-plus me-1"></i>Register Now</span></a>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     SECTION: EVENTS
     ============================================================ -->
<section id="section-events" class="spa-section" data-section="events">
  <div class="section-ug">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">Featured <span class="accent-yellow">Events</span></h2>
        <p class="section-sub-ug">Highlights you don't want to miss</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>
      <div class="row g-3 g-md-4">
        <?php foreach ($featured as $ev):
          $catClass = 'cat-' . ($ev['category_id'] ?? 1);
          $start = strtotime($ev['start_datetime']);
        ?>
          <div class="col-md-6 col-lg-4">
            <div class="event-ug">
              <div class="event-head-ug <?= $catClass ?>">
                <span class="event-date-chip-ug"><i class="far fa-calendar me-1"></i><?= date('M j', $start) ?></span>
                <i class="<?= e($ev['cat_icon'] ?? 'fas fa-calendar') ?> fa-2x mb-2"></i>
                <div style="font-size:.75rem;text-transform:uppercase;letter-spacing:1px;opacity:.9;">
                  <?= e($ev['cat_name'] ?? 'Event') ?>
                </div>
              </div>
              <div class="event-body-ug">
                <h5><?= e($ev['title']) ?></h5>
                <p class="small text-muted mb-2" style="font-size:.82rem;"><?= e(mb_strimwidth($ev['description'] ?? '', 0, 90, '…')) ?></p>
                <div class="event-meta-ug"><span><i class="fas fa-map-marker-alt"></i><?= e($ev['venue'] ?: 'TBD') ?></span></div>
                <div class="event-meta-ug"><span><i class="far fa-clock"></i><?= date('g:i A', $start) ?></span></div>
                <div class="mt-auto pt-3 d-flex justify-content-between align-items-center gap-2 flex-wrap">
                  <span class="badge-ug <?= $ev['status']=='upcoming'?'badge-ug-green':'badge-ug-yellow' ?>"><?= e($ev['status']) ?></span>
                  <a href="events.php?id=<?= (int)$ev['id'] ?>" class="btn btn-sm btn-ug-yellow" style="padding:.35rem .8rem;font-size:.75rem;">
                    <span>Details <i class="fas fa-arrow-right ms-1"></i></span>
                  </a>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="text-center mt-4">
        <a href="events.php" class="btn-ug-yellow"><span><i class="fas fa-calendar-check me-1"></i>View Full Events Page</span></a>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     SECTION: TALKS
     ============================================================ -->
<section id="section-talks" class="spa-section" data-section="talks">
  <div class="section-ug">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">Upcoming <span class="accent-yellow">Career Talks</span></h2>
        <p class="section-sub-ug">Learn from the best in the industry</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>
      <?php if ($talks): ?>
        <div class="row g-3 g-md-4">
          <?php foreach ($talks as $t): ?>
            <div class="col-md-6 col-lg-3">
              <div class="talk-ug">
                <div class="d-flex align-items-center gap-2 mb-3">
                  <div class="talk-avatar-ug"><i class="fas fa-user-tie"></i></div>
                  <div class="min-width-0">
                    <div class="fw-bold small text-truncate" style="color:var(--ug-green-dark);"><?= e($t['speaker_name']) ?></div>
                    <div class="text-muted text-truncate" style="font-size:.72rem;"><?= e($t['speaker_organization']) ?></div>
                  </div>
                </div>
                <h5 class="h6 fw-bold" style="color:var(--ug-green-dark);font-size:.9rem;line-height:1.3;"><?= e($t['title']) ?></h5>
                <div class="event-meta-ug"><span><i class="far fa-clock"></i><?= date('M j, g:i A', strtotime($t['talk_date'])) ?></span></div>
                <div class="event-meta-ug"><span><i class="fas fa-map-marker-alt"></i><?= e($t['venue'] ?: 'TBD') ?></span></div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="text-center text-muted">No upcoming talks scheduled yet.</p>
      <?php endif; ?>
      <div class="text-center mt-4">
        <a href="talks.php" class="btn-ug-yellow"><span><i class="fas fa-microphone me-1"></i>View All Talks</span></a>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     SECTION: INNOVATIONS
     ============================================================ -->
<section id="section-innovations" class="spa-section" data-section="innovations">
  <div class="section-ug alt-bg">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">Top <span class="accent-yellow">Innovations</span></h2>
        <p class="section-sub-ug">Student projects making waves</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>
      <?php if ($topInnovations): ?>
        <div class="row g-3 g-md-4">
          <?php foreach ($topInnovations as $i): ?>
            <div class="col-md-4">
              <div class="feature-ug">
                <div class="feature-icon-ug yellow"><i class="fas fa-lightbulb"></i></div>
                <h5><?= e($i['title']) ?></h5>
                <p><?= e(mb_strimwidth($i['description'] ?? '', 0, 100, '…')) ?></p>
                <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top gap-2">
                  <span class="badge-ug badge-ug-yellow"><i class="fas fa-thumbs-up"></i><?= (int)$i['votes'] ?></span>
                  <span class="badge-ug badge-ug-green"><?= e($i['status']) ?></span>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="text-center text-muted">No innovations yet.</p>
      <?php endif; ?>
      <div class="text-center mt-4">
        <a href="innovations.php" class="btn-ug-yellow"><span><i class="fas fa-lightbulb me-1"></i>Explore Innovations</span></a>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     SECTION: SKILLS
     ============================================================ -->
<section id="section-skills" class="spa-section" data-section="skills">
  <div class="section-ug">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">Skills <span class="accent-yellow">Showcase</span></h2>
        <p class="section-sub-ug">Hands-on workshops across all departments</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>
      <?php
      $skillPreview = db()->fetchAll("
          SELECT s.*, d.name AS dept_name
          FROM skills s
          LEFT JOIN departments d ON d.id = s.department_id
          ORDER BY s.id DESC LIMIT 6
      ");
      ?>
      <?php if ($skillPreview): ?>
        <div class="row g-3 g-md-4">
          <?php foreach ($skillPreview as $s): ?>
            <div class="col-md-6 col-lg-4">
              <div class="feature-ug">
                <div class="feature-icon-ug"><i class="fas fa-tools"></i></div>
                <h5><?= e($s['name']) ?></h5>
                <p><?= e(mb_strimwidth($s['description'] ?? '', 0, 90, '…')) ?></p>
                <div class="d-flex gap-2 mt-3 flex-wrap">
                  <span class="badge-ug badge-ug-green"><?= e($s['difficulty_level']) ?></span>
                  <span class="badge-ug badge-ug-yellow"><i class="far fa-clock"></i><?= (int)$s['duration_minutes'] ?> min</span>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="text-center text-muted">No skills yet.</p>
      <?php endif; ?>
      <div class="text-center mt-4">
        <a href="skills.php" class="btn-ug-yellow"><span><i class="fas fa-tools me-1"></i>View All Skills</span></a>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     SECTION: DEPARTMENTS
     ============================================================ -->
<section id="section-departments" class="spa-section" data-section="departments">
  <div class="section-ug alt-bg">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">Our <span class="accent-yellow">Departments</span></h2>
        <p class="section-sub-ug">Eight technical &amp; vocational departments</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>
      <?php if ($departmentsList): ?>
        <div class="row g-2 g-md-3">
          <?php foreach ($departmentsList as $d): ?>
            <div class="col-md-6 col-lg-3">
              <div class="dept-chip-ug">
                <div class="dept-icon-ug" style="background:<?= e($d['color_code'] ?: '#1B6B3A') ?>">
                  <i class="<?= e($d['icon'] ?: 'fas fa-building') ?>"></i>
                </div>
                <div class="min-width-0">
                  <div class="fw-bold small text-truncate" style="color:var(--ug-green-dark);"><?= e($d['name']) ?></div>
                  <div class="text-muted" style="font-size:.7rem;">
                    <i class="fas fa-user-friends me-1"></i><?= (int)$d['pc'] ?> participants
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="text-center text-muted">No departments listed.</p>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- ============================================================
     SECTION: SPONSORS
     ============================================================ -->
<section id="section-sponsors" class="spa-section" data-section="sponsors">
  <?php if ($sponsorsList): ?>
  <div class="section-ug sponsors-ug">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">
          <i class="fas fa-handshake me-2" style="color:var(--ug-yellow-dark);"></i>
          Our <span class="accent-yellow">Sponsors</span> &amp; Partners
        </h2>
        <p class="section-sub-ug">Organizations making the Career, Innovation &amp; Cultural Week possible</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>

      <div class="sponsor-kpis-ug">
        <div class="sponsor-kpi-ug"><div class="n"><?= count($sponsorsList) ?></div><div class="l">Sponsors</div></div>
        <div class="sponsor-kpi-ug"><div class="n"><?= money($totalPledged) ?></div><div class="l">Pledged</div></div>
        <div class="sponsor-kpi-ug"><div class="n"><?= money($totalReceived) ?></div><div class="l">Received</div></div>
        <div class="sponsor-kpi-ug"><div class="n"><?= count(array_filter($sponsorsByTier)) ?> tiers</div><div class="l">Categories</div></div>
      </div>

      <?php foreach ($sponsorsByTier as $tierKey => $list):
        if (empty($list)) continue;
        $meta = $sponsorTierMeta[$tierKey];
      ?>
        <div class="sponsor-tier-ug">
          <div class="sponsor-tier-head">
            <span class="badge" style="background:<?= e($meta['bg']) ?>;color:<?= e($meta['color']) ?>;">
              <i class="<?= e($meta['icon']) ?>"></i><?= e($meta['label']) ?> Sponsors
            </span>
            <span class="count"><?= count($list) ?> organization<?= count($list)===1?'':'s' ?></span>
          </div>
          <div class="row g-2 g-md-3">
            <?php foreach ($list as $sp): ?>
              <div class="col-6 col-md-6 col-lg-4">
                <div class="sponsor-card-ug">
                  <div class="sponsor-canvas-wrap-ug">
                    <canvas class="sponsor-canvas"
                            data-name="<?= e($sp['name']) ?>"
                            data-color="<?= e($meta['color']) ?>"
                            width="120" height="120"></canvas>
                  </div>
                  <div class="sc-name"><?= e($sp['name']) ?></div>
                  <?php if ($sp['contact_person'] || $sp['contact_email'] || $sp['website']): ?>
                    <div class="sc-contact">
                      <?php if ($sp['contact_person']): ?><div><i class="fas fa-user"></i><?= e($sp['contact_person']) ?></div><?php endif; ?>
                      <?php if ($sp['contact_email']): ?><div><i class="fas fa-envelope"></i><?= e($sp['contact_email']) ?></div><?php endif; ?>
                      <?php if ($sp['website']): ?>
                        <div><i class="fas fa-globe"></i>
                          <a href="<?= e($sp['website']) ?>" target="_blank" rel="noopener" style="color:var(--ug-green);text-decoration:none;">
                            <?= e(preg_replace('#^https?://#', '', $sp['website'])) ?>
                          </a>
                        </div>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                  <div class="sc-amount">
                    <div style="flex:1;text-align:left;">
                      <span>Pledged</span><strong><?= money($sp['amount_pledged']) ?></strong>
                    </div>
                    <div style="flex:1;text-align:right;">
                      <span>Received</span><strong style="color:var(--ug-yellow-dark);"><?= money($sp['amount_received']) ?></strong>
                    </div>
                  </div>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php else: ?>
    <div class="section-ug"><div class="container text-center text-muted"><p>No sponsors yet.</p></div></div>
  <?php endif; ?>
</section>

<!-- ============================================================
     SECTION: SCHEDULE
     ============================================================ -->
<section id="section-schedule" class="spa-section" data-section="schedule">
  <div class="section-ug">
    <div class="container">
      <div class="text-center mb-4 mb-md-5">
        <h2 class="section-title-ug">Event <span class="accent-yellow">Schedule</span></h2>
        <p class="section-sub-ug">Full 6-day programme &middot; 2<sup>nd</sup> – 7<sup>th</sup> November 2026</p>
        <div class="title-divider-ug mx-auto"></div>
      </div>

      <div class="row g-3 g-md-4">
        <?php foreach ($scheduleDays as $date => $items):
          $ts      = strtotime($date);
          $dayName = date('l', $ts);
          $dayNum  = date('d', $ts);
          $dayMon  = date('M', $ts);
        ?>
          <div class="col-lg-6">
            <div class="schedule-day-ug">
              <div class="schedule-day-head">
                <div class="schedule-day-date">
                  <div>
                    <div style="font-size:1.15rem"><?= $dayNum ?></div>
                    <div style="font-size:.6rem;text-transform:uppercase"><?= $dayMon ?></div>
                  </div>
                </div>
                <div class="min-width-0">
                  <div class="fw-bold" style="color:var(--ug-green-dark);font-size:.95rem;"><?= $dayName ?></div>
                  <div class="small text-muted" style="font-size:.72rem;"><?= count($items) ?> activit<?= count($items)===1?'y':'ies' ?></div>
                </div>
              </div>
              <?php if ($items): foreach ($items as $it): ?>
                <div class="schedule-item-ug">
                  <div class="schedule-item-time" style="color:<?= e($it['color_code']) ?>;">
                    <?= date('g:i A', strtotime($it['start_datetime'])) ?>
                  </div>
                  <div class="flex-grow-1 min-width-0">
                    <div class="fw-semibold" style="font-size:.85rem;color:var(--ug-green-dark);line-height:1.3;"><?= e($it['title']) ?></div>
                    <div class="text-muted" style="font-size:.7rem;">
                      <i class="fas fa-map-marker-alt me-1"></i><?= e($it['venue'] ?: 'TBD') ?>
                    </div>
                  </div>
                </div>
              <?php endforeach; else: ?>
                <p class="text-muted small mb-0">No activities scheduled.</p>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="text-center mt-4">
        <a href="schedule.php" class="btn-ug-yellow"><span><i class="fas fa-clock me-1"></i>View Full Schedule Page</span></a>
      </div>
    </div>
  </div>
</section>

</main>

<?php include 'footer.php'; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
/* ============================================================
   SPA NAVIGATION
   ============================================================ */
(function () {
    const sections = document.querySelectorAll('.spa-section');
    const navLinks = document.querySelectorAll('.nav-spa-link');

    function showSection(slug, pushState) {
        sections.forEach(s => s.classList.remove('active'));
        const target = document.querySelector('.spa-section[data-section="' + slug + '"]');
        if (target) {
            target.classList.add('active');
            navLinks.forEach(a => a.classList.toggle('active', a.dataset.section === slug));
            if (pushState) history.replaceState(null, '', '#' + slug);
            setTimeout(() => {
                const headerOffset = 80;
                const top = target.getBoundingClientRect().top + window.scrollY - headerOffset;
                window.scrollTo({ top, behavior: 'smooth' });
            }, 60);
        }
    }

    navLinks.forEach(a => {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            showSection(this.dataset.section, true);
        });
    });

    document.querySelectorAll('.spa-jump').forEach(a => {
        a.addEventListener('click', function (e) {
            e.preventDefault();
            showSection(this.dataset.target, true);
        });
    });

    const hash = (location.hash || '').replace('#', '');
    if (hash && document.querySelector('.spa-section[data-section="' + hash + '"]')) {
        showSection(hash, false);
    } else {
        showSection('home', false);
    }

    window.addEventListener('hashchange', function () {
        const h = (location.hash || '#home').replace('#', '');
        if (document.querySelector('.spa-section[data-section="' + h + '"]')) {
            showSection(h, false);
        }
    });

    window.spaShowSection = showSection;
})();

/* ============================================================
   COUNTDOWN
   ============================================================ */
(function () {
    const el = document.getElementById('countdown');
    if (!el) return;
    const target = new Date(el.dataset.target.replace(' ', 'T')).getTime();
    if (isNaN(target)) return;

    const dE = el.querySelector('.cd-days');
    const hE = el.querySelector('.cd-hours');
    const mE = el.querySelector('.cd-minutes');
    const sE = el.querySelector('.cd-seconds');
    const pad = n => String(n).padStart(2, '0');

    function tick() {
        const diff = target - Date.now();
        if (diff <= 0) {
            el.innerHTML = '<div class="w-100 text-center" style="color:var(--ug-yellow);font-weight:800;font-size:1.1rem;">🎉 Event is LIVE</div>';
            return;
        }
        if (dE) dE.textContent = pad(Math.floor(diff / 86400000));
        if (hE) hE.textContent = pad(Math.floor((diff % 86400000) / 3600000));
        if (mE) mE.textContent = pad(Math.floor((diff % 3600000) / 60000));
        if (sE) sE.textContent = pad(Math.floor((diff % 60000) / 1000));
    }
    tick(); setInterval(tick, 1000);
})();

/* ============================================================
   SPONSOR CANVAS LOGOS
   ============================================================ */
(function () {
    const canvases = document.querySelectorAll('.sponsor-canvas');
    if (!canvases.length) return;

    function shade(hex, percent) {
        let c = hex.replace('#', '');
        if (c.length === 3) c = c.split('').map(x => x + x).join('');
        const num = parseInt(c, 16);
        let r = (num >> 16) & 0xff;
        let g = (num >> 8)  & 0xff;
        let b = num         & 0xff;
        const t = percent < 0 ? 0 : 255;
        const p = Math.abs(percent) / 100;
        r = Math.round((t - r) * p + r);
        g = Math.round((t - g) * p + g);
        b = Math.round((t - b) * p + b);
        return '#' + [r, g, b].map(x => x.toString(16).padStart(2, '0')).join('');
    }

    canvases.forEach(canvas => {
        const ctx  = canvas.getContext('2d');
        const name = (canvas.dataset.name || 'Sponsor').trim();
        const base = canvas.dataset.color || '#1B6B3A';
        const W = canvas.width, H = canvas.height;
        const cx = W/2, cy = H/2;
        const radius = Math.min(W,H)/2 - 6;

        const seed = Array.from(name).reduce((a,ch) => a + ch.charCodeAt(0), 0);
        const shift = (seed % 40) - 20;

        const bg = ctx.createLinearGradient(0, 0, W, H);
        bg.addColorStop(0, base);
        bg.addColorStop(1, shade(base, -25));

        ctx.save();
        ctx.shadowColor = base;
        ctx.shadowBlur = 14;
        ctx.beginPath();
        ctx.arc(cx, cy, radius, 0, Math.PI*2);
        ctx.fillStyle = bg;
        ctx.fill();
        ctx.restore();

        ctx.beginPath();
        ctx.arc(cx, cy, radius - 5, 0, Math.PI*2);
        ctx.fillStyle = '#fff';
        ctx.fill();

        ctx.beginPath();
        ctx.arc(cx, cy, radius - 2, -Math.PI*0.9, -Math.PI*0.1);
        ctx.strokeStyle = '#F2C200';
        ctx.lineWidth = 3;
        ctx.lineCap = 'round';
        ctx.stroke();

        const words = name.split(/\s+/).filter(Boolean);
        let initials = words.slice(0,2).map(w => w[0]).join('').toUpperCase();
        if (!initials) initials = (name[0] || 'S').toUpperCase();

        const fs = initials.length > 1 ? Math.round(W*0.42) : Math.round(W*0.55);
        ctx.font = `800 ${fs}px 'Segoe UI', system-ui, sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = shade(base, shift);
        ctx.fillText(initials, cx, cy + 2);

        ctx.beginPath();
        ctx.arc(cx + radius*0.55, cy + radius*0.55, 4, 0, Math.PI*2);
        ctx.fillStyle = '#F2C200';
        ctx.fill();
    });
})();

/* ============================================================
   THEME WELCOME POPUP
   ============================================================ */
(function () {
    try {
        if (sessionStorage.getItem('ug_theme_shown') === '1') return;
        sessionStorage.setItem('ug_theme_shown', '1');
    } catch (e) {
        return;
    }

    setTimeout(function () {
        Swal.fire({
            title: '<span style="color:#0F4D28;">Welcome to Ugenya TVC Career Week 2026</span>',
            html: `
                <div style="text-align:left;">
                    <div style="background:linear-gradient(135deg,#1B6B3A,#0F4D28);color:#fff;padding:.75rem .9rem;border-radius:12px;margin-bottom:.85rem;">
                        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:1.5px;color:#F2C200;font-weight:800;margin-bottom:.15rem;">
                            <i class="fas fa-quote-left me-1"></i>Our Theme
                        </div>
                        <div style="font-weight:800;font-size:.95rem;line-height:1.35;">
                            Shape Your Skills. <span style="color:#F2C200;">Ignite Innovation.</span> Celebrate Culture.
                        </div>
                    </div>

                    <div style="background:#F1FAF4;border-left:3px solid #1B6B3A;padding:.6rem .8rem;border-radius:10px;margin-bottom:.85rem;">
                        <div style="font-size:.68rem;text-transform:uppercase;letter-spacing:1.2px;color:#1B6B3A;font-weight:800;margin-bottom:.25rem;">
                            <i class="fas fa-university me-1"></i>Organized by
                        </div>
                        <div style="font-size:.82rem;color:#0F4D28;line-height:1.5;font-weight:600;">
                            Office of Research &amp; Innovations · Career Services · Dean's Office
                        </div>
                    </div>

                    <p style="color:#4B5A50;font-size:.85rem;line-height:1.6;margin-bottom:.85rem;">
                        Six transformative days designed to prepare you for the future of work and celebrate our vibrant heritage.
                    </p>

                    <ul style="list-style:none;padding:0;margin:0 0 .75rem;display:grid;gap:.45rem;">
                        <li style="display:flex;gap:.55rem;padding:.55rem .7rem;border-radius:10px;background:#E8F5EC;border-left:3px solid #1B6B3A;font-size:.78rem;color:#0F4D28;line-height:1.45;">
                            <i class="fas fa-microphone" style="color:#1B6B3A;margin-top:2px;"></i>
                            <span><strong>Career Readiness</strong> — Learn from industry leaders and professionals.</span>
                        </li>
                        <li style="display:flex;gap:.55rem;padding:.55rem .7rem;border-radius:10px;background:#FFF9E0;border-left:3px solid #C99A00;font-size:.78rem;color:#0F4D28;line-height:1.45;">
                            <i class="fas fa-lightbulb" style="color:#C99A00;margin-top:2px;"></i>
                            <span><strong>Innovation Mindset</strong> — Showcase ideas and win prizes.</span>
                        </li>
                        <li style="display:flex;gap:.55rem;padding:.55rem .7rem;border-radius:10px;background:#E8F5EC;border-left:3px solid #1B6B3A;font-size:.78rem;color:#0F4D28;line-height:1.45;">
                            <i class="fas fa-tools" style="color:#1B6B3A;margin-top:2px;"></i>
                            <span><strong>Practical Skills</strong> — Hands-on workshops for real careers.</span>
                        </li>
                        <li style="display:flex;gap:.55rem;padding:.55rem .7rem;border-radius:10px;background:#FFF9E0;border-left:3px solid #C99A00;font-size:.78rem;color:#0F4D28;line-height:1.45;">
                            <i class="fas fa-music" style="color:#C99A00;margin-top:2px;"></i>
                            <span><strong>Cultural Pride</strong> — Music, dance, drama and fashion.</span>
                        </li>
                        <li style="display:flex;gap:.55rem;padding:.55rem .7rem;border-radius:10px;background:#E8F5EC;border-left:3px solid #1B6B3A;font-size:.78rem;color:#0F4D28;line-height:1.45;">
                            <i class="fas fa-award" style="color:#1B6B3A;margin-top:2px;"></i>
                            <span><strong>Recognition</strong> — Earn certificates and stand out.</span>
                        </li>
                    </ul>

                    <div style="text-align:center;font-size:.75rem;color:#7A857E;font-style:italic;">
                        <i class="fas fa-graduation-cap me-1"></i>
                        2<sup>nd</sup> – 7<sup>th</sup> November 2026 · Ugenya TVC
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-user-plus me-1"></i>Register Now',
            cancelButtonText: '<i class="fas fa-compass me-1"></i>Explore First',
            confirmButtonColor: '#1B6B3A',
            cancelButtonColor: '#C99A00',
            background: '#fff',
            width: '540px',
            padding: '1.25rem',
            buttonsStyling: true,
            reverseButtons: false,
            allowOutsideClick: false,
            allowEscapeKey: true,
            showCloseButton: false,
            focusConfirm: false,
            customClass: {
                title: 'ug-popup-title',
                htmlContainer: 'ug-popup-body',
                confirmButton: 'ug-popup-confirm',
                cancelButton: 'ug-popup-cancel',
                actions: 'ug-popup-actions'
            }
        }).then(function (result) {
            if (result.isConfirmed) {
                window.location.href = 'register.php';
            }
        });
    }, 1200);
})();

/* ============================================================
   REMINDER POPUP
   ============================================================ */
<?php if ($urgentReminder):
    $hoursUntil = (int)round((strtotime($urgentReminder['start_datetime']) - time()) / 3600);
    $kindLabel  = $urgentReminder['kind'] === 'talk' ? 'Career Talk' : 'Event';
?>
setTimeout(function () {
    if (Swal.isVisible()) return;

    Swal.fire({
        title: '⏰ Reminder',
        html: `
          <div style="text-align:left;padding:.4rem 0;">
            <div style="font-weight:700;color:#0F4D28;font-size:1rem;margin-bottom:.6rem;line-height:1.4;">
              <?= addslashes(e($urgentReminder['title'])) ?>
            </div>
            <div style="color:#5A6B60;font-size:.85rem;line-height:1.7;">
              <div style="margin-bottom:.3rem;">
                <i class="far fa-clock me-2" style="color:#C99A00;width:16px;"></i>
                Starts in <strong><?= $hoursUntil ?> hour<?= $hoursUntil === 1 ? '' : 's' ?></strong>
              </div>
              <div style="margin-bottom:.3rem;">
                <i class="fas fa-map-marker-alt me-2" style="color:#C99A00;width:16px;"></i>
                <?= addslashes(e($urgentReminder['venue'] ?: 'TBD')) ?>
              </div>
              <div>
                <i class="fas fa-tag me-2" style="color:#C99A00;width:16px;"></i>
                <?= $kindLabel ?>
              </div>
            </div>
          </div>
        `,
        icon: 'info',
        iconColor: '#C99A00',
        confirmButtonText: 'Got it!',
        confirmButtonColor: '#1B6B3A',
        timer: 12000,
        timerProgressBar: true,
        width: '92%',
        allowOutsideClick: false,
        allowEscapeKey: true
    });
}, 30000);
<?php endif; ?>
</script>

<style>
/* SweetAlert theme popup overrides */
.swal2-popup {
  border-radius: 20px !important;
  border-top: 5px solid #F2C200 !important;
  box-shadow: 0 30px 80px rgba(27,107,58,.3) !important;
}
.ug-popup-title {
  font-size: 1.05rem !important;
  font-weight: 800 !important;
  padding: 0 0 .75rem !important;
  border-bottom: 1px solid #E8F5EC !important;
  margin-bottom: 1rem !important;
}
.ug-popup-body {
  padding: 0 !important;
  font-size: .88rem !important;
}
.ug-popup-actions {
  width: 100%;
  gap: .5rem;
  margin-top: 1rem !important;
}
.ug-popup-confirm,
.ug-popup-cancel {
  border-radius: 12px !important;
  font-weight: 700 !important;
  font-size: .88rem !important;
  padding: .7rem 1.25rem !important;
  min-height: 44px;
  flex: 1;
  max-width: 50%;
}

@media (max-width: 480px) {
  .swal2-popup {
    width: 92% !important;
    padding: 1rem !important;
  }
  .ug-popup-actions {
    flex-direction: column-reverse !important;
  }
  .ug-popup-confirm,
  .ug-popup-cancel {
    width: 100% !important;
    max-width: 100% !important;
    margin: 0 !important;
  }
}
</style>

</body>
</html>