<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Tasks';

if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('tasks', [
            'title'       => sanitize($_POST['title']),
            'description' => sanitize($_POST['description']),
            'assigned_to' => (int)$_POST['assigned_to'] ?: null,
            'event_id'    => (int)$_POST['event_id'] ?: null,
            'priority'    => sanitize($_POST['priority']),
            'due_date'    => $_POST['due_date'] ?: null,
            'created_by'  => current_user()['id']
        ]);
        flash('success', 'Task created!');
        redirect('tasks.php');
    }
}
if (is_post() && ($_POST['action'] ?? '') === 'status') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $st = sanitize($_POST['status']);
        db()->update('tasks', [
            'status' => $st,
            'completed_at' => $st === 'completed' ? date('Y-m-d H:i:s') : null
        ], ['id' => (int)$_POST['id']]);
        flash('success', 'Task updated!');
        redirect('tasks.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('tasks', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('tasks.php');
}

$users  = db()->fetchAll("SELECT id, full_name FROM users WHERE is_active=1 ORDER BY full_name");
$events = db()->fetchAll("SELECT id, title FROM events ORDER BY start_datetime");
$tasks  = db()->fetchAll("
    SELECT t.*, u.full_name assigned_name, e.title event_title
    FROM tasks t
    LEFT JOIN users u ON u.id = t.assigned_to
    LEFT JOIN events e ON e.id = t.event_id
    ORDER BY FIELD(t.priority,'urgent','high','normal','low'), t.due_date
");

$pColors = ['low'=>'info','normal'=>'primary','high'=>'warning','urgent'=>'danger'];
$sColors = ['pending'=>'warning','in_progress'=>'info','completed'=>'success','cancelled'=>'danger'];

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-list-check me-2" style="color:var(--primary)"></i>Tasks</h2>
      <p class="text-muted mb-0"><?= count($tasks) ?> tasks</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addTaskModal">
      <i class="fas fa-plus me-1"></i>New Task
    </button>
  </div>

  <div class="row g-4">
    <?php foreach ($tasks as $t): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-modern h-100">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="badge-soft badge-<?= $pColors[$t['priority']] ?>"><?= e($t['priority']) ?></span>
              <span class="badge-soft badge-<?= $sColors[$t['status']] ?>"><?= ucfirst(str_replace('_',' ',$t['status'])) ?></span>
            </div>
            <h5 class="fw-bold mb-2"><?= e($t['title']) ?></h5>
            <p class="small text-muted flex-grow-1"><?= e(mb_strimwidth($t['description'] ?? '', 0, 100, '…')) ?></p>
            <div class="small text-muted mb-1"><i class="fas fa-user me-1"></i><?= e($t['assigned_name'] ?? 'Unassigned') ?></div>
            <?php if ($t['due_date']): ?>
              <div class="small text-muted mb-1"><i class="far fa-clock me-1"></i>Due <?= date('M j, Y g:i A', strtotime($t['due_date'])) ?></div>
            <?php endif; ?>
            <?php if ($t['event_title']): ?>
              <div class="small text-muted mb-3"><i class="fas fa-calendar me-1"></i><?= e($t['event_title']) ?></div>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center mt-auto">
              <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#upd<?= (int)$t['id'] ?>"><i class="fas fa-edit me-1"></i>Update</button>
              <?php if (is_admin()): ?>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('tasks.php?delete=<?= (int)$t['id'] ?>')"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <div class="modal fade" id="upd<?= (int)$t['id'] ?>">
        <div class="modal-dialog">
          <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
            <div class="modal-header"><h5 class="modal-title">Update: <?= e($t['title']) ?></h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
              <label class="form-label">Status</label>
              <select name="status" class="form-select">
                <?php foreach (['pending','in_progress','completed','cancelled'] as $s): ?>
                  <option value="<?= $s ?>" <?= $t['status']==$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save</button></div>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="modal fade" id="addTaskModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-plus me-2"></i>New Task</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Title *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Description</label><textarea name="description" rows="3" class="form-control"></textarea></div>
        <div class="mb-3">
          <label class="form-label">Assign To</label>
          <select name="assigned_to" class="form-select">
            <option value="">—</option>
            <?php foreach ($users as $u): ?><option value="<?= (int)$u['id'] ?>"><?= e($u['full_name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">Related Event</label>
          <select name="event_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label">Priority</label>
            <select name="priority" class="form-select">
              <option value="low">Low</option><option value="normal" selected>Normal</option>
              <option value="high">High</option><option value="urgent">Urgent</option>
            </select>
          </div>
          <div class="col-6"><label class="form-label">Due Date</label><input type="datetime-local" name="due_date" class="form-control"></div>
        </div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Create</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>