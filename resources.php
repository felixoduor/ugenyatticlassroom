<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Resources & Equipment';

if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $qty = (int)$_POST['quantity'];
        db()->insert('resources', [
            'name'               => sanitize($_POST['name']),
            'category'           => sanitize($_POST['category']),
            'quantity'           => $qty,
            'available_quantity' => $qty,
            'condition_status'   => sanitize($_POST['condition_status']),
            'location'           => sanitize($_POST['location']),
            'assigned_to_event'  => (int)$_POST['assigned_to_event'] ?: null,
            'notes'              => sanitize($_POST['notes'])
        ]);
        flash('success', 'Resource added!');
        redirect('resources.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('resources', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('resources.php');
}

$events = db()->fetchAll("SELECT id, title FROM events ORDER BY start_datetime");
$resources = db()->fetchAll("
    SELECT r.*, e.title event_title FROM resources r
    LEFT JOIN events e ON e.id = r.assigned_to_event
    ORDER BY r.name
");

$cColors = ['good'=>'success','fair'=>'warning','poor'=>'danger','damaged'=>'dark'];

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-boxes-stacked me-2" style="color:var(--primary)"></i>Resources &amp; Equipment</h2>
      <p class="text-muted mb-0"><?= count($resources) ?> items tracked</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addResModal">
      <i class="fas fa-plus me-1"></i>Add Resource
    </button>
  </div>

  <div class="table-responsive table-modern">
    <table class="table mb-0">
      <thead><tr><th>Name</th><th>Category</th><th>Quantity</th><th>Available</th><th>Condition</th><th>Assigned To</th><th></th></tr></thead>
      <tbody>
        <?php foreach ($resources as $r): ?>
        <tr>
          <td><strong><?= e($r['name']) ?></strong></td>
          <td class="small"><?= e($r['category'] ?: '—') ?></td>
          <td><?= (int)$r['quantity'] ?></td>
          <td><span class="badge-soft badge-<?= $r['available_quantity']>0?'success':'danger' ?>"><?= (int)$r['available_quantity'] ?></span></td>
          <td><span class="badge-soft badge-<?= $cColors[$r['condition_status']] ?>"><?= e($r['condition_status']) ?></span></td>
          <td class="small"><?= e($r['event_title'] ?: '—') ?></td>
          <td>
            <?php if (is_admin()): ?>
              <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('resources.php?delete=<?= (int)$r['id'] ?>')"><i class="fas fa-trash"></i></button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="modal fade" id="addResModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-plus me-2"></i>Add Resource</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Name *</label><input type="text" name="name" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Category</label><input type="text" name="category" class="form-control" placeholder="e.g. Sound, Lighting, IT"></div>
        <div class="row g-3">
          <div class="col-6"><label class="form-label">Quantity</label><input type="number" name="quantity" class="form-control" value="1" min="1"></div>
          <div class="col-6">
            <label class="form-label">Condition</label>
            <select name="condition_status" class="form-select">
              <option value="good">Good</option><option value="fair">Fair</option>
              <option value="poor">Poor</option><option value="damaged">Damaged</option>
            </select>
          </div>
        </div>
        <div class="mt-3"><label class="form-label">Location</label><input type="text" name="location" class="form-control"></div>
        <div class="mt-3">
          <label class="form-label">Assign to Event</label>
          <select name="assigned_to_event" class="form-select">
            <option value="">—</option>
            <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="mt-3"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control"></textarea></div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>