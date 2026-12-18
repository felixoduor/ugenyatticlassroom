<?php
require_once __DIR__ . '/functions.php';
require_login();
if (!is_admin() && !is_committee()) { flash('error','Access denied.'); redirect('dashboard.php'); }
$pageTitle = 'Committee Members';

/* ============================================================
   ROLE LIBRARY — default descriptions per position
   ============================================================ */
$ROLE_LIBRARY = [
    'Chairperson'         => ['icon' => 'fas fa-crown',        'color' => '#f4a300', 'desc' => 'Leads the committee, chairs meetings, approves major decisions, and represents the committee to organizers.'],
    'Vice Chairperson'    => ['icon' => 'fas fa-user-tie',     'color' => '#e67e22', 'desc' => 'Assists the chairperson and deputises when they are unavailable. Coordinates sub-committee work.'],
    'Secretary'           => ['icon' => 'fas fa-pen-fancy',    'color' => '#3498db', 'desc' => 'Records minutes, manages correspondence, maintains committee records and schedules meetings.'],
    'Treasurer'           => ['icon' => 'fas fa-coins',        'color' => '#2ecc71', 'desc' => 'Manages committee finances, tracks budget, approves expenditures and prepares financial reports.'],
    'Coordinator'         => ['icon' => 'fas fa-diagram-project','color' => '#9b59b6', 'desc' => 'Oversees day-to-day activities, liaises between sub-committees and ensures task delivery.'],
    'Publicity Officer'   => ['icon' => 'fas fa-bullhorn',     'color' => '#e91e63', 'desc' => 'Handles promotion, social media, branding, press releases and public communications.'],
    'Logistics Officer'   => ['icon' => 'fas fa-truck',        'color' => '#16a085', 'desc' => 'Coordinates transport, equipment, setup, venue logistics and material distribution.'],
    'Finance Officer'     => ['icon' => 'fas fa-calculator',   'color' => '#27ae60', 'desc' => 'Supports the treasurer, prepares quotations, tracks invoices and reconciles budgets.'],
    'Security Officer'    => ['icon' => 'fas fa-shield-halved','color' => '#34495e', 'desc' => 'Ensures safety of attendees, manages crowd control, first aid and emergency response.'],
    'Media Officer'       => ['icon' => 'fas fa-camera',       'color' => '#8e44ad', 'desc' => 'Photography, videography, live streaming and archiving all event media.'],
    'Welfare Officer'     => ['icon' => 'fas fa-hand-holding-heart','color' => '#e74c3c', 'desc' => 'Handles participant wellbeing, hospitality, catering arrangements and special needs.'],
    'Technical Officer'   => ['icon' => 'fas fa-microchip',    'color' => '#2980b9', 'desc' => 'Sound, lighting, projection, IT setup and technical support across all venues.'],
    'Program Officer'     => ['icon' => 'fas fa-list-check',   'color' => '#f39c12', 'desc' => 'Designs the programme, schedules sessions and coordinates speakers and performers.'],
    'Member'              => ['icon' => 'fas fa-user',         'color' => '#7f8c8d', 'desc' => 'Supports committee activities and assists in executing tasks as assigned.'],
];

/* ============================================================
   COMMITTEE PRESETS
   ============================================================ */
$COMMITTEE_PRESETS = [
    'Organizing Committee'    => 'Overall coordination and leadership of the entire Career Week.',
    'Finance & Budget'        => 'Budgeting, fundraising, expenditure tracking and financial reporting.',
    'Programs & Speakers'     => 'Designs the event programme, invites speakers and manages schedules.',
    'Logistics & Transport'   => 'Manages venues, equipment, transport, materials and setup.',
    'Publicity & Marketing'   => 'Handles promotion, branding, social media and public relations.',
    'Media & Documentation'   => 'Photography, video, live streaming and archival of all event media.',
    'Hospitality & Welfare'   => 'Catering, participant welfare, accommodation and special needs.',
    'Security & Safety'       => 'Crowd control, safety compliance, first aid and emergency response.',
    'Technical & ICT'         => 'Sound, lighting, projection, networking and technical support.',
    'Innovation & Exhibitions'=> 'Coordinates the innovation expo, booths and judging process.',
    'Cultural & Entertainment'=> 'Organizes cultural performances, music, dance and drama.',
    'Sports & Games'          => 'Plans and runs all sports and recreational activities.',
];

/* ============================================================
   ACTIONS
   ============================================================ */

/* CREATE */
if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $role = sanitize($_POST['role']);
        $resp = sanitize($_POST['responsibilities'] ?? '');
        // Auto-fill from library if empty
        if (!$resp && isset($ROLE_LIBRARY[$role])) $resp = $ROLE_LIBRARY[$role]['desc'];

        db()->insert('committee_members', [
            'user_id'          => (int)$_POST['user_id'] ?: null,
            'committee_name'   => sanitize($_POST['committee_name']),
            'role'             => $role,
            'responsibilities' => $resp,
            'appointment_date' => $_POST['appointment_date'] ?: null
        ]);
        log_activity('committee_add', "Added $role");
        flash('success', 'Committee member added!');
        redirect('committee.php');
    }
}

/* UPDATE */
if (is_post() && ($_POST['action'] ?? '') === 'update' && is_admin()) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('committee_members', [
            'user_id'          => (int)$_POST['user_id'] ?: null,
            'committee_name'   => sanitize($_POST['committee_name']),
            'role'             => sanitize($_POST['role']),
            'responsibilities' => sanitize($_POST['responsibilities'] ?? ''),
            'appointment_date' => $_POST['appointment_date'] ?: null
        ], ['id' => (int)$_POST['id']]);
        flash('success', 'Member updated!');
        redirect('committee.php');
    }
}

/* DELETE */
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('committee_members', ['id' => (int)$_GET['delete']]);
    log_activity('committee_delete', 'Removed member');
    flash('success', 'Removed.');
    redirect('committee.php');
}

/* ============================================================
   DATA
   ============================================================ */
$users = db()->fetchAll("SELECT id, full_name, email, role FROM users WHERE is_active=1 ORDER BY full_name");

$search = sanitize($_GET['q'] ?? '');
$sql = "
    SELECT cm.*, u.full_name, u.email, u.phone, u.profile_image, u.role AS user_role
    FROM committee_members cm
    LEFT JOIN users u ON u.id = cm.user_id
";
$params = [];
if ($search) {
    $sql .= " WHERE cm.committee_name LIKE ? OR cm.role LIKE ? OR u.full_name LIKE ?";
    $params = ["%$search%","%$search%","%$search%"];
}
$sql .= " ORDER BY cm.committee_name, cm.role";
$members = db()->fetchAll($sql, $params);

$grouped = [];
foreach ($members as $m) $grouped[$m['committee_name']][] = $m;

/* Stats */
$totalMembers   = count($members);
$totalCommittees = count($grouped);
$roleDistribution = [];
foreach ($members as $m) {
    $roleDistribution[$m['role']] = ($roleDistribution[$m['role']] ?? 0) + 1;
}
arsort($roleDistribution);

include 'header.php';
?>

<div class="container py-5">

  <!-- HEADER -->
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div class="d-flex align-items-center gap-3">
      <div class="card-icon mb-0" style="background:linear-gradient(135deg,var(--primary),var(--accent-2))">
        <i class="fas fa-users-gear"></i>
      </div>
      <div>
        <h2 class="fw-bold mb-0">Committee Members</h2>
        <p class="text-muted mb-0 small">
          <?= $totalMembers ?> members across <?= $totalCommittees ?> committees
        </p>
      </div>
    </div>
    <div class="d-flex gap-2">
      <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#rolesRefModal">
        <i class="fas fa-book me-1"></i>Role Guide
      </button>
      <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addMemberModal">
        <i class="fas fa-user-plus me-1"></i>Add Member
      </button>
    </div>
  </div>

  <!-- KPI CARDS -->
  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="stat-card">
        <div class="stat-num"><?= $totalMembers ?></div>
        <div class="stat-label">Total Members</div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card" style="border-left-color:var(--accent)">
        <div class="stat-num" style="color:var(--accent)"><?= $totalCommittees ?></div>
        <div class="stat-label">Committees</div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="stat-card" style="border-left-color:var(--teal)">
        <div class="stat-num" style="color:var(--teal)"><?= count($roleDistribution) ?></div>
        <div class="stat-label">Unique Roles</div>
      </div>
    </div>
  </div>

  <!-- SEARCH -->
  <div class="card-modern p-3 mb-4">
    <form method="get" class="row g-2 align-items-end">
      <div class="col-md-10">
        <label class="form-label small mb-1">Search</label>
        <input type="text" name="q" class="form-control form-control-sm"
               placeholder="Search member, role or committee..." value="<?= e($search) ?>">
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button class="btn btn-primary-custom text-white btn-sm flex-grow-1">
          <i class="fas fa-search me-1"></i>Search
        </button>
        <?php if ($search): ?>
          <a href="committee.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-rotate"></i></a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- COMMITTEE GROUPS -->
  <?php if ($grouped): foreach ($grouped as $cname => $list):
        $presetDesc = $COMMITTEE_PRESETS[$cname] ?? 'Committee';
  ?>
    <div class="mb-5">
      <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <h5 class="fw-bold mb-0">
          <span class="badge-soft badge-primary me-2"><?= count($list) ?></span>
          <?= e($cname) ?>
        </h5>
        <span class="text-muted small">— <?= e($presetDesc) ?></span>
      </div>

      <div class="row g-3">
        <?php foreach ($list as $m):
            $roleMeta = $ROLE_LIBRARY[$m['role']] ?? ['icon'=>'fas fa-user-tie','color'=>'#6c3fc5','desc'=>''];
            $initial  = strtoupper(substr($m['full_name'] ?? 'U', 0, 1));
        ?>
          <div class="col-md-6 col-lg-4">
            <div class="card-modern p-3 h-100 position-relative">
              <!-- Role ribbon -->
              <div style="position:absolute;top:0;left:0;right:0;height:4px;background:<?= $roleMeta['color'] ?>;"></div>

              <div class="d-flex align-items-start gap-3 mt-2">
                <?php if (!empty($m['profile_image']) && file_exists($m['profile_image'])): ?>
                  <img src="<?= e($m['profile_image']) ?>" alt=""
                       class="rounded-circle"
                       style="width:48px;height:48px;object-fit:cover;flex-shrink:0;">
                <?php else: ?>
                  <div class="avatar-sm"
                       style="width:48px;height:48px;font-size:1.1rem;background:linear-gradient(135deg,<?= $roleMeta['color'] ?>,var(--primary-dark));flex-shrink:0;">
                    <?= $initial ?>
                  </div>
                <?php endif; ?>

                <div class="flex-grow-1 min-width-0">
                  <div class="fw-bold text-truncate"><?= e($m['full_name'] ?? 'Unassigned') ?></div>
                  <span class="badge-soft"
                        style="background:<?= $roleMeta['color'] ?>22;color:<?= $roleMeta['color'] ?>;">
                    <i class="<?= $roleMeta['icon'] ?> me-1"></i><?= e($m['role']) ?>
                  </span>
                </div>

                <?php if (is_admin()): ?>
                  <div class="dropdown">
                    <button class="btn btn-sm btn-link text-muted p-0" data-bs-toggle="dropdown">
                      <i class="fas fa-ellipsis-vertical"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end shadow">
                      <li>
                        <button class="dropdown-item" data-bs-toggle="modal" data-bs-target="#editM<?= (int)$m['id'] ?>">
                          <i class="fas fa-edit me-2"></i>Edit
                        </button>
                      </li>
                      <li><hr class="dropdown-divider"></li>
                      <li>
                        <a class="dropdown-item text-danger"
                           href="committee.php?delete=<?= (int)$m['id'] ?>"
                           onclick="event.preventDefault();confirmDelete(this.href,'Remove this member?')">
                          <i class="fas fa-trash me-2"></i>Remove
                        </a>
                      </li>
                    </ul>
                  </div>
                <?php endif; ?>
              </div>

              <?php if (!empty($m['responsibilities'])): ?>
                <p class="small text-muted mt-3 mb-2" style="line-height:1.55;">
                  <?= e(mb_strimwidth($m['responsibilities'], 0, 130, '…')) ?>
                </p>
              <?php elseif (!empty($roleMeta['desc'])): ?>
                <p class="small text-muted mt-3 mb-2 fst-italic" style="line-height:1.55;">
                  <?= e(mb_strimwidth($roleMeta['desc'], 0, 130, '…')) ?>
                </p>
              <?php endif; ?>

              <div class="d-flex flex-column gap-1 mt-2 pt-2 border-top">
                <?php if ($m['email']): ?>
                  <div class="small text-muted text-truncate">
                    <i class="fas fa-envelope me-1 text-primary"></i><?= e($m['email']) ?>
                  </div>
                <?php endif; ?>
                <?php if ($m['phone']): ?>
                  <div class="small text-muted">
                    <i class="fas fa-phone me-1 text-primary"></i><?= e($m['phone']) ?>
                  </div>
                <?php endif; ?>
                <?php if ($m['appointment_date']): ?>
                  <div class="small text-muted">
                    <i class="far fa-calendar me-1 text-primary"></i>Appointed <?= date('M j, Y', strtotime($m['appointment_date'])) ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>

          <!-- EDIT MODAL -->
          <?php if (is_admin()): ?>
          <div class="modal fade" id="editM<?= (int)$m['id'] ?>" tabindex="-1">
            <div class="modal-dialog">
              <form method="post" class="modal-content">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
                  <h5 class="modal-title">Edit: <?= e($m['full_name'] ?? 'Member') ?></h5>
                  <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                  <div class="mb-3">
                    <label class="form-label">User</label>
                    <select name="user_id" class="form-select" required>
                      <?php foreach ($users as $u): ?>
                        <option value="<?= (int)$u['id'] ?>" <?= $m['user_id'] == $u['id'] ? 'selected' : '' ?>>
                          <?= e($u['full_name']) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Committee</label>
                    <input type="text" name="committee_name" class="form-control" required value="<?= e($m['committee_name']) ?>" list="committeeList">
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Role / Position</label>
                    <select name="role" class="form-select" required onchange="fillResponsibility(this)">
                      <?php foreach ($ROLE_LIBRARY as $rname => $meta): ?>
                        <option value="<?= e($rname) ?>" <?= $m['role'] === $rname ? 'selected' : '' ?>>
                          <?= e($rname) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Responsibilities</label>
                    <textarea name="responsibilities" id="respEdit<?= (int)$m['id'] ?>" rows="4" class="form-control"><?= e($m['responsibilities']) ?></textarea>
                  </div>
                  <div class="mb-3">
                    <label class="form-label">Appointment Date</label>
                    <input type="date" name="appointment_date" class="form-control" value="<?= e($m['appointment_date']) ?>">
                  </div>
                </div>
                <div class="modal-footer">
                  <button class="btn btn-primary-custom text-white">Save Changes</button>
                </div>
              </form>
            </div>
          </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; else: ?>
    <div class="text-center py-5">
      <i class="fas fa-users fa-3x text-muted mb-3" style="opacity:.4;"></i>
      <h5 class="text-muted">No committee members yet</h5>
      <p class="text-muted small">Add members to start organizing the Career Week.</p>
      <button class="btn btn-primary-custom text-white mt-2" data-bs-toggle="modal" data-bs-target="#addMemberModal">
        <i class="fas fa-user-plus me-1"></i>Add First Member
      </button>
    </div>
  <?php endif; ?>

</div>

<!-- ============================================================
     DATALISTS & SCRIPTS
     ============================================================ -->
<datalist id="committeeList">
  <?php foreach ($COMMITTEE_PRESETS as $cn => $cd): ?>
    <option value="<?= e($cn) ?>"><?= e($cd) ?></option>
  <?php endforeach; ?>
</datalist>

<script>
const ROLE_LIBRARY = <?= json_encode($ROLE_LIBRARY) ?>;

function fillResponsibility(selectEl) {
    const role = selectEl.value;
    const form = selectEl.closest('form');
    const resp = form.querySelector('textarea[name="responsibilities"]');
    if (!resp) return;
    if (ROLE_LIBRARY[role] && !resp.dataset.userEdited) {
        resp.value = ROLE_LIBRARY[role].desc;
    }
}

// Mark textareas as edited if user changes them
document.addEventListener('input', function (e) {
    if (e.target.matches('textarea[name="responsibilities"]')) {
        e.target.dataset.userEdited = '1';
    }
});
</script>

<!-- ============================================================
     ROLE GUIDE MODAL
     ============================================================ -->
<div class="modal fade" id="rolesRefModal" tabindex="-1">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-book me-2"></i>Committee Roles Guide</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="text-muted small">
          Use this reference when assigning roles. Responsibilities auto-fill when you pick a role in the Add/Edit form.
        </p>
        <?php foreach ($ROLE_LIBRARY as $rname => $meta): ?>
          <div class="d-flex gap-3 p-3 mb-2 rounded" style="background:<?= $meta['color'] ?>10;border-left:4px solid <?= $meta['color'] ?>;">
            <div class="card-icon mb-0" style="width:42px;height:42px;font-size:1rem;background:<?= $meta['color'] ?>;flex-shrink:0;">
              <i class="<?= $meta['icon'] ?>"></i>
            </div>
            <div>
              <div class="fw-bold" style="color:<?= $meta['color'] ?>"><?= e($rname) ?></div>
              <div class="small text-muted"><?= e($meta['desc']) ?></div>
            </div>
          </div>
        <?php endforeach; ?>

        <hr class="my-4">
        <h6 class="fw-bold mb-3"><i class="fas fa-sitemap me-2" style="color:var(--primary)"></i>Standard Committees</h6>
        <?php foreach ($COMMITTEE_PRESETS as $cn => $cd): ?>
          <div class="d-flex justify-content-between py-2 border-bottom small">
            <strong><?= e($cn) ?></strong>
            <span class="text-muted text-end" style="max-width:60%;"><?= e($cd) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- ============================================================
     ADD MEMBER MODAL
     ============================================================ -->
<div class="modal fade" id="addMemberModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>Add Committee Member</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">User *</label>
          <select name="user_id" class="form-select" required>
            <option value="">— Select User —</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= (int)$u['id'] ?>">
                <?= e($u['full_name']) ?> (<?= e($u['role']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Committee *</label>
          <input type="text" name="committee_name" class="form-control" required
                 list="committeeList" placeholder="Choose or type a committee name">
        </div>
        <div class="col-md-6">
          <label class="form-label">Role / Position *</label>
          <select name="role" class="form-select" required onchange="fillResponsibility(this)">
            <option value="">— Select Role —</option>
            <?php foreach ($ROLE_LIBRARY as $rname => $meta): ?>
              <option value="<?= e($rname) ?>"><?= e($rname) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Appointment Date</label>
          <input type="date" name="appointment_date" class="form-control" value="<?= date('Y-m-d') ?>">
        </div>
        <div class="col-12">
          <label class="form-label">Responsibilities</label>
          <textarea name="responsibilities" rows="4" class="form-control"
                    placeholder="Auto-fills when you pick a role. Customize as needed."></textarea>
          <div class="small text-muted mt-1">
            <i class="fas fa-info-circle me-1"></i>Leave blank to use the default role description.
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary-custom text-white">
          <i class="fas fa-save me-1"></i>Add Member
        </button>
      </div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>