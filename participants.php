<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Participants';
$user = current_user();

if (isset($_GET['delete']) && is_admin()) {
    db()->delete('participants', ['id' => (int)$_GET['delete']]);
    flash('success', 'Participant removed.');
    redirect('participants.php');
}

$isAdmin = is_admin();
$where = $isAdmin ? '' : 'WHERE p.user_id = ' . (int)$user['id'];
$participants = db()->fetchAll("
    SELECT p.*, u.full_name, u.email, u.phone, c.name cat_name, c.color_code, d.name dept_name
    FROM participants p
    LEFT JOIN users u ON u.id = p.user_id
    LEFT JOIN participant_categories c ON c.id = p.category_id
    LEFT JOIN departments d ON d.id = p.department_id
    $where
    ORDER BY p.registration_date DESC
");

$byCat = [];
foreach ($participants as $p) {
    $k = $p['cat_name'] ?? 'Uncategorized';
    if (!isset($byCat[$k])) $byCat[$k] = ['count'=>0,'color'=>$p['color_code'] ?? '#6c3fc5'];
    $byCat[$k]['count']++;
}

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-user-friends me-2" style="color:var(--primary)"></i><?= $isAdmin ? 'All Participants' : 'My Registration' ?></h2>
      <p class="text-muted mb-0"><?= count($participants) ?> registered</p>
    </div>
  </div>

  <?php if ($isAdmin && $byCat): ?>
  <div class="row g-3 mb-4">
    <?php foreach ($byCat as $name => $info): ?>
      <div class="col-md-3 col-6">
        <div class="stat-card" style="border-left-color:<?= e($info['color']) ?>">
          <div class="stat-num" style="color:<?= e($info['color']) ?>"><?= (int)$info['count'] ?></div>
          <div class="stat-label"><?= e($name) ?></div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <div class="table-responsive table-modern">
    <table class="table mb-0">
      <thead>
        <tr><th>Reg No</th><th>Name</th><th>Category</th><th>Department</th><th>Payment</th><th>Status</th><?php if ($isAdmin): ?><th></th><?php endif; ?></tr>
      </thead>
      <tbody>
        <?php foreach ($participants as $p): ?>
        <tr>
          <td><strong><?= e($p['registration_number']) ?></strong></td>
          <td>
            <div class="fw-semibold"><?= e($p['full_name'] ?? '—') ?></div>
            <div class="small text-muted"><?= e($p['email'] ?? '') ?></div>
          </td>
          <td>
            <?php if ($p['cat_name']): ?>
              <span class="badge-soft" style="background:<?= e($p['color_code']) ?>22;color:<?= e($p['color_code']) ?>"><?= e($p['cat_name']) ?></span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td class="small"><?= e($p['dept_name'] ?? '—') ?></td>
          <td>
            <?php $pc = ['pending'=>'warning','paid'=>'success','waived'=>'info'][$p['payment_status']]; ?>
            <span class="badge-soft badge-<?= $pc ?>"><?= e($p['payment_status']) ?></span>
          </td>
          <td><span class="badge-soft badge-primary"><?= e($p['attendance_status']) ?></span></td>
          <?php if ($isAdmin): ?>
            <td><button class="btn btn-sm btn-outline-danger" onclick="confirmDelete('participants.php?delete=<?= (int)$p['id'] ?>')"><i class="fas fa-trash"></i></button></td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php if (!$participants): ?>
          <tr><td colspan="7" class="text-center py-4 text-muted">No participants yet.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include 'footer.php'; ?>