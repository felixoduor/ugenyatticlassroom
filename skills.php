<?php
require_once __DIR__ . '/functions.php';
require_login();
$pageTitle = 'Skills Showcase';
$user = current_user();
$isAdmin = is_admin();
$isCommittee = is_committee();

/* ============================================================
   HANDLE ACTIONS
   ============================================================ */

/* CREATE */
if (is_post() && ($_POST['action'] ?? '') === 'create' && ($isAdmin || $isCommittee)) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->insert('skills', [
            'name'             => sanitize($_POST['name']),
            'description'      => sanitize($_POST['description']),
            'category'         => sanitize($_POST['category']),
            'department_id'    => (int)$_POST['department_id'] ?: null,
            'difficulty_level' => sanitize($_POST['difficulty_level']),
            'duration_minutes' => (int)$_POST['duration_minutes'],
            'max_participants' => (int)$_POST['max_participants'],
            'venue'            => sanitize($_POST['venue']),
            'equipment_needed' => sanitize($_POST['equipment_needed'])
        ]);
        log_activity('skill_create', 'Skill created');
        flash('success', 'Skill added!');
        redirect('skills.php');
    }
}

/* UPDATE */
if (is_post() && ($_POST['action'] ?? '') === 'update' && ($isAdmin || $isCommittee)) {
    if (verify_csrf($_POST['csrf'] ?? '')) {
        db()->update('skills', [
            'name'             => sanitize($_POST['name']),
            'description'      => sanitize($_POST['description']),
            'category'         => sanitize($_POST['category']),
            'department_id'    => (int)$_POST['department_id'] ?: null,
            'difficulty_level' => sanitize($_POST['difficulty_level']),
            'duration_minutes' => (int)$_POST['duration_minutes'],
            'max_participants' => (int)$_POST['max_participants'],
            'venue'            => sanitize($_POST['venue']),
            'equipment_needed' => sanitize($_POST['equipment_needed'])
        ], ['id' => (int)$_POST['id']]);
        log_activity('skill_update', 'Skill updated #' . (int)$_POST['id']);
        flash('success', 'Skill updated!');
        redirect('skills.php');
    }
}

/* DELETE */
if (isset($_GET['delete']) && $isAdmin) {
    db()->delete('skills', ['id' => (int)$_GET['delete']]);
    log_activity('skill_delete', 'Skill deleted #' . (int)$_GET['delete']);
    flash('success', 'Deleted.');
    redirect('skills.php');
}

/* ============================================================
   FILTERS
   ============================================================ */
$search     = sanitize($_GET['q'] ?? '');
$filterDept = (int)($_GET['dept'] ?? 0);
$filterDiff = sanitize($_GET['diff'] ?? '');
$filterCat  = sanitize($_GET['cat'] ?? '');

$where = []; $params = [];
if ($search)     { $where[] = "(s.name LIKE ? OR s.description LIKE ? OR s.category LIKE ?)";
                   $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; }
if ($filterDept) { $where[] = "s.department_id = ?"; $params[] = $filterDept; }
if ($filterDiff) { $where[] = "s.difficulty_level = ?"; $params[] = $filterDiff; }
if ($filterCat)  { $where[] = "s.category = ?"; $params[] = $filterCat; }

$sql = "
    SELECT s.*, d.name dept_name, d.color_code dept_color,
        (SELECT COUNT(*) FROM skill_sessions ss WHERE ss.skill_id = s.id) session_count
    FROM skills s
    LEFT JOIN departments d ON d.id = s.department_id
";
if ($where) $sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY s.name ASC";
$skills = db()->fetchAll($sql, $params);

/* ============================================================
   STATS
   ============================================================ */
$totalSkills    = db()->count('skills');
$beginnerCount  = (int)(db()->fetchOne("SELECT COUNT(*) c FROM skills WHERE difficulty_level='beginner'")['c'] ?? 0);
$intermediateCount = (int)(db()->fetchOne("SELECT COUNT(*) c FROM skills WHERE difficulty_level='intermediate'")['c'] ?? 0);
$advancedCount  = (int)(db()->fetchOne("SELECT COUNT(*) c FROM skills WHERE difficulty_level='advanced'")['c'] ?? 0);

/* Categories list */
$categoriesList = db()->fetchAll("SELECT DISTINCT category FROM skills WHERE category IS NOT NULL AND category <> '' ORDER BY category");

/* Featured skills (first 3 newest) */
$featuredSkills = db()->fetchAll("
    SELECT s.*, d.name dept_name FROM skills s
    LEFT JOIN departments d ON d.id = s.department_id
    ORDER BY s.id DESC LIMIT 3
");

$depts = db()->fetchAll("SELECT id, name FROM departments ORDER BY name");

/* Difficulty styling map */
$diffMap = [
    'beginner'     => ['label' => 'Beginner',     'color' => '#1B6B3A', 'icon' => 'fas fa-seedling',      'bg' => '#E8F5EC'],
    'intermediate' => ['label' => 'Intermediate', 'color' => '#C99A00', 'icon' => 'fas fa-chart-line',    'bg' => '#FFF9E0'],
    'advanced'     => ['label' => 'Advanced',     'color' => '#C0392B', 'icon' => 'fas fa-fire',          'bg' => '#FEF2F2'],
];

/* Icon picker based on category keyword */
function skillIcon($name, $cat) {
    $t = strtolower($name . ' ' . $cat);
    if (str_contains($t, 'web') || str_contains($t, 'code') || str_contains($t, 'program')) return 'fas fa-code';
    if (str_contains($t, 'design') || str_contains($t, 'graphic'))    return 'fas fa-palette';
    if (str_contains($t, 'cook') || str_contains($t, 'culinary'))     return 'fas fa-utensils';
    if (str_contains($t, 'weld') || str_contains($t, 'plumb'))        return 'fas fa-tools';
    if (str_contains($t, 'electric'))                                  return 'fas fa-bolt';
    if (str_contains($t, 'mechanic') || str_contains($t, 'auto'))      return 'fas fa-car';
    if (str_contains($t, 'sew') || str_contains($t, 'fashion'))        return 'fas fa-tshirt';
    if (str_contains($t, 'farm') || str_contains($t, 'agri'))          return 'fas fa-seedling';
    if (str_contains($t, 'business') || str_contains($t, 'market'))    return 'fas fa-chart-line';
    if (str_contains($t, 'photo') || str_contains($t, 'video'))        return 'fas fa-camera';
    if (str_contains($t, 'wood') || str_contains($t, 'carpent'))       return 'fas fa-hammer';
    if (str_contains($t, 'paint') || str_contains($t, 'build'))        return 'fas fa-trowel-bricks';
    return 'fas fa-star';
}

include 'header.php';
?>

<!-- ============================================================
     UGENYA TVC SKILLS THEME — GREEN + YELLOW
     ============================================================ -->
<style>
:root {
  --ug-green:        #1B6B3A;
  --ug-green-dark:   #0F4D28;
  --ug-green-deep:   #0A331B;
  --ug-green-light:  #2E8B57;
  --ug-green-soft:   #E8F5EC;

  --ug-yellow:       #F2C200;
  --ug-yellow-dark:  #C99A00;
  --ug-yellow-light: #FFD93D;
  --ug-yellow-soft:  #FFF9E0;

  --primary:         var(--ug-green);
  --primary-dark:    var(--ug-green-dark);
  --accent:          var(--ug-yellow);
  --accent-2:        var(--ug-yellow-dark);
}

/* ============ HERO STRIP ============ */
.skill-hero-ug {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  border-radius: 20px;
  padding: 2rem;
  color: #fff;
  position: relative;
  overflow: hidden;
  margin-bottom: 1.5rem;
  box-shadow: 0 15px 40px rgba(27,107,58,.25);
}
.skill-hero-ug::before {
  content: '';
  position: absolute;
  top: -60px; right: -60px;
  width: 240px; height: 240px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.35), transparent 70%);
}
.skill-hero-ug::after {
  content: '';
  position: absolute;
  bottom: -80px; left: -40px;
  width: 180px; height: 180px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.2), transparent 70%);
}
.skill-hero-ug > * { position: relative; z-index: 2; }
.skill-hero-ug h2 { font-weight: 800; margin-bottom: .35rem; }
.skill-hero-ug h2 .accent { color: var(--ug-yellow); }

/* ============ STAT CARDS ============ */
.stat-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1.2rem;
  border-left: 5px solid var(--ug-green);
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  transition: all .3s ease;
  height: 100%;
  position: relative;
  overflow: hidden;
}
.stat-ug::after {
  content: '';
  position: absolute;
  top: -30px; right: -30px;
  width: 100px; height: 100px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(242,194,0,.15), transparent 70%);
  transition: all .4s ease;
}
.stat-ug:hover {
  transform: translateY(-5px);
  box-shadow: 0 15px 35px rgba(27,107,58,.18);
  border-left-color: var(--ug-yellow);
}
.stat-ug.yellow { border-left-color: var(--ug-yellow); }
.stat-ug.yellow .stat-num-ug { color: var(--ug-yellow-dark); }
.stat-ug.danger { border-left-color: #C0392B; }
.stat-ug.danger .stat-num-ug { color: #C0392B; }
.stat-num-ug {
  font-size: 1.8rem;
  font-weight: 800;
  color: var(--ug-green);
  line-height: 1;
  letter-spacing: -.5px;
}
.stat-label-ug {
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: 1px;
  text-transform: uppercase;
  color: #5A6B60;
  margin-top: .35rem;
}

/* ============ SKILL CARD ============ */
.skill-card-ug {
  background: #fff;
  border-radius: 18px;
  overflow: hidden;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  transition: all .3s ease;
  height: 100%;
  display: flex;
  flex-direction: column;
  border: 1px solid rgba(27,107,58,.06);
  position: relative;
}
.skill-card-ug::before {
  content: '';
  position: absolute;
  top: 0; left: 0; right: 0;
  height: 4px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow));
}
.skill-card-ug:hover {
  transform: translateY(-8px);
  box-shadow: 0 22px 50px rgba(27,107,58,.2);
  border-color: var(--ug-yellow);
}

.skill-icon-ug {
  width: 62px; height: 62px;
  border-radius: 18px;
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: var(--ug-yellow);
  display: grid; place-items: center;
  font-size: 1.5rem;
  margin-bottom: 1rem;
  box-shadow: 0 8px 20px rgba(27,107,58,.3);
  transition: transform .3s ease;
  border: 2px solid var(--ug-yellow);
}
.skill-card-ug:hover .skill-icon-ug {
  transform: scale(1.08) rotate(-4deg);
}

.skill-body-ug {
  padding: 1.3rem;
  flex: 1;
  display: flex;
  flex-direction: column;
}
.skill-body-ug h5 {
  font-weight: 700;
  color: var(--ug-green-dark);
  font-size: 1.05rem;
  margin-bottom: .35rem;
}

.skill-meta-ug {
  display: flex;
  align-items: center;
  gap: .4rem;
  font-size: .82rem;
  color: #5A6B60;
  margin: .3rem 0;
}
.skill-meta-ug i {
  color: var(--ug-yellow-dark);
  width: 14px;
  text-align: center;
}

/* Badges */
.badge-ug {
  display: inline-flex;
  align-items: center;
  gap: .3rem;
  padding: .3rem .7rem;
  border-radius: 50px;
  font-size: .68rem;
  font-weight: 700;
  letter-spacing: .3px;
  text-transform: uppercase;
}
.badge-ug-green  { background: var(--ug-green-soft);  color: var(--ug-green-dark); }
.badge-ug-yellow { background: var(--ug-yellow-soft); color: var(--ug-yellow-dark); }
.badge-ug-danger { background: #FEF2F2; color: #C0392B; }
.badge-ug-info   { background: #EAF2F8; color: #2471A3; }

/* Buttons */
.btn-ug-yellow {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: none;
  border-radius: 10px;
  padding: .55rem 1.1rem;
  font-weight: 700;
  font-size: .88rem;
  transition: all .25s ease;
  box-shadow: 0 6px 16px rgba(242,194,0,.35);
}
.btn-ug-yellow:hover {
  transform: translateY(-2px);
  color: var(--ug-green-deep);
  box-shadow: 0 10px 22px rgba(242,194,0,.55);
}
.btn-ug-green {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border: none;
  border-radius: 10px;
  padding: .55rem 1.1rem;
  font-weight: 600;
  font-size: .88rem;
  transition: all .25s ease;
  box-shadow: 0 6px 16px rgba(27,107,58,.3);
}
.btn-ug-green:hover {
  transform: translateY(-2px);
  color: #fff;
  box-shadow: 0 10px 22px rgba(27,107,58,.45);
}
.btn-ug-outline {
  background: #fff;
  color: var(--ug-green);
  border: 1.5px solid var(--ug-green);
  border-radius: 10px;
  padding: .5rem 1rem;
  font-weight: 600;
  font-size: .82rem;
  transition: all .2s ease;
}
.btn-ug-outline:hover {
  background: var(--ug-green-soft);
  color: var(--ug-green-dark);
}

/* Filter bar */
.filter-bar-ug {
  background: #fff;
  border-radius: 16px;
  padding: 1rem;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
  margin-bottom: 1.5rem;
  border: 1px solid rgba(27,107,58,.06);
}

/* Category chips */
.cat-chip-ug {
  display: inline-flex;
  align-items: center;
  gap: .35rem;
  padding: .45rem .9rem;
  border-radius: 50px;
  background: #fff;
  border: 1.5px solid var(--ug-green-soft);
  color: var(--ug-green-dark);
  font-size: .82rem;
  font-weight: 600;
  text-decoration: none;
  transition: all .2s ease;
  margin: 0 .35rem .35rem 0;
}
.cat-chip-ug:hover,
.cat-chip-ug.active {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border-color: var(--ug-green);
}
.cat-chip-ug.active { color: var(--ug-yellow); }

/* Featured skill card */
.featured-skill-ug {
  padding: 1rem;
  border-radius: 14px;
  background: var(--ug-green-soft);
  border-left: 4px solid var(--ug-yellow);
  transition: all .25s ease;
  height: 100%;
}
.featured-skill-ug:hover {
  transform: translateX(4px);
  box-shadow: 0 8px 20px rgba(27,107,58,.1);
}

/* Empty state */
.empty-ug {
  text-align: center;
  padding: 4rem 1rem;
  background: #fff;
  border-radius: 18px;
  box-shadow: 0 6px 20px rgba(27,107,58,.08);
}
.empty-ug i {
  font-size: 4rem;
  color: var(--ug-green-soft);
  margin-bottom: 1rem;
}
.empty-ug h5 { color: var(--ug-green-dark); font-weight: 700; }
.empty-ug p { color: #5A6B60; font-size: .92rem; }

/* Modal */
.modal-content {
  border-radius: 20px;
  overflow: hidden;
  border-top: 5px solid var(--ug-yellow);
}
.modal-header {
  background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
  color: #fff;
  border-bottom: none;
}
.modal-header .btn-close { filter: invert(1) brightness(2); }

/* Form controls */
.form-control, .form-select {
  border-radius: 10px;
  padding: .7rem 1rem;
  border: 1.5px solid #D8E5DC;
  transition: all .25s ease;
}
.form-control:focus, .form-select:focus {
  border-color: var(--ug-green);
  box-shadow: 0 0 0 4px rgba(27,107,58,.14);
  outline: none;
}
.form-label {
  font-weight: 600;
  font-size: .88rem;
  color: var(--ug-green-dark);
}

/* Mobile */
@media (max-width: 768px) {
  .skill-hero-ug { padding: 1.5rem 1.25rem; border-radius: 16px; }
  .skill-hero-ug h2 { font-size: 1.5rem; }
  .stat-num-ug { font-size: 1.45rem; }
  .skill-icon-ug { width: 54px; height: 54px; font-size: 1.3rem; }
  .skill-body-ug { padding: 1.1rem; }
}
</style>

<div class="container py-5">

  <!-- ============ HERO STRIP ============ -->
  <div class="skill-hero-ug">
    <div class="row align-items-center g-3">
      <div class="col-md-8">
        <h2><i class="fas fa-tools me-2"></i>Skills <span class="accent">Showcase</span></h2>
        <p class="mb-0" style="opacity:.9;">
          Hands-on workshops and practical demonstrations across all departments.
        </p>
      </div>
      <div class="col-md-4 text-md-end">
        <?php if ($isAdmin || $isCommittee): ?>
          <button class="btn-ug-yellow" data-bs-toggle="modal" data-bs-target="#addSkillModal">
            <i class="fas fa-plus me-1"></i>Add Skill
          </button>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ============ STATS ============ -->
  <div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
      <div class="stat-ug">
        <div class="stat-num-ug"><?= $totalSkills ?></div>
        <div class="stat-label-ug">Total Skills</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-ug">
        <div class="stat-num-ug"><?= $beginnerCount ?></div>
        <div class="stat-label-ug">Beginner</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-ug yellow">
        <div class="stat-num-ug"><?= $intermediateCount ?></div>
        <div class="stat-label-ug">Intermediate</div>
      </div>
    </div>
    <div class="col-6 col-md-3">
      <div class="stat-ug danger">
        <div class="stat-num-ug"><?= $advancedCount ?></div>
        <div class="stat-label-ug">Advanced</div>
      </div>
    </div>
  </div>

  <!-- ============ FEATURED SKILLS ============ -->
  <?php if ($featuredSkills && !$search && !$filterDept && !$filterDiff && !$filterCat): ?>
    <div class="mb-4">
      <h5 class="fw-bold mb-3" style="color:var(--ug-green-dark);">
        <i class="fas fa-star me-2" style="color:var(--ug-yellow-dark);"></i>Featured Skills
      </h5>
      <div class="row g-3">
        <?php foreach ($featuredSkills as $f):
          $diff = $diffMap[$f['difficulty_level']] ?? $diffMap['beginner'];
        ?>
          <div class="col-md-4">
            <div class="featured-skill-ug">
              <div class="d-flex align-items-center gap-2 mb-2">
                <i class="<?= skillIcon($f['name'], $f['category']) ?>" style="color:var(--ug-green);"></i>
                <span class="badge-ug" style="background:<?= $diff['bg'] ?>;color:<?= $diff['color'] ?>;font-size:.6rem;">
                  <i class="<?= $diff['icon'] ?>"></i><?= $diff['label'] ?>
                </span>
              </div>
              <div class="fw-bold mb-1" style="color:var(--ug-green-dark);font-size:.92rem;line-height:1.35;">
                <?= e($f['name']) ?>
              </div>
              <div class="small text-muted">
                <i class="far fa-clock me-1" style="color:var(--ug-yellow-dark);"></i>
                <?= (int)$f['duration_minutes'] ?> min
              </div>
              <div class="small text-muted">
                <i class="fas fa-map-marker-alt me-1" style="color:var(--ug-yellow-dark);"></i>
                <?= e($f['venue'] ?: 'TBD') ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <!-- ============ CATEGORY CHIPS ============ -->
  <?php if ($categoriesList): ?>
    <div class="mb-3">
      <a href="skills.php" class="cat-chip-ug <?= !$filterCat ? 'active' : '' ?>">
        <i class="fas fa-layer-group"></i>All
      </a>
      <?php foreach ($categoriesList as $c): ?>
        <a href="skills.php?cat=<?= urlencode($c['category']) ?>"
           class="cat-chip-ug <?= $filterCat === $c['category'] ? 'active' : '' ?>">
          <i class="<?= skillIcon('', $c['category']) ?>"></i><?= e($c['category']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- ============ FILTER BAR ============ -->
  <div class="filter-bar-ug">
    <form method="get" class="row g-2 align-items-end">
      <?php if ($filterCat): ?>
        <input type="hidden" name="cat" value="<?= e($filterCat) ?>">
      <?php endif; ?>
      <div class="col-md-5">
        <label class="form-label small mb-1">Search</label>
        <div class="input-group">
          <span class="input-group-text" style="background:var(--ug-green-soft);border-color:#D8E5DC;border-right:none;">
            <i class="fas fa-search" style="color:var(--ug-green);"></i>
          </span>
          <input type="text" name="q" class="form-control" style="border-left:none;"
                 placeholder="Skill name, description, category..."
                 value="<?= e($search) ?>">
        </div>
      </div>
      <div class="col-md-3">
        <label class="form-label small mb-1">Department</label>
        <select name="dept" class="form-select">
          <option value="">All departments</option>
          <?php foreach ($depts as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= $filterDept == $d['id'] ? 'selected' : '' ?>>
              <?= e($d['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Difficulty</label>
        <select name="diff" class="form-select">
          <option value="">All levels</option>
          <option value="beginner"     <?= $filterDiff==='beginner'     ? 'selected':'' ?>>Beginner</option>
          <option value="intermediate" <?= $filterDiff==='intermediate' ? 'selected':'' ?>>Intermediate</option>
          <option value="advanced"     <?= $filterDiff==='advanced'     ? 'selected':'' ?>>Advanced</option>
        </select>
      </div>
      <div class="col-md-2 d-flex gap-1">
        <button class="btn-ug-green flex-grow-1">
          <i class="fas fa-filter me-1"></i>Apply
        </button>
        <?php if ($search || $filterDept || $filterDiff || $filterCat): ?>
          <a href="skills.php" class="btn-ug-outline" title="Clear">
            <i class="fas fa-times"></i>
          </a>
        <?php endif; ?>
      </div>
    </form>
  </div>

  <!-- ============ RESULT COUNT ============ -->
  <div class="d-flex justify-content-between align-items-center mb-3 small text-muted">
    <div>
      Showing <strong style="color:var(--ug-green-dark);"><?= count($skills) ?></strong>
      skill<?= count($skills) === 1 ? '' : 's' ?>
    </div>
    <?php if ($search || $filterDept || $filterDiff || $filterCat): ?>
      <div><i class="fas fa-filter me-1" style="color:var(--ug-yellow-dark);"></i>Filtered</div>
    <?php endif; ?>
  </div>

  <!-- ============ SKILL CARDS ============ -->
  <?php if ($skills): ?>
    <div class="row g-4">
      <?php foreach ($skills as $s):
        $diff = $diffMap[$s['difficulty_level']] ?? $diffMap['beginner'];
        $icon = skillIcon($s['name'], $s['category']);
      ?>
        <div class="col-md-6 col-lg-4">
          <div class="skill-card-ug">
            <div class="skill-body-ug">

              <!-- Icon + difficulty badge -->
              <div class="d-flex justify-content-between align-items-start mb-3">
                <div class="skill-icon-ug" style="margin-bottom:0;">
                  <i class="<?= $icon ?>"></i>
                </div>
                <span class="badge-ug"
                      style="background:<?= $diff['bg'] ?>;color:<?= $diff['color'] ?>;">
                  <i class="<?= $diff['icon'] ?>"></i><?= $diff['label'] ?>
                </span>
              </div>

              <h5><?= e($s['name']) ?></h5>
              <?php if ($s['category']): ?>
                <div class="small text-muted mb-2">
                  <i class="fas fa-tag me-1" style="color:var(--ug-green);"></i>
                  <?= e($s['category']) ?>
                </div>
              <?php endif; ?>

              <p class="small text-muted flex-grow-1 mb-2">
                <?= e(mb_strimwidth($s['description'] ?? '', 0, 110, '…')) ?>
              </p>

              <div class="skill-meta-ug">
                <i class="far fa-clock"></i>
                <?= (int)$s['duration_minutes'] ?> minutes
              </div>
              <div class="skill-meta-ug">
                <i class="fas fa-map-marker-alt"></i>
                <?= e($s['venue'] ?: 'TBD') ?>
              </div>
              <?php if ($s['dept_name']): ?>
                <div class="skill-meta-ug">
                  <i class="fas fa-building"></i>
                  <?= e($s['dept_name']) ?>
                </div>
              <?php endif; ?>
              <div class="skill-meta-ug">
                <i class="fas fa-users"></i>
                Max <?= (int)$s['max_participants'] ?> participants
              </div>
              <?php if ($s['session_count'] > 0): ?>
                <div class="skill-meta-ug">
                  <i class="fas fa-calendar-alt"></i>
                  <?= (int)$s['session_count'] ?> session<?= $s['session_count'] === 1 ? '' : 's' ?> scheduled
                </div>
              <?php endif; ?>

              <!-- Actions -->
              <div class="d-flex gap-1 mt-3 pt-3 border-top">
                <button class="btn-ug-outline flex-grow-1"
                        data-bs-toggle="modal" data-bs-target="#skillInfo<?= (int)$s['id'] ?>">
                  <i class="fas fa-info-circle me-1"></i>Details
                </button>

                <?php if ($isAdmin || $isCommittee): ?>
                  <button class="btn-ug-outline"
                          data-bs-toggle="modal" data-bs-target="#editS<?= (int)$s['id'] ?>"
                          title="Edit">
                    <i class="fas fa-edit"></i>
                  </button>
                  <?php if ($isAdmin): ?>
                    <button class="btn-ug-outline"
                            style="color:#C0392B;border-color:#C0392B;"
                            onclick="confirmDelete('skills.php?delete=<?= (int)$s['id'] ?>','Delete this skill?')"
                            title="Delete">
                      <i class="fas fa-trash"></i>
                    </button>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <!-- ============ INFO MODAL ============ -->
        <div class="modal fade" id="skillInfo<?= (int)$s['id'] ?>" tabindex="-1">
          <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header">
                <h5 class="modal-title">
                  <i class="<?= $icon ?> me-2"></i><?= e($s['name']) ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body">
                <div class="d-flex align-items-center gap-3 mb-3 p-3 rounded-3"
                     style="background:var(--ug-green-soft);">
                  <div class="skill-icon-ug" style="margin-bottom:0;">
                    <i class="<?= $icon ?>"></i>
                  </div>
                  <div>
                    <div class="fw-bold" style="color:var(--ug-green-dark);font-size:1.05rem;">
                      <?= e($s['name']) ?>
                    </div>
                    <div class="d-flex gap-2 mt-1 flex-wrap">
                      <?php if ($s['category']): ?>
                        <span class="badge-ug badge-ug-green">
                          <i class="fas fa-tag"></i><?= e($s['category']) ?>
                        </span>
                      <?php endif; ?>
                      <span class="badge-ug"
                            style="background:<?= $diff['bg'] ?>;color:<?= $diff['color'] ?>;">
                        <i class="<?= $diff['icon'] ?>"></i><?= $diff['label'] ?>
                      </span>
                    </div>
                  </div>
                </div>

                <?php if ($s['description']): ?>
                  <h6 class="fw-bold" style="color:var(--ug-green-dark);">Description</h6>
                  <p class="small"><?= nl2br(e($s['description'])) ?></p>
                <?php endif; ?>

                <?php if ($s['equipment_needed']): ?>
                  <h6 class="fw-bold mt-3" style="color:var(--ug-green-dark);">
                    <i class="fas fa-toolbox me-1" style="color:var(--ug-yellow-dark);"></i>
                    Equipment Needed
                  </h6>
                  <p class="small"><?= nl2br(e($s['equipment_needed'])) ?></p>
                <?php endif; ?>

                <div class="row g-2 mt-3 small">
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="far fa-clock me-1" style="color:var(--ug-green);"></i>
                      <strong><?= (int)$s['duration_minutes'] ?></strong> minutes
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="fas fa-map-marker-alt me-1" style="color:var(--ug-green);"></i>
                      <strong><?= e($s['venue'] ?: 'TBD') ?></strong>
                    </div>
                  </div>
                  <div class="col-md-6">
                    <div class="p-2 rounded" style="background:#FAFCFA;">
                      <i class="fas fa-users me-1" style="color:var(--ug-green);"></i>
                      Max <strong><?= (int)$s['max_participants'] ?></strong> participants
                    </div>
                  </div>
                  <?php if ($s['dept_name']): ?>
                    <div class="col-md-6">
                      <div class="p-2 rounded" style="background:#FAFCFA;">
                        <i class="fas fa-building me-1" style="color:var(--ug-green);"></i>
                        <strong><?= e($s['dept_name']) ?></strong>
                      </div>
                    </div>
                  <?php endif; ?>
                </div>
              </div>
              <div class="modal-footer">
                <button class="btn-ug-outline" data-bs-dismiss="modal">Close</button>
                <?php if ($isAdmin || $isCommittee): ?>
                  <button class="btn-ug-yellow"
                          data-bs-toggle="modal" data-bs-target="#editS<?= (int)$s['id'] ?>"
                          data-bs-dismiss="modal">
                    <i class="fas fa-edit me-1"></i>Edit Skill
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>

        <!-- ============ EDIT MODAL ============ -->
        <?php if ($isAdmin || $isCommittee): ?>
        <div class="modal fade" id="editS<?= (int)$s['id'] ?>" tabindex="-1">
          <div class="modal-dialog modal-lg">
            <form method="post" class="modal-content">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="update">
              <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
              <div class="modal-header">
                <h5 class="modal-title">
                  <i class="fas fa-edit me-2"></i>Edit: <?= e($s['name']) ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
              </div>
              <div class="modal-body row g-3">
                <div class="col-md-8">
                  <label class="form-label">Skill Name *</label>
                  <input type="text" name="name" class="form-control" required value="<?= e($s['name']) ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Category</label>
                  <input type="text" name="category" class="form-control" value="<?= e($s['category']) ?>">
                </div>
                <div class="col-12">
                  <label class="form-label">Description</label>
                  <textarea name="description" rows="2" class="form-control"><?= e($s['description']) ?></textarea>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Department</label>
                  <select name="department_id" class="form-select">
                    <option value="">—</option>
                    <?php foreach ($depts as $d): ?>
                      <option value="<?= (int)$d['id'] ?>" <?= $s['department_id']==$d['id']?'selected':'' ?>>
                        <?= e($d['name']) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-6">
                  <label class="form-label">Difficulty</label>
                  <select name="difficulty_level" class="form-select">
                    <?php foreach (['beginner','intermediate','advanced'] as $d2): ?>
                      <option value="<?= $d2 ?>" <?= $s['difficulty_level']==$d2?'selected':'' ?>>
                        <?= ucfirst($d2) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="col-md-4">
                  <label class="form-label">Duration (min)</label>
                  <input type="number" name="duration_minutes" class="form-control" value="<?= (int)$s['duration_minutes'] ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Max Participants</label>
                  <input type="number" name="max_participants" class="form-control" value="<?= (int)$s['max_participants'] ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label">Venue</label>
                  <input type="text" name="venue" class="form-control" value="<?= e($s['venue']) ?>">
                </div>
                <div class="col-12">
                  <label class="form-label">Equipment Needed</label>
                  <textarea name="equipment_needed" rows="2" class="form-control"><?= e($s['equipment_needed']) ?></textarea>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn-ug-outline" data-bs-dismiss="modal">Cancel</button>
                <button class="btn-ug-yellow"><i class="fas fa-save me-1"></i>Save Changes</button>
              </div>
            </form>
          </div>
        </div>
        <?php endif; ?>

      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="empty-ug">
      <i class="fas fa-tools"></i>
      <h5>No skills found</h5>
      <p>
        <?php if ($search || $filterDept || $filterDiff || $filterCat): ?>
          Try adjusting your filters or <a href="skills.php" style="color:var(--ug-green);">clear them</a>.
        <?php else: ?>
          No skills have been added yet. Check back soon!
        <?php endif; ?>
      </p>
      <?php if ($isAdmin || $isCommittee): ?>
        <button class="btn-ug-yellow mt-2" data-bs-toggle="modal" data-bs-target="#addSkillModal">
          <i class="fas fa-plus me-1"></i>Add First Skill
        </button>
      <?php endif; ?>
    </div>
  <?php endif; ?>

</div>

<!-- ============================================================
     ADD SKILL MODAL
     ============================================================ -->
<?php if ($isAdmin || $isCommittee): ?>
<div class="modal fade" id="addSkillModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="post" class="modal-content">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header">
        <h5 class="modal-title">
          <i class="fas fa-plus me-2"></i>Add Skill
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-8">
          <label class="form-label">Skill Name *</label>
          <input type="text" name="name" class="form-control" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Category</label>
          <input type="text" name="category" class="form-control" placeholder="e.g. Technology, Craft">
        </div>
        <div class="col-12">
          <label class="form-label">Description</label>
          <textarea name="description" rows="2" class="form-control"></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label">Department</label>
          <select name="department_id" class="form-select">
            <option value="">—</option>
            <?php foreach ($depts as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Difficulty</label>
          <select name="difficulty_level" class="form-select">
            <option value="beginner">Beginner</option>
            <option value="intermediate">Intermediate</option>
            <option value="advanced">Advanced</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Duration (min)</label>
          <input type="number" name="duration_minutes" class="form-control" value="60">
        </div>
        <div class="col-md-4">
          <label class="form-label">Max Participants</label>
          <input type="number" name="max_participants" class="form-control" value="30">
        </div>
        <div class="col-md-4">
          <label class="form-label">Venue</label>
          <input type="text" name="venue" class="form-control">
        </div>
        <div class="col-12">
          <label class="form-label">Equipment Needed</label>
          <textarea name="equipment_needed" rows="2" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-ug-outline" data-bs-dismiss="modal">Cancel</button>
        <button class="btn-ug-yellow"><i class="fas fa-check me-1"></i>Save Skill</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php include 'footer.php'; ?>