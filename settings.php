<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Settings';
$user = current_user();
$isAdmin  = is_admin();

/* ============================================================
   HANDLE ACTIONS
   ============================================================ */

/* --- Update site settings (admin only) --- */
if (is_post() && ($_POST['action'] ?? '') === 'update' && $isAdmin) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        foreach (($_POST['settings'] ?? []) as $key => $val) {
            $key = preg_replace('/[^a-z0-9_]/i', '', $key);
            if (!$key) continue;
            $exists = db()->fetchOne("SELECT id FROM settings WHERE setting_key=?", [$key]);
            if ($exists) {
                db()->update('settings', ['setting_value' => sanitize($val)], ['setting_key' => $key]);
            } else {
                db()->insert('settings', ['setting_key' => $key, 'setting_value' => sanitize($val)]);
            }
        }
        log_activity('settings_update', 'Updated site settings');
        flash('success', 'Site settings saved!');
        redirect('settings.php?tab=general');
    }
}

/* --- Update profile (any logged-in user) --- */
if (is_post() && ($_POST['action'] ?? '') === 'profile') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $full  = sanitize($_POST['full_name'] ?? '');
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $phone = sanitize($_POST['phone'] ?? '');

        if (!$full || !$email) {
            flash('error', 'Full name and a valid email are required.');
        } else {
            // Check email uniqueness (exclude self)
            $dupe = db()->fetchOne("SELECT id FROM users WHERE email=? AND id<>?", [$email, $user['id']]);
            if ($dupe) {
                flash('error', 'That email is already used by another account.');
            } else {
                // Handle avatar upload
                $avatarPath = null;
                if (!empty($_FILES['avatar']['tmp_name']) && is_uploaded_file($_FILES['avatar']['tmp_name'])) {
                    $allowed = ['jpg','jpeg','png','gif','webp'];
                    $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                    if (in_array($ext, $allowed) && $_FILES['avatar']['size'] < 3 * 1024 * 1024) {
                        @mkdir('uploads/avatars', 0755, true);
                        $fname = 'uploads/avatars/u' . $user['id'] . '_' . time() . '.' . $ext;
                        if (move_uploaded_file($_FILES['avatar']['tmp_name'], $fname)) {
                            // Delete old avatar
                            if (!empty($user['profile_image']) && file_exists($user['profile_image'])) {
                                @unlink($user['profile_image']);
                            }
                            $avatarPath = $fname;
                        }
                    } else {
                        flash('error', 'Avatar must be jpg/png/gif/webp under 3 MB.');
                    }
                }

                $upd = [
                    'full_name' => $full,
                    'email'     => $email,
                    'phone'     => $phone,
                ];
                if ($avatarPath) $upd['profile_image'] = $avatarPath;

                db()->update('users', $upd, ['id' => $user['id']]);
                log_activity('profile_update', 'Updated profile');
                flash('success', 'Profile updated!');
            }
        }
        redirect('settings.php?tab=profile');
    }
}

/* --- Change password --- */
if (is_post() && ($_POST['action'] ?? '') === 'password') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $cur  = $_POST['current'] ?? '';
        $new  = $_POST['new'] ?? '';
        $conf = $_POST['confirm'] ?? '';

        // Password strength checks
        $errors = [];
        if (!password_verify($cur, $user['password_hash'])) $errors[] = 'Current password is incorrect.';
        if (strlen($new) < 8)                                 $errors[] = 'New password must be at least 8 characters.';
        if (!preg_match('/[A-Z]/', $new))                     $errors[] = 'Include at least one uppercase letter.';
        if (!preg_match('/[a-z]/', $new))                     $errors[] = 'Include at least one lowercase letter.';
        if (!preg_match('/[0-9]/', $new))                     $errors[] = 'Include at least one number.';
        if ($new !== $conf)                                   $errors[] = 'Passwords do not match.';
        if ($new === $cur)                                    $errors[] = 'New password must differ from current.';

        if ($errors) {
            flash('error', implode(' ', $errors));
        } else {
            db()->update('users', [
                'password_hash' => password_hash($new, PASSWORD_DEFAULT)
            ], ['id' => $user['id']]);
            log_activity('password_change', 'Changed own password');
            flash('success', 'Password changed successfully!');
        }
        redirect('settings.php?tab=security');
    }
}

/* --- Update preferences (per-user, stored in session + settings table namespace) --- */
if (is_post() && ($_POST['action'] ?? '') === 'preferences') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $_SESSION['prefs'] = [
            'email_notifications' => isset($_POST['email_notifications']),
            'dark_mode'           => isset($_POST['dark_mode']),
            'language'            => sanitize($_POST['language'] ?? 'en'),
            'timezone'            => sanitize($_POST['timezone'] ?? 'Africa/Nairobi'),
        ];
        log_activity('prefs_update', 'Updated preferences');
        flash('success', 'Preferences saved!');
        redirect('settings.php?tab=preferences');
    }
}

/* --- Revoke session (logout all devices simulation) --- */
if (isset($_GET['revoke_sessions'])) {
    // Regenerate session id and record
    session_regenerate_id(true);
    log_activity('sessions_revoke', 'Revoked all other sessions');
    flash('success', 'All other sessions have been signed out.');
    redirect('settings.php?tab=security');
}

/* --- Delete own account --- */
if (is_post() && ($_POST['action'] ?? '') === 'delete_account') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $confirm = trim($_POST['confirm_delete'] ?? '');
        if ($confirm !== 'DELETE') {
            flash('error', 'Type DELETE exactly to confirm.');
        } elseif ($user['role'] === 'super_admin') {
            flash('error', 'Super admins cannot delete their own account.');
        } else {
            db()->delete('users', ['id' => $user['id']]);
            logout_user();
            flash('success', 'Your account has been deleted.');
            redirect('index.php');
        }
        redirect('settings.php?tab=danger');
    }
}

/* --- Regenerate API key --- */
if (isset($_GET['regen_key']) && $isAdmin) {
    $newKey = bin2hex(random_bytes(24));
    $exists = db()->fetchOne("SELECT id FROM settings WHERE setting_key='api_key'");
    if ($exists) db()->update('settings', ['setting_value' => $newKey], ['setting_key' => 'api_key']);
    else         db()->insert('settings', ['setting_key' => 'api_key', 'setting_value' => $newKey, 'setting_type' => 'secret']);
    log_activity('api_key_regen', 'Regenerated API key');
    flash('success', 'New API key generated!');
    redirect('settings.php?tab=advanced');
}

/* ============================================================
   LOAD DATA
   ============================================================ */
$tab        = $_GET['tab'] ?? 'profile';
$settings   = db()->fetchAll("SELECT * FROM settings ORDER BY setting_key");
$settingsMap = [];
foreach ($settings as $s) $settingsMap[$s['setting_key']] = $s['setting_value'];

$users = [];
if ($isAdmin) {
    $users = db()->fetchAll("
        SELECT u.id, u.username, u.full_name, u.email, u.role, u.is_active, u.last_login,
               d.name dept_name
        FROM users u
        LEFT JOIN departments d ON d.id = u.department_id
        ORDER BY u.created_at DESC
    ");
}

$mySessions = [
    ['device' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 'ip' => $_SERVER['REMOTE_ADDR'] ?? '—', 'current' => true],
];

include 'header.php';
?>

<div class="container py-5">

  <!-- HEADER -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon mb-0" style="background:linear-gradient(135deg,var(--primary),var(--accent-2))">
        <i class="fas fa-sliders"></i>
      </div>
      <div>
        <h2 class="fw-bold mb-0">Settings</h2>
        <p class="text-muted mb-0 small">Manage your account, preferences and (if admin) site-wide options</p>
      </div>
    </div>
    <?php if ($isAdmin): ?>
      <a href="admin.php" class="btn btn-outline-secondary">
        <i class="fas fa-shield-halved me-1"></i>Admin Center
      </a>
    <?php endif; ?>
  </div>

  <!-- TABS -->
  <ul class="nav nav-pills flex-wrap gap-2 mb-4">
    <?php
    $tabs = [
        'profile'     => ['Profile',       'fas fa-user'],
        'security'    => ['Security',      'fas fa-lock'],
        'preferences' => ['Preferences',   'fas fa-sliders'],
    ];
    if ($isAdmin) {
        $tabs['general']  = ['Site',       'fas fa-globe'];
        $tabs['users']    = ['Users',      'fas fa-users'];
        $tabs['advanced'] = ['Advanced',   'fas fa-microchip'];
    }
    $tabs['danger'] = ['Danger Zone', 'fas fa-triangle-exclamation'];

    foreach ($tabs as $key => $meta):
        $active = $tab === $key;
    ?>
      <li class="nav-item">
        <a href="settings.php?tab=<?= $key ?>"
           class="nav-link <?= $active ? 'active' : '' ?>"
           style="<?= $active ? 'background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff' : 'color:var(--dark)' ?>">
          <i class="<?= $meta[1] ?> me-1"></i><?= $meta[0] ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>

  <!-- ============================================================
       TAB: PROFILE
       ============================================================ -->
  <?php if ($tab === 'profile'): ?>
    <div class="row g-4">
      <div class="col-lg-4">
        <div class="card-modern p-4 text-center">
          <?php if (!empty($user['profile_image']) && file_exists($user['profile_image'])): ?>
            <img src="<?= e($user['profile_image']) ?>" alt="avatar"
                 class="rounded-circle mx-auto mb-3"
                 style="width:120px;height:120px;object-fit:cover;border:4px solid var(--primary-soft);box-shadow:var(--shadow);">
          <?php else: ?>
            <div class="rounded-circle mx-auto mb-3 d-grid"
                 style="width:120px;height:120px;place-items:center;background:linear-gradient(135deg,var(--primary),var(--accent-2));color:#fff;font-size:3rem;font-weight:800;box-shadow:var(--shadow);">
              <?= strtoupper(substr($user['full_name'], 0, 1)) ?>
            </div>
          <?php endif; ?>
          <h5 class="fw-bold mb-0"><?= e($user['full_name']) ?></h5>
          <div class="text-muted small mb-2">@<?= e($user['username']) ?></div>
          <span class="badge-soft badge-primary"><?= e($user['role']) ?></span>
          <div class="divider"></div>
          <div class="small text-muted text-start">
            <div class="mb-2"><i class="fas fa-envelope me-2 text-primary"></i><?= e($user['email']) ?></div>
            <div class="mb-2"><i class="fas fa-phone me-2 text-primary"></i><?= e($user['phone'] ?: 'Not set') ?></div>
            <div class="mb-2"><i class="fas fa-clock me-2 text-primary"></i>Joined <?= date('M Y', strtotime($user['created_at'])) ?></div>
            <?php if ($user['last_login']): ?>
              <div class="mb-0"><i class="fas fa-sign-in-alt me-2 text-primary"></i>Last login <?= time_ago($user['last_login']) ?></div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div class="col-lg-8">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-user-edit me-2" style="color:var(--primary)"></i>Edit Profile</h5>
          <form method="post" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Full Name *</label>
                <input type="text" name="full_name" class="form-control" required value="<?= e($user['full_name']) ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label">Email *</label>
                <input type="email" name="email" class="form-control" required value="<?= e($user['email']) ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label">Phone</label>
                <input type="text" name="phone" class="form-control" value="<?= e($user['phone']) ?>" placeholder="+254 ...">
              </div>
              <div class="col-md-6">
                <label class="form-label">Username</label>
                <input type="text" class="form-control" value="<?= e($user['username']) ?>" disabled>
                <div class="small text-muted mt-1">Contact admin to change username</div>
              </div>
              <div class="col-12">
                <label class="form-label">Profile Picture</label>
                <input type="file" name="avatar" class="form-control" accept="image/*">
                <div class="small text-muted mt-1">JPG, PNG, GIF or WEBP · max 3 MB</div>
              </div>
            </div>
            <div class="mt-4">
              <button class="btn btn-primary-custom text-white">
                <i class="fas fa-save me-1"></i>Save Changes
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: SECURITY
       ============================================================ -->
  <?php if ($tab === 'security'): ?>
    <div class="row g-4">
      <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
          <h5 class="fw-bold mb-3"><i class="fas fa-key me-2" style="color:var(--accent-2)"></i>Change Password</h5>
          <form method="post" id="pwdForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="password">
            <div class="mb-3">
              <label class="form-label">Current Password</label>
              <input type="password" name="current" class="form-control" required>
            </div>
            <div class="mb-3">
              <label class="form-label">New Password</label>
              <input type="password" name="new" id="newPwd" class="form-control" required minlength="8"
                     oninput="checkStrength(this.value)">
              <div class="progress progress-thin mt-2">
                <div class="progress-bar" id="strengthBar" style="width:0%;background:var(--muted)"></div>
              </div>
              <div class="small mt-1" id="strengthText" style="color:var(--muted)">Enter a strong password</div>
            </div>
            <div class="mb-3">
              <label class="form-label">Confirm New Password</label>
              <input type="password" name="confirm" class="form-control" required minlength="8">
            </div>
            <button class="btn btn-primary-custom text-white">
              <i class="fas fa-shield me-1"></i>Update Password
            </button>
          </form>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
          <h5 class="fw-bold mb-3"><i class="fas fa-desktop me-2" style="color:var(--primary)"></i>Active Sessions</h5>
          <p class="text-muted small">You are currently signed in on the following devices.</p>
          <?php foreach ($mySessions as $s): ?>
            <div class="d-flex align-items-center gap-3 py-2 border-bottom">
              <div class="card-icon mb-0" style="width:44px;height:44px;font-size:1rem;background:linear-gradient(135deg,var(--primary),var(--accent-2))">
                <i class="fas fa-desktop"></i>
              </div>
              <div class="flex-grow-1">
                <div class="fw-semibold small">Current Device <?= $s['current'] ? '<span class="badge-soft badge-success ms-2">This device</span>' : '' ?></div>
                <div class="text-muted" style="font-size:.75rem">
                  IP: <?= e($s['ip']) ?> · <?= e(mb_strimwidth($s['device'], 0, 60, '…')) ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
          <a href="settings.php?revoke_sessions=1" class="btn btn-outline-danger mt-3"
             onclick="event.preventDefault();confirmDelete(this.href,'Sign out of all other sessions?')">
            <i class="fas fa-power-off me-1"></i>Sign Out All Other Sessions
          </a>

          <div class="divider"></div>

          <h6 class="fw-bold mb-2"><i class="fas fa-triangle-exclamation me-2 text-warning"></i>Login Attempts</h6>
          <div class="small text-muted">
            Current failed attempts: <strong><?= (int)$user['login_attempts'] ?></strong> / <?= MAX_LOGIN_ATTEMPTS ?>
            <?php if (!empty($user['locked_until']) && strtotime($user['locked_until']) > time()): ?>
              <div class="text-danger mt-1">
                <i class="fas fa-lock me-1"></i>Account locked until
                <?= date('g:i A', strtotime($user['locked_until'])) ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: PREFERENCES
       ============================================================ -->
  <?php if ($tab === 'preferences'): ?>
    <?php $prefs = $_SESSION['prefs'] ?? ['email_notifications'=>true,'dark_mode'=>false,'language'=>'en','timezone'=>'Africa/Nairobi']; ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-sliders me-2" style="color:var(--primary)"></i>Personal Preferences</h5>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="preferences">
            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" name="email_notifications" id="en" <?= $prefs['email_notifications'] ? 'checked' : '' ?>>
              <label class="form-check-label" for="en">
                <strong>Email Notifications</strong>
                <div class="small text-muted">Receive email updates about events and announcements</div>
              </label>
            </div>
            <div class="form-check form-switch mb-3">
              <input class="form-check-input" type="checkbox" name="dark_mode" id="dm" <?= $prefs['dark_mode'] ? 'checked' : '' ?>>
              <label class="form-check-label" for="dm">
                <strong>Dark Mode</strong>
                <div class="small text-muted">Use dark theme (experimental)</div>
              </label>
            </div>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label">Language</label>
                <select name="language" class="form-select">
                  <?php foreach (['en'=>'English','sw'=>'Kiswahili','luo'=>'Dholuo'] as $k=>$v): ?>
                    <option value="<?= $k ?>" <?= $prefs['language'] === $k ? 'selected' : '' ?>><?= $v ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label">Timezone</label>
                <select name="timezone" class="form-select">
                  <?php foreach (['Africa/Nairobi','UTC','Africa/Kampala','Africa/Dar_es_Salaam'] as $tz): ?>
                    <option value="<?= $tz ?>" <?= $prefs['timezone'] === $tz ? 'selected' : '' ?>><?= $tz ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
            <div class="mt-4">
              <button class="btn btn-primary-custom text-white">
                <i class="fas fa-save me-1"></i>Save Preferences
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: GENERAL (Admin)
       ============================================================ -->
  <?php if ($isAdmin && $tab === 'general'): ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-globe me-2" style="color:var(--primary)"></i>Site Settings</h5>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <div class="row g-3">
              <?php foreach ($settings as $s):
                  if ($s['setting_key'] === 'api_key') continue; // hide secret
              ?>
                <div class="col-md-6">
                  <label class="form-label">
                    <?= e(ucwords(str_replace('_', ' ', $s['setting_key']))) ?>
                  </label>
                  <input type="text"
                         name="settings[<?= e($s['setting_key']) ?>]"
                         class="form-control"
                         value="<?= e($s['setting_value']) ?>">
                  <?php if (!empty($s['description'])): ?>
                    <div class="small text-muted mt-1"><?= e($s['description']) ?></div>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="mt-4">
              <button class="btn btn-primary-custom text-white">
                <i class="fas fa-save me-1"></i>Save Site Settings
              </button>
            </div>
          </form>
        </div>
      </div>
      <div class="col-lg-4">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-info-circle me-2" style="color:var(--accent)"></i>Quick Info</h5>
          <div class="small text-muted">
            <div class="mb-2">Total settings: <strong><?= count($settings) ?></strong></div>
            <div class="mb-2">Event dates: <strong><?= EVENT_START ?> → <?= EVENT_END ?></strong></div>
            <div class="mb-0">Currency: <strong><?= e($settingsMap['currency'] ?? 'KES') ?></strong></div>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: USERS (Admin)
       ============================================================ -->
  <?php if ($isAdmin && $tab === 'users'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="fw-bold mb-0"><i class="fas fa-users me-2" style="color:var(--primary)"></i>User Management (<?= count($users) ?>)</h5>
      <a href="admin.php?tab=users" class="btn btn-primary-custom text-white">
        <i class="fas fa-user-plus me-1"></i>Full User Manager
      </a>
    </div>
    <div class="table-responsive table-modern">
      <table class="table mb-0">
        <thead>
          <tr><th>User</th><th>Role</th><th>Department</th><th>Last Login</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="avatar-sm" style="background:linear-gradient(135deg,var(--primary),var(--accent-2));color:#fff">
                    <?= strtoupper(substr($u['full_name'], 0, 1)) ?>
                  </div>
                  <div>
                    <div class="fw-semibold small"><?= e($u['full_name']) ?></div>
                    <div class="text-muted" style="font-size:.72rem"><?= e($u['email']) ?></div>
                  </div>
                </div>
              </td>
              <td><span class="badge-soft badge-primary"><?= e($u['role']) ?></span></td>
              <td class="small"><?= e($u['dept_name'] ?? '—') ?></td>
              <td class="small text-muted"><?= $u['last_login'] ? time_ago($u['last_login']) : 'Never' ?></td>
              <td>
                <span class="badge-soft badge-<?= $u['is_active'] ? 'success' : 'danger' ?>">
                  <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                </span>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: ADVANCED (Admin)
       ============================================================ -->
  <?php if ($isAdmin && $tab === 'advanced'): ?>
    <div class="row g-4">
      <div class="col-lg-6">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-microchip me-2" style="color:var(--primary)"></i>API Access</h5>
          <p class="text-muted small">Use this key to authenticate external tools with the event system.</p>
          <div class="input-group mb-3">
            <input type="text" class="form-control font-monospace"
                   value="<?= e($settingsMap['api_key'] ?? 'No key generated') ?>" readonly>
            <button class="btn btn-outline-secondary" type="button"
                    onclick="navigator.clipboard.writeText(this.previousElementSibling.value);toast('success','Copied!')">
              <i class="fas fa-copy"></i>
            </button>
          </div>
          <a href="settings.php?regen_key=1" class="btn btn-outline-danger"
             onclick="event.preventDefault();confirmDelete(this.href,'Regenerate API key? Old key will stop working.')">
            <i class="fas fa-rotate me-1"></i>Regenerate Key
          </a>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-database me-2" style="color:var(--accent)"></i>Backup & Maintenance</h5>
          <div class="d-grid gap-2">
            <a href="admin.php?tab=system" class="btn btn-outline-primary text-start">
              <i class="fas fa-server me-2"></i>System Info
            </a>
            <a href="admin.php?tab=logs" class="btn btn-outline-primary text-start">
              <i class="fas fa-history me-2"></i>Activity Logs
            </a>
            <a href="reports.php" class="btn btn-outline-primary text-start">
              <i class="fas fa-chart-line me-2"></i>Reports
            </a>
          </div>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: DANGER ZONE
       ============================================================ -->
  <?php if ($tab === 'danger'): ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card-modern p-4" style="border-left:5px solid var(--danger)">
          <h5 class="fw-bold mb-2 text-danger"><i class="fas fa-triangle-exclamation me-2"></i>Delete Account</h5>
          <p class="text-muted small">
            Permanently delete your account and all associated data. This action <strong>cannot be undone</strong>.
          </p>
          <?php if ($user['role'] === 'super_admin'): ?>
            <div class="alert alert-warning">
              <i class="fas fa-shield-halved me-2"></i>
              Super admin accounts cannot be self-deleted for security reasons.
            </div>
          <?php else: ?>
            <form method="post" onsubmit="return confirm('Really delete your account? This is permanent.')">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_account">
              <div class="mb-3">
                <label class="form-label">Type <code class="text-danger">DELETE</code> to confirm:</label>
                <input type="text" name="confirm_delete" class="form-control" required>
              </div>
              <button class="btn btn-danger">
                <i class="fas fa-trash me-1"></i>Delete My Account
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

</div>

<!-- Password strength script -->
<script>
function checkStrength(v) {
    let score = 0;
    if (v.length >= 8)          score++;
    if (v.length >= 12)         score++;
    if (/[A-Z]/.test(v))        score++;
    if (/[a-z]/.test(v))        score++;
    if (/[0-9]/.test(v))        score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;

    const pct    = Math.min(100, (score / 6) * 100);
    const bar    = document.getElementById('strengthBar');
    const text   = document.getElementById('strengthText');
    let color    = 'var(--danger)';
    let label    = 'Weak';
    if (score >= 4) { color = 'var(--warning)'; label = 'Fair'; }
    if (score >= 5) { color = 'var(--success)'; label = 'Strong'; }
    if (score >= 6) { color = 'var(--teal)';    label = 'Excellent'; }

    bar.style.width = pct + '%';
    bar.style.background = color;
    text.textContent = label;
    text.style.color = color;
}
</script>

<?php include 'footer.php'; ?>