/* School SMS — Apple Fluid Interactions (Springs, Interruptible Drag, Projection) */
(function () {
  'use strict';

  const reducedMotion = () =>
    window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /**
   * Critically-damped or under-damped spring solver animated on display frames.
   * Starts from the current live value and velocity (interruptible).
   */
  function createSpring(initialValue, onUpdate, opts = {}) {
    let value = initialValue;
    let target = initialValue;
    let velocity = 0;
    let rafId = null;
    let lastTime = 0;
    let settleCb = null;

    function params() {
      const dampingRatio = opts.damping ?? 1.0; // 1.0 = critically damped; ~0.8 = slight momentum bounce
      const response = opts.response ?? 0.34;
      const omega = (2 * Math.PI) / Math.max(0.08, response);
      const stiffness = omega * omega;
      const damping = 2 * dampingRatio * omega;
      return { stiffness, damping };
    }

    function stop() {
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      lastTime = 0;
    }

    function step(now) {
      if (!lastTime) lastTime = now;
      const dt = Math.min(0.032, Math.max(0.001, (now - lastTime) / 1000));
      lastTime = now;

      const { stiffness, damping } = params();
      const disp = value - target;
      const accel = -stiffness * disp - damping * velocity;

      velocity += accel * dt;
      value += velocity * dt;
      onUpdate(value);

      if (Math.abs(value - target) < 0.35 && Math.abs(velocity) < 1.5) {
        value = target;
        velocity = 0;
        onUpdate(value);
        rafId = null;
        lastTime = 0;
        if (settleCb) {
          const cb = settleCb;
          settleCb = null;
          cb();
        }
        return;
      }
      rafId = requestAnimationFrame(step);
    }

    return {
      get: () => value,
      setImmediate(v) {
        stop();
        value = v;
        target = v;
        velocity = 0;
        onUpdate(v);
      },
      to(nextTarget, override = {}, onSettle = null) {
        if (override.damping !== undefined) opts.damping = override.damping;
        if (override.response !== undefined) opts.response = override.response;
        if (override.velocity !== undefined) velocity = override.velocity;
        target = nextTarget;
        settleCb = onSettle;

        if (reducedMotion()) {
          this.setImmediate(nextTarget);
          if (onSettle) onSettle();
          return;
        }
        if (rafId === null) {
          lastTime = 0;
          rafId = requestAnimationFrame(step);
        }
      },
      stop,
    };
  }

  /* Apple exponential-decay momentum projection */
  function project(velocityPxPerSec, decelerationRate = 0.998) {
    return (velocityPxPerSec / 1000) * decelerationRate / (1 - decelerationRate);
  }

  /* Rubber-band edge resistance */
  function rubberband(overshoot, dimension, constant = 0.55) {
    return (overshoot * dimension * constant) / (dimension + constant * Math.abs(overshoot));
  }

  /* 1. Scroll-edge awareness for translucent top bar */
  function initScrollChrome() {
    const update = () => {
      const scrolled = window.scrollY > 6;
      if (document.documentElement.getAttribute('data-scrolled') !== String(scrolled)) {
        document.documentElement.setAttribute('data-scrolled', String(scrolled));
      }
    };
    update();
    window.addEventListener('scroll', update, { passive: true });
  }

  /* 2. Instant pointer-down press state (no 300ms delay) */
  function initInstantPress() {
    document.addEventListener('pointerdown', (e) => {
      const target = e.target.closest('button, .btn, a.uid, .nav-links a, .segmented a');
      if (!target) return;
      target.classList.add('is-pressed');
      const clear = () => {
        target.classList.remove('is-pressed');
        target.removeEventListener('pointerup', clear);
        target.removeEventListener('pointercancel', clear);
        target.removeEventListener('pointerleave', clear);
      };
      target.addEventListener('pointerup', clear, { passive: true });
      target.addEventListener('pointercancel', clear, { passive: true });
      target.addEventListener('pointerleave', clear, { passive: true });
    }, { passive: true });
  }

  /* 3. Segmented control sliding thumb (critically damped spring) */
  function initSegmentedControls() {
    document.querySelectorAll('[data-segmented]').forEach((seg) => {
      const items = Array.from(seg.querySelectorAll('a'));
      const active = seg.querySelector('a.is-active') || items[0];
      if (!active) return;

      const thumb = document.createElement('span');
      thumb.className = 'segmented-thumb';
      thumb.setAttribute('aria-hidden', 'true');
      seg.prepend(thumb);
      seg.setAttribute('data-ready', 'true');

      const place = (el, animate) => {
        const x = el.offsetLeft;
        const w = el.offsetWidth;
        if (!animate || reducedMotion()) {
          xSpring.setImmediate(x);
          wSpring.setImmediate(w);
        } else {
          xSpring.to(x);
          wSpring.to(w);
        }
      };

      const xSpring = createSpring(active.offsetLeft, (v) => {
        thumb.style.transform = `translate3d(${v}px, 0, 0)`;
      }, { damping: 1.0, response: 0.3 });

      const wSpring = createSpring(active.offsetWidth, (v) => {
        thumb.style.width = `${Math.max(24, v)}px`;
      }, { damping: 1.0, response: 0.3 });

      place(active, false);

      items.forEach((a) => {
        a.addEventListener('pointerdown', () => place(a, true));
      });
      window.addEventListener('resize', () => place(active, false), { passive: true });
    });
  }

  /* 4. Mobile Navigation Sheet (symmetric right-edge drawer with 1:1 drag + projection) */
  function initMobileSheet() {
    const toggle = document.getElementById('navToggle');
    const closeBtn = document.getElementById('drawerClose');
    const sheet = document.getElementById('mobileDrawer');
    const backdrop = document.getElementById('sheetBackdrop');
    const shell = document.querySelector('.app-shell');
    if (!toggle || !sheet || !backdrop) return;

    let open = false;
    const width = () => sheet.getBoundingClientRect().width || 320;
    const closedOffset = () => width() + 24;

    const spring = createSpring(closedOffset(), (x) => {
      sheet.style.transform = `translate3d(${x}px, 0, 0)`;
    }, { damping: 1.0, response: 0.34 });

    function setOpen(next, velocity = 0, useMomentum = false) {
      open = next;
      sheet.setAttribute('data-open', String(open));
      backdrop.setAttribute('data-open', String(open));
      toggle.setAttribute('aria-expanded', String(open));
      if (shell) shell.setAttribute('data-sheet-open', String(open));

      const target = open ? 0 : closedOffset();
      spring.to(target, {
        damping: useMomentum ? 0.85 : 1.0,
        response: 0.32,
        velocity,
      });
    }

    spring.setImmediate(closedOffset());

    toggle.addEventListener('click', () => setOpen(!open));
    if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
    backdrop.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && open) setOpen(false);
    });

    // 1:1 Pointer drag to dismiss (respecting grab offset & velocity)
    let dragging = false;
    let startX = 0;
    let startSheetX = 0;
    let history = [];

    sheet.addEventListener('pointerdown', (e) => {
      if (!open || e.target.closest('button, a, input')) return;
      dragging = true;
      spring.stop();
      sheet.setPointerCapture(e.pointerId);
      startX = e.clientX;
      startSheetX = spring.get();
      history = [{ x: e.clientX, t: performance.now() }];
    });

    sheet.addEventListener('pointermove', (e) => {
      if (!dragging) return;
      const dx = e.clientX - startX;
      let nextX = startSheetX + dx;
      if (nextX < 0) {
        nextX = -rubberband(-nextX, width(), 0.45);
      }
      spring.setImmediate(nextX);
      const now = performance.now();
      history.push({ x: e.clientX, t: now });
      history = history.filter((p) => now - p.t < 110);
    });

    const release = (e) => {
      if (!dragging) return;
      dragging = false;
      try { sheet.releasePointerCapture(e.pointerId); } catch (_) {}

      let vx = 0;
      if (history.length >= 2) {
        const first = history[0];
        const last = history[history.length - 1];
        const dt = (last.t - first.t) / 1000;
        if (dt > 0.005) vx = (last.x - first.x) / dt;
      }

      const current = spring.get();
      const projected = current + project(vx, 0.996);
      const shouldClose = projected > width() * 0.36;
      setOpen(!shouldClose, vx, Math.abs(vx) > 220);
    };

    sheet.addEventListener('pointerup', release);
    sheet.addEventListener('pointercancel', release);
    window.addEventListener('resize', () => {
      if (!open) spring.setImmediate(closedOffset());
    }, { passive: true });
  }

  /* 5. Swipeable / Dismissible Feedback Banners */
  function initToasts() {
    document.querySelectorAll('[data-toast]').forEach((toast) => {
      const close = toast.querySelector('.toast-close');
      const springX = createSpring(0, (x) => {
        toast.style.transform = `translate3d(${x}px, 0, 0)`;
        toast.style.opacity = String(Math.max(0, 1 - Math.abs(x) / 260));
      }, { damping: 1.0, response: 0.3 });

      const dismiss = (vx = 0) => {
        if (reducedMotion()) {
          toast.remove();
          return;
        }
        const dir = vx < -50 ? -1 : 1;
        springX.to(dir * (toast.offsetWidth + 40), { damping: 0.9, response: 0.28, velocity: vx }, () => {
          toast.remove();
        });
      };

      if (close) close.addEventListener('click', () => dismiss(400));

      let active = false;
      let startX = 0;
      let hist = [];

      toast.addEventListener('pointerdown', (e) => {
        if (e.target.closest('button, a')) return;
        active = true;
        springX.stop();
        toast.setPointerCapture(e.pointerId);
        startX = e.clientX - springX.get();
        hist = [{ x: e.clientX, t: performance.now() }];
      });

      toast.addEventListener('pointermove', (e) => {
        if (!active) return;
        const dx = e.clientX - startX;
        springX.setImmediate(dx);
        const now = performance.now();
        hist.push({ x: e.clientX, t: now });
        hist = hist.filter((p) => now - p.t < 100);
      });

      const end = () => {
        if (!active) return;
        active = false;
        let vx = 0;
        if (hist.length >= 2) {
          const dt = (hist[hist.length - 1].t - hist[0].t) / 1000;
          if (dt > 0.005) vx = (hist[hist.length - 1].x - hist[0].x) / dt;
        }
        const projected = springX.get() + project(vx, 0.996);
        if (Math.abs(projected) > 110) {
          dismiss(vx);
        } else {
          springX.to(0, { damping: 0.85, response: 0.3, velocity: vx });
        }
      };

      toast.addEventListener('pointerup', end);
      toast.addEventListener('pointercancel', end);
    });
  }

  /* 6. Apple-style Translucent Confirm Sheet for [data-confirm] forms */
  function initConfirmSheets() {
    const host = document.getElementById('confirmSheet');
    const backdrop = document.getElementById('sheetBackdrop');
    if (!host || !backdrop) return;

    const dialog = host.querySelector('.confirm-dialog');
    const titleEl = host.querySelector('[data-confirm-title]');
    const msgEl = host.querySelector('[data-confirm-msg]');
    const okBtn = host.querySelector('[data-confirm-ok]');
    const cancelBtn = host.querySelector('[data-confirm-cancel]');

    let pendingForm = null;

    const scaleSpring = createSpring(0.92, (s) => {
      dialog.style.transform = `scale(${s})`;
    }, { damping: 1.0, response: 0.28 });

    function close() {
      pendingForm = null;
      host.setAttribute('data-open', 'false');
      backdrop.setAttribute('data-open', 'false');
      dialog.style.opacity = '0';
      scaleSpring.to(0.92);
    }

    function openConfirm(form, trigger) {
      pendingForm = form;
      if (trigger) {
        const rect = trigger.getBoundingClientRect();
        const cx = rect.left + rect.width / 2 - window.innerWidth / 2;
        const cy = rect.top + rect.height / 2 - window.innerHeight / 2;
        dialog.style.transformOrigin = `calc(50% + ${Math.round(cx * 0.25)}px) calc(50% + ${Math.round(cy * 0.25)}px)`;
      }
      titleEl.textContent = form.dataset.confirmTitle || 'Confirm action';
      msgEl.textContent = form.dataset.confirm || 'Are you sure?';
      okBtn.textContent = form.dataset.confirmAction || 'Confirm';
      okBtn.className = form.dataset.confirmTone === 'sec' ? 'sec' : 'bad';

      host.setAttribute('data-open', 'true');
      backdrop.setAttribute('data-open', 'true');
      dialog.style.opacity = '1';
      scaleSpring.setImmediate(0.92);
      scaleSpring.to(1.0);
      cancelBtn.focus();
    }

    document.addEventListener('submit', (e) => {
      const form = e.target;
      if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) return;
      if (form.dataset.confirmed === 'true') return;
      e.preventDefault();
      openConfirm(form, e.submitter || null);
    });

    okBtn.addEventListener('click', () => {
      const form = pendingForm;
      close();
      if (form) {
        form.dataset.confirmed = 'true';
        form.submit();
      }
    });

    cancelBtn.addEventListener('click', close);
    backdrop.addEventListener('click', () => {
      if (pendingForm) close();
    });
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && pendingForm) close();
    });
  }

  /* 7. Client-side file upload format & size validation */
  function initFileUploadLimits() {
    const extToMime = {
      jpg: 'image/jpeg',
      jpeg: 'image/jpeg',
      png: 'image/png',
      pdf: 'application/pdf',
    };

    function getErrorBox(input) {
      const scope = input.closest('[data-upload-wrap]') || input.parentElement;
      let box = scope ? scope.querySelector('[data-file-error]') : null;
      if (!box && input.parentElement) {
        box = document.createElement('div');
        box.setAttribute('data-file-error', '');
        box.style.cssText = 'color:var(--danger,#c62828);font-size:.78rem;margin-top:.35rem;display:none';
        input.insertAdjacentElement('afterend', box);
      }
      return box;
    }

    document.addEventListener('change', (e) => {
      const input = e.target;
      if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;

      const maxBytes = Number(input.dataset.maxBytes || 0);
      const rawExts = (input.dataset.allowedExts || '').trim();
      if (!maxBytes && !rawExts) return;

      const errorBox = getErrorBox(input);
      const file = input.files && input.files[0];
      if (!file) {
        if (errorBox) { errorBox.textContent = ''; errorBox.style.display = 'none'; }
        return;
      }

      const allowedExts = rawExts ? rawExts.split(',').map((s) => s.trim().toLowerCase()).filter(Boolean) : [];
      const allowedMimes = new Set(allowedExts.map((ext) => extToMime[ext]).filter(Boolean));
      const ext = (file.name.includes('.') ? file.name.split('.').pop() : '').toLowerCase();

      let errorMsg = '';
      if (allowedExts.length > 0) {
        const extOk = allowedExts.includes(ext);
        const mimeOk = !file.type || allowedMimes.size === 0 || allowedMimes.has(file.type.toLowerCase());
        if (!extOk || !mimeOk) {
          errorMsg = 'Unsupported format (' + file.name + '). Allowed: ' + allowedExts.map((x) => x.toUpperCase()).join(', ') + '.';
        }
      }

      if (!errorMsg && maxBytes > 0 && file.size > maxBytes) {
        const maxMb = (maxBytes / (1024 * 1024)).toFixed(maxBytes % (1024 * 1024) === 0 ? 0 : 1);
        const fileMb = (file.size / (1024 * 1024)).toFixed(2);
        errorMsg = 'File "' + file.name + '" (' + fileMb + ' MB) exceeds the ' + maxMb + ' MB limit.';
      }

      if (errorMsg) {
        input.value = '';
        if (errorBox) {
          errorBox.textContent = errorMsg;
          errorBox.style.display = 'block';
        }
      } else if (errorBox) {
        errorBox.textContent = '';
        errorBox.style.display = 'none';
      }
    }, true);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initScrollChrome();
    initInstantPress();
    initSegmentedControls();
    initMobileSheet();
    initToasts();
    initConfirmSheets();
    initFileUploadLimits();
  });
})();
