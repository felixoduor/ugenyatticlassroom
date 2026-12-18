<?php
require_once __DIR__ . '/functions.php';
require_login();
if (!is_admin()) { flash('error', 'Access denied. Admins only.'); redirect('dashboard.php'); }

$pageTitle = 'Admin Control Center';
$user = current_user();

/* ============================================================
   CONSTANTS
   ============================================================ */
const VALID_ROLES = ['super_admin', 'admin', 'committee', 'participant'];

/* ============================================================
   HANDLE ACTIONS
   ============================================================ */

/* --- Change user role --- */
if (is_post() && ($_POST['action'] ?? '') === 'user_role') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $uid  = (int)($_POST['user_id'] ?? 0);
        $role = sanitize($_POST['role'] ?? '');

        if (!in_array($role, VALID_ROLES, true)) {
            flash('error', 'Invalid role selected.');
        } elseif ($uid === (int)$user['id']) {
            flash('error', 'You cannot change your own role.');
        } elseif ($uid <= 0) {
            flash('error', 'Invalid user.');
        } else {
            $target = db()->fetchOne("SELECT id, full_name FROM users WHERE id = ?", [$uid]);
            if (!$target) {
                flash('error', 'User not found.');
            } else {
                db()->update('users', ['role' => $role], ['id' => $uid]);
                log_activity('role_change', "User #$uid ({$target['full_name']}) → $role");
                flash('success', "Role of {$target['full_name']} updated to $role.");
            }
        }
        redirect('admin.php?tab=users');
    }
}

/* --- Toggle user active/inactive --- */
if (isset($_GET['toggle_user']) && is_admin()) {
    $uid = (int)$_GET['toggle_user'];

    if ($uid === (int)$user['id']) {
        flash('error', 'You cannot deactivate yourself.');
    } elseif ($uid <= 0) {
        flash('error', 'Invalid user.');
    } else {
        $target = db()->fetchOne("SELECT is_active, full_name FROM users WHERE id = ?", [$uid]);
        if ($target) {
            $newState = $target['is_active'] ? 0 : 1;
            db()->update('users', ['is_active' => $newState], ['id' => $uid]);
            log_activity('user_toggle', "User #$uid ({$target['full_name']}) → " . ($newState ? 'Active' : 'Inactive'));
            flash('success', "{$target['full_name']} is now " . ($newState ? 'active' : 'inactive') . '.');
        } else {
            flash('error', 'User not found.');
        }
    }
    redirect('admin.php?tab=users');
}

/* --- Delete user --- */
if (isset($_GET['del_user']) && is_admin()) {
    $uid = (int)$_GET['del_user'];

    if ($uid === (int)$user['id']) {
        flash('error', 'You cannot delete yourself.');
    } elseif ($uid <= 0) {
        flash('error', 'Invalid user.');
    } else {
        $target = db()->fetchOne("SELECT full_name, username FROM users WHERE id = ?", [$uid]);
        if ($target) {
            db()->delete('users', ['id' => $uid]);
            log_activity('user_delete', "Deleted user #$uid ({$target['username']} — {$target['full_name']})");
            flash('success', "User {$target['full_name']} has been deleted.");
        } else {
            flash('error', 'User not found.');
        }
    }
    redirect('admin.php?tab=users');
}

/* --- Create user --- */
if (is_post() && ($_POST['action'] ?? '') === 'user_create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $uname = sanitize($_POST['username'] ?? '');
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        $full  = sanitize($_POST['full_name'] ?? '');
        $role  = sanitize($_POST['role'] ?? 'participant');
        $pass  = $_POST['password'] ?? '';
        $dept  = (int)($_POST['department_id'] ?? 0);

        if (!$uname || !$email || !$full || strlen($pass) < 8) {
            flash('error', 'All fields required. Password must be at least 8 characters.');
        } elseif (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $uname)) {
            flash('error', 'Username must be 3–30 characters (letters, numbers, underscore).');
        } elseif (!in_array($role, VALID_ROLES, true)) {
            flash('error', 'Invalid role.');
        } elseif (db()->fetchOne("SELECT id FROM users WHERE username = ? OR email = ?", [$uname, $email])) {
            flash('error', 'Username or email already exists.');
        } else {
            $newId = db()->insert('users', [
                'username'      => $uname,
                'email'         => $email,
                'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
                'full_name'     => $full,
                'role'          => $role,
                'department_id' => $dept ?: null,
                'is_active'     => 1
            ]);
            log_activity('user_create', "Created user #$newId ($uname) with role $role");
            flash('success', "User $full created successfully!");
        }
        redirect('admin.php?tab=users');
    }
}

/* --- Reset user password --- */
if (is_post() && ($_POST['action'] ?? '') === 'user_password') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $uid = (int)($_POST['user_id'] ?? 0);
        $new = $_POST['new_password'] ?? '';

        if (strlen($new) < 8) {
            flash('error', 'Password must be at least 8 characters.');
        } elseif ($uid <= 0) {
            flash('error', 'Invalid user.');
        } else {
            $target = db()->fetchOne("SELECT full_name FROM users WHERE id = ?", [$uid]);
            if (!$target) {
                flash('error', 'User not found.');
            } else {
                db()->update('users', [
                    'password_hash'   => password_hash($new, PASSWORD_DEFAULT),
                    'login_attempts'  => 0,
                    'locked_until'    => null
                ], ['id' => $uid]);
                log_activity('user_password_reset', "Reset password for user #$uid ({$target['full_name']})");
                flash('success', "Password reset for {$target['full_name']}.");
            }
        }
        redirect('admin.php?tab=users');
    }
}

/* --- Bulk broadcast --- */
if (is_post() && ($_POST['action'] ?? '') === 'broadcast') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $title = sanitize($_POST['title'] ?? '');
        $msg   = sanitize($_POST['message'] ?? '');

        if (!$title || !$msg) {
            flash('error', 'Title and message are required.');
        } else {
            $activeUsers = db()->fetchAll("SELECT id FROM users WHERE is_active = 1");
            $sentCount = 0;
            foreach ($activeUsers as $au) {
                db()->insert('notifications', [
                    'user_id' => (int)$au['id'],
                    'title'   => $title,
                    'message' => $msg,
                    'type'    => 'broadcast'
                ]);
                $sentCount++;
            }
            log_activity('broadcast', "Broadcast sent to $sentCount users: $title");
            flash('success', "Broadcast sent to $sentCount user" . ($sentCount === 1 ? '' : 's') . "!");
        }
        redirect('admin.php?tab=broadcast');
    }
}

/* --- Clear old activity log --- */
if (isset($_GET['clear_log']) && is_admin()) {
    $stmt = db()->query("DELETE FROM activity_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
    $deleted = $stmt->rowCount();
    log_activity('log_clear', "Cleared $deleted old log entries");
    flash('success', "Cleared $deleted log entr" . ($deleted === 1 ? 'y' : 'ies') . " older than 30 days.");
    redirect('admin.php?tab=logs');
}

/* ============================================================
   STATS & DATA
   ============================================================ */
$tab = $_GET['tab'] ?? 'overview';
if (!in_array($tab, ['overview','users','broadcast','logs','system'], true)) $tab = 'overview';

$counts = [
    'users'        => db()->count('users'),
    'admins'       => (int)(db()->fetchOne("SELECT COUNT(*) c FROM users WHERE role IN ('admin','super_admin')")['c'] ?? 0),
    'events'       => db()->count('events'),
    'participants' => db()->count('participants'),
    'innovations'  => db()->count('innovations'),
    'talks'        => db()->count('career_talks'),
    'skills'       => db()->count('skills'),
    'sponsors'     => db()->count('sponsors'),
    'tasks'        => db()->count('tasks'),
    'feedback'     => db()->count('feedback'),
];

$recentUsers = db()->fetchAll("SELECT * FROM users ORDER BY created_at DESC LIMIT 5");

$recentLogs = db()->fetchAll("
    SELECT a.*, u.full_name
    FROM activity_log a
    LEFT JOIN users u ON u.id = a.user_id
    ORDER BY a.created_at DESC
    LIMIT 20
");

$allUsers = db()->fetchAll("
    SELECT u.*, d.name AS dept_name
    FROM users u
    LEFT JOIN departments d ON d.id = u.department_id
    ORDER BY u.created_at DESC
");

$departments = db()->fetchAll("SELECT id, name FROM departments ORDER BY name");

$loginsByDay = db()->fetchAll("
    SELECT DATE(created_at) AS d, COUNT(*) AS c
    FROM activity_log
    WHERE action = 'login' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(created_at)
    ORDER BY d
");

include 'header.php';
?>

<div class="container py-5">

  <!-- ============= HEADER ============= -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon mb-0" style="background:linear-gradient(135deg,var(--primary),var(--accent-2))">
        <i class="fas fa-shield-halved"></i>
      </div>
      <div>
        <h2 class="fw-bold mb-0">Admin Control Center</h2>
        <p class="text-muted mb-0 small">
          Signed in as <strong><?= e($user['full_name']) ?></strong>
          <span class="badge-soft badge-primary ms-2"><?= e($user['role']) ?></span>
        </p>
      </div>
    </div>
    <div class="d-flex gap-2">
      <a href="reports.php" class="btn btn-outline-secondary"><i class="fas fa-chart-line me-1"></i>Reports</a>
      <a href="settings.php" class="btn btn-primary-custom text-white"><i class="fas fa-cog me-1"></i>Settings</a>
    </div>
  </div>

  <!-- ============= TABS ============= -->
  <ul class="nav nav-pills flex-wrap gap-2 mb-4">
    <?php
    $tabs = [
        'overview'  => ['Overview',  'fas fa-gauge'],
        'users'     => ['Users',     'fas fa-users'],
        'broadcast' => ['Broadcast', 'fas fa-bullhorn'],
        'logs'      => ['Activity',  'fas fa-history'],
        'system'    => ['System',    'fas fa-server'],
    ];
    foreach ($tabs as $key => $meta):
      $active = $tab === $key;
    ?>
      <li class="nav-item">
        <a href="admin.php?tab=<?= $key ?>"
           class="nav-link <?= $active ? 'active' : '' ?>"
           style="<?= $active ? 'background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff' : 'color:var(--dark)' ?>">
          <i class="<?= $meta[1] ?> me-1"></i><?= $meta[0] ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>

  <!-- ============================================================
       TAB: OVERVIEW
       ============================================================ -->
  <?php if ($tab === 'overview'): ?>
    <div class="row g-3 mb-4">
      <?php
      $cards = [
        ['Users',        $counts['users'],        'fas fa-users',          'var(--primary)',  'admin.php?tab=users'],
        ['Admins',       $counts['admins'],       'fas fa-user-shield',    'var(--accent-2)', 'admin.php?tab=users'],
        ['Events',       $counts['events'],       'fas fa-calendar',       'var(--accent)',   'events.php'],
        ['Participants', $counts['participants'], 'fas fa-user-friends',   'var(--teal)',     'participants.php'],
        ['Innovations',  $counts['innovations'],  'fas fa-lightbulb',      '#f1c40f',         'innovations.php'],
        ['Talks',        $counts['talks'],        'fas fa-microphone',     '#3498db',         'talks.php'],
        ['Skills',       $counts['skills'],       'fas fa-tools',          '#e67e22',         'skills.php'],
        ['Sponsors',     $counts['sponsors'],     'fas fa-handshake',      '#9b59b6',         'sponsors.php'],
        ['Tasks',        $counts['tasks'],        'fas fa-list-check',     '#e74c3c',         'tasks.php'],
        ['Feedback',     $counts['feedback'],     'fas fa-comments',       '#16a085',         'feedback.php'],
      ];
      foreach ($cards as $c): ?>
        <div class="col-6 col-md-4 col-lg-3 col-xl-2">
          <a href="<?= e($c[4]) ?>" class="text-decoration-none">
            <div class="stat-card text-center h-100" style="border-left-color:<?= e($c[3]) ?>">
              <div class="card-icon mx-auto mb-2" style="width:44px;height:44px;font-size:1.1rem;background:<?= e($c[3]) ?>">
                <i class="<?= e($c[2]) ?>"></i>
              </div>
              <div class="stat-num" style="color:<?= e($c[3]) ?>;font-size:1.6rem"><?= (int)$c[1] ?></div>
              <div class="stat-label" style="font-size:.72rem"><?= e($c[0]) ?></div>
            </div>
          </a>
        </div>
      <?php endforeach; ?>
    </div>

    <div class="row g-4">
      <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
          <h5 class="fw-bold mb-3"><i class="fas fa-user-plus me-2" style="color:var(--primary)"></i>New Users (Last 5)</h5>
          <?php foreach ($recentUsers as $ru): ?>
            <div class="d-flex align-items-center gap-3 py-2 border-bottom">
              <div class="avatar-sm" style="background:linear-gradient(135deg,var(--primary),var(--accent-2));color:#fff">
                <?= strtoupper(substr($ru['full_name'], 0, 1)) ?>
              </div>
              <div class="flex-grow-1">
                <div class="fw-semibold small"><?= e($ru['full_name']) ?></div>
                <div class="text-muted" style="font-size:.75rem"><?= e($ru['email']) ?></div>
              </div>
              <span class="badge-soft badge-primary"><?= e($ru['role']) ?></span>
            </div>
          <?php endforeach; ?>
          <?php if (!$recentUsers): ?>
            <p class="text-muted small mb-0">No users yet.</p>
          <?php endif; ?>
        </div>
      </div>

      <div class="col-lg-6">
        <div class="card-modern p-4 h-100">
          <h5 class="fw-bold mb-3"><i class="fas fa-chart-column me-2" style="color:var(--accent)"></i>Logins (Last 7 Days)</h5>
          <?php
          $maxLogins = !empty($loginsByDay) ? max(array_column($loginsByDay, 'c')) : 1;
          foreach ($loginsByDay as $d):
          ?>
            <div class="mb-3">
              <div class="d-flex justify-content-between small mb-1">
                <span><?= date('D, M j', strtotime($d['d'])) ?></span>
                <strong><?= (int)$d['c'] ?></strong>
              </div>
              <div class="progress progress-thin">
                <div class="progress-bar"
                     style="width:<?= $maxLogins > 0 ? ($d['c'] / $maxLogins) * 100 : 0 ?>%;
                            background:linear-gradient(90deg,var(--primary),var(--accent-2))"></div>
              </div>
            </div>
          <?php endforeach; ?>
          <?php if (!$loginsByDay): ?>
            <p class="text-muted small mb-0">No login data yet.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: USERS
       ============================================================ -->
  <?php if ($tab === 'users'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="fw-bold mb-0">
        <i class="fas fa-users me-2" style="color:var(--primary)"></i>
        All Users (<?= count($allUsers) ?>)
      </h5>
      <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#newUserModal">
        <i class="fas fa-user-plus me-1"></i>New User
      </button>
    </div>

    <div class="table-responsive table-modern">
      <table class="table mb-0">
        <thead>
          <tr>
            <th>User</th>
            <th>Role</th>
            <th>Department</th>
            <th>Last Login</th>
            <th>Status</th>
            <th style="width:180px">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($allUsers as $u):
            $isSelf = ((int)$u['id'] === (int)$user['id']);
          ?>
            <tr>
              <td>
                <div class="d-flex align-items-center gap-2">
                  <div class="avatar-sm" style="background:linear-gradient(135deg,var(--primary),var(--accent-2));color:#fff">
                    <?= strtoupper(substr($u['full_name'], 0, 1)) ?>
                  </div>
                  <div>
                    <div class="fw-semibold small">
                      <?= e($u['full_name']) ?>
                      <?php if ($isSelf): ?>
                        <span class="badge-soft badge-info ms-1" style="font-size:.6rem">You</span>
                      <?php endif; ?>
                    </div>
                    <div class="text-muted" style="font-size:.72rem">
                      <?= e($u['username']) ?> · <?= e($u['email']) ?>
                    </div>
                  </div>
                </div>
              </td>
              <td>
                <?php if ($isSelf): ?>
                  <span class="badge-soft badge-primary"><?= e($u['role']) ?></span>
                <?php else: ?>
                  <form method="post" class="d-flex gap-1">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="user_role">
                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                    <select name="role" class="form-select form-select-sm" style="min-width:130px" onchange="this.form.submit()">
                      <?php foreach (VALID_ROLES as $r): ?>
                        <option value="<?= $r ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= $r ?></option>
                      <?php endforeach; ?>
                    </select>
                  </form>
                <?php endif; ?>
              </td>
              <td class="small"><?= e($u['dept_name'] ?? '—') ?></td>
              <td class="small text-muted">
                <?= $u['last_login'] ? time_ago($u['last_login']) : 'Never' ?>
              </td>
              <td>
                <span class="badge-soft badge-<?= $u['is_active'] ? 'success' : 'danger' ?>">
                  <?= $u['is_active'] ? 'Active' : 'Inactive' ?>
                </span>
              </td>
              <td>
                <div class="d-flex gap-1">
                  <button class="btn btn-sm btn-outline-primary"
                          data-bs-toggle="modal" data-bs-target="#pwd<?= (int)$u['id'] ?>"
                          title="Reset password">
                    <i class="fas fa-key"></i>
                  </button>

                  <?php if (!$isSelf): ?>
                    <a href="admin.php?toggle_user=<?= (int)$u['id'] ?>"
                       class="btn btn-sm btn-outline-warning"
                       title="Toggle status"
                       onclick="event.preventDefault();confirmDelete(this.href,'Toggle status for <?= e($u['full_name']) ?>?')">
                      <i class="fas fa-power-off"></i>
                    </a>
                    <a href="admin.php?del_user=<?= (int)$u['id'] ?>"
                       class="btn btn-sm btn-outline-danger"
                       title="Delete user"
                       onclick="event.preventDefault();confirmDelete(this.href,'Permanently delete <?= e($u['full_name']) ?>?')">
                      <i class="fas fa-trash"></i>
                    </a>
                  <?php endif; ?>
                </div>

                <!-- Reset Password Modal -->
                <div class="modal fade" id="pwd<?= (int)$u['id'] ?>" tabindex="-1">
                  <div class="modal-dialog">
                    <form method="post" class="modal-content">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="user_password">
                      <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                      <div class="modal-header">
                        <h5 class="modal-title">Reset Password: <?= e($u['full_name']) ?></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                      </div>
                      <div class="modal-body">
                        <label class="form-label">New Password (min 8 chars)</label>
                        <input type="text" name="new_password" class="form-control" required minlength="8">
                        <div class="small text-muted mt-2">
                          <i class="fas fa-info-circle me-1"></i>
                          This will also unlock the account if it was locked.
                        </div>
                      </div>
                      <div class="modal-footer">
                        <button class="btn btn-primary-custom text-white">Reset Password</button>
                      </div>
                    </form>
                  </div>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- New User Modal -->
    <div class="modal fade" id="newUserModal" tabindex="-1">
      <div class="modal-dialog modal-lg">
        <form method="post" class="modal-content">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="user_create">
          <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
            <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>Create User</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body row g-3">
            <div class="col-md-6">
              <label class="form-label">Full Name *</label>
              <input type="text" name="full_name" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Username *</label>
              <input type="text" name="username" class="form-control" required
                     pattern="[a-zA-Z0-9_]{3,30}"
                     title="3–30 characters (letters, numbers, underscore)">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email *</label>
              <input type="email" name="email" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Role *</label>
              <select name="role" class="form-select" required>
                <option value="participant">Participant</option>
                <option value="committee">Committee</option>
                <option value="admin">Admin</option>
                <option value="super_admin">Super Admin</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Department</label>
              <select name="department_id" class="form-select">
                <option value="">—</option>
                <?php foreach ($departments as $d): ?>
                  <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Password * (min 8)</label>
              <input type="text" name="password" class="form-control" required minlength="8">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
            <button class="btn btn-primary-custom text-white"><i class="fas fa-save me-1"></i>Create User</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: BROADCAST
       ============================================================ -->
  <?php if ($tab === 'broadcast'): ?>
    <div class="row g-4">
      <div class="col-lg-7">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3">
            <i class="fas fa-bullhorn me-2" style="color:var(--accent)"></i>Send Broadcast Notification
          </h5>
          <p class="text-muted small">This will send an in-app notification to every active user.</p>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="broadcast">
            <div class="mb-3">
              <label class="form-label">Title *</label>
              <input type="text" name="title" class="form-control" required
                     placeholder="e.g. Registration closes tomorrow!">
            </div>
            <div class="mb-3">
              <label class="form-label">Message *</label>
              <textarea name="message" rows="5" class="form-control" required
                        placeholder="Write the notification body..."></textarea>
            </div>
            <button class="btn btn-primary-custom text-white">
              <i class="fas fa-paper-plane me-1"></i>Send to All Users
            </button>
          </form>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3">
            <i class="fas fa-info-circle me-2" style="color:var(--primary)"></i>Tips
          </h5>
          <ul class="small text-muted mb-0">
            <li>Keep titles short — they appear on notification badges.</li>
            <li>Use broadcasts for urgent info: deadlines, venue changes, schedule updates.</li>
            <li>Sent notifications appear on each user's <strong>notifications.php</strong> page.</li>
            <li>Users can mark items as read individually.</li>
            <li>Broadcast action is logged in the Activity tab.</li>
          </ul>
        </div>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: LOGS
       ============================================================ -->
  <?php if ($tab === 'logs'): ?>
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="fw-bold mb-0">
        <i class="fas fa-history me-2" style="color:var(--primary)"></i>Recent Activity
      </h5>
      <a href="admin.php?clear_log=1" class="btn btn-outline-danger"
         onclick="event.preventDefault();confirmDelete(this.href,'Clear logs older than 30 days?')">
        <i class="fas fa-broom me-1"></i>Clear Old Logs
      </a>
    </div>

    <div class="table-responsive table-modern">
      <table class="table mb-0">
        <thead>
          <tr><th>Time</th><th>User</th><th>Action</th><th>Description</th><th>IP</th></tr>
        </thead>
        <tbody>
          <?php foreach ($recentLogs as $l): ?>
            <tr>
              <td class="small text-muted"><?= time_ago($l['created_at']) ?></td>
              <td class="small"><?= e($l['full_name'] ?? 'System') ?></td>
              <td><span class="badge-soft badge-primary"><?= e($l['action']) ?></span></td>
              <td class="small"><?= e($l['description']) ?></td>
              <td class="small text-muted"><?= e($l['ip_address'] ?? '—') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recentLogs): ?>
            <tr><td colspan="5" class="text-center text-muted py-4">No activity yet.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  <!-- ============================================================
       TAB: SYSTEM
       ============================================================ -->
  <?php if ($tab === 'system'): ?>
    <div class="row g-4">
      <div class="col-lg-6">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3"><i class="fas fa-server me-2" style="color:var(--primary)"></i>Server Info</h5>
          <table class="table table-sm mb-0">
            <tr><td class="text-muted">PHP Version</td><td><strong><?= PHP_VERSION ?></strong></td></tr>
            <tr><td class="text-muted">Server Software</td><td><strong><?= e($_SERVER['SERVER_SOFTWARE'] ?? 'N/A') ?></strong></td></tr>
            <tr><td class="text-muted">Database</td><td><strong><?= e(DB_NAME) ?></strong></td></tr>
            <tr><td class="text-muted">Host</td><td><strong><?= e(DB_HOST) ?></strong></td></tr>
            <tr><td class="text-muted">Server Time</td><td><strong><?= date('D, M j, Y g:i A') ?></strong></td></tr>
            <tr><td class="text-muted">Timezone</td><td><strong><?= e(date_default_timezone_get()) ?></strong></td></tr>
            <tr><td class="text-muted">Event Start</td><td><strong><?= e(EVENT_START) ?></strong></td></tr>
            <tr><td class="text-muted">Event End</td><td><strong><?= e(EVENT_END) ?></strong></td></tr>
            <tr><td class="text-muted">Max Login Attempts</td><td><strong><?= (int)MAX_LOGIN_ATTEMPTS ?></strong></td></tr>
          </table>
        </div>
      </div>
      <div class="col-lg-6">
        <div class="card-modern p-4">
          <h5 class="fw-bold mb-3">
            <i class="fas fa-database me-2" style="color:var(--accent)"></i>Table Counts
          </h5>
          <?php
          $tables = [
              'users','events','participants','innovations','career_talks',
              'skills','skill_sessions','sponsors','venues','tasks',
              'resources','feedback','certificates','notifications','activity_log'
          ];
          foreach ($tables as $t):
              try { $c = db()->count($t); } catch (Throwable $e) { $c = '—'; }
          ?>
            <div class="d-flex justify-content-between small border-bottom py-2">
              <span class="text-muted"><i class="fas fa-table me-1"></i><?= e($t) ?></span>
              <strong><?= is_int($c) ? (int)$c : e($c) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>

</div>

<?php include 'footer.php'; ?>