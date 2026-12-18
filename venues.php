<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Venues';

if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('venues', [
            'name'           => sanitize($_POST['name']),
            'capacity'       => (int)$_POST['capacity'],
            'location'       => sanitize($_POST['location']),
            'facilities'     => sanitize($_POST['facilities']),
            'contact_person' => sanitize($_POST['contact_person']),
            'contact_phone'  => sanitize($_POST['contact_phone'])
        ]);
        flash('success', 'Venue added!');
        redirect('venues.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('venues', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('venues.php');
}

$venues = db()->fetchAll("SELECT * FROM venues ORDER BY name");

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-map-marked-alt me-2" style="color:var(--primary)"></i>Venues</h2>
      <p class="text-muted mb-0"><?= count($venues) ?> venue(s) available</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addVenueModal">
      <i class="fas fa-plus me-1"></i>Add Venue
    </button>
  </div>

  <div class="row g-4">
    <?php foreach ($venues as $v): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-modern h-100">
          <div class="card-body">
            <div class="card-icon" style="background:linear-gradient(135deg,var(--teal),var(--primary))">
              <i class="fas fa-map-marker-alt"></i>
            </div>
            <h5 class="fw-bold mb-1"><?= e($v['name']) ?></h5>
            <div class="small text-muted mb-2"><i class="fas fa-users me-1"></i>Capacity: <?= (int)$v['capacity'] ?></div>
            <div class="small text-muted mb-2"><i class="fas fa-map-pin me-1"></i><?= e($v['location'] ?: '—') ?></div>
            <?php if ($v['facilities']): ?>
              <p class="small text-muted mb-3"><?= e($v['facilities']) ?></p>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center">
              <span class="badge-soft badge-<?= $v['is_available'] ? 'success':'danger' ?>"><?= $v['is_available'] ? 'Available':'Unavailable' ?></span>
              <?php if (is_admin()): ?>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('venues.php?delete=<?= (int)$v['id'] ?>')"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="modal fade" id="addVenueModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-plus me-2"></i>Add Venue</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Name *</label><input type="text" name="name" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Capacity</label><input type="number" name="capacity" class="form-control" value="100"></div>
        <div class="mb-3"><label class="form-label">Location</label><input type="text" name="location" class="form-control"></div>
        <div class="mb-3"><label class="form-label">Facilities</label><textarea name="facilities" rows="2" class="form-control"></textarea></div>
        <div class="mb-3"><label class="form-label">Contact Person</label><input type="text" name="contact_person" class="form-control"></div>
        <div class="mb-3"><label class="form-label">Contact Phone</label><input type="text" name="contact_phone" class="form-control"></div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>