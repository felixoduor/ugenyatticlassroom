<?php
require_once __DIR__ . '/functions.php';
$pageTitle = 'Events';

/* ---- CREATE ---- */
if (is_post() && is_admin() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $data = [
            'title'            => sanitize($_POST['title']),
            'description'      => sanitize($_POST['description']),
            'category_id'      => (int)$_POST['category_id'] ?: null,
            'department_id'    => (int)$_POST['department_id'] ?: null,
            'venue'            => sanitize($_POST['venue']),
            'start_datetime'   => $_POST['start_datetime'],
            'end_datetime'     => $_POST['end_datetime'],
            'max_participants' => (int)$_POST['max_participants'],
            'budget_allocated' => (float)$_POST['budget_allocated'],
            'coordinator_id'   => current_user()['id'],
            'created_by'       => current_user()['id'],
            'is_featured'      => isset($_POST['is_featured']) ? 1 : 0
        ];
        db()->insert('events', $data);
        log_activity('create_event', 'Created event: ' . $data['title']);
        flash('success', 'Event created successfully!');
        redirect('events.php');
    }
}

/* ---- DELETE ---- */
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('events', ['id' => (int)$_GET['delete']]);
    log_activity('delete_event', 'Deleted event #' . (int)$_GET['delete']);
    flash('success', 'Event deleted.');
    redirect('events.php');
}

$cats  = db()->fetchAll("SELECT * FROM event_categories ORDER BY name");
$depts = db()->fetchAll("SELECT * FROM departments WHERE is_active=1 ORDER BY name");
$events = db()->fetchAll("
    SELECT e.*, c.name cat_name, c.color_code, c.icon cat_icon, d.name dept_name,
        (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id) registered
    FROM events e
    LEFT JOIN event_categories c ON c.id = e.category_id
    LEFT JOIN departments d ON d.id = e.department_id
    ORDER BY e.start_datetime DESC
");

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-calendar-check me-2" style="color:var(--primary)"></i>All Events</h2>
      <p class="text-muted mb-0"><?= count($events) ?> events scheduled</p>
    </div>
    <?php if (is_admin()): ?>
      <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addEventModal">
        <i class="fas fa-plus me-1"></i>Create Event
      </button>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <?php if ($events): foreach ($events as $ev):
      $catClass = 'cat-' . ($ev['category_id'] ?? 1);
    ?>
      <div class="col-md-6 col-lg-4">
        <div class="event-card">
          <div class="event-head <?= $catClass ?>">
            <span class="event-date-chip"><i class="far fa-calendar me-1"></i><?= date('M j', strtotime($ev['start_datetime'])) ?></span>
            <i class="<?= e($ev['cat_icon'] ?? 'fas fa-calendar') ?> fa-2x mb-2"></i>
            <div style="font-size:.78rem;text-transform:uppercase;letter-spacing:1px;opacity:.85"><?= e($ev['cat_name'] ?? 'Event') ?></div>
          </div>
          <div class="event-body">
            <h5><?= e($ev['title']) ?></h5>
            <p class="small text-muted mb-2"><?= e(mb_strimwidth($ev['description'] ?? '', 0, 100, '…')) ?></p>
            <div class="event-meta"><span><i class="fas fa-map-marker-alt"></i><?= e($ev['venue'] ?: 'TBD') ?></span></div>
            <div class="event-meta"><span><i class="far fa-clock"></i><?= date('g:i A', strtotime($ev['start_datetime'])) ?> – <?= date('g:i A', strtotime($ev['end_datetime'])) ?></span></div>
            <div class="event-meta"><span><i class="fas fa-user-friends"></i><?= (int)$ev['registered'] ?>/<?= (int)$ev['max_participants'] ?> registered</span></div>
            <?php if ($ev['dept_name']): ?>
              <div class="event-meta"><span><i class="fas fa-building"></i><?= e($ev['dept_name']) ?></span></div>
            <?php endif; ?>
            <div class="mt-auto pt-3 d-flex justify-content-between align-items-center">
              <span class="badge-soft badge-<?= $ev['status']=='upcoming'?'primary':($ev['status']=='ongoing'?'warning':'success') ?>"><?= e($ev['status']) ?></span>
              <?php if (is_admin()): ?>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('events.php?delete=<?= (int)$ev['id'] ?>','Delete this event?')"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; else: ?>
      <div class="col-12 text-center py-5">
        <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
        <p class="text-muted">No events yet.</p>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- CREATE MODAL -->
<?php if (is_admin()): ?>
<div class="modal fade" id="addEventModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Create New Event</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label">Title *</label>
          <input type="text" name="title" class="form-control" required>
        </div>
        <div class="col-12">
          <label class="form-label">Description</label>
          <textarea name="description" rows="3" class="form-control"></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label">Category</label>
          <select name="category_id" class="form-select">
            <option value="">— Select —</option>
            <?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Department</label>
          <select name="department_id" class="form-select">
            <option value="">— Select —</option>
            <?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Venue</label>
          <input type="text" name="venue" class="form-control">
        </div>
        <div class="col-md-6">
          <label class="form-label">Max Participants</label>
          <input type="number" name="max_participants" class="form-control" value="100">
        </div>
        <div class="col-md-6">
          <label class="form-label">Start Date &amp; Time *</label>
          <input type="datetime-local" name="start_datetime" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">End Date &amp; Time *</label>
          <input type="datetime-local" name="end_datetime" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Budget Allocated (KES)</label>
          <input type="number" step="0.01" name="budget_allocated" class="form-control" value="0">
        </div>
        <div class="col-md-6 d-flex align-items-end">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_featured" id="feat">
            <label class="form-check-label" for="feat">Feature on home page</label>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary-custom text-white"><i class="fas fa-save me-1"></i>Save Event</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>