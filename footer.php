</main>

<!-- ============================================================
     FOOTER — GREEN + YELLOW DOMINANT
     ============================================================ -->
<footer class="site-footer-ug">

  <!-- Decorative top stripe -->
  <div class="footer-stripe"></div>

  <!-- Quick stats strip -->
  <div class="footer-stats-strip">
    <div class="container">
      <div class="row g-3 text-center">
        <?php
        try {
            $fEvents       = db()->count('events');
            $fParticipants = db()->count('participants');
            $fInnovations  = db()->count('innovations');
            $fTalks        = db()->count('career_talks');
        } catch (Throwable $e) {
            $fEvents = $fParticipants = $fInnovations = $fTalks = 0;
        }
        $fStats = [
            ['Events',       $fEvents,       'fas fa-calendar'],
            ['Participants', $fParticipants, 'fas fa-user-friends'],
            ['Innovations',  $fInnovations,  'fas fa-lightbulb'],
            ['Talks',        $fTalks,        'fas fa-microphone'],
        ];
        foreach ($fStats as $s):
        ?>
          <div class="col-6 col-md-3">
            <div class="f-stat-ug">
              <div class="f-stat-icon"><i class="<?= $s[2] ?>"></i></div>
              <div class="f-stat-info">
                <div class="f-stat-num"><?= number_format($s[1]) ?></div>
                <div class="f-stat-label"><?= e($s[0]) ?></div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <div class="container footer-main">
    <div class="row g-4">

      <!-- BRAND -->
      <div class="col-lg-4">
        <div class="footer-brand">
          <div class="footer-logo">
            <i class="fas fa-graduation-cap"></i>
          </div>
          <div>
            <div class="footer-brand-title">Ugenya TVC</div>
            <div class="footer-brand-sub">Career · Innovation · Culture</div>
          </div>
        </div>
        <p class="footer-text">
          Career, Innovation &amp; Cultural Week — shaping futures, celebrating talent,
          and igniting innovation from <strong style="color:var(--ug-yellow);">2<sup>nd</sup> to 7<sup>th</sup> November 2026</strong>.
        </p>

        <div class="footer-contact-mini">
          <div><i class="fas fa-envelope"></i><?= e(SITE_EMAIL) ?></div>
          <div><i class="fas fa-map-marker-alt"></i>Ugenya TVC, Siaya County</div>
        </div>
      </div>

      <!-- EXPLORE -->
      <div class="col-lg-2 col-md-4 col-6">
        <h6 class="footer-head">Explore</h6>
        <ul class="footer-links">
          <li><a href="index.php"><i class="fas fa-chevron-right"></i>Home</a></li>
          <li><a href="events.php"><i class="fas fa-chevron-right"></i>Events</a></li>
          <li><a href="talks.php"><i class="fas fa-chevron-right"></i>Career Talks</a></li>
          <li><a href="skills.php"><i class="fas fa-chevron-right"></i>Skills</a></li>
          <li><a href="schedule.php"><i class="fas fa-chevron-right"></i>Schedule</a></li>
        </ul>
      </div>

      <!-- PARTICIPATE -->
      <div class="col-lg-2 col-md-4 col-6">
        <h6 class="footer-head">Participate</h6>
        <ul class="footer-links">
          <li><a href="register.php"><i class="fas fa-chevron-right"></i>Register</a></li>
          <li><a href="innovations.php"><i class="fas fa-chevron-right"></i>Innovations</a></li>
          <li><a href="participants.php"><i class="fas fa-chevron-right"></i>Participants</a></li>
          <li><a href="feedback.php"><i class="fas fa-chevron-right"></i>Feedback</a></li>
        </ul>
      </div>

      <!-- NEWSLETTER + SOCIAL -->
      <div class="col-lg-4 col-md-4">
        <h6 class="footer-head">Stay Updated</h6>
        <p class="footer-text small mb-2">
          Get event reminders and announcements straight to your inbox.
        </p>

        <form class="footer-newsletter" onsubmit="event.preventDefault(); footerSubscribe(this);">
          <div class="input-group">
            <input type="email" class="form-control" placeholder="your@email.com" required>
            <button class="btn-footer-sub" type="submit" title="Subscribe">
              <i class="fas fa-paper-plane"></i>
            </button>
          </div>
        </form>

        <h6 class="footer-head" style="margin-top:1.25rem;">Follow Us</h6>
        <div class="social-links">
          <a href="#" title="Facebook" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
          <a href="#" title="Twitter" aria-label="Twitter"><i class="fab fa-twitter"></i></a>
          <a href="#" title="Instagram" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
          <a href="#" title="LinkedIn" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
          <a href="#" title="WhatsApp" aria-label="WhatsApp"><i class="fab fa-whatsapp"></i></a>
          <a href="#" title="YouTube" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
        </div>
      </div>

    </div>

    <!-- BOTTOM BAR -->
    <div class="footer-bottom">
      <div class="row align-items-center g-2">
        <div class="col-md-6 text-center text-md-start">
          &copy; <?= date('Y') ?> <strong style="color:var(--ug-yellow);">Ugenya TVC</strong>. All rights reserved.
        </div>
        <div class="col-md-6 text-center text-md-end">
          <a href="#" class="footer-mini-link">Privacy</a>
          <span class="footer-mini-dot">·</span>
          <a href="#" class="footer-mini-link">Terms</a>
          <span class="footer-mini-dot">·</span>
          <a href="#" class="footer-mini-link">Contact</a>
        </div>
      </div>
    </div>
  </div>
</footer>

<!-- ============================================================
     STYLES — Green + Yellow Footer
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
}

/* ============ FOOTER ============ */
.site-footer-ug {
  background:
    radial-gradient(700px 400px at 100% 0%, rgba(242,194,0,.12), transparent 60%),
    radial-gradient(500px 300px at 0% 100%, rgba(242,194,0,.08), transparent 60%),
    linear-gradient(135deg, var(--ug-green-deep), var(--ug-green-dark));
  color: rgba(255,255,255,.85);
  margin-top: auto;
  position: relative;
  overflow: hidden;
}

/* Yellow top stripe */
.footer-stripe {
  height: 4px;
  background: linear-gradient(90deg, var(--ug-green), var(--ug-yellow), var(--ug-green));
  background-size: 200% 100%;
  animation: stripeSlide 8s linear infinite;
}
@keyframes stripeSlide {
  0%   { background-position: 0% 0; }
  100% { background-position: 200% 0; }
}

/* Stats strip */
.footer-stats-strip {
  padding: 2rem 0;
  background: rgba(0,0,0,.15);
  border-bottom: 1px solid rgba(242,194,0,.15);
}
.f-stat-ug {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .85rem;
  padding: .5rem;
}
.f-stat-icon {
  width: 46px; height: 46px;
  border-radius: 12px;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  display: grid; place-items: center;
  font-size: 1.1rem;
  box-shadow: 0 6px 16px rgba(242,194,0,.35);
  flex-shrink: 0;
}
.f-stat-info { text-align: left; }
.f-stat-num {
  font-size: 1.35rem;
  font-weight: 800;
  color: var(--ug-yellow);
  line-height: 1;
  font-variant-numeric: tabular-nums;
}
.f-stat-label {
  font-size: .68rem;
  text-transform: uppercase;
  letter-spacing: 1px;
  color: rgba(255,255,255,.75);
  margin-top: .2rem;
  font-weight: 600;
}

/* Main footer */
.footer-main {
  padding: 3rem 0 1rem;
}

/* Brand */
.footer-brand {
  display: flex;
  align-items: center;
  gap: .75rem;
  margin-bottom: 1rem;
}
.footer-logo {
  width: 48px; height: 48px;
  border-radius: 14px;
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  display: grid; place-items: center;
  font-size: 1.4rem;
  box-shadow: 0 8px 20px rgba(242,194,0,.4);
}
.footer-brand-title {
  color: #fff;
  font-weight: 800;
  font-size: 1.15rem;
  line-height: 1;
}
.footer-brand-sub {
  color: var(--ug-yellow);
  font-size: .68rem;
  text-transform: uppercase;
  letter-spacing: .8px;
  font-weight: 600;
  margin-top: .25rem;
}

.footer-title {
  color: #fff;
  font-weight: 800;
  margin-bottom: 1rem;
}

.footer-text {
  font-size: .9rem;
  color: rgba(255,255,255,.72);
  line-height: 1.75;
}

.footer-contact-mini {
  margin-top: 1rem;
  display: flex;
  flex-direction: column;
  gap: .35rem;
  font-size: .82rem;
  color: rgba(255,255,255,.75);
}
.footer-contact-mini i {
  color: var(--ug-yellow);
  width: 20px;
  margin-right: .35rem;
}

/* Headings */
.footer-head {
  color: var(--ug-yellow);
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 1.2px;
  font-size: .78rem;
  margin-bottom: 1rem;
  padding-bottom: .4rem;
  position: relative;
}
.footer-head::after {
  content: '';
  position: absolute;
  bottom: 0; left: 0;
  width: 32px; height: 2px;
  background: var(--ug-yellow);
  border-radius: 2px;
}

/* Links */
.footer-links {
  list-style: none;
  padding: 0;
  margin: 0;
}
.footer-links li { margin-bottom: .55rem; }
.footer-links a {
  color: rgba(255,255,255,.75);
  text-decoration: none;
  font-size: .9rem;
  transition: all .25s ease;
  display: inline-flex;
  align-items: center;
  gap: .4rem;
}
.footer-links a i {
  font-size: .6rem;
  color: var(--ug-yellow);
  transition: transform .25s ease;
}
.footer-links a:hover {
  color: var(--ug-yellow);
  transform: translateX(4px);
}
.footer-links a:hover i {
  transform: translateX(2px);
}

/* Newsletter */
.footer-newsletter .input-group {
  border-radius: 10px;
  overflow: hidden;
  box-shadow: 0 4px 15px rgba(0,0,0,.2);
}
.footer-newsletter .form-control {
  border: none;
  padding: .7rem .9rem;
  font-size: .88rem;
  background: rgba(255,255,255,.95);
  color: var(--ug-green-dark);
}
.footer-newsletter .form-control::placeholder { color: #8A9A90; }
.footer-newsletter .form-control:focus {
  box-shadow: none;
  background: #fff;
}
.btn-footer-sub {
  background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
  color: var(--ug-green-deep);
  border: none;
  padding: 0 1.1rem;
  font-weight: 700;
  transition: all .25s ease;
}
.btn-footer-sub:hover {
  background: linear-gradient(135deg, var(--ug-yellow-light), var(--ug-yellow));
  color: var(--ug-green-deep);
}

/* Social */
.social-links {
  display: flex;
  gap: .5rem;
  margin-top: .75rem;
  flex-wrap: wrap;
}
.social-links a {
  width: 40px; height: 40px;
  border-radius: 10px;
  background: rgba(255,255,255,.08);
  border: 1px solid rgba(242,194,0,.25);
  display: grid; place-items: center;
  color: var(--ug-yellow);
  font-size: 1rem;
  transition: all .25s ease;
  text-decoration: none;
}
.social-links a:hover {
  background: var(--ug-yellow);
  border-color: var(--ug-yellow);
  color: var(--ug-green-deep);
  transform: translateY(-4px);
  box-shadow: 0 8px 20px rgba(242,194,0,.5);
}

/* Bottom bar */
.footer-bottom {
  margin-top: 2rem;
  padding-top: 1.5rem;
  border-top: 1px solid rgba(242,194,0,.15);
  font-size: .85rem;
  color: rgba(255,255,255,.65);
}
.footer-mini-link {
  color: rgba(255,255,255,.7);
  text-decoration: none;
  transition: color .2s ease;
}
.footer-mini-link:hover { color: var(--ug-yellow); }
.footer-mini-dot {
  color: var(--ug-yellow);
  margin: 0 .5rem;
  opacity: .6;
}

/* Mobile */
@media (max-width: 768px) {
  .footer-stats-strip { padding: 1.5rem 0; }
  .f-stat-icon { width: 40px; height: 40px; font-size: .95rem; border-radius: 10px; }
  .f-stat-num { font-size: 1.15rem; }
  .f-stat-label { font-size: .62rem; }
  .footer-main { padding: 2.25rem 0 .75rem; }
  .footer-brand-title { font-size: 1rem; }
  .footer-logo { width: 42px; height: 42px; font-size: 1.2rem; }
  .footer-head { font-size: .72rem; }
  .social-links a { width: 36px; height: 36px; font-size: .9rem; }
  .footer-bottom { text-align: center; }
}
</style>

<!-- ============================================================
     SCRIPTS
     ============================================================ -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="main.js"></script>

<!-- ============ NEWSLETTER SUBSCRIBE ============ -->
<script>
function footerSubscribe(form) {
    const input = form.querySelector('input[type="email"]');
    const email = input.value.trim();
    if (!email) return;

    // Simulated subscribe (replace with real endpoint if desired)
    input.value = '';
    Swal.fire({
        icon: 'success',
        title: 'Subscribed!',
        html: 'You\'ll receive event updates at<br><strong style="color:#1B6B3A;">' + email + '</strong>',
        confirmButtonColor: '#1B6B3A',
        confirmButtonText: 'Great!',
        timer: 4000,
        timerProgressBar: true
    });
}
</script>

<!-- ============ FLASH MESSAGES ============ -->
<?php if ($msg = flash('success')): ?>
<script>
Swal.fire({
    icon: 'success',
    title: 'Success!',
    text: <?= json_encode($msg) ?>,
    confirmButtonColor: '#1B6B3A',
    confirmButtonText: 'OK',
    timer: 4000,
    timerProgressBar: true
});
</script>
<?php endif; ?>

<?php if ($msg = flash('error')): ?>
<script>
Swal.fire({
    icon: 'error',
    title: 'Oops!',
    text: <?= json_encode($msg) ?>,
    confirmButtonColor: '#C0392B',
    confirmButtonText: 'OK'
});
</script>
<?php endif; ?>

<?php if ($msg = flash('warning')): ?>
<script>
Swal.fire({
    icon: 'warning',
    title: 'Notice',
    text: <?= json_encode($msg) ?>,
    confirmButtonColor: '#C99A00',
    confirmButtonText: 'OK'
});
</script>
<?php endif; ?>

<?php if ($msg = flash('info')): ?>
<script>
Swal.fire({
    icon: 'info',
    title: 'Info',
    text: <?= json_encode($msg) ?>,
    confirmButtonColor: '#1B6B3A',
    confirmButtonText: 'OK',
    timer: 4000,
    timerProgressBar: true
});
</script>
<?php endif; ?>

<!-- ============ SCROLL TO TOP ============ -->
<button id="scrollTopBtn" class="scroll-top-btn" title="Back to top" aria-label="Back to top">
    <i class="fas fa-chevron-up"></i>
</button>

<style>
.scroll-top-btn {
    position: fixed;
    bottom: 20px; right: 20px;
    width: 46px; height: 46px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--ug-green), var(--ug-green-dark));
    color: var(--ug-yellow);
    border: 2px solid var(--ug-yellow);
    display: grid; place-items: center;
    font-size: 1.05rem;
    cursor: pointer;
    opacity: 0;
    visibility: hidden;
    transform: translateY(20px);
    transition: all .3s ease;
    box-shadow: 0 8px 22px rgba(27,107,58,.4);
    z-index: 999;
}
.scroll-top-btn.show {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}
.scroll-top-btn:hover {
    background: linear-gradient(135deg, var(--ug-yellow), var(--ug-yellow-dark));
    color: var(--ug-green-deep);
    transform: translateY(-3px);
    box-shadow: 0 12px 28px rgba(242,194,0,.5);
}
@media (max-width: 768px) {
    .scroll-top-btn { width: 42px; height: 42px; bottom: 16px; right: 16px; font-size: .95rem; }
}
</style>

<script>
(function () {
    const btn = document.getElementById('scrollTopBtn');
    if (!btn) return;
    window.addEventListener('scroll', function () {
        if (window.scrollY > 400) btn.classList.add('show');
        else btn.classList.remove('show');
    });
    btn.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });
})();
</script>

</body>
</html>