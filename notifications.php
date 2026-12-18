<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Notifications';
$user = current_user();

if (isset($_GET['read'])) {
    db()->update('notifications', ['is_read' => 1], ['id' => (int)$_GET['read'], 'user_id' => $user['id']]);
    redirect('notifications.php');
}
if (isset($_GET['read_all'])) {
    db()->query("UPDATE notifications SET is_read=1 WHERE user_id=?", [$user['id']]);
    redirect('notifications.php');
}

$items = db()->fetchAll("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100", [$user['id']]);

include 'header.php';
?>

<div class="container py-5">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
    <div>
      <h2 class="fw-bold mb-1"><i class="fas fa-bell me-2" style="color:var(--accent)"></i>Notifications</h2>
      <p class="text-muted mb-0"><?= count($items) ?> notifications</p>
    </div>
    <a href="notifications.php?read_all=1" class="btn btn-outline-secondary"><i class="fas fa-check-double me-1"></i>Mark all read</a>
  </div>

  <div class="card-modern p-3">
    <?php foreach ($items as $n): ?>
      <div class="d-flex gap-3 py-3 border-bottom align-items-start">
        <div class="card-icon mb-0" style="width:44px;height:44px;font-size:1rem;background:linear-gradient(135deg,var(--primary),var(--accent-2))">
          <i class="fas fa-info"></i>
        </div>
        <div class="flex-grow-1">
          <div class="d-flex justify-content-between">
            <strong><?= e($n['title']) ?></strong>
            <small class="text-muted"><?= time_ago($n['created_at']) ?></small>
          </div>
          <div class="small text-muted"><?= e($n['message']) ?></div>
          <?php if (!$n['is_read']): ?>
            <a href="notifications.php?read=<?= (int)$n['id'] ?>" class="small text-decoration-none">Mark as read</a>
          <?php endif; ?>
        </div>
        <?php if (!$n['is_read']): ?><span class="badge bg-primary">New</span><?php endif; ?>
      </div>
    <?php endforeach; ?>
    <?php if (!$items): ?>
      <div class="text-center py-5"><i class="fas fa-bell-slash fa-3x text-muted mb-3"></i><p class="text-muted">No notifications.</p></div>
    <?php endif; ?>
  </div>
</div>

<?php include 'footer.php'; ?>