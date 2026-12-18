<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Sponsors & Partners';

if (is_post() && ($_POST['action'] ?? '') === 'create') {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('sponsors', [
            'name'              => sanitize($_POST['name']),
            'contact_person'    => sanitize($_POST['contact_person']),
            'contact_email'     => filter_var($_POST['contact_email'], FILTER_VALIDATE_EMAIL) ?: null,
            'contact_phone'     => sanitize($_POST['contact_phone']),
            'website'           => sanitize($_POST['website']),
            'sponsorship_level' => sanitize($_POST['sponsorship_level']),
            'amount_pledged'    => (float)$_POST['amount_pledged'],
            'amount_received'   => (float)$_POST['amount_received'],
            'notes'             => sanitize($_POST['notes'])
        ]);
        flash('success', 'Sponsor added!');
        redirect('sponsors.php');
    }
}
if (isset($_GET['delete']) && is_admin()) {
    db()->delete('sponsors', ['id' => (int)$_GET['delete']]);
    flash('success','Deleted.');
    redirect('sponsors.php');
}

$sponsors = db()->fetchAll("SELECT * FROM sponsors ORDER BY FIELD(sponsorship_level,'platinum','gold','silver','bronze','partner'), amount_pledged DESC");
$totalPledged  = array_sum(array_column($sponsors, 'amount_pledged'));
$totalReceived = array_sum(array_column($sponsors, 'amount_received'));

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-handshake me-2" style="color:var(--accent)"></i>Sponsors &amp; Partners</h2>
      <p class="text-muted mb-0"><?= count($sponsors) ?> organizations supporting the week</p>
    </div>
    <button class="btn btn-primary-custom text-white" data-bs-toggle="modal" data-bs-target="#addSponsorModal">
      <i class="fas fa-plus me-1"></i>Add Sponsor
    </button>
  </div>

  <div class="row g-4 mb-4">
    <div class="col-md-6">
      <div class="stat-card" style="border-left-color:var(--accent)">
        <div class="stat-num" style="color:var(--accent)"><?= money($totalPledged) ?></div>
        <div class="stat-label">Total Pledged</div>
      </div>
    </div>
    <div class="col-md-6">
      <div class="stat-card" style="border-left-color:var(--teal)">
        <div class="stat-num" style="color:var(--teal)"><?= money($totalReceived) ?></div>
        <div class="stat-label">Total Received</div>
      </div>
    </div>
  </div>

  <div class="row g-4">
    <?php
    $levelColors = ['platinum'=>'#6c5ce7','gold'=>'#f1c40f','silver'=>'#95a5a6','bronze'=>'#cd7f32','partner'=>'#00b8a9'];
    foreach ($sponsors as $s):
        $col = $levelColors[$s['sponsorship_level']] ?? '#6c3fc5';
    ?>
      <div class="col-md-6 col-lg-4">
        <div class="card-modern h-100" style="border-top:4px solid <?= $col ?>">
          <div class="card-body d-flex flex-column">
            <div class="d-flex justify-content-between align-items-start mb-3">
              <div class="card-icon mb-0" style="background:<?= $col ?>"><i class="fas fa-building"></i></div>
              <span class="badge-soft" style="background:<?= $col ?>22;color:<?= $col ?>"><?= e($s['sponsorship_level']) ?></span>
            </div>
            <h5 class="fw-bold mb-2"><?= e($s['name']) ?></h5>
            <div class="small text-muted mb-1"><i class="fas fa-user me-1"></i><?= e($s['contact_person'] ?: '—') ?></div>
            <div class="small text-muted mb-1"><i class="fas fa-envelope me-1"></i><?= e($s['contact_email'] ?: '—') ?></div>
            <div class="small text-muted mb-3"><i class="fas fa-phone me-1"></i><?= e($s['contact_phone'] ?: '—') ?></div>
            <div class="d-flex justify-content-between small border-top pt-3 mt-auto">
              <span>Pledged: <strong><?= money($s['amount_pledged']) ?></strong></span>
              <span>Received: <strong style="color:var(--teal)"><?= money($s['amount_received']) ?></strong></span>
            </div>
            <?php if (is_admin()): ?>
              <div class="text-end mt-2">
                <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('sponsors.php?delete=<?= (int)$s['id'] ?>')"><i class="fas fa-trash"></i></button>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!-- ADD MODAL -->
<div class="modal fade" id="addSponsorModal">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header" style="background:linear-gradient(135deg,var(--primary),var(--primary-dark));color:#fff">
        <h5 class="modal-title"><i class="fas fa-handshake me-2"></i>Add Sponsor</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-8"><label class="form-label">Organization Name *</label><input type="text" name="name" class="form-control" required></div>
        <div class="col-md-4">
          <label class="form-label">Level *</label>
          <select name="sponsorship_level" class="form-select" required>
            <option value="platinum">Platinum</option><option value="gold">Gold</option>
            <option value="silver">Silver</option><option value="bronze">Bronze</option><option value="partner">Partner</option>
          </select>
        </div>
        <div class="col-md-4"><label class="form-label">Contact Person</label><input type="text" name="contact_person" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Email</label><input type="email" name="contact_email" class="form-control"></div>
        <div class="col-md-4"><label class="form-label">Phone</label><input type="text" name="contact_phone" class="form-control"></div>
        <div class="col-md-6"><label class="form-label">Website</label><input type="text" name="website" class="form-control"></div>
        <div class="col-md-3"><label class="form-label">Pledged (KES)</label><input type="number" step="0.01" name="amount_pledged" class="form-control" value="0"></div>
        <div class="col-md-3"><label class="form-label">Received (KES)</label><input type="number" step="0.01" name="amount_received" class="form-control" value="0"></div>
        <div class="col-12"><label class="form-label">Notes</label><textarea name="notes" rows="2" class="form-control"></textarea></div>
      </div>
      <div class="modal-footer"><button class="btn btn-primary-custom text-white">Save Sponsor</button></div>
    </form>
  </div>
</div>

<?php include 'footer.php'; ?>