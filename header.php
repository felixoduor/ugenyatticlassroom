<?php
require_once __DIR__ . '/functions.php';
$user = current_user();
$pageTitle = $pageTitle ?? SITE_NAME;

/* Time-aware greeting for dropdown */
$hour = (int)date('G');
if ($hour < 12)     $greetTime = 'Good morning';
elseif ($hour < 17) $greetTime = 'Good afternoon';
else                $greetTime = 'Good evening';

/* Unread notifications count */
$unreadNotifs = 0;
if ($user) {
    try {
        $unreadNotifs = (int)(db()->fetchOne(
            "SELECT COUNT(*) c FROM notifications WHERE user_id = ? AND is_read = 0",
            [$user['id']])['c'] ?? 0);
    } catch (Throwable $e) {
        $unreadNotifs = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#1B6B3A">
<title><?= e($pageTitle) ?> — <?= e(SITE_NAME) ?></title>

<link rel="preconnect" href="https://cdnjs.cloudflare.com">
<link rel="preconnect" href="https://cdn.jsdelivr.net">

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="style.css">

<style>
/* ============================================================
   UGENYA TVC NAVBAR — GREEN + YELLOW + LOGO IMAGE
   ============================================================ */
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
}

/* ============ GLOBAL RESET ============ */
*, *::before, *::after { box-sizing: border-box; }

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
  max-width: 100vw;
  position: relative;
}

img, canvas, video, svg {
  max-width: 100%;
  height: auto;
}

/* ============ NAVBAR ============ */
.site-navbar {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  box-shadow: 0 6px 30px rgba(27,107,58,.3);
  padding: .55rem 0;
  border-bottom: 4px solid var(--ug-yellow);
  backdrop-filter: saturate(180%) blur(12px);
  -webkit-backdrop-filter: saturate(180%) blur(12px);
  width: 100%;
  max-width: 100vw;
}

/* Brand wrapper */
.navbar-brand {
  display: flex;
  align-items: center;
  gap: .65rem;
  padding: 0;
  margin: 0;
  text-decoration: none;
  max-width: calc(100% - 60px);
  min-width: 0;
}

/* ---- LOGO IMAGE ---- */
.brand-img {
  width: 46px;
  height: 46px;
  border-radius: 14px;
  object-fit: cover;
  background: #fff;
  border: 2px solid rgba(242,194,0,.65);
  box-shadow:
    0 8px 20px rgba(242,194,0,.4),
    inset 0 1px 0 rgba(255,255,255,.4);
  transition: transform .3s ease;
  flex-shrink: 0;
  display: block;
}
.brand-img:hover {
  transform: rotate(-4deg) scale(1.06);
}

/* Fallback if image fails to load */
.brand-img[data-failed] {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
}

/* Brand text */
.brand-text {
  display: flex;
  flex-direction: column;
  justify-content: center;
  line-height: 1.15;
  min-width: 0;
}
.brand-title {
  font-weight: 800;
  font-size: 1.05rem;
  line-height: 1;
  letter-spacing: .3px;
  color: #fff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.brand-sub {
  font-size: .68rem;
  color: var(--ug-yellow);
  letter-spacing: .8px;
  text-transform: uppercase;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ---- NAV LINKS ---- */
.navbar .nav-link {
  color: rgba(255,255,255,.92) !important;
  font-weight: 500;
  font-size: .93rem;
  border-radius: 10px;
  padding: .5rem .9rem !important;
  transition: all .25s ease;
  position: relative;
}
.navbar .nav-link:hover {
  background: rgba(242,194,0,.18);
  color: var(--ug-yellow) !important;
  transform: translateY(-1px);
}
.navbar .nav-link::after {
  content: '';
  position: absolute;
  left: 50%; bottom: 2px;
  width: 0; height: 2px;
  background: var(--ug-yellow);
  border-radius: 2px;
  transform: translateX(-50%);
  transition: width .25s ease;
}
.navbar .nav-link:hover::after { width: 45%; }
.navbar .nav-link.active {
  background: rgba(242,194,0,.22);
  color: var(--ug-yellow) !important;
}
.navbar .nav-link.active::after { width: 45%; }

/* ---- AVATAR ---- */
.avatar-sm {
  width: 32px; height: 32px;
  border-radius: 50%;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: 2px solid rgba(255,255,255,.3);
  display: grid; place-items: center;
  font-size: .85rem;
  font-weight: 700;
  flex-shrink: 0;
}

/* ---- NOTIFICATION BELL ---- */
.nav-bell {
  position: relative;
  width: 38px; height: 38px;
  border-radius: 12px;
  background: rgba(255,255,255,.1);
  border: 1px solid rgba(242,194,0,.3);
  color: var(--ug-yellow);
  display: grid; place-items: center;
  transition: all .25s ease;
  text-decoration: none;
}
.nav-bell:hover {
  background: var(--ug-yellow);
  color: var(--ug-green-deep);
  transform: translateY(-2px);
}
.nav-bell-badge {
  position: absolute;
  top: -4px; right: -4px;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 50px;
  background: #C0392B;
  color: #fff;
  font-size: .6rem;
  font-weight: 800;
  display: grid; place-items: center;
  border: 2px solid var(--ug-green-dark);
  line-height: 1;
}

/* ---- YELLOW BUTTON ---- */
.btn-ug-yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep) !important;
  border: none;
  border-radius: 12px;
  padding: .55rem 1.15rem;
  font-weight: 700;
  font-size: .9rem;
  box-shadow: 0 6px 18px rgba(242,194,0,.4);
  transition: all .25s ease;
  text-decoration: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: .4rem;
  min-height: 42px;
  white-space: nowrap;
}
.btn-ug-yellow:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 24px rgba(242,194,0,.6);
  color: var(--ug-green-deep);
}

/* ---- DROPDOWN MENU ---- */
.navbar .dropdown-menu {
  border: none;
  border-top: 4px solid var(--ug-yellow);
  border-radius: 14px;
  box-shadow: 0 20px 50px rgba(0,0,0,.22);
  padding: .5rem;
  min-width: 260px;
  max-width: calc(100vw - 24px);
  margin-top: .6rem;
  animation: dropdownIn .2s ease;
  right: 0;
  left: auto;
}
@keyframes dropdownIn {
  from { opacity: 0; transform: translateY(-8px); }
  to   { opacity: 1; transform: translateY(0); }
}
.navbar .dropdown-item {
  border-radius: 10px;
  padding: .55rem .85rem;
  font-size: .9rem;
  font-weight: 500;
  color: var(--ug-green-dark);
  transition: all .2s ease;
  display: flex;
  align-items: center;
  gap: .5rem;
  white-space: normal;
}
.navbar .dropdown-item i {
  width: 18px;
  text-align: center;
  color: var(--ug-green);
  transition: color .2s ease;
  flex-shrink: 0;
}
.navbar .dropdown-item:hover {
  background: var(--ug-green-soft);
  color: var(--ug-green-dark);
}
.navbar .dropdown-item:hover i {
  color: var(--ug-yellow-dark);
}

/* Welcome block */
.dropdown-welcome {
  padding: .75rem .85rem;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  border-radius: 12px;
  color: #fff;
  margin-bottom: .4rem;
}
.dropdown-welcome .greeting {
  font-size: .68rem;
  color: var(--ug-yellow);
  text-transform: uppercase;
  letter-spacing: 1px;
  font-weight: 700;
  margin-bottom: .2rem;
}
.dropdown-welcome .name {
  font-weight: 800;
  font-size: .95rem;
  line-height: 1.2;
  word-wrap: break-word;
}
.dropdown-welcome .role {
  display: inline-block;
  margin-top: .35rem;
  padding: .15rem .55rem;
  border-radius: 50px;
  background: rgba(242,194,0,.25);
  color: var(--ug-yellow);
  font-size: .62rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .5px;
}

.dropdown-header {
  color: var(--ug-yellow-dark) !important;
  font-size: .68rem !important;
  text-transform: uppercase;
  letter-spacing: 1px;
  font-weight: 800 !important;
  padding: .5rem .85rem .3rem !important;
  display: flex;
  align-items: center;
  gap: .4rem;
}
.dropdown-header i { color: var(--ug-yellow-dark); }

.dropdown-divider {
  margin: .35rem 0;
  border-color: var(--ug-green-soft);
}

.dropdown-item.text-danger { color: #C0392B !important; }
.dropdown-item.text-danger i { color: #C0392B !important; }
.dropdown-item.text-danger:hover { background: #FEF2F2; }

/* ---- TOGGLER ---- */
.navbar-toggler {
  border: 1.5px solid rgba(242,194,0,.5);
  padding: .35rem .55rem;
  border-radius: 10px;
}
.navbar-toggler:focus {
  box-shadow: 0 0 0 3px rgba(242,194,0,.3);
}
.navbar-toggler-icon {
  background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 30 30'%3e%3cpath stroke='%23F2C200' stroke-linecap='round' stroke-miterlimit='10' stroke-width='2.4' d='M4 7h22M4 15h22M4 23h22'/%3e%3c/svg%3e");
}

/* ============================================================
   MOBILE — TABLET ≤ 991px
   ============================================================ */
@media (max-width: 991px) {
  .site-navbar { padding: .5rem 0; }

  .navbar-collapse {
    margin-top: .85rem;
    padding-top: .85rem;
    border-top: 1px solid rgba(242,194,0,.25);
    max-height: calc(100vh - 100px);
    overflow-y: auto;
    -webkit-overflow-scrolling: touch;
  }

  .navbar-nav { padding-bottom: .5rem; }

  .navbar-nav .nav-link {
    padding: .7rem .9rem !important;
    border-radius: 10px;
    font-size: .95rem;
  }
  .navbar-nav .nav-link:hover,
  .navbar-nav .nav-link.active {
    background: rgba(242,194,0,.2);
  }

  .btn-ug-yellow {
    width: 100%;
    justify-content: center;
    margin-top: .5rem;
    padding: .7rem 1rem;
  }

  .navbar-nav .nav-item:last-child { margin-bottom: .5rem; }

  /* Logo slightly smaller */
  .brand-img {
    width: 40px;
    height: 40px;
    border-radius: 12px;
  }
  .brand-title { font-size: .95rem; }
  .brand-sub   { font-size: .6rem; letter-spacing: .5px; }

  .avatar-sm {
    width: 36px; height: 36px;
    font-size: .9rem;
  }

  /* Dropdown full width on tablet */
  .navbar .dropdown-menu {
    min-width: 0;
    width: 100%;
    max-width: 100%;
    border-radius: 12px;
    margin-top: .25rem;
  }

  /* Bell moves inline */
  .nav-bell {
    width: 42px;
    height: 42px;
    margin: 0;
  }
}

/* ============================================================
   MOBILE — SMALL PHONE ≤ 576px
   ============================================================ */
@media (max-width: 576px) {
  .site-navbar { padding: .45rem 0; border-bottom-width: 3px; }

  .navbar-brand { gap: .55rem; }

  .brand-img {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    border-width: 1.5px;
  }
  .brand-title { font-size: .88rem; letter-spacing: 0; }
  .brand-sub   { font-size: .55rem; letter-spacing: .4px; }

  .navbar-toggler {
    padding: .3rem .45rem;
    border-radius: 9px;
  }
  .navbar-toggler-icon {
    width: 1.2em;
    height: 1.2em;
  }
}

/* ============================================================
   MOBILE — EXTRA SMALL ≤ 400px
   ============================================================ */
@media (max-width: 400px) {
  .brand-img {
    width: 34px;
    height: 34px;
    border-radius: 9px;
  }
  .brand-title { font-size: .82rem; }
  .brand-sub   { font-size: .5rem; }

  .navbar .nav-link {
    font-size: .9rem;
    padding: .65rem .8rem !important;
  }

  .dropdown-welcome { padding: .65rem .75rem; }
  .dropdown-welcome .name { font-size: .9rem; }
}

/* ============================================================
   SAFE AREA (iPhone notch)
   ============================================================ */
@supports (padding: max(0px)) {
  .site-navbar {
    padding-left: max(0px, env(safe-area-inset-left));
    padding-right: max(0px, env(safe-area-inset-right));
  }
}
</style>
</head>
<body>

<!-- ============================================================
     NAVBAR
     ============================================================ -->
<nav class="navbar navbar-expand-lg navbar-dark site-navbar sticky-top">
  <div class="container-fluid px-3 px-md-4">

    <!-- BRAND with logo image -->
    <a class="navbar-brand" href="index.php">
      <img src="utvc.jpg"
           alt="Ugenya TVC Logo"
           class="brand-img"
           onerror="this.onerror=null;this.dataset.failed='1';this.style.display='none';this.insertAdjacentHTML('afterend','<div class=&quot;brand-img&quot; data-failed=&quot;1&quot; style=&quot;display:grid;place-items:center;font-weight:800;color:#0A331B;font-size:1.2rem&quot;>U</div>');">
      <div class="brand-text">
        <div class="brand-title">Ugenya TVC</div>
        <div class="brand-sub">Career · Innovation · Culture</div>
      </div>
    </a>

    <!-- TOGGLER -->
    <button class="navbar-toggler" type="button"
            data-bs-toggle="collapse" data-bs-target="#navMain"
            aria-controls="navMain" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>

    <!-- NAV CONTENT -->
    <div class="collapse navbar-collapse" id="navMain">
      <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-1">

        <?php
        $current = basename($_SERVER['PHP_SELF']);
        $links = [
            ['index.php',       'fas fa-home',        'Home'],
            ['events.php',      'fas fa-calendar',    'Events'],
            ['talks.php',       'fas fa-microphone',  'Talks'],
            ['innovations.php', 'fas fa-lightbulb',   'Innovations'],
            ['skills.php',      'fas fa-tools',       'Skills'],
            ['schedule.php',    'fas fa-clock',       'Schedule'],
        ];
        foreach ($links as $l):
            $isActive = $current === $l[0];
        ?>
          <li class="nav-item">
            <a class="nav-link <?= $isActive ? 'active' : '' ?>" href="<?= $l[0] ?>">
              <i class="<?= $l[1] ?> me-1"></i><?= $l[2] ?>
            </a>
          </li>
        <?php endforeach; ?>

        <?php if ($user): ?>

          <!-- BELL (desktop only) -->
          <li class="nav-item d-none d-lg-flex me-2">
            <a href="notifications.php" class="nav-bell" title="Notifications">
              <i class="fas fa-bell"></i>
              <?php if ($unreadNotifs > 0): ?>
                <span class="nav-bell-badge"><?= $unreadNotifs > 99 ? '99+' : $unreadNotifs ?></span>
              <?php endif; ?>
            </a>
          </li>

          <!-- USER DROPDOWN -->
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle d-flex align-items-center gap-2"
               href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
              <span class="avatar-sm">
                <?= strtoupper(substr($user['full_name'] ?: 'U', 0, 1)) ?>
              </span>
              <span class="d-none d-lg-inline"><?= e(explode(' ', $user['full_name'])[0]) ?></span>
            </a>

            <ul class="dropdown-menu dropdown-menu-end shadow">

              <li>
                <div class="dropdown-welcome">
                  <div class="greeting"><?= $greetTime ?></div>
                  <div class="name"><?= e($user['full_name']) ?></div>
                  <span class="role"><?= e($user['role']) ?></span>
                </div>
              </li>

              <li>
                <a class="dropdown-item" href="dashboard.php">
                  <i class="fas fa-gauge"></i>Dashboard
                </a>
              </li>

              <li>
                <a class="dropdown-item d-lg-none" href="notifications.php">
                  <i class="fas fa-bell"></i>Notifications
                  <?php if ($unreadNotifs > 0): ?>
                    <span class="badge bg-danger ms-auto"><?= $unreadNotifs ?></span>
                  <?php endif; ?>
                </a>
              </li>

              <li>
                <a class="dropdown-item" href="participants.php">
                  <i class="fas fa-user-circle"></i>My Profile
                </a>
              </li>

              <?php if (is_admin()): ?>
                <li><hr class="dropdown-divider"></li>
                <li><h6 class="dropdown-header"><i class="fas fa-shield-halved"></i>Admin Panel</h6></li>
                <li>
                  <a class="dropdown-item" href="admin.php">
                    <i class="fas fa-gauge-high"></i>Admin Center
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="budget.php">
                    <i class="fas fa-coins"></i>Budget
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="committee.php">
                    <i class="fas fa-users-gear"></i>Committee
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="reports.php">
                    <i class="fas fa-chart-line"></i>Reports
                  </a>
                </li>
                <li>
                  <a class="dropdown-item" href="settings.php">
                    <i class="fas fa-cog"></i>Settings
                  </a>
                </li>
              <?php endif; ?>

              <li><hr class="dropdown-divider"></li>

              <li>
                <a class="dropdown-item text-danger" href="logout.php">
                  <i class="fas fa-sign-out-alt"></i>Logout
                </a>
              </li>

            </ul>
          </li>

        <?php else: ?>

          <li class="nav-item">
            <a class="nav-link" href="register.php">
              <i class="fas fa-user-plus me-1"></i>Register
            </a>
          </li>
          <li class="nav-item w-100 w-lg-auto">
            <a class="btn-ug-yellow ms-lg-2" href="login.php">
              <i class="fas fa-sign-in-alt"></i>Login
            </a>
          </li>

        <?php endif; ?>

      </ul>
    </div>
  </div>
</nav>

<main class="site-main">