<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Feedback';

if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('feedback', [
            'user_id'  => current_user()['id'],
            'event_id' => (int)$_POST['event_id'] ?: null,
            'subject'  => sanitize($_POST['subject']),
            'message'  => sanitize($_POST['message']),
            'rating'   => (int)$_POST['rating'] ?: null,
            'category' => sanitize($_POST['category'])
        ]);
        flash('success', 'Thank you for your feedback!');
        redirect('feedback.php');
    }
}
if (is_post() && ($_POST['action'] ?? '') === 'resolve' && is_admin()) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('feedback', ['status' => sanitize($_POST['status'])], ['id' => (int)$_POST['id']]);
        flash('success', 'Updated!');
        redirect('feedback.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('feedback', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('feedback.php');
}

$events = db()->fetchAll("SELECT id, title FROM events ORDER BY start_datetime DESC");
$user = current_user();
$isAdmin = is_admin();
$sql = $isAdmin
    ? "SELECT f.*, u.full_name, e.title event_title FROM feedback f LEFT JOIN users u ON u.id=f.user_id LEFT JOIN events e ON e.id=f.event_id ORDER BY f.created_at DESC"
    : "SELECT f.*, u.full_name, e.title event_title FROM feedback f LEFT JOIN users u ON u.id=f.user_id LEFT JOIN events e ON e.id=f.event_id WHERE f.user_id=" . (int)$user['id'] . " ORDER BY f.created_at DESC";
$items = db()->fetchAll($sql);

$sColors = ['new'=>'info','reviewed'=>'warning','resolved'=>'success'];

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-comments me-2" style="color:var(--accent-2)"></i>Feedback</h2>
      <p class="text-muted mb-0"><?= count($items) ?> submissions</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addFbModal">
      <i class="fas fa-plus me-1"></i>Give Feedback
    </button>
  </div>

  <div class="row g-4">
    <?php foreach ($items as $f): ?>
      <div class="col-md-6">
        <div class="card-modern">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="badge-soft badge-<?= $sColors[$f['status']] ?? 'info' ?>"><?= e($f['status']) ?></span>
              <?php if ($f['rating']): ?>
                <div><?php for ($i=1;$i<=5;$i++) echo '<i class="fas fa-star" style="color:'.($i<=$f['rating']?'#f1c40f':'#ddd').'"></i>'; ?></div>
              <?php endif; ?>
            </div>
            <h5 class="fw-bold mb-1"><?= e($f['subject']) ?></h5>
            <div class="small text-muted mb-2">
              <?= e($f['full_name'] ?? 'Anonymous') ?> · <?= time_ago($f['created_at']) ?>
              <?php if ($f['event_title']): ?> · <?= e($f['event_title']) ?><?php endif; ?>
            </div>
            <p class="small mb-3"><?= nl2br(e($f['message'])) ?></p>
            <?php if ($isAdmin): ?>
              <div class="d-flex gap-2">
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#res<?= (int)$f['id'] ?>"><i class="fas fa-check me-1"></i>Update</button>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('feedback.php?delete=<?= (int)$f['id'] ?>')"><i class="fas fa-trash"></i></button>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <?php if ($isAdmin): ?>
      <div class="modal fade" id="res<?= (int)$f['id'] ?>">
        <div class="modal-dialog"><form method="post" class="modal-content">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="resolve">
          <input type="hidden" name="id" value="<?= (int)$f['id'] ?>">
          <div class="modal-header"><h5 class="modal-title">Update Feedback Status</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
          <div class="modal-body">
            <label class="form-label">Status</label>
            <select name="status" class="form-select">
              <?php foreach (['new','reviewed','resolved'] as $s): ?>
                <option value="<?= $s ?>" <?= $f['status']==$s?'selected':'' ?>><?= ucfirst($s) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save</button></div>
        </form></div>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>
</div>

<div class="modal fade" id="addFbModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-comment me-2"></i>Give Feedback</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Subject *</label><input type="text" name="subject" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Message *</label><textarea name="message" rows="4" class="form-control" required></textarea></div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label">Event</label>
            <select name="event_id" class="form-select">
              <option value="">—</option>
              <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['title']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Rating (1-5)</label>
            <input type="number" name="rating" min="1" max="5" class="form-control">
          </div>
        </div>
        <div class="mt-3">
          <label class="form-label">Category</label>
          <select name="category" class="form-select">
            <option value="">—</option><option value="general">General</option>
            <option value="suggestion">Suggestion</option><option value="complaint">Complaint</option>
            <option value="praise">Praise</option>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Submit</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>