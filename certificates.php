<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Certificates';

if (is_post() && ($_POST['action'] ?? '') === 'create' && is_admin()) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        $pid = (int)$_POST['participant_id'];
        $eid = (int)$_POST['event_id'] ?: null;
        $num = 'CERT-' . date('Y') . '-' . str_pad(random_int(1, 99999), 5, '0', STR_PAD_LEFT);
        db()->insert('certificates', [
            'participant_id'     => $pid,
            'event_id'           => $eid,
            'certificate_number' => $num,
            'issued_date'        => date('Y-m-d'),
            'issued_by'          => current_user()['id']
        ]);
        db()->update('participants', ['certificate_issued' => 1], ['id' => $pid]);
        flash('success', 'Certificate issued! Number: ' . $num);
        redirect('certificates.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('certificates', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('certificates.php');
}

$participants = db()->fetchAll("
    SELECT p.id, p.registration_number, u.full_name FROM participants p
    LEFT JOIN users u ON u.id=p.user_id ORDER BY u.full_name
");
$events = db()->fetchAll("SELECT id, title FROM events ORDER BY start_datetime DESC");

$user = current_user();
$sql = is_admin()
    ? "SELECT c.*, u.full_name, p.registration_number, e.title event_title FROM certificates c
       LEFT JOIN participants p ON p.id=c.participant_id
       LEFT JOIN users u ON u.id=p.user_id
       LEFT JOIN events e ON e.id=c.event_id ORDER BY c.issued_date DESC"
    : "SELECT c.*, u.full_name, p.registration_number, e.title event_title FROM certificates c
       LEFT JOIN participants p ON p.id=c.participant_id
       LEFT JOIN users u ON u.id=p.user_id
       LEFT JOIN events e ON e.id=c.event_id WHERE p.user_id=" . (int)$user['id'] . " ORDER BY c.issued_date DESC";
$certs = db()->fetchAll($sql);

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-award me-2" style="color:var(--accent)"></i>Certificates</h2>
      <p class="text-muted mb-0"><?= count($certs) ?> issued</p>
    </div>
    <?php if (is_admin()): ?>
      <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addCertModal">
        <i class="fas fa-plus me-1"></i>Issue Certificate
      </button>
    <?php endif; ?>
  </div>

  <div class="row g-4">
    <?php foreach ($certs as $c): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-modern h-100" style="background:linear-gradient(135deg,#fdfcff,#f0ebf8)">
          <div class="card-body text-center">
            <div class="card-icon mx-auto" style="background:linear-gradient(135deg,var(--accent),var(--accent-2))">
              <i class="fas fa-award"></i>
            </div>
            <h5 class="fw-bold mb-1"><?= e($c['full_name']) ?></h5>
            <div class="small text-muted mb-2"><?= e($c['registration_number']) ?></div>
            <div class="badge-soft badge-primary mb-2"><?= e($c['certificate_number']) ?></div>
            <?php if ($c['event_title']): ?>
              <div class="small text-muted mb-3"><?= e($c['event_title']) ?></div>
            <?php endif; ?>
            <div class="small text-muted">Issued: <?= date('M j, Y', strtotime($c['issued_date'])) ?></div>
            <?php if (is_admin()): ?>
              <button class="btn btn-sm btn-outline-danger mt-3" onclick="confirmDelete('certificates.php?delete=<?= (int)$c['id'] ?>')"><i class="fas fa-trash"></i></button>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php if (is_admin()): ?>
<div class="modal fade" id="addCertModal">
  <div class="modal-dialog">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-award me-2"></i>Issue Certificate</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Participant *</label>
          <select name="participant_id" class="form-select" required>
            <option value="">— Select —</option>
            <?php foreach ($participants as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['full_name']) ?> (<?= e($p['registration_number']) ?>)</option><?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">Event</label>
          <select name="event_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($events as $e): ?><option value="<?= (int)$e['id'] ?>"><?= e($e['title']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Issue</button></div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>