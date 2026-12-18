<?php
require_once __DIR__ . '/functions.php';
if (is_logged_in()) redirect('dashboard.php');
$pageTitle = 'Login';
$error = '';

if (is_post()) {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'Invalid session. Please try again.';
    } else {
        $username = sanitize($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);

        if ($username === '' || $password === '') {
            $error = 'Please fill in all fields.';
        } else {
            $r = login_user($username, $password);
            if ($r['ok']) {
                // Remember me cookie (30 days)
                if ($remember) {
                    setcookie('ug_remember_user', $username, [
                        'expires'  => time() + (86400 * 30),
                        'path'     => '/',
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                } else {
                    setcookie('ug_remember_user', '', time() - 3600, '/');
                }

                log_activity('login', 'User logged in');
                flash('success', 'Welcome back, ' . $r['user']['full_name'] . '!');
                redirect('dashboard.php');
            } else {
                $error = $r['msg'];
            }
        }
    }
}

/* Pre-fill username from cookie */
$prefillUser = $_POST['username'] ?? ($_COOKIE['ug_remember_user'] ?? '');

/* Time-aware greeting */
$hour = (int)date('G');
if ($hour < 12)     $greeting = 'Good morning';
elseif ($hour < 17) $greeting = 'Good afternoon';
else                $greeting = 'Good evening';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Login — <?= e(SITE_NAME) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="style.css">
<style>
/* ============================================================
   UGENYA TVC — GREEN + YELLOW LOGIN THEME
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

  --primary:         var(--ug-green);
  --primary-dark:    var(--ug-green-dark);
  --accent:          var(--ug-yellow);
  --accent-2:        var(--ug-yellow-dark);
}

body {
  background:
    radial-gradient(900px 600px at 20% 15%, rgba(242,194,0,.2), transparent 55%),
    radial-gradient(800px 600px at 80% 85%, rgba(27,107,58,.32), transparent 55%),
    linear-gradient(135deg, #0A331B, #0F4D28 45%, #1B6B3A 80%, #2E8B57);
  min-height: 100vh;
  overflow-x: hidden;
}

/* Starfield twinkle */
body::before {
  content: '';
  position: fixed; inset: 0;
  background-image:
    radial-gradient(2px 2px at 15% 20%, rgba(242,194,0,.6), transparent),
    radial-gradient(1px 1px at 65% 55%, rgba(255,255,255,.4), transparent),
    radial-gradient(1.5px 1.5px at 40% 80%, rgba(242,194,0,.5), transparent),
    radial-gradient(1px 1px at 90% 35%, rgba(255,255,255,.35), transparent),
    radial-gradient(1px 1px at 25% 70%, rgba(242,194,0,.4), transparent);
  animation: twinkle 8s ease-in-out infinite alternate;
  pointer-events: none;
  z-index: 0;
}
@keyframes twinkle {
  0% { opacity: .35; }
  100% { opacity: .85; }
}

.auth-wrap {
  min-height: 100vh;
  display: grid;
  place-items: center;
  padding: 2rem 1rem;
  position: relative;
  z-index: 1;
}

.auth-card {
  background: #fff;
  border-radius: 24px;
  box-shadow: 0 40px 100px rgba(0,0,0,.4);
  overflow: hidden;
  max-width: 940px;
  width: 100%;
  border-top: 5px solid var(--ug-yellow);
  position: relative;
}

/* LEFT PANEL */
.auth-side {
  background: linear-gradient(160deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  padding: 2.5rem;
  display: flex;
  flex-direction: column;
  justify-content: center;
  position: relative;
  overflow: hidden;
}
.auth-side::before {
  content: '';
  position: absolute; inset: 0;
  background:
    radial-gradient(circle at 30% 80%, rgba(242,194,0,.4), transparent 50%),
    radial-gradient(circle at 80% 20%, rgba(242,194,0,.25), transparent 50%);
}
.auth-side > * { position: relative; z-index: 2; }
.auth-side h2 {
  font-weight: 800;
  font-size: 1.8rem;
  margin-bottom: .75rem;
}
.auth-side h2 .accent { color: var(--ug-yellow); }
.auth-side p { opacity: .95; line-height: 1.7; }

.brand-logo-ug {
  width: 64px; height: 64px;
  border-radius: 18px;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  display: grid; place-items: center;
  font-size: 1.7rem;
  margin-bottom: 1.25rem;
  box-shadow: 0 8px 20px rgba(242,194,0,.5);
  animation: floatLogo 3s ease-in-out infinite;
}
@keyframes floatLogo {
  0%, 100% { transform: translateY(0); }
  50%      { transform: translateY(-6px); }
}

.side-stats {
  list-style: none;
  padding: 0;
  margin: 1.5rem 0 0;
}
.side-stats li {
  display: flex;
  align-items: center;
  gap: .75rem;
  padding: .55rem 0;
  color: rgba(255,255,255,.95);
  font-size: .88rem;
}
.side-stats i {
  color: var(--ug-yellow);
  width: 20px;
  text-align: center;
  font-size: 1rem;
}

.greeting-chip {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  background: rgba(242,194,0,.2);
  border: 1px solid rgba(242,194,0,.5);
  color: var(--ug-yellow);
  padding: .35rem .9rem;
  border-radius: 50px;
  font-size: .75rem;
  font-weight: 700;
  letter-spacing: .5px;
  margin-bottom: 1rem;
}

/* FORM */
.form-control, .form-select {
  border-radius: 10px;
  padding: .75rem 1rem;
  border: 1.5px solid #D8E5DC;
  transition: all .25s ease;
  background: #fff;
  font-size: .95rem;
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
  margin-bottom: .4rem;
}

.input-group-text {
  background: var(--ug-green-soft) !important;
  border: 1.5px solid #D8E5DC;
  border-right: none;
  border-radius: 10px 0 0 10px !important;
  color: var(--ug-green);
}

.toggle-pwd {
  background: var(--ug-green-soft);
  border: 1.5px solid #D8E5DC;
  border-left: none;
  color: var(--ug-green);
  padding: 0 .85rem;
  border-radius: 0 10px 10px 0;
  cursor: pointer;
  transition: all .2s ease;
}
.toggle-pwd:hover {
  background: var(--ug-green);
  color: var(--ug-yellow);
}

/* BUTTONS */
.btn-ug-yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: none;
  border-radius: 12px;
  padding: .85rem 1.5rem;
  font-weight: 800;
  font-size: 1rem;
  box-shadow: 0 8px 22px rgba(242,194,0,.45);
  transition: all .25s ease;
  letter-spacing: .3px;
}
.btn-ug-yellow:hover {
  transform: translateY(-2px);
  box-shadow: 0 14px 30px rgba(242,194,0,.6);
  color: var(--ug-green-deep);
}
.btn-ug-yellow:active { transform: translateY(0); }

.btn-ug-green {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border: none;
  border-radius: 12px;
  padding: .7rem 1.4rem;
  font-weight: 600;
  transition: all .25s ease;
}
.btn-ug-green:hover {
  transform: translateY(-2px);
  color: #fff;
  box-shadow: 0 10px 24px rgba(27,107,58,.4);
}

.btn-ug-outline {
  background: #fff;
  color: var(--ug-green);
  border: 1.5px solid var(--ug-green);
  border-radius: 12px;
  padding: .7rem 1.4rem;
  font-weight: 600;
  transition: all .25s ease;
}
.btn-ug-outline:hover {
  background: var(--ug-green-soft);
  color: var(--ug-green-dark);
  transform: translateY(-2px);
}

/* ALERTS */
.alert-ug-danger {
  background: #FEF2F2;
  border-left: 5px solid #C0392B;
  color: #C0392B;
  border-radius: 12px;
  padding: 1rem 1.2rem;
  font-size: .9rem;
}
.alert-ug-success {
  background: var(--ug-green-soft);
  border-left: 5px solid var(--ug-green);
  color: var(--ug-green-dark);
  border-radius: 12px;
  padding: 1rem 1.2rem;
}

/* LINKS */
.ug-link {
  color: var(--ug-green);
  text-decoration: none;
  font-weight: 600;
  transition: color .2s ease;
}
.ug-link:hover {
  color: var(--ug-green-dark);
  text-decoration: underline;
}

/* REMEMBER ME */
.form-check-input:checked {
  background-color: var(--ug-green);
  border-color: var(--ug-green);
}
.form-check-input:focus {
  border-color: var(--ug-green);
  box-shadow: 0 0 0 3px rgba(27,107,58,.15);
}

/* MODAL */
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

/* MOBILE */
@media (max-width: 768px) {
  .auth-card { border-radius: 18px; }
  .auth-side { padding: 1.75rem; }
  .auth-side h2 { font-size: 1.5rem; }
  .brand-logo-ug { width: 54px; height: 54px; font-size: 1.4rem; }
}
@media (max-width: 480px) {
  .auth-wrap { padding: 1rem .75rem; }
  .auth-card { border-radius: 16px; }
  h3 { font-size: 1.3rem; }
  .btn-ug-yellow { padding: .75rem 1.2rem; font-size: .95rem; }
}

/* SweetAlert */
.swal2-popup { border-radius: 20px !important; }
.swal2-title { color: var(--ug-green-dark) !important; }
.swal2-confirm {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark)) !important;
}
</style>
</head>
<body>
<div class="auth-wrap">
  <div class="auth-card">
    <div class="row g-0">

      <!-- ============ LEFT PANEL ============ -->
      <div class="col-md-5 auth-side">
        <div>
          <span class="greeting-chip">
            <i class="fas fa-sun"></i><?= $greeting ?>
          </span>

          <div class="brand-logo-ug">
            <i class="fas fa-graduation-cap"></i>
          </div>

          <h2>Welcome <span class="accent">back!</span></h2>
          <p class="mb-0">
            Sign in to manage and participate in the Ugenya TVC Career, Innovation &amp; Cultural Week.
          </p>

          <ul class="side-stats">
            <li><i class="fas fa-calendar-check"></i><span>2<sup>nd</sup> – 7<sup>th</sup> November 2026</span></li>
            <li><i class="fas fa-users"></i><span>Students, staff &amp; industry partners</span></li>
            <li><i class="fas fa-lightbulb"></i><span>Innovation expo &amp; career talks</span></li>
            <li><i class="fas fa-award"></i><span>Certificates for participants</span></li>
          </ul>
        </div>
      </div>

      <!-- ============ RIGHT FORM ============ -->
      <div class="col-md-7 p-4 p-md-5">
        <h3 class="fw-bold mb-1" style="color:var(--ug-green-dark);">Sign In</h3>
        <p class="text-muted mb-4">Enter your credentials to continue</p>

        <?php if ($error): ?>
          <div class="alert-ug-danger d-flex align-items-start gap-2 mb-3">
            <i class="fas fa-exclamation-circle mt-1"></i>
            <div><?= e($error) ?></div>
          </div>
        <?php endif; ?>

        <form method="post" autocomplete="on" id="loginForm">
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label">Username or Email</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-user"></i></span>
              <input type="text" name="username" id="username"
                     class="form-control"
                     required
                     autocomplete="username"
                     value="<?= e($prefillUser) ?>"
                     autofocus>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label">Password</label>
            <div class="input-group">
              <span class="input-group-text"><i class="fas fa-lock"></i></span>
              <input type="password" name="password" id="pwd"
                     class="form-control"
                     required
                     autocomplete="current-password">
              <button type="button" class="toggle-pwd" onclick="togglePwd()" title="Show/hide password">
                <i class="fas fa-eye" id="eyeIcon"></i>
              </button>
            </div>
          </div>

          <div class="d-flex justify-content-between align-items-center mb-4">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="remember" id="remember"
                     <?= !empty($_COOKIE['ug_remember_user']) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="remember">
                Remember me for 30 days
              </label>
            </div>
            <a href="#" class="ug-link small" data-bs-toggle="modal" data-bs-target="#forgotModal">
              Forgot password?
            </a>
          </div>

          <button type="submit" class="btn-ug-yellow w-100" id="submitBtn">
            <i class="fas fa-sign-in-alt me-2"></i>Sign In
          </button>
        </form>

        <div class="text-center mt-4">
          <span class="text-muted small">Don't have an account?</span>
          <a href="register.php" class="ug-link small">Create one</a>
        </div>

        <div class="text-center mt-2">
          <a href="index.php" class="small text-decoration-none text-muted">
            <i class="fas fa-arrow-left me-1"></i>Back to home
          </a>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- ============================================================
     FORGOT PASSWORD MODAL
     ============================================================ -->
<div class="modal fade" id="forgotModal" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">
          <i class="fas fa-key me-2"></i>Forgot Password?
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted mb-3">
          Password resets are handled by the event administrators. Please contact them with the following details:
        </p>
        <div class="p-3 rounded-3 mb-3" style="background:var(--ug-green-soft);border-left:4px solid var(--ug-yellow);">
          <div class="small mb-2">
            <i class="fas fa-envelope me-2" style="color:var(--ug-green);"></i>
            <strong><?= e(SITE_EMAIL) ?></strong>
          </div>
          <div class="small mb-2">
            <i class="fas fa-user me-2" style="color:var(--ug-green);"></i>
            Include your <strong>username</strong> and <strong>full name</strong>
          </div>
          <div class="small">
            <i class="fas fa-phone me-2" style="color:var(--ug-green);"></i>
            Or visit the admin office in person
          </div>
        </div>
        <p class="small text-muted mb-0">
          <i class="fas fa-info-circle me-1" style="color:var(--ug-yellow-dark);"></i>
          For security, we do not reset passwords automatically.
        </p>
      </div>
      <div class="modal-footer">
        <button class="btn-ug-green" data-bs-dismiss="modal">
          <i class="fas fa-check me-1"></i>Got it
        </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
/* ============================================================
   PASSWORD TOGGLE
   ============================================================ */
function togglePwd() {
    const i = document.getElementById('pwd');
    const e = document.getElementById('eyeIcon');
    if (i.type === 'password') {
        i.type = 'text';
        e.classList.replace('fa-eye', 'fa-eye-slash');
    } else {
        i.type = 'password';
        e.classList.replace('fa-eye-slash', 'fa-eye');
    }
}

/* ============================================================
   SUBMIT BUTTON FEEDBACK
   ============================================================ */
document.getElementById('loginForm').addEventListener('submit', function () {
    const btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Signing in...';
});

/* ============================================================
   CAPS LOCK WARNING
   ============================================================ */
const pwdField = document.getElementById('pwd');
if (pwdField) {
    pwdField.addEventListener('keyup', function (e) {
        const capsOn = e.getModifierState && e.getModifierState('CapsLock');
        let warn = document.getElementById('capsWarn');
        if (capsOn && !warn) {
            warn = document.createElement('div');
            warn.id = 'capsWarn';
            warn.className = 'small mt-1';
            warn.style.color = '#C99A00';
            warn.innerHTML = '<i class="fas fa-exclamation-triangle me-1"></i>Caps Lock is ON';
            pwdField.parentElement.parentElement.appendChild(warn);
        } else if (!capsOn && warn) {
            warn.remove();
        }
    });
}

/* ============================================================
   WELCOME BACK GREETING (once per session)
   ============================================================ */
if (!sessionStorage.getItem('ug_login_greeted')) {
    sessionStorage.setItem('ug_login_greeted', '1');
    setTimeout(() => {
        Swal.fire({
            title: '🎓 Karibu Ugenya TVC!',
            html: 'Sign in to explore <strong style="color:#1B6B3A;">Career Week 2026</strong> events, talks &amp; innovations.',
            icon: 'info',
            iconColor: '#C99A00',
            confirmButtonColor: '#1B6B3A',
            confirmButtonText: 'Let\'s go!',
            timer: 7000,
            timerProgressBar: true,
            showClass: { popup: '' }
        });
    }, 1200);
}
</script>
</body>
</html>