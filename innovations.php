<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Innovations';
$user = current_user();

/* CREATE */
if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('innovations', [
            'title'         => sanitize($_POST['title']),
            'description'   => sanitize($_POST['description']),
            'category'      => sanitize($_POST['category']),
            'department_id' => (int)$_POST['department_id'] ?: null,
            'innovator_id'  => $user['id'],
            'team_members'  => sanitize($_POST['team_members']),
            'requirements'  => sanitize($_POST['requirements']),
            'status'        => 'submitted'
        ]);
        log_activity('innovation_submit', 'Submitted innovation');
        flash('success', 'Innovation submitted!');
        redirect('innovations.php');
    }
}

/* UPDATE STATUS (admin) */
if (is_post() && ($_POST['action'] ?? '') === 'status' && is_admin()) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('innovations', [
            'status'   => sanitize($_POST['status']),
            'score'    => (float)$_POST['score'],
            'feedback' => sanitize($_POST['feedback'])
        ], ['id' => (int)$_POST['id']]);
        flash('success', 'Innovation updated!');
        redirect('innovations.php');
    }
}

if (isset($_GET['delete']) && is_admin()) {
    db()->delete('innovations', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('innovations.php');
}

$depts = db()->fetchAll("SELECT id, name FROM departments ORDER BY name");
$innovations = db()->fetchAll("
    SELECT i.*, d.name dept_name, u.full_name innovator,
        (SELECT COUNT(*) FROM innovation_votes v WHERE v.innovation_id=i.id) votes,
        (SELECT IFNULL(AVG(v.score),0) FROM innovation_votes v WHERE v.innovation_id=i.id) avg_score
    FROM innovations i
    LEFT JOIN departments d ON d.id = i.department_id
    LEFT JOIN users u ON u.id = i.innovator_id
    ORDER BY i.submission_date DESC
");

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-lightbulb me-2" style="color:var(--accent)"></i>Innovation Expo</h2>
      <p class="text-muted mb-0"><?= count($innovations) ?> projects submitted</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addInnoModal">
      <i class="fas fa-plus me-1"></i>Submit Innovation
    </button>
  </div>

  <div class="row g-4">
    <?php foreach ($innovations as $i): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-modern h-100">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start mb-2">
              <?php $cls = ['submitted'=>'info','under_review'=>'warning','approved'=>'success','rejected'=>'danger','winner'=>'primary'][$i['status']]; ?>
              <span class="badge-soft badge-<?= $cls ?>"><?= ucwords(str_replace('_',' ', $i['status'])) ?></span>
              <?php if ($i['votes']>0): ?>
                <span class="badge-soft badge-warning"><i class="fas fa-star me-1"></i><?= number_format($i['avg_score'],1) ?></span>
              <?php endif; ?>
            </div>
            <h5 class="fw-bold mb-2"><?= e($i['title']) ?></h5>
            <p class="small text-muted flex-grow-1"><?= e(mb_strimwidth($i['description'] ?? '', 0, 110, '…')) ?></p>
            <div class="small text-muted mb-2"><i class="fas fa-user me-1"></i><?= e($i['innovator'] ?? '—') ?></div>
            <?php if ($i['dept_name']): ?>
              <div class="small text-muted mb-3"><i class="fas fa-building me-1"></i><?= e($i['dept_name']) ?></div>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center mt-auto">
              <span class="badge-soft badge-teal"><i class="fas fa-thumbs-up me-1"></i><?= (int)$i['votes'] ?> votes</span>
              <?php if (is_admin()): ?>
                <div>
                  <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#rateI<?= (int)$i['id'] ?>"><i class="fas fa-star"></i></button>
                  <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('innovations.php?delete=<?= (int)$i['id'] ?>')"><i class="fas fa-trash"></i></button>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <!-- RATE MODAL -->
      <?php if (is_admin()): ?>
      <div class="modal fade" id="rateI<?= (int)$i['id'] ?>">
        <div class="modal-dialog">
          <form method="post" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="id" value="<?= (int)$i['id'] ?>">
            <div class="modal-header"><h5 class="modal-title">Review: <?= e($i['title']) ?></h5>
              <button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
              <div class="mb-3">
                <label class="form-label">Status</label>
                <select name="status" class="form-select">
                  <?php foreach (['submitted','under_review','approved','rejected','winner'] as $s): ?>
                    <option value="<?= $s ?>" <?= $i['status']==$s?'selected':'' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <div class="mb-3">
                <label class="form-label">Score (0-100)</label>
                <input type="number" step="0.01" name="score" class="form-control" value="<?= e($i['score']) ?>" min="0" max="100">
              </div>
              <div class="mb-3">
                <label class="form-label">Feedback</label>
                <textarea name="feedback" rows="3" class="form-control"><?= e($i['feedback']) ?></textarea>
              </div>
            </div>
            <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save</button></div>
          </form>
        </div>
      </div>
      <?php endif; ?>
    <?php endforeach; ?>

    <?php if (!$innovations): ?>
      <div class="col-12 text-center py-5">
        <i class="fas fa-lightbulb fa-3x text-muted mb-3"></i>
        <p class="text-muted">No innovations submitted yet. Be the first!</p>
      </div>
    <?php endif; ?>
  </div>
</div>

<!-- ADD INNOVATION MODAL -->
<div class="modal fade" id="addInnoModal">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-lightbulb me-2"></i>Submit Innovation</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12"><label class="form-label">Title *</label><input type="text" name="title" class="form-control" required></div>
        <div class="col-12"><label class="form-label">Description *</label><textarea name="description" rows="4" class="form-control" required></textarea></div>
        <div class="col-md-6"><label class="form-label">Category</label><input type="text" name="category" class="form-control" placeholder="e.g. AgriTech, Fintech"></div>
        <div class="col-md-6">
          <label class="form-label">Department</label>
          <select name="department_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($depts as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="col-12"><label class="form-label">Team Members</label><input type="text" name="team_members" class="form-control" placeholder="Comma-separated names"></div>
        <div class="col-12"><label class="form-label">Requirements</label><textarea name="requirements" rows="2" class="form-control" placeholder="Equipment, space, power, etc."></textarea></div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Submit</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>