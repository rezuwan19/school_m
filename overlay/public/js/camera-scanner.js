/* School SMS / AMS — Live Camera Barcode Scanner (Native BarcodeDetector + ZXing fallback) */
(function () {
  'use strict';

  function playBeep() {
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      const ctx = new Ctx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = 'sine';
      osc.frequency.setValueAtTime(1046, ctx.currentTime);
      gain.gain.setValueAtTime(0.08, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.14);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start();
      osc.stop(ctx.currentTime + 0.15);
    } catch (_) {}
  }

  function loadZxingFallback() {
    if (window.ZXingBrowser) return Promise.resolve(window.ZXingBrowser);
    return new Promise((resolve, reject) => {
      const s = document.createElement('script');
      s.src = 'https://unpkg.com/@zxing/browser@0.1.5/umd/zxing-browser.min.js';
      s.async = true;
      s.onload = () => (window.ZXingBrowser ? resolve(window.ZXingBrowser) : reject(new Error('Scanner library unavailable')));
      s.onerror = () => reject(new Error('Could not load fallback barcode decoder (offline and browser lacks native BarcodeDetector).'));
      document.head.appendChild(s);
    });
  }

  function initCameraScanner(opts) {
    const startBtn = document.getElementById(opts.startBtnId);
    const stopBtn = document.getElementById(opts.stopBtnId);
    const switchBtn = document.getElementById(opts.switchBtnId);
    const panel = document.getElementById(opts.panelId);
    const video = document.getElementById(opts.videoId);
    const statusEl = document.getElementById(opts.statusId);
    const errEl = document.getElementById(opts.errorId);
    const inputEl = document.getElementById(opts.inputId);
    const formEl = document.getElementById(opts.formId);
    const autoReopenEl = document.getElementById(opts.autoReopenId);
    const storageKey = 'ams_cam_reopen_' + opts.formId;

    if (!startBtn || !panel || !video || !inputEl || !formEl) return;

    let stream = null;
    let rafId = null;
    let zxingControls = null;
    let facingMode = 'environment';
    let running = false;
    let detected = false;

    function showError(msg) {
      if (!errEl) return;
      errEl.textContent = msg;
      errEl.style.display = msg ? 'block' : 'none';
    }

    function setStatus(msg) {
      if (statusEl) statusEl.textContent = msg;
    }

    function stopCamera() {
      running = false;
      if (rafId !== null) {
        cancelAnimationFrame(rafId);
        rafId = null;
      }
      if (zxingControls && typeof zxingControls.stop === 'function') {
        try { zxingControls.stop(); } catch (_) {}
        zxingControls = null;
      }
      if (stream) {
        stream.getTracks().forEach((t) => {
          try { t.stop(); } catch (_) {}
        });
        stream = null;
      }
      video.srcObject = null;
      panel.style.display = 'none';
      startBtn.disabled = false;
    }

    function handleDetected(rawValue) {
      if (detected) return;
      const code = String(rawValue || '').trim();
      if (!code) return;
      detected = true;
      playBeep();
      setStatus('Detected: ' + code);
      inputEl.value = code;
      stopCamera();
      if (autoReopenEl && autoReopenEl.checked) {
        try { sessionStorage.setItem(storageKey, '1'); } catch (_) {}
      }
      formEl.submit();
    }

    async function startNativeDetector(detector) {
      const loop = async () => {
        if (!running || detected) return;
        if (video.readyState >= 2) {
          try {
            const barcodes = await detector.detect(video);
            if (barcodes && barcodes.length > 0 && barcodes[0].rawValue) {
              handleDetected(barcodes[0].rawValue);
              return;
            }
          } catch (_) {}
        }
        rafId = requestAnimationFrame(loop);
      };
      rafId = requestAnimationFrame(loop);
    }

    async function startCamera() {
      showError('');
      detected = false;
      if (document.activeElement === inputEl) {
        inputEl.blur();
      }

      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        showError('Camera access requires HTTPS (e.g. Cloudflare Tunnel) or localhost.');
        return;
      }

      startBtn.disabled = true;
      panel.style.display = 'block';
      setStatus('Requesting camera permission...');

      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: { ideal: facingMode }, width: { ideal: 1280 }, height: { ideal: 720 } },
          audio: false,
        });
      } catch (err) {
        stopCamera();
        if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
          showError('Camera permission denied. Please allow camera access in your browser and try again.');
        } else if (err && err.name === 'NotFoundError') {
          showError('No camera found on this device.');
        } else {
          showError('Could not start camera: ' + (err?.message || 'Unknown error'));
        }
        return;
      }

      video.srcObject = stream;
      try { await video.play(); } catch (_) {}

      running = true;
      setStatus('Camera active — hold barcode inside the frame');

      if ('BarcodeDetector' in window) {
        try {
          const supported = typeof window.BarcodeDetector.getSupportedFormats === 'function'
            ? await window.BarcodeDetector.getSupportedFormats()
            : ['code_128', 'code_39', 'ean_13', 'qr_code'];
          const wanted = ['code_128', 'code_39', 'codabar', 'ean_13', 'ean_8', 'qr_code'].filter((f) => supported.includes(f));
          const detector = new window.BarcodeDetector(wanted.length ? { formats: wanted } : undefined);
          await startNativeDetector(detector);
          return;
        } catch (_) {
          // Fall through to ZXing fallback
        }
      }

      try {
        const ZXing = await loadZxingFallback();
        const reader = new ZXing.BrowserMultiFormatReader();
        zxingControls = await reader.decodeFromStream(stream, video, (result) => {
          if (result && typeof result.getText === 'function') {
            handleDetected(result.getText());
          }
        });
      } catch (err) {
        showError(err?.message || 'Barcode scanner not supported on this browser.');
        stopCamera();
      }
    }

    startBtn.addEventListener('click', () => {
      if (running) {
        stopCamera();
      } else {
        startCamera();
      }
    });

    stopBtn?.addEventListener('click', () => {
      try { sessionStorage.removeItem(storageKey); } catch (_) {}
      stopCamera();
    });

    switchBtn?.addEventListener('click', async () => {
      facingMode = facingMode === 'environment' ? 'user' : 'environment';
      stopCamera();
      await startCamera();
    });

    autoReopenEl?.addEventListener('change', () => {
      try {
        sessionStorage.setItem(storageKey, autoReopenEl.checked ? '1' : '0');
      } catch (_) {}
    });

    // Re-open camera automatically after a scan unless user unchecked it or stopped camera
    try {
      const saved = sessionStorage.getItem(storageKey);
      if (saved === '0') {
        if (autoReopenEl) autoReopenEl.checked = false;
      } else if (saved === '1') {
        if (autoReopenEl) autoReopenEl.checked = true;
        setTimeout(startCamera, 250);
      }
    } catch (_) {}

    window.addEventListener('pagehide', stopCamera);
  }

  window.AmsCameraScanner = { init: initCameraScanner };
})();
