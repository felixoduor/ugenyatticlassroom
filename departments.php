<?php
require_once __DIR__ . '/functions.php';
require_login();
if (!is_admin()) { flash('error','Access denied.'); redirect('dashboard.php'); }
$pageTitle = 'Departments';

if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('departments', [
            'name'       => sanitize($_POST['name']),
            'code'       => strtoupper(sanitize($_POST['code'])),
            'head_name'  => sanitize($_POST['head_name']),
            'description'=> sanitize($_POST['description']),
            'color_code' => sanitize($_POST['color_code']),
            'icon'       => sanitize($_POST['icon'])
        ]);
        flash('success', 'Department created!');
        redirect('departments.php');
    }
}
if (is_post() && ($_POST['action'] ?? '') === 'update') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('departments', [
            'name'       => sanitize($_POST['name']),
            'code'       => strtoupper(sanitize($_POST['code'])),
            'head_name'  => sanitize($_POST['head_name']),
            'description'=> sanitize($_POST['description']),
            'color_code' => sanitize($_POST['color_code']),
            'icon'       => sanitize($_POST['icon'])
        ], ['id' => (int)$_POST['id']]);
        flash('success', 'Updated!');
        redirect('departments.php');
    }
}
if (isset($_GET['delete'])) {
    db()->delete('departments', ['id' => (int)$_GET['delete']]);
    flash('success', 'Deleted.');
    redirect('departments.php');
}

$depts = db()->fetchAll("
    SELECT d.*, (SELECT COUNT(*) FROM participants p WHERE p.department_id=d.id) pc
    FROM departments d ORDER BY d.name
");

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-building me-2" style="color:var(--primary)"></i>Departments</h2>
      <p class="text-muted mb-0"><?= count($depts) ?> academic departments</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addDeptModal">
      <i class="fas fa-plus me-1"></i>New Department
    </button>
  </div>

  <div class="row g-4">
    <?php foreach ($depts as $d): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-modern">
          <div class="card-body">
            <div class="d-flex align-items-center gap-3 mb-3">
              <div class="card-icon mb-0" style="background:<?= e($d['color_code']) ?>"><i class="<?= e($d['icon']) ?>"></i></div>
              <div>
                <h5 class="mb-0"><?= e($d['name']) ?></h5>
                <span class="badge-soft badge-primary"><?= e($d['code']) ?></span>
              </div>
            </div>
            <?php if ($d['head_name']): ?>
              <p class="small text-muted mb-2"><i class="fas fa-user-tie me-1"></i>Head: <strong><?= e($d['head_name']) ?></strong></p>
            <?php endif; ?>
            <p class="small text-muted mb-3"><?= e($d['description'] ?? '') ?></p>
            <div class="d-flex justify-content-between align-items-center">
              <span class="badge-soft badge-info"><?= (int)$d['pc'] ?> participants</span>
              <div>
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editD<?= (int)$d['id'] ?>"><i class="fas fa-edit"></i></button>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('departments.php?delete=<?= (int)$d['id'] ?>')"><i class="fas fa-trash"></i></button>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- EDIT MODAL -->
      <div class="modal fade" id="editD<?= (int)$d['id'] ?>">
        <div class="modal-dialog">
          <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
            <div class="modal-header"><h5 class="modal-title">Edit: <?= e($d['name']) ?></h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
              <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" class="form-control" value="<?= e($d['name']) ?>" required></div>
              <div class="mb-3"><label class="form-label">Code</label><input type="text" name="code" class="form-control" value="<?= e($d['code']) ?>" required></div>
              <div class="mb-3"><label class="form-label">Head</label><input type="text" name="head_name" class="form-control" value="<?= e($d['head_name']) ?>"></div>
              <div class="mb-3"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control"><?= e($d['description']) ?></textarea></div>
              <div class="row g-3">
                <div class="col-6"><label class="form-label">Color</label><input type="color" name="color_code" class="form-control form-control-color" value="<?= e($d['color_code']) ?>"></div>
                <div class="col-6"><label class="form-label">Icon (FontAwesome)</label><input type="text" name="icon" class="form-control" value="<?= e($d['icon']) ?>"></div>
              </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary-custom text-white">Update</button></div>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ADD MODAL -->
<div class="modal fade" id="addDeptModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-plus me-2"></i>New Department</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Name *</label><input type="text" name="name" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Code *</label><input type="text" name="code" class="form-control" required placeholder="e.g. CS"></div>
        <div class="mb-3"><label class="form-label">Head</label><input type="text" name="head_name" class="form-control"></div>
        <div class="mb-3"><label class="form-label">Description</label><textarea name="description" rows="2" class="form-control"></textarea></div>
        <div class="row g-3">
          <div class="col-6"><label class="form-label">Color</label><input type="color" name="color_code" class="form-control form-control-color" value="#6c3fc5"></div>
          <div class="col-6"><label class="form-label">Icon</label><input type="text" name="icon" class="form-control" value="fas fa-building"></div>
        </div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Create</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>