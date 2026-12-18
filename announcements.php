<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Announcements';

if (is_post() && ($_POST['action'] ?? '') === 'create' && (is_admin() || is_committee())) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('announcements', [
            'title'           => sanitize($_POST['title']),
            'content'         => sanitize($_POST['content']),
            'priority'        => sanitize($_POST['priority']),
            'target_audience' => sanitize($_POST['target_audience']),
            'published_by'    => current_user()['id'],
            'expiry_date'     => $_POST['expiry_date'] ?: null
        ]);
        flash('success', 'Announcement posted!');
        redirect('announcements.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('announcements', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('announcements.php');
}

$items = db()->fetchAll("
    SELECT a.*, u.full_name FROM announcements a
    LEFT JOIN users u ON u.id = a.published_by
    ORDER BY a.publish_date DESC
");

$pColors = ['low'=>'info','normal'=>'primary','high'=>'warning','urgent'=>'danger'];

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-bullhorn me-2" style="color:var(--accent)"></i>Announcements</h2>
      <p class="text-muted mb-0"><?= count($items) ?> announcements posted</p>
    </div>
    <?php if (is_admin() || is_committee()): ?>
      <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addAnnModal">
        <i class="fas fa-plus me-1"></i>New Announcement
      </button>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <?php foreach ($items as $a): ?>
      <div class="col-md-6">
        <div class="card-modern">
          <div class="card-body">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <span class="badge-soft badge-<?= $pColors[$a['priority']] ?? 'primary' ?>"><?= e($a['priority']) ?></span>
              <small class="text-muted"><?= time_ago($a['publish_date']) ?></small>
            </div>
            <h5 class="fw-bold mb-2"><?= e($a['title']) ?></h5>
            <p class="small text-muted mb-3"><?= nl2br(e($a['content'])) ?></p>
            <div class="d-flex justify-content-between align-items-center small text-muted">
              <span><i class="fas fa-user me-1"></i><?= e($a['full_name'] ?? 'System') ?></span>
              <?php if (is_admin()): ?>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('announcements.php?delete=<?= (int)$a['id'] ?>')"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="modal fade" id="addAnnModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-bullhorn me-2"></i>New Announcement</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Title *</label><input type="text" name="title" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Content *</label><textarea name="content" rows="4" class="form-control" required></textarea></div>
        <div class="row g-3">
          <div class="col-6">
            <label class="form-label">Priority</label>
            <select name="priority" class="form-select">
              <option value="low">Low</option><option value="normal" selected>Normal</option>
              <option value="high">High</option><option value="urgent">Urgent</option>
            </select>
          </div>
          <div class="col-6">
            <label class="form-label">Target</label>
            <select name="target_audience" class="form-select">
              <option value="all">All</option><option value="participants">Participants</option>
              <option value="committee">Committee</option><option value="staff">Staff</option>
            </select>
          </div>
        </div>
        <div class="mt-3"><label class="form-label">Expiry Date</label><input type="date" name="expiry_date" class="form-control"></div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Post</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>