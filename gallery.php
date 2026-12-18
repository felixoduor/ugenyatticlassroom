<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Media Gallery';

if (is_post() && ($_POST['action'] ?? '') === 'upload') {
    if (verify_csrf($_POST['csrf'] ?? '') && !empty($_FILES['file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg','jpeg','png','gif','mp4','webm','pdf'];
        if (!in_array($ext, $allowed)) {
            flash('error', 'File type not allowed.');
        } else {
            $fname = 'uploads/' . uniqid('m_') . '.' . $ext;
            @mkdir('uploads', 0755, true);
            if (move_uploaded_file($_FILES['file']['tmp_name'], $fname)) {
                $ft = in_array($ext, ['jpg','jpeg','png','gif']) ? 'image' : (in_array($ext, ['mp4','webm']) ? 'video' : 'document');
                db()->insert('media_gallery', [
                    'title'       => sanitize($_POST['title']),
                    'file_path'   => $fname,
                    'file_type'   => $ft,
                    'event_id'    => (int)$_POST['event_id'] ?: null,
                    'uploaded_by' => current_user()['id']
                ]);
                flash('success', 'Uploaded!');
            } else {
                flash('error', 'Upload failed.');
            }
        }
        redirect('gallery.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    $id = (int)$_GET['delete'];
    $row = db()->fetchOne("SELECT file_path FROM media_gallery WHERE id=?", [$id]);
    if ($row && file_exists($row['file_path'])) @unlink($row['file_path']);
    db()->delete('media_gallery', ['id' => $id]);
    flash('success','Deleted.');
    redirect('gallery.php');
}

$events = db()->fetchAll("SELECT id, title FROM events ORDER BY start_datetime DESC");
$items = db()->fetchAll("
    SELECT m.*, e.title event_title FROM media_gallery m
    LEFT JOIN events e ON e.id = m.event_id
    ORDER BY m.uploaded_at DESC
");

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-images me-2" style="color:var(--primary)"></i>Media Gallery</h2>
      <p class="text-muted mb-0"><?= count($items) ?> media files</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#upModal">
      <i class="fas fa-upload me-1"></i>Upload
    </button>
  </div>

  <div class="row g-3">
    <?php foreach ($items as $m): ?>
      <div class="col-md-6 col-lg-4 col-xl-3">
        <div class="card-modern h-100">
          <div class="card-body text-center">
            <?php if ($m['file_type'] === 'image'): ?>
              <img src="<?= e($m['file_path']) ?>" class="img-fluid rounded mb-2" style="height:160px;object-fit:cover;width:100%">
            <?php elseif ($m['file_type'] === 'video'): ?>
              <div class="d-flex align-items-center justify-content-center bg-dark rounded mb-2" style="height:160px">
                <i class="fas fa-video fa-3x text-white"></i>
              </div>
            <?php else: ?>
              <div class="d-flex align-items-center justify-content-center bg-secondary rounded mb-2" style="height:160px">
                <i class="fas fa-file fa-3x text-white"></i>
              </div>
            <?php endif; ?>
            <div class="fw-semibold small"><?= e($m['title'] ?: basename($m['file_path'])) ?></div>
            <?php if ($m['event_title']): ?><div class="small text-muted"><?= e($m['event_title']) ?></div><?php endif; ?>
            <div class="d-flex justify-content-between align-items-center mt-2">
              <small class="text-muted"><?= time_ago($m['uploaded_at']) ?></small>
              <?php if (is_admin()): ?>
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('gallery.php?delete=<?= (int)$m['id'] ?>')"><i class="fas fa-trash"></i></button>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="modal fade" id="upModal">
  <div class="modal-dialog">
    <form method="post" enctype="multipart/form-data" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="upload">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-upload me-2"></i>Upload Media</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3"><label class="form-label">Title</label><input type="text" name="title" class="form-control"></div>
        <div class="mb-3"><label class="form-label">File *</label><input type="file" name="file" class="form-control" required accept="image/*,video/*,.pdf"></div>
        <div class="mb-3">
          <label class="form-label">Event</label>
          <select name="event_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Upload</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>