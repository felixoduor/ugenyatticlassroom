/* ============================================================
   Ugenya TVC Career Week — Main JavaScript
   Handles: SweetAlert confirms, toasts, advanced countdown
   ============================================================ */

/* ---------------- SweetAlert Helpers ---------------- */
function confirmDelete(url, text = 'This action cannot be undone.') {
    Swal.fire({
        title: 'Are you sure?',
        text: text,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e74c3c',
        cancelButtonColor: '#6b6280',
        confirmButtonText: 'Yes, delete it!',
        cancelButtonText: 'Cancel'
    }).then((r) => { if (r.isConfirmed) window.location = url; });
}

function toast(icon, title) {
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon,
        title,
        showConfirmButton: false,
        timer: 2600,
        timerProgressBar: true
    });
}

/* ============================================================
   ADVANCED COUNTDOWN TICKER
   ------------------------------------------------------------
   Features:
   • Auto-init from <div id="countdown" data-target="...">
   • Correct timezone parsing (uses local time or ISO with offset)
   • Survives browser tab sleep (recomputes from system clock)
   • Uses requestAnimationFrame for smooth sub-second updates
   • Auto-cleanup when event is live (no memory leaks)
   • Accessible: updates aria-live for screen readers
   • Fallback UI if date invalid or missing
   • Supports multiple countdowns on same page
   ============================================================ */

(function () {
    'use strict';

    const COUNTDOWN_CLASS_DAYS    = 'cd-days';
    const COUNTDOWN_CLASS_HOURS   = 'cd-hours';
    const COUNTDOWN_CLASS_MINUTES = 'cd-minutes';
    const COUNTDOWN_CLASS_SECONDS = 'cd-seconds';

    const MS_SECOND = 1000;
    const MS_MINUTE = 60 * MS_SECOND;
    const MS_HOUR   = 60 * MS_MINUTE;
    const MS_DAY    = 24 * MS_HOUR;

    /** Zero-pad a number to 2 digits */
    function pad2(n) {
        return String(n).padStart(2, '0');
    }

    /**
     * Parse target time robustly.
     * Accepts:
     *   "2026-11-02 00:00:00" (local time)
     *   "2026-11-02T00:00:00" (local time)
     *   "2026-11-02T00:00:00+03:00" (ISO with offset)
     *   Unix ms number
     */
    function parseTarget(input) {
        if (!input) return NaN;
        if (typeof input === 'number') return input;

        // Replace space with T for Safari / older browsers
        const normalized = String(input).trim().replace(' ', 'T');
        const ts = Date.parse(normalized);

        // If ISO without timezone failed, try treating as local
        if (isNaN(ts)) {
            const m = String(input).match(
                /^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::(\d{2}))?/
            );
            if (m) {
                return new Date(
                    +m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)
                ).getTime();
            }
        }
        return ts;
    }

    /** Extract time units from milliseconds diff */
    function breakdown(diffMs) {
        return {
            days:    Math.floor(diffMs / MS_DAY),
            hours:   Math.floor((diffMs % MS_DAY) / MS_HOUR),
            minutes: Math.floor((diffMs % MS_HOUR) / MS_MINUTE),
            seconds: Math.floor((diffMs % MS_MINUTE) / MS_SECOND),
            total:   diffMs
        };
    }

    /** Show a friendly "invalid" state */
    function renderInvalid(el) {
        el.innerHTML =
            '<div class="cd-box w-100" style="text-align:center">' +
                '<div class="cd-num" style="font-size:1.3rem">Date unavailable</div>' +
                '<div class="cd-label" style="margin-top:.35rem">Check back soon</div>' +
            '</div>';
    }

    /** Show the "LIVE" state */
    function renderLive(el) {
        el.innerHTML =
            '<div class="cd-box w-100" style="text-align:center">' +
                '<div class="cd-num" style="font-size:1.6rem">🎉 Event is LIVE</div>' +
                '<div class="cd-label" style="margin-top:.35rem">Ugenya TVC Career Week has begun!</div>' +
            '</div>';
    }

    /**
     * Initialise one countdown element.
     * @param {HTMLElement} el
     * @param {string|number} targetInput
     */
    function initOne(el, targetInput) {
        if (!el || el._cdActive) return;

        const targetMs = parseTarget(targetInput);

        if (isNaN(targetMs)) {
            renderInvalid(el);
            return;
        }

        // Cache element refs
        const refs = {
            days:    el.querySelector('.' + COUNTDOWN_CLASS_DAYS),
            hours:   el.querySelector('.' + COUNTDOWN_CLASS_HOURS),
            minutes: el.querySelector('.' + COUNTDOWN_CLASS_MINUTES),
            seconds: el.querySelector('.' + COUNTDOWN_CLASS_SECONDS)
        };

        // If critical elements are missing, warn silently and skip
        if (!refs.days || !refs.hours || !refs.minutes || !refs.seconds) {
            console.warn('[countdown] Missing sub-element(s) in', el);
            return;
        }

        // Accessibility: announce updates politely
        el.setAttribute('aria-live', 'polite');
        el.setAttribute('role', 'timer');

        let lastSecond = -1;
        let rafId = null;
        let killed = false;

        function render(parts) {
            refs.days.textContent    = pad2(parts.days);
            refs.hours.textContent   = pad2(parts.hours);
            refs.minutes.textContent = pad2(parts.minutes);
            refs.seconds.textContent = pad2(parts.seconds);
        }

        function stop() {
            killed = true;
            if (rafId) cancelAnimationFrame(rafId);
            el._cdActive = false;
        }

        function loop() {
            if (killed) return;

            // Recompute every frame — immune to tab sleep
            const diff = targetMs - Date.now();

            if (diff <= 0) {
                renderLive(el);
                stop();
                return;
            }

            const parts = breakdown(diff);
            const currentSecond = parts.seconds + parts.minutes * 60 +
                                  parts.hours * 3600 + parts.days * 86400;

            // Repaint only when a full second boundary is crossed
            if (currentSecond !== lastSecond) {
                lastSecond = currentSecond;
                render(parts);
            }

            // rAF provides ~60fps; we skip most paints thanks to second check
            rafId = requestAnimationFrame(loop);
        }

        el._cdActive = true;
        el._cdTarget = targetMs;

        // Kick off
        loop();

        // Also start a 1-second fallback interval in case rAF is throttled
        // (e.g. when browser blocks rAF for background tabs)
        el._cdInterval = setInterval(function () {
            if (killed) { clearInterval(el._cdInterval); return; }
            const diff = targetMs - Date.now();
            if (diff <= 0) {
                renderLive(el);
                stop();
                clearInterval(el._cdInterval);
            }
        }, 1000);
    }

    /**
     * Scan DOM and initialise all countdowns.
     */
    function initAll(root) {
        const scope = root || document;
        const nodes = scope.querySelectorAll('#countdown, .countdown[data-target]');
        nodes.forEach(function (el) {
            const target = el.dataset.target;
            if (target) initOne(el, target);
        });
    }

    // Expose globally so inline scripts / other modules can force-init
    window.initCountdown = function (targetIso) {
        const el = document.getElementById('countdown');
        if (el) initOne(el, targetIso);
    };

    window.initAllCountdowns = function (root) {
        initAll(root);
    };

    /* ---------------- Auto-init on load ---------------- */
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initAll();
            initTooltips();
        });
    } else {
        // DOM already ready (script loaded late)
        initAll();
        initTooltips();
    }

    /* ---------------- Re-init when page becomes visible again ---------------- */
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            // Force-repaint all active countdowns
            document.querySelectorAll('#countdown, .countdown[data-target]')
                .forEach(function (el) {
                    if (el._cdActive && el._cdTarget) {
                        const diff = el._cdTarget - Date.now();
                        const parts = breakdown(diff);
                        const d = el.querySelector('.cd-days');
                        const h = el.querySelector('.cd-hours');
                        const m = el.querySelector('.cd-minutes');
                        const s = el.querySelector('.cd-seconds');
                        if (diff > 0 && d && h && m && s) {
                            d.textContent = pad2(parts.days);
                            h.textContent = pad2(parts.hours);
                            m.textContent = pad2(parts.minutes);
                            s.textContent = pad2(parts.seconds);
                        }
                    }
                });
        }
    });

    /* ---------------- Bootstrap tooltips ---------------- */
    function initTooltips() {
        if (typeof bootstrap !== 'undefined' && bootstrap.Tooltip) {
            document.querySelectorAll('[data-tooltip]').forEach(function (el) {
                new bootstrap.Tooltip(el);
            });
        }
    }

})();