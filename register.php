<?php
require_once __DIR__ . '/functions.php';
if (is_logged_in()) redirect('dashboard.php');
$pageTitle = 'Register';
$error = '';
$cats  = db()->fetchAll("SELECT * FROM participant_categories ORDER BY name");
$depts = db()->fetchAll("SELECT * FROM departments WHERE is_active = 1 ORDER BY name");

if (is_post()) {
    if (!verify_csrf($_POST['csrf'] ?? '')) {
        $error = 'Session expired. Please try again.';
    } else {
        $username     = sanitize($_POST['username'] ?? '');
        $email        = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $fullname     = sanitize($_POST['full_name'] ?? '');
        $phone        = sanitize($_POST['phone'] ?? '');
        $pass         = $_POST['password'] ?? '';
        $pass2        = $_POST['password2'] ?? '';
        $catId        = (int)($_POST['category_id'] ?? 0);
        $deptId       = (int)($_POST['department_id'] ?? 0);
        $gender       = sanitize($_POST['gender'] ?? '');
        $dob          = $_POST['date_of_birth'] ?? '';
        $inst         = sanitize($_POST['institution'] ?? '');
        $course       = sanitize($_POST['course'] ?? '');
        $year         = (int)($_POST['year_of_study'] ?? 0);
        $emergName    = sanitize($_POST['emergency_name'] ?? '');
        $emergPhone   = sanitize($_POST['emergency_contact'] ?? '');
        $specialNeeds = sanitize($_POST['special_needs'] ?? '');
        $referral     = sanitize($_POST['referral_source'] ?? '');
        $terms        = isset($_POST['terms']);

        /* --- Validation --- */
        $errors = [];
        if (!$fullname) $errors[] = 'Full name is required.';
        elseif (strlen($fullname) < 3) $errors[] = 'Full name too short.';
        if (!$username) $errors[] = 'Username is required.';
        elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username))
            $errors[] = 'Username: 3-30 chars (letters, numbers, underscore).';
        if (!$email) $errors[] = 'Valid email is required.';
        if (!$catId) $errors[] = 'Please select a category.';
        if (strlen($pass) < 8) $errors[] = 'Password must be ≥ 8 characters.';
        if (!preg_match('/[A-Z]/', $pass)) $errors[] = 'Password needs an uppercase letter.';
        if (!preg_match('/[a-z]/', $pass)) $errors[] = 'Password needs a lowercase letter.';
        if (!preg_match('/[0-9]/', $pass)) $errors[] = 'Password needs a number.';
        if ($pass !== $pass2) $errors[] = 'Passwords do not match.';
        if (!$terms) $errors[] = 'You must accept the terms.';

        if ($phone && !preg_match('/^[0-9+\-\s()]{7,20}$/', $phone))
            $errors[] = 'Phone number format invalid.';

        if (db()->fetchOne("SELECT id FROM users WHERE username = ?", [$username]))
            $errors[] = 'Username already taken.';
        if ($email && db()->fetchOne("SELECT id FROM users WHERE email = ?", [$email]))
            $errors[] = 'Email already registered.';

        if ($errors) {
            $error = implode(' ', $errors);
        } else {
            try {
                $userId = db()->insert('users', [
                    'username'      => $username,
                    'email'         => $email,
                    'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                    'full_name'     => $fullname,
                    'role'          => 'participant',
                    'department_id' => $deptId ?: null,
                    'phone'         => $phone
                ]);

                $regNo = 'UTVC-' . date('Ymd') . '-' . str_pad(random_int(1, 9999), 4, '0', STR_PAD_LEFT);

                db()->insert('participants', [
                    'user_id'             => $userId,
                    'registration_number' => $regNo,
                    'category_id'         => $catId,
                    'department_id'       => $deptId ?: null,
                    'gender'              => $gender ?: 'other',
                    'date_of_birth'       => $dob ?: null,
                    'institution'         => $inst ?: null,
                    'course'              => $course ?: null,
                    'year_of_study'       => $year ?: null,
                    'emergency_name'      => $emergName ?: null,
                    'emergency_contact'   => $emergPhone ?: $phone,
                    'special_needs'       => $specialNeeds ?: null
                ]);

                log_activity('register', "New user: $username (Ref: $referral)");

                db()->insert('notifications', [
                    'user_id' => $userId,
                    'title'   => '🎉 Welcome to Ugenya TVC Career Week!',
                    'message' => "Your registration number is $regNo. Explore events, submit innovations, and make the most of the week!",
                    'type'    => 'welcome'
                ]);

                flash('success', "Registration successful! Your number: $regNo — Please sign in.");
                redirect('login.php');
            } catch (Exception $ex) {
                $error = 'Registration failed. Please try again.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="#1B6B3A">
<title>Register — <?= e(SITE_NAME) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
<link rel="stylesheet" href="style.css">
<style>
/* ============================================================
   UGENYA TVC — GREEN + YELLOW REGISTER THEME (MOBILE-FIRST)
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

  --success:         #1E8449;
  --danger:          #C0392B;
}

/* ---------- GLOBAL RESET ---------- */
*, *::before, *::after {
  box-sizing: border-box;
  -webkit-tap-highlight-color: transparent;
}

html {
  -webkit-text-size-adjust: 100%;
  text-size-adjust: 100%;
  overflow-x: hidden;
  scroll-behavior: smooth;
}

body {
  background:
    radial-gradient(900px 600px at 20% 15%, rgba(242,194,0,.18), transparent 55%),
    radial-gradient(800px 600px at 80% 85%, rgba(27,107,58,.28), transparent 55%),
    linear-gradient(135deg, #0F4D28, #1B6B3A 60%, #2E8B57);
  min-height: 100vh;
  min-height: 100dvh;
  overflow-x: hidden;
  margin: 0;
  font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
}

/* ---------- WRAPPER ---------- */
.auth-wrap {
  min-height: 100vh;
  min-height: 100dvh;
  display: grid;
  place-items: center;
  padding: 1rem;
  width: 100%;
  overflow-x: hidden;
}

.auth-card {
  background: #fff;
  border-radius: 24px;
  box-shadow: 0 40px 100px rgba(0,0,0,.35);
  overflow: hidden;
  max-width: 1060px;
  width: 100%;
  border-top: 5px solid var(--ug-yellow);
  margin: 0 auto;
}

.auth-card .row { margin: 0; }
.auth-card .row > * {
  padding-left: 0;
  padding-right: 0;
}

/* ---------- LEFT SIDE (MARKETING) ---------- */
.auth-side {
  background: linear-gradient(160deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  padding: 2.5rem;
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
.auth-side h2 { font-weight: 800; }
.auth-side h2 .accent { color: var(--ug-yellow); }
.auth-side p { font-size: .92rem; line-height: 1.6; }

.brand-logo-ug {
  width: 64px; height: 64px;
  border-radius: 18px;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  display: grid; place-items: center;
  font-size: 1.7rem;
  box-shadow: 0 8px 20px rgba(242,194,0,.5);
}

.benefits-list { list-style: none; padding: 0; margin: 1.5rem 0 0; }
.benefits-list li {
  display: flex; gap: .75rem; align-items: flex-start;
  padding: .5rem 0; color: rgba(255,255,255,.95);
  font-size: .88rem;
  line-height: 1.5;
}
.benefits-list i {
  color: var(--ug-yellow);
  margin-top: 4px;
  flex-shrink: 0;
}

/* ---------- STEP INDICATOR ---------- */
.steps-bar {
  display: flex;
  justify-content: space-between;
  position: relative;
  margin-bottom: 1.5rem;
  padding: 0 4px;
  max-width: 100%;
}
.steps-bar::before {
  content: '';
  position: absolute;
  top: 20px;
  left: 12%; right: 12%;
  height: 3px;
  background: var(--ug-green-soft);
  z-index: 1;
  border-radius: 3px;
}
.steps-progress {
  position: absolute;
  top: 20px;
  left: 12%;
  height: 3px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow));
  z-index: 2;
  border-radius: 3px;
  transition: width .4s ease;
  width: 0;
}
.step-node {
  position: relative; z-index: 3;
  width: 46px; height: 46px;
  border-radius: 50%;
  background: #fff;
  border: 3px solid var(--ug-green-soft);
  display: grid; place-items: center;
  font-weight: 800;
  color: var(--ug-green);
  transition: all .3s ease;
  font-size: .95rem;
  flex-shrink: 0;
}
.step-node.active {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  border-color: var(--ug-green);
  color: #fff;
  box-shadow: 0 8px 20px rgba(27,107,58,.35);
  transform: scale(1.1);
}
.step-node.active::after {
  content: '';
  position: absolute;
  inset: -6px;
  border-radius: 50%;
  border: 2px solid rgba(242,194,0,.6);
  animation: pulseRing 1.8s ease-in-out infinite;
}
@keyframes pulseRing {
  0%, 100% { transform: scale(1); opacity: .7; }
  50%      { transform: scale(1.15); opacity: .2; }
}
.step-node.done {
  background: var(--ug-yellow);
  border-color: var(--ug-yellow);
  color: var(--ug-green-deep);
}
.step-label {
  text-align: center;
  font-size: .72rem;
  color: #5A6B60;
  margin-top: .5rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: .5px;
  white-space: nowrap;
}
.step-label.active { color: var(--ug-green); }

/* ---------- FORM STEP ANIMATION ---------- */
.form-step { display: none; animation: fadeSlide .4s ease; }
.form-step.active { display: block; }
@keyframes fadeSlide {
  from { opacity: 0; transform: translateX(12px); }
  to   { opacity: 1; transform: translateX(0); }
}

/* ---------- PASSWORD METER ---------- */
.password-meter {
  height: 6px; border-radius: 50px;
  background: var(--ug-green-soft);
  overflow: hidden; margin-top: .5rem;
}
.password-meter > div {
  height: 100%; width: 0;
  transition: width .3s ease, background .3s ease;
}

.field-error {
  color: var(--danger); font-size: .78rem; margin-top: .25rem;
  display: block;
}
.field-hint {
  color: #5A6B60; font-size: .78rem; margin-top: .25rem;
  display: block;
}
.form-control.is-invalid { border-color: var(--danger) !important; }
.form-control.is-valid {
  border-color: var(--ug-green);
  background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 8 8'%3e%3cpath fill='%231B6B3A' d='M2.3 6.73L.4 4.83a.5.5 0 0 1 .7-.7l1.2 1.2 3-3a.5.5 0 0 1 .7.7L3 6.73a.5.5 0 0 1-.7 0z'/%3e%3c/svg%3e");
  background-repeat: no-repeat;
  background-position: right .75rem center;
  background-size: 1rem;
  padding-right: 2.5rem;
}

/* ---------- TOGGLE PASSWORD ---------- */
.toggle-pwd {
  background: var(--ug-green-soft);
  border: 1.5px solid #D8E5DC;
  border-left: none;
  color: var(--ug-green);
  padding: 0 .85rem;
  border-radius: 0 10px 10px 0;
  cursor: pointer;
  transition: all .2s ease;
  font-size: 1rem;
  min-width: 44px;
  display: flex;
  align-items: center;
  justify-content: center;
}
.toggle-pwd:hover {
  background: var(--ug-green);
  color: var(--ug-yellow);
}

/* ---------- BUTTONS ---------- */
.btn-ug-yellow,
.btn-ug-green,
.btn-ug-outline {
  min-height: 44px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: .35rem;
  text-align: center;
  white-space: nowrap;
  cursor: pointer;
}

.btn-ug-yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: none;
  border-radius: 12px;
  padding: .7rem 1.4rem;
  font-weight: 700;
  box-shadow: 0 6px 18px rgba(242,194,0,.4);
  transition: all .25s ease;
}
.btn-ug-yellow:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 24px rgba(242,194,0,.55);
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
  box-shadow: 0 6px 18px rgba(27,107,58,.3);
  transition: all .25s ease;
}
.btn-ug-green:hover {
  transform: translateY(-2px);
  box-shadow: 0 10px 24px rgba(27,107,58,.45);
  color: #fff;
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
  transform: translateY(-2px);
  color: var(--ug-green-dark);
}

/* ---------- FORM CONTROLS ---------- */
.form-control, .form-select {
  border-radius: 10px;
  padding: .7rem 1rem;
  border: 1.5px solid #D8E5DC;
  transition: all .25s ease;
  background: #fff;
  font-size: 16px; /* Prevents iOS zoom */
  min-height: 44px;
  width: 100%;
  max-width: 100%;
  color: #222;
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
  display: block;
  margin-bottom: .35rem;
}

.input-group {
  flex-wrap: nowrap;
  max-width: 100%;
}
.input-group .form-control {
  min-width: 0;
}

/* ---------- ALERTS ---------- */
.alert-ug-success,
.alert-ug-danger,
.alert-ug-warning {
  border-radius: 12px;
  padding: 1rem 1.2rem;
  font-size: .9rem;
  word-break: break-word;
}
.alert-ug-success {
  background: var(--ug-green-soft);
  border-left: 5px solid var(--ug-green);
  color: var(--ug-green-dark);
}
.alert-ug-danger {
  background: #FEF2F2;
  border-left: 5px solid var(--danger);
  color: var(--danger);
}
.alert-ug-warning {
  background: var(--ug-yellow-soft);
  border-left: 5px solid var(--ug-yellow-dark);
  color: var(--ug-yellow-dark);
}

/* ---------- MODAL ---------- */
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
.modal-body { font-size: .92rem; line-height: 1.6; }

/* ---------- SWEETALERT ---------- */
.swal2-popup {
  border-radius: 20px !important;
  width: 90% !important;
  max-width: 480px !important;
}
.swal2-title { color: var(--ug-green-dark) !important; font-size: 1.15rem !important; }
.swal2-html-container { font-size: .95rem !important; }

/* ============================================================
   TABLET (≤ 992px)
   ============================================================ */
@media (max-width: 992px) {
  .auth-side { padding: 2rem; }
  .auth-side h2 { font-size: 1.6rem; }
  .step-node { width: 42px; height: 42px; font-size: .9rem; }
  .steps-bar::before, .steps-progress { top: 18px; }
}

/* ============================================================
   MOBILE (≤ 768px)
   ============================================================ */
@media (max-width: 768px) {
  .auth-wrap {
    padding: .75rem;
    align-items: flex-start;
    padding-top: 1rem;
  }
  .auth-card {
    border-radius: 20px;
    border-top-width: 4px;
    max-width: 100%;
  }

  .auth-side {
    padding: 1.75rem 1.5rem;
    text-align: center;
  }
  .auth-side h2 {
    font-size: 1.5rem;
    margin-bottom: .5rem;
  }
  .auth-side p { font-size: .88rem; }

  .brand-logo-ug {
    width: 56px; height: 56px;
    font-size: 1.4rem;
    margin: .5rem auto .75rem;
    border-radius: 15px;
  }

  /* Benefits grid — 2 columns */
  .benefits-list {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: .35rem .75rem;
    margin-top: 1rem;
    text-align: left;
  }
  .benefits-list li {
    font-size: .78rem;
    padding: .35rem 0;
    gap: .4rem;
  }
  .benefits-list i { font-size: .8rem; margin-top: 3px; }

  .auth-side .mt-4 {
    margin-top: 1rem !important;
    padding: .75rem !important;
  }
  .auth-side .mt-4 strong { font-size: 1.2rem !important; }

  /* Form panel */
  .auth-card .p-4,
  .auth-card .p-md-5 {
    padding: 1.25rem !important;
  }

  .auth-card h3 {
    font-size: 1.35rem;
    margin-bottom: .5rem !important;
  }
  .auth-card .text-muted.mb-4 {
    margin-bottom: 1.25rem !important;
    font-size: .88rem;
  }

  /* Steps indicator */
  .steps-bar {
    margin-bottom: 1.25rem;
    padding: 0;
  }
  .step-node {
    width: 38px; height: 38px;
    font-size: .82rem;
    border-width: 2.5px;
  }
  .steps-bar::before,
  .steps-progress {
    top: 17px;
    left: 14%; right: 14%;
  }
  .step-label {
    font-size: .65rem;
    letter-spacing: .3px;
    margin-top: .35rem;
  }

  /* Form controls */
  .form-control, .form-select {
    padding: .65rem .85rem;
    font-size: 16px;
  }
  .form-label {
    font-size: .82rem;
    margin-bottom: .3rem;
  }

  /* Buttons full width */
  .btn-ug-yellow,
  .btn-ug-green,
  .btn-ug-outline {
    padding: .7rem 1.1rem;
    font-size: .92rem;
    width: 100%;
  }

  /* Stack step navigation */
  .form-step .d-flex.justify-content-between,
  .form-step .d-flex.justify-content-end {
    flex-direction: column-reverse;
    gap: .5rem;
    align-items: stretch !important;
  }

  .form-step .row.g-3 {
    --bs-gutter-x: .65rem;
    --bs-gutter-y: .65rem;
  }

  .password-meter { height: 5px; margin-top: .4rem; }
  .field-hint, .field-error { font-size: .72rem; margin-top: .2rem; }

  #reviewBox .col-md-6 {
    width: 100%;
    font-size: .85rem;
  }
  .alert-ug-warning {
    padding: .9rem 1rem;
    font-size: .85rem;
  }

  .text-center.mt-4 {
    margin-top: 1.5rem !important;
    font-size: .85rem;
  }
}

/* ============================================================
   SMALL MOBILE (≤ 480px)
   ============================================================ */
@media (max-width: 480px) {
  .auth-wrap {
    padding: .5rem;
    padding-top: .75rem;
  }
  .auth-card {
    border-radius: 16px;
    border-top-width: 4px;
  }

  .auth-side {
    padding: 1.25rem 1rem;
  }
  .auth-side h2 { font-size: 1.25rem; }
  .auth-side p {
    font-size: .82rem;
    line-height: 1.5;
  }
  .brand-logo-ug {
    width: 48px; height: 48px;
    font-size: 1.2rem;
    border-radius: 13px;
  }

  /* Single column benefits */
  .benefits-list {
    grid-template-columns: 1fr;
    gap: .25rem;
    margin-top: .75rem;
  }
  .benefits-list li { font-size: .75rem; }

  .auth-side .mt-4 {
    margin-top: .75rem !important;
    padding: .6rem !important;
  }
  .auth-side .mt-4 > div:first-child { font-size: .62rem !important; }
  .auth-side .mt-4 strong { font-size: 1.05rem !important; }
  .auth-side .mt-4 small { font-size: .55rem !important; }

  .auth-card .p-4,
  .auth-card .p-md-5 {
    padding: 1rem !important;
  }
  .auth-card h3 { font-size: 1.2rem; }

  .step-node {
    width: 34px; height: 34px;
    font-size: .78rem;
    border-width: 2px;
  }
  .steps-bar::before,
  .steps-progress {
    top: 15px;
    left: 12%; right: 12%;
  }
  .step-label {
    font-size: .58rem;
    letter-spacing: 0;
  }

  .form-step .row.g-3 {
    --bs-gutter-x: .5rem;
    --bs-gutter-y: .5rem;
  }

  .form-control, .form-select {
    padding: .6rem .75rem;
    font-size: 16px;
    border-radius: 9px;
  }
  .form-label { font-size: .78rem; }
  .toggle-pwd {
    min-width: 42px;
    padding: 0 .65rem;
  }

  .btn-ug-yellow,
  .btn-ug-green,
  .btn-ug-outline {
    padding: .65rem 1rem;
    font-size: .88rem;
    border-radius: 10px;
  }

  .modal-dialog {
    margin: .5rem;
    max-width: calc(100% - 1rem);
  }
  .modal-body { font-size: .88rem; padding: 1rem; }
  .modal-footer {
    padding: .75rem;
    flex-direction: column-reverse;
    gap: .5rem;
  }
  .modal-footer .btn-ug-green { width: 100%; }

  .swal2-popup {
    width: 95% !important;
    padding: 1rem !important;
  }
  .swal2-title { font-size: 1rem !important; }
  .swal2-html-container { font-size: .88rem !important; }
  .swal2-confirm {
    font-size: .9rem !important;
    padding: .6rem 1rem !important;
  }
}

/* ============================================================
   SAFE AREA (iPhone notch)
   ============================================================ */
@supports (padding: max(0px)) {
  .auth-wrap {
    padding-left: max(1rem, env(safe-area-inset-left));
    padding-right: max(1rem, env(safe-area-inset-right));
    padding-top: max(1rem, env(safe-area-inset-top));
    padding-bottom: max(1rem, env(safe-area-inset-bottom));
  }
}

/* ============================================================
   REDUCED MOTION
   ============================================================ */
@media (prefers-reduced-motion: reduce) {
  .step-node.active::after,
  .form-step { animation: none !important; }
  * { transition-duration: .01ms !important; }
}
</style>
</head>
<body>

<div class="auth-wrap">
  <div class="auth-card">
    <div class="row g-0">

      <!-- ============ LEFT: MARKETING PANEL ============ -->
      <div class="col-md-4 auth-side">
        <div class="brand-logo-ug mb-3">
          <i class="fas fa-user-plus"></i>
        </div>
        <h2>Join <span class="accent">the Week</span></h2>
        <p class="mb-0">Create your account and unlock everything Career Week has to offer.</p>

        <ul class="benefits-list">
          <li><i class="fas fa-check-circle"></i><span>Register for career talks</span></li>
          <li><i class="fas fa-check-circle"></i><span>Submit innovations</span></li>
          <li><i class="fas fa-check-circle"></i><span>Showcase your skills</span></li>
          <li><i class="fas fa-check-circle"></i><span>Earn certificates</span></li>
          <li><i class="fas fa-check-circle"></i><span>Network with leaders</span></li>
          <li><i class="fas fa-check-circle"></i><span>Free entry to all events</span></li>
        </ul>

        <!-- Mini countdown -->
        <div class="mt-4 p-3 rounded-3" style="background:rgba(242,194,0,.15);border:1.5px solid rgba(242,194,0,.4);">
          <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:1px;color:var(--ug-yellow);font-weight:700;">
            Event starts in
          </div>
          <div class="d-flex gap-2 mt-2 justify-content-center justify-content-md-start">
            <div class="text-center">
              <strong style="color:var(--ug-yellow);font-size:1.4rem;display:block;line-height:1;" id="miniDays">--</strong>
              <small style="font-size:.62rem;opacity:.8;">Days</small>
            </div>
            <div class="text-center">
              <strong style="color:var(--ug-yellow);font-size:1.4rem;display:block;line-height:1;" id="miniHrs">--</strong>
              <small style="font-size:.62rem;opacity:.8;">Hrs</small>
            </div>
            <div class="text-center">
              <strong style="color:var(--ug-yellow);font-size:1.4rem;display:block;line-height:1;" id="miniMin">--</strong>
              <small style="font-size:.62rem;opacity:.8;">Min</small>
            </div>
          </div>
        </div>
      </div>

      <!-- ============ RIGHT: FORM ============ -->
      <div class="col-md-8 p-4 p-md-5">
        <h3 class="fw-bold mb-1" style="color:var(--ug-green-dark);">Create Account</h3>
        <p class="text-muted mb-4">Just 3 quick steps to get started</p>

        <!-- Step indicator -->
        <div class="steps-bar">
          <div class="steps-progress" id="stepsProgress"></div>
          <div>
            <div class="step-node active" data-step="1"><span>1</span></div>
            <div class="step-label active">Account</div>
          </div>
          <div>
            <div class="step-node" data-step="2"><span>2</span></div>
            <div class="step-label">Personal</div>
          </div>
          <div>
            <div class="step-node" data-step="3"><span>3</span></div>
            <div class="step-label">Confirm</div>
          </div>
        </div>

        <?php if ($error): ?>
          <div class="alert-ug-danger d-flex align-items-start gap-2 mb-3">
            <i class="fas fa-exclamation-circle mt-1"></i>
            <div><?= e($error) ?></div>
          </div>
        <?php endif; ?>

        <form method="post" id="regForm" novalidate autocomplete="on">
          <?= csrf_field() ?>

          <!-- ============ STEP 1: Account ============ -->
          <div class="form-step active" data-step="1">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Full Name *</label>
                <input type="text" name="full_name" id="full_name" class="form-control"
                       required minlength="3"
                       autocomplete="name"
                       value="<?= e($_POST['full_name'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label">Username *</label>
                <input type="text" name="username" id="username" class="form-control"
                       required pattern="[a-zA-Z0-9_]{3,30}"
                       autocomplete="username"
                       value="<?= e($_POST['username'] ?? '') ?>">
                <div class="field-hint" id="userHint">
                  <i class="fas fa-info-circle me-1"></i>3-30 chars · letters, numbers, underscore
                </div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Email *</label>
                <input type="email" name="email" id="email" class="form-control"
                       required autocomplete="email"
                       value="<?= e($_POST['email'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label">Phone</label>
                <input type="tel" name="phone" id="phone" class="form-control"
                       pattern="[0-9+\-\s()]{7,20}"
                       autocomplete="tel"
                       value="<?= e($_POST['phone'] ?? '') ?>"
                       placeholder="+254 700 000 000">
              </div>
              <div class="col-md-6">
                <label class="form-label">Password *</label>
                <div class="input-group">
                  <input type="password" name="password" id="pwd" class="form-control"
                         required minlength="8"
                         autocomplete="new-password"
                         oninput="checkStrength(this.value)">
                  <button type="button" class="toggle-pwd" onclick="togglePwd('pwd', this)">
                    <i class="fas fa-eye"></i>
                  </button>
                </div>
                <div class="password-meter"><div id="strengthBar"></div></div>
                <div class="field-hint" id="strengthText">
                  <i class="fas fa-shield-alt me-1"></i>Use uppercase, lowercase &amp; a number
                </div>
              </div>
              <div class="col-md-6">
                <label class="form-label">Confirm Password *</label>
                <div class="input-group">
                  <input type="password" name="password2" id="pwd2" class="form-control"
                         required minlength="8"
                         autocomplete="new-password"
                         oninput="checkMatch()">
                  <button type="button" class="toggle-pwd" onclick="togglePwd('pwd2', this)">
                    <i class="fas fa-eye"></i>
                  </button>
                </div>
                <div class="field-error" id="matchText"></div>
              </div>
            </div>
            <div class="d-flex justify-content-end mt-4">
              <button type="button" class="btn-ug-green" onclick="nextStep(1)">
                Continue <i class="fas fa-arrow-right ms-1"></i>
              </button>
            </div>
          </div>

          <!-- ============ STEP 2: Personal ============ -->
          <div class="form-step" data-step="2">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Category *</label>
                <select name="category_id" class="form-select" required>
                  <option value="">— Select —</option>
                  <?php foreach ($cats as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= ($_POST['category_id'] ?? '') == $c['id'] ? 'selected' : '' ?>>
                      <?= e($c['name']) ?><?= $c['registration_fee'] > 0 ? ' · ' . money($c['registration_fee']) : ' · Free' ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Department</label>
                <select name="department_id" class="form-select">
                  <option value="">— Select —</option>
                  <?php foreach ($depts as $d): ?>
                    <option value="<?= (int)$d['id'] ?>" <?= ($_POST['department_id'] ?? '') == $d['id'] ? 'selected' : '' ?>>
                      <?= e($d['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label">Gender</label>
                <select name="gender" class="form-select">
                  <option value="">Prefer not to say</option>
                  <option value="male"   <?= ($_POST['gender'] ?? '') === 'male'   ? 'selected' : '' ?>>Male</option>
                  <option value="female" <?= ($_POST['gender'] ?? '') === 'female' ? 'selected' : '' ?>>Female</option>
                  <option value="other"  <?= ($_POST['gender'] ?? '') === 'other'  ? 'selected' : '' ?>>Other</option>
                </select>
              </div>
              <div class="col-md-4">
                <label class="form-label">Date of Birth</label>
                <input type="date" name="date_of_birth" class="form-control"
                       max="<?= date('Y-m-d', strtotime('-10 years')) ?>"
                       value="<?= e($_POST['date_of_birth'] ?? '') ?>">
              </div>
              <div class="col-md-4">
                <label class="form-label">Year of Study</label>
                <select name="year_of_study" class="form-select">
                  <option value="">—</option>
                  <?php for ($y = 1; $y <= 5; $y++): ?>
                    <option value="<?= $y ?>" <?= ($_POST['year_of_study'] ?? '') == $y ? 'selected' : '' ?>>Year <?= $y ?></option>
                  <?php endfor; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Institution</label>
                <input type="text" name="institution" class="form-control"
                       value="<?= e($_POST['institution'] ?? '') ?>"
                       placeholder="e.g. Ugenya TVC">
              </div>
              <div class="col-md-6">
                <label class="form-label">Course</label>
                <input type="text" name="course" class="form-control"
                       value="<?= e($_POST['course'] ?? '') ?>"
                       placeholder="e.g. Computer Science">
              </div>
              <div class="col-md-6">
                <label class="form-label">Emergency Contact Name</label>
                <input type="text" name="emergency_name" class="form-control"
                       value="<?= e($_POST['emergency_name'] ?? '') ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label">Emergency Contact Phone</label>
                <input type="tel" name="emergency_contact" class="form-control"
                       value="<?= e($_POST['emergency_contact'] ?? '') ?>">
              </div>
              <div class="col-12">
                <label class="form-label">Special Needs / Accessibility</label>
                <textarea name="special_needs" rows="2" class="form-control"
                          placeholder="Anything we should know to support you?"><?= e($_POST['special_needs'] ?? '') ?></textarea>
              </div>
              <div class="col-md-6">
                <label class="form-label">How did you hear about us?</label>
                <select name="referral_source" class="form-select">
                  <option value="">— Select —</option>
                  <option value="social">Social Media</option>
                  <option value="friend">Friend / Classmate</option>
                  <option value="staff">Staff Member</option>
                  <option value="radio">Radio / TV</option>
                  <option value="poster">Poster / Banner</option>
                  <option value="other">Other</option>
                </select>
              </div>
            </div>
            <div class="d-flex justify-content-between mt-4">
              <button type="button" class="btn-ug-outline" onclick="prevStep(2)">
                <i class="fas fa-arrow-left me-1"></i>Back
              </button>
              <button type="button" class="btn-ug-green" onclick="nextStep(2)">
                Continue <i class="fas fa-arrow-right ms-1"></i>
              </button>
            </div>
          </div>

          <!-- ============ STEP 3: Confirm ============ -->
          <div class="form-step" data-step="3">
            <div class="alert-ug-warning mb-3">
              <h6 class="fw-bold mb-2" style="color:var(--ug-green-dark);">
                <i class="fas fa-clipboard-check me-2" style="color:var(--ug-yellow-dark);"></i>
                Review Your Details
              </h6>
              <div class="row g-2 small" id="reviewBox" style="color:var(--ug-green-dark);">
                <!-- Populated by JS -->
              </div>
            </div>

            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" name="terms" id="terms" required>
              <label class="form-check-label small" for="terms">
                I agree to the
                <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal" style="color:var(--ug-green);font-weight:600;">
                  Terms &amp; Conditions
                </a>
                and confirm all information is accurate.
              </label>
            </div>
            <div class="form-check mb-3">
              <input class="form-check-input" type="checkbox" name="newsletter" id="newsletter" checked>
              <label class="form-check-label small" for="newsletter">
                Send me event updates and announcements via email
              </label>
            </div>

            <div class="d-flex justify-content-between mt-4">
              <button type="button" class="btn-ug-outline" onclick="prevStep(3)">
                <i class="fas fa-arrow-left me-1"></i>Back
              </button>
              <button class="btn-ug-yellow" id="submitBtn">
                <i class="fas fa-check-circle me-1"></i>Create Account
              </button>
            </div>
          </div>
        </form>

        <div class="text-center mt-4">
          <span class="text-muted small">Already have an account?</span>
          <a href="login.php" class="fw-bold small text-decoration-none" style="color:var(--ug-green);">Sign in</a>
          · <a href="index.php" class="small text-decoration-none text-muted">Back to home</a>
        </div>
      </div>

    </div>
  </div>
</div>

<!-- ============================================================
     TERMS MODAL
     ============================================================ -->
<div class="modal fade" id="termsModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="fas fa-file-contract me-2"></i>Terms &amp; Conditions</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body small">
        <p><strong style="color:var(--ug-green-dark);">1. Eligibility</strong> — Registration is open to students, staff, alumni and guests of Ugenya TVC.</p>
        <p><strong style="color:var(--ug-green-dark);">2. Data Use</strong> — Your information will be used solely to manage the Career, Innovation &amp; Cultural Week and will not be shared with third parties without consent.</p>
        <p><strong style="color:var(--ug-green-dark);">3. Conduct</strong> — Participants agree to abide by the event code of conduct and respect fellow attendees.</p>
        <p><strong style="color:var(--ug-green-dark);">4. Media</strong> — Photos and videos taken during the event may be used for promotional purposes.</p>
        <p><strong style="color:var(--ug-green-dark);">5. Cancellation</strong> — The organizers reserve the right to change schedules or cancel sessions due to unforeseen circumstances.</p>
      </div>
      <div class="modal-footer">
        <button class="btn-ug-green" data-bs-dismiss="modal">
          <i class="fas fa-check me-1"></i>I Understand
        </button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
/* ============================================================
   MINI COUNTDOWN
   ============================================================ */
(function () {
    const target = new Date("<?= e(EVENT_START) ?>".replace(' ','T')).getTime();
    function tick() {
        const d = target - Date.now();
        if (d <= 0) return;
        const days = Math.floor(d / 86400000);
        const hrs  = Math.floor((d % 86400000) / 3600000);
        const min  = Math.floor((d % 3600000) / 60000);
        const el1 = document.getElementById('miniDays');
        const el2 = document.getElementById('miniHrs');
        const el3 = document.getElementById('miniMin');
        if (el1) el1.textContent = days;
        if (el2) el2.textContent = String(hrs).padStart(2,'0');
        if (el3) el3.textContent = String(min).padStart(2,'0');
    }
    tick(); setInterval(tick, 60000);
})();

/* ============================================================
   STEP NAVIGATION
   ============================================================ */
function showStep(n) {
    document.querySelectorAll('.form-step').forEach(el => {
        el.classList.toggle('active', +el.dataset.step === n);
    });
    document.querySelectorAll('.step-node').forEach(el => {
        const s = +el.dataset.step;
        el.classList.toggle('active', s === n);
        el.classList.toggle('done', s < n);
        el.innerHTML = s < n ? '<i class="fas fa-check"></i>' : `<span>${s}</span>`;
    });
    document.querySelectorAll('.step-label').forEach((el, i) => {
        el.classList.toggle('active', i + 1 === n);
    });

    const progress = document.getElementById('stepsProgress');
    if (progress) {
        const pct = ((n - 1) / 2) * 76;
        progress.style.width = pct + '%';
    }

    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function validateStep1() {
    const fields = ['full_name', 'username', 'email', 'password', 'password2'];
    let ok = true;
    fields.forEach(name => {
        const el = document.querySelector(`[name="${name}"]`);
        if (el && !el.checkValidity()) {
            el.classList.add('is-invalid');
            el.classList.remove('is-valid');
            ok = false;
        } else if (el) {
            el.classList.remove('is-invalid');
            el.classList.add('is-valid');
        }
    });
    if (document.getElementById('pwd').value !== document.getElementById('pwd2').value) {
        document.getElementById('pwd2').classList.add('is-invalid');
        ok = false;
    }
    return ok;
}

function nextStep(n) {
    if (n === 1 && !validateStep1()) {
        Swal.fire({
            icon: 'warning',
            title: 'Check your input',
            html: 'Please fix the <strong>highlighted fields</strong> before continuing.',
            confirmButtonColor: '#1B6B3A',
            confirmButtonText: 'OK'
        });
        return;
    }
    if (n === 1) buildReview();
    showStep(n + 1);
}
function prevStep(n) { showStep(n - 1); }

/* ============================================================
   PASSWORD STRENGTH
   ============================================================ */
function checkStrength(v) {
    let score = 0;
    if (v.length >= 8)          score++;
    if (v.length >= 12)         score++;
    if (/[A-Z]/.test(v))        score++;
    if (/[a-z]/.test(v))        score++;
    if (/[0-9]/.test(v))        score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;

    const pct = Math.min(100, (score / 6) * 100);
    const bar = document.getElementById('strengthBar');
    const txt = document.getElementById('strengthText');
    let color = '#C0392B', label = 'Weak', icon = 'fa-exclamation-circle';
    if (score >= 4) { color = '#C99A00'; label = 'Fair'; icon = 'fa-shield-alt'; }
    if (score >= 5) { color = '#1E8449'; label = 'Strong'; icon = 'fa-shield-alt'; }
    if (score >= 6) { color = '#1B6B3A'; label = 'Excellent!'; icon = 'fa-shield-alt'; }

    bar.style.width = pct + '%';
    bar.style.background = color;
    txt.innerHTML = `<i class="fas ${icon} me-1" style="color:${color}"></i><span style="color:${color}">${label}</span>`;
    checkMatch();
}

function checkMatch() {
    const p1 = document.getElementById('pwd').value;
    const p2 = document.getElementById('pwd2').value;
    const msg = document.getElementById('matchText');
    if (!p2) { msg.textContent = ''; return; }
    if (p1 === p2) {
        msg.textContent = '✓ Passwords match';
        msg.style.color = '#1E8449';
    } else {
        msg.textContent = '✗ Passwords do not match';
        msg.style.color = '#C0392B';
    }
}

function togglePwd(id, btn) {
    const el = document.getElementById(id);
    const icon = btn.querySelector('i');
    if (el.type === 'password') {
        el.type = 'text';
        icon.classList.replace('fa-eye','fa-eye-slash');
    } else {
        el.type = 'password';
        icon.classList.replace('fa-eye-slash','fa-eye');
    }
}

/* ============================================================
   BUILD REVIEW
   ============================================================ */
function buildReview() {
    const map = {
        full_name: 'Full Name', username: 'Username', email: 'Email', phone: 'Phone',
        category_id: 'Category', department_id: 'Department', gender: 'Gender',
        date_of_birth: 'Date of Birth', year_of_study: 'Year of Study',
        institution: 'Institution', course: 'Course',
        emergency_name: 'Emergency Contact', emergency_contact: 'Emergency Phone',
        referral_source: 'Referral'
    };
    let html = '';
    Object.keys(map).forEach(name => {
        const el = document.querySelector(`[name="${name}"]`);
        if (!el) return;
        let val = el.value;
        if (el.tagName === 'SELECT' && val) {
            val = el.options[el.selectedIndex].text;
        }
        if (!val) return;
        html += `<div class="col-md-6 py-1"><span class="text-muted">${map[name]}:</span> <strong>${val}</strong></div>`;
    });
    document.getElementById('reviewBox').innerHTML = html || '<p class="text-muted mb-0">No data to review.</p>';
}

/* ============================================================
   LIVE USERNAME / EMAIL CHECK
   ============================================================ */
let userTimer, emailTimer;

const usernameInput = document.getElementById('username');
if (usernameInput) {
    usernameInput.addEventListener('input', function () {
        clearTimeout(userTimer);
        const v = this.value.trim();
        const hint = document.getElementById('userHint');
        if (!v || v.length < 3) {
            hint.innerHTML = '<i class="fas fa-info-circle me-1"></i>3-30 chars · letters, numbers, underscore';
            hint.style.color = '#5A6B60';
            this.classList.remove('is-invalid','is-valid');
            return;
        }
        userTimer = setTimeout(() => {
            fetch('api_check.php?type=username&v=' + encodeURIComponent(v))
                .then(r => r.json())
                .then(d => {
                    if (d.taken) {
                        hint.innerHTML = '<i class="fas fa-times-circle me-1"></i>Username already taken';
                        hint.style.color = '#C0392B';
                        this.classList.add('is-invalid');
                        this.classList.remove('is-valid');
                    } else {
                        hint.innerHTML = '<i class="fas fa-check-circle me-1"></i>Username available';
                        hint.style.color = '#1E8449';
                        this.classList.remove('is-invalid');
                        this.classList.add('is-valid');
                    }
                })
                .catch(() => {});
        }, 400);
    });
}

const emailInput = document.getElementById('email');
if (emailInput) {
    emailInput.addEventListener('input', function () {
        clearTimeout(emailTimer);
        const v = this.value.trim();
        if (!v || !this.checkValidity()) {
            this.classList.remove('is-valid','is-invalid');
            return;
        }
        emailTimer = setTimeout(() => {
            fetch('api_check.php?type=email&v=' + encodeURIComponent(v))
                .then(r => r.json())
                .then(d => {
                    if (d.taken) {
                        this.classList.add('is-invalid');
                        this.classList.remove('is-valid');
                    } else {
                        this.classList.remove('is-invalid');
                        this.classList.add('is-valid');
                    }
                })
                .catch(() => {});
        }, 400);
    });
}

/* ============================================================
   FORM AUTO-SAVE
   ============================================================ */
const form = document.getElementById('regForm');
const SAVE_KEY = 'ug_tvc_reg_draft';

try {
    const saved = JSON.parse(localStorage.getItem(SAVE_KEY) || 'null');
    if (saved && form) {
        Object.entries(saved).forEach(([name, value]) => {
            const el = form.querySelector(`[name="${name}"]`);
            if (el && el.type !== 'password' && el.type !== 'checkbox' && !el.value) {
                el.value = value;
            }
        });
    }
} catch (e) {}

let saveTimer;
if (form) {
    form.addEventListener('input', function () {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            const data = {};
            form.querySelectorAll('input, select, textarea').forEach(el => {
                if (el.name && el.type !== 'password' && el.type !== 'checkbox') {
                    data[el.name] = el.value;
                }
            });
            try { localStorage.setItem(SAVE_KEY, JSON.stringify(data)); } catch (e) {}
        }, 800);
    });
}

if (form) {
    form.addEventListener('submit', function () {
        try { localStorage.removeItem(SAVE_KEY); } catch (e) {}
        const btn = document.getElementById('submitBtn');
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Creating account...';
        }
    });
}

/* ============================================================
   TERMS CHECKBOX
   ============================================================ */
const termsBox = document.getElementById('terms');
if (termsBox) {
    termsBox.addEventListener('change', function () {
        if (this.checked) this.classList.remove('is-invalid');
    });
}

/* ============================================================
   WELCOME ALERT (once per session)
   ============================================================ */
if (!sessionStorage.getItem('ug_reg_welcome')) {
    sessionStorage.setItem('ug_reg_welcome', '1');
    setTimeout(() => {
        Swal.fire({
            title: '🎓 Welcome to Ugenya TVC!',
            html: 'Register for <strong style="color:#1B6B3A;">Career Week 2026</strong> in just 3 quick steps.',
            icon: 'info',
            iconColor: '#C99A00',
            confirmButtonColor: '#1B6B3A',
            confirmButtonText: 'Let\'s go!',
            timer: 8000,
            timerProgressBar: true
        });
    }, 1200);
}

/* Set default step */
showStep(1);
</script>
</body>
</html>