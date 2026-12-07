<div id="{{ $panelId ?? 'cameraScannerPanel' }}" class="card" style="display:none;margin-bottom:1rem;padding:1rem">
  <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:.5rem;margin-bottom:.65rem">
    <div>
      <strong>Camera Barcode Scanner</strong>
      <div id="{{ $statusId ?? 'cameraStatus' }}" class="mute" style="font-size:.82rem">Starting camera...</div>
    </div>
    <div style="display:flex;gap:.45rem;align-items:center;flex-wrap:wrap">
      @if (! empty($showAutoReopen))
        <label class="check-label" style="font-size:.82rem;margin-right:.25rem">
          <input type="checkbox" id="{{ $autoReopenId ?? 'cameraAutoReopen' }}" checked>
          <span>Auto-reopen after scan</span>
        </label>
      @endif
      <button type="button" id="{{ $switchBtnId ?? 'cameraSwitchBtn' }}" class="sec sm">Switch Camera</button>
      <button type="button" id="{{ $stopBtnId ?? 'cameraStopBtn' }}" class="bad-soft sm">Stop Camera</button>
    </div>
  </div>

  <div style="position:relative;max-width:460px;margin:0 auto;border-radius:14px;overflow:hidden;background:#000;border:2px solid var(--border)">
    <video id="{{ $videoId ?? 'cameraVideo' }}" playsinline muted autoplay style="width:100%;display:block;max-height:300px;object-fit:cover"></video>
    <div aria-hidden="true" style="position:absolute;inset:22% 10%;border:2px solid rgba(52,199,89,0.9);border-radius:10px;box-shadow:0 0 0 9999px rgba(0,0,0,0.35);pointer-events:none"></div>
  </div>
</div>

<div id="{{ $errorId ?? 'cameraError' }}" class="err" style="display:none;margin-bottom:1rem"></div>
