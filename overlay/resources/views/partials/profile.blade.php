{{-- Student profile: $student, $sections, $data (only the parts this role may see) --}}
@php($has = fn ($k) => in_array($k, $sections, true))
@if ($has('identity'))
<div class="card">
  <div style="display:flex;flex-wrap:wrap;align-items:flex-start;justify-content:space-between;gap:.85rem">
    <div style="display:flex;align-items:center;gap:.9rem">
      @if (! empty($data['identity']['photo_url']))
        <img src="{{ $data['identity']['photo_url'] }}" alt="{{ $data['identity']['name'] }}" style="width:68px;height:68px;border-radius:14px;object-fit:cover;border:1px solid var(--border);box-shadow:0 2px 8px rgba(0,0,0,.08)">
      @else
        <div class="user-avatar" style="width:64px;height:64px;border-radius:14px;font-size:1.45rem">{{ mb_strtoupper(mb_substr($data['identity']['name'], 0, 1)) }}</div>
      @endif
      <div>
        <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
          <span class="uid">{{ $data['identity']['uid'] }}</span>
          @if (! empty($data['identity']['admission_no']))
            <span class="tag num">Adm: {{ $data['identity']['admission_no'] }}</span>
          @endif
        </div>
        <h1 style="margin:.35rem 0 .2rem">{{ $data['identity']['name'] }} @if ($data['identity']['name_bn'])<small class="mute" style="font-weight:500">({{ $data['identity']['name_bn'] }})</small>@endif</h1>
        <div style="display:flex;flex-wrap:wrap;gap:.35rem;font-size:.82rem">
          @if (! empty($data['identity']['gender']))<span class="mute">{{ ucfirst($data['identity']['gender']) }}</span>@endif
          @if (! empty($data['identity']['religion']))<span class="mute">&middot; Religion: <strong>{{ $data['identity']['religion'] }}</strong></span>@endif
          @if (! empty($data['identity']['blood_group']))<span class="mute">&middot; Blood: <strong class="num">{{ $data['identity']['blood_group'] }}</strong></span>@endif
          @if (! empty($data['identity']['can_sensitive']) && ! empty($data['identity']['birth_certificate_no']))
            <span class="mute">&middot; Birth Cert: <strong class="num">{{ $data['identity']['birth_certificate_no'] }}</strong></span>
          @endif
        </div>
      </div>
    </div>
    <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center">
      <span class="tag {{ $data['identity']['status'] === 'active' ? 'ok' : 'bad' }}">{{ $data['identity']['status'] }}</span>
      @php($regSt = $data['identity']['registration_status'] ?? 'approved')
      <span class="tag {{ $regSt === 'approved' ? 'ok' : (in_array($regSt, ['rejected', 'correction_required'], true) ? 'bad' : 'warn') }}">
        {{ $data['identity']['registration_status_label'] ?? ucfirst($regSt) }}
      </span>
      @if ($has('dues_status'))
        @if ($data['dues_status']['has_due'])<span class="tag bad">Has dues</span>@else<span class="tag ok">No dues</span>@endif
      @endif
    </div>
  </div>
  @if ($has('class') && $data['class'])
    <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.75rem">
      <span class="tag">{{ $data['class']['label'] }}</span>
      <span class="tag num">Roll {{ $data['class']['roll'] }}</span>
      @if ($data['class']['group'])<span class="tag">{{ $data['class']['group'] }}</span>@endif
      @if (! empty($data['class']['shift']))<span class="tag">{{ $data['class']['shift'] }} Shift</span>@endif
      <span class="tag num">{{ $data['class']['year'] }}</span>
    </div>
  @endif
  @if (! empty($data['identity']['blood_hospital_name']) || ! empty($data['identity']['blood_test_date']))
    <div class="mute" style="margin-top:.55rem;font-size:.82rem">
      Blood Group Test Details:
      <strong>{{ $data['identity']['blood_hospital_name'] ?? 'Center not specified' }}</strong>
      @if (! empty($data['identity']['blood_test_date'])) &middot; Tested on <span class="num">{{ $data['identity']['blood_test_date'] }}</span>@endif
    </div>
  @endif
</div>
@endif

@if ($has('contact'))
<div class="card">
  <h2>Contact details</h2>
  <div class="table-wrap">
    <table class="kv-table">
      <tr>
        <th>Father</th>
        <td>
          <strong>{{ $data['contact']['father'] ?? '-' }}</strong>
          @if (! empty($data['contact']['father_occupation']))<div class="mute">{{ $data['contact']['father_occupation'] }}</div>@endif
          @if (! empty($data['contact']['father_mobile']))<div class="num">{{ $data['contact']['father_mobile'] }}</div>@endif
          @if (! empty($data['contact']['father_email']))<div class="mute">{{ $data['contact']['father_email'] }}</div>@endif
          @if (! empty($data['contact']['can_sensitive']) && ! empty($data['contact']['father_nid']))
            <div class="mute num">NID: {{ $data['contact']['father_nid'] }}</div>
          @endif
        </td>
        <th>Mother</th>
        <td>
          <strong>{{ $data['contact']['mother'] ?? '-' }}</strong>
          @if (! empty($data['contact']['mother_occupation']))<div class="mute">{{ $data['contact']['mother_occupation'] }}</div>@endif
          @if (! empty($data['contact']['mother_mobile']))<div class="num">{{ $data['contact']['mother_mobile'] }}</div>@endif
          @if (! empty($data['contact']['mother_email']))<div class="mute">{{ $data['contact']['mother_email'] }}</div>@endif
          @if (! empty($data['contact']['can_sensitive']) && ! empty($data['contact']['mother_nid']))
            <div class="mute num">NID: {{ $data['contact']['mother_nid'] }}</div>
          @endif
        </td>
      </tr>
      <tr>
        <th>Primary Guardian</th>
        <td>
          <strong>{{ $data['contact']['guardian_name'] ?? ($data['contact']['father'] ?? '-') }}</strong>
          @if (! empty($data['contact']['guardian_relation']))<span class="tag">{{ $data['contact']['guardian_relation'] }}</span>@endif
          @if (! empty($data['contact']['guardian_occupation']))<div class="mute">{{ $data['contact']['guardian_occupation'] }}</div>@endif
          @if (! empty($data['contact']['can_sensitive']) && ! empty($data['contact']['guardian_nid']))
            <div class="mute num">NID: {{ $data['contact']['guardian_nid'] }}</div>
          @endif
        </td>
        <th>Guardian's phone &amp; DOB</th>
        <td>
          <div class="num"><strong>{{ $data['contact']['guardian_phone'] ?? '-' }}</strong></div>
          <div class="mute num">Student DOB: {{ $data['contact']['dob'] ?? '-' }}</div>
        </td>
      </tr>
      <tr>
        <th>Present Address</th>
        <td colspan="3">{{ $data['contact']['address'] ?? '-' }}</td>
      </tr>
      @if (! empty($data['contact']['permanent_address']))
      <tr>
        <th>Permanent Address</th>
        <td colspan="3">
          {{ $data['contact']['permanent_address'] }}
          @if (! empty($data['contact']['permanent_same_as_present']))<span class="tag">Same as present</span>@endif
        </td>
      </tr>
      @endif
      @if (! empty($data['contact']['emergency_contact_name']) || ! empty($data['contact']['emergency_contact_mobile']))
      <tr>
        <th>Emergency Contact</th>
        <td colspan="3">
          <strong>{{ $data['contact']['emergency_contact_name'] ?? '-' }}</strong>
          @if (! empty($data['contact']['emergency_contact_relation']))<span class="mute">({{ $data['contact']['emergency_contact_relation'] }})</span>@endif
          @if (! empty($data['contact']['emergency_contact_mobile'])) &middot; <span class="num">{{ $data['contact']['emergency_contact_mobile'] }}</span>@endif
          @if (! empty($data['contact']['emergency_contact_alt_mobile'])) &middot; Alt: <span class="num">{{ $data['contact']['emergency_contact_alt_mobile'] }}</span>@endif
        </td>
      </tr>
      @endif
    </table>
  </div>
</div>
@endif

@if ($has('admission'))
<div class="card">
  <h2>Admission</h2>
  <p style="margin:0">
    Admitted on: <strong class="num">{{ $data['admission']['admitted_on'] ?? '-' }}</strong>
    @if (! empty($data['admission']['admission_no'])) &middot; Admission No: <strong class="num">{{ $data['admission']['admission_no'] }}</strong>@endif
    @if (! empty($data['admission']['previous_school'])) &middot; Previous School: <strong>{{ $data['admission']['previous_school'] }}</strong>@endif
    @if (! empty($data['admission']['previous_class'])) ({{ $data['admission']['previous_class'] }})@endif
    @if ($data['admission']['left_on']) &middot; Left on: <strong class="num">{{ $data['admission']['left_on'] }}</strong>@endif
  </p>
</div>
@endif

@if ($has('dues_detail'))
<div class="card">
  <div class="card-header">
    <h2>Dues and fees</h2>
    <span class="tag {{ $data['dues_detail']['total_due'] > 0 ? 'bad' : 'ok' }} num">Total due: ৳ {{ number_format($data['dues_detail']['total_due'], 2) }}</span>
  </div>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th>Invoice</th><th>Due date</th><th class="num">Fee</th><th class="num">Late fee</th><th class="num">Waived</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th></tr>
      </thead>
      <tbody>
      @forelse ($data['dues_detail']['invoices'] as $row)
        <tr>
          <td><strong>{{ $row['invoice']->title }}</strong><br><span class="mute">{{ $row['invoice']->typeLabel() }}</span></td>
          <td class="num">{{ $row['invoice']->due_date->toDateString() }}</td>
          <td class="num">{{ number_format($row['invoice']->amount, 2) }}</td>
          <td class="num">{{ number_format($row['sum']['late_fee'], 2) }}</td>
          <td class="num">{{ number_format($row['sum']['waived'], 2) }}</td>
          <td class="num">{{ number_format($row['sum']['paid'], 2) }}</td>
          <td class="num"><strong>{{ number_format($row['sum']['due'], 2) }}</strong></td>
          <td><span class="tag {{ $row['sum']['status'] === 'paid' ? 'ok' : ($row['sum']['overdue'] ? 'bad' : 'warn') }}">{{ $row['sum']['status'] }}{{ $row['sum']['overdue'] ? ' · overdue' : '' }}</span></td>
        </tr>
        @can('fees.waive')
        @if ($row['sum']['due'] > 0)
        <tr>
          <td colspan="8" style="background:var(--surface-2)">
            <form method="post" action="{{ route('fees.waive', $row['invoice']) }}" class="row">@csrf
              <div><label>Waiver (৳)</label><input type="number" step="0.01" name="amount" required style="width:100%"></div>
              <div style="flex:3"><label>Reason (required)</label><input name="reason" required style="width:100%"></div>
              <div class="fit"><button class="sec sm">Approve waiver</button></div>
            </form>
          </td>
        </tr>
        @endif
        @endcan
      @empty
        <tr><td colspan="8" class="mute">No invoices.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

@php($pr = session('prompt_print_receipt'))
@if (is_array($pr) && ! empty($pr['print_url']))
<div id="autoPrintPromptModal" role="dialog" aria-modal="true" aria-labelledby="autoPrintPromptTitle"
     style="position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:1rem;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)">
  <div style="width:100%;max-width:440px;background:var(--surface,#fff);color:inherit;border-radius:18px;box-shadow:0 20px 60px rgba(0,0,0,.35);padding:1.35rem 1.35rem 1.1rem;border-top:6px solid #30a14e">
    <div style="font-size:2rem;line-height:1;text-align:center" aria-hidden="true">&#9989;</div>
    <h2 id="autoPrintPromptTitle" style="text-align:center;margin:.45rem 0 .15rem">Payment Received — Print Guardian Receipt?</h2>
    <p class="mute" style="text-align:center;margin:0 0 .85rem">পেমেন্ট সম্পন্ন হয়েছে — রিসিপ্ট প্রিন্ট করবেন?</p>
    <table class="kv-table" style="width:100%;margin-bottom:1rem">
      <tr><th>Receipt</th><td><span class="uid">{{ $pr['receipt_no'] ?? '' }}</span></td></tr>
      <tr><th>Student</th><td><strong>{{ $pr['student_name'] ?? '' }}</strong></td></tr>
      <tr><th>Amount</th><td class="num"><strong style="font-size:1.15rem">৳ {{ number_format((float) ($pr['amount'] ?? 0), 2) }}</strong></td></tr>
      <tr><th>Method</th><td>{{ $pr['method'] ?? '' }} {{ ! empty($pr['received_account']) ? '(' . $pr['received_account'] . ')' : '' }}</td></tr>
    </table>
    <div style="display:flex;flex-direction:column;gap:.5rem">
      <button type="button" id="confirmPrintReceiptBtn" data-print-url="{{ $pr['print_url'] }}" autofocus style="width:100%;font-size:1.05rem;padding:.8rem 1rem">&#128424; OK, Print 80mm Receipt</button>
      <button type="button" id="skipPrintReceiptBtn" class="sec" style="width:100%">No, Skip Printing</button>
      <a href="{{ $pr['print_url'] }}" target="_blank" rel="noopener" class="mute" style="text-align:center;font-size:.8rem">Popup blocked? Open the receipt in a new tab &rarr;</a>
    </div>
  </div>
</div>
<script>
(function () {
  const modal = document.getElementById('autoPrintPromptModal');
  if (!modal) return;
  const okBtn = document.getElementById('confirmPrintReceiptBtn');
  const skipBtn = document.getElementById('skipPrintReceiptBtn');
  function close() { modal.remove(); document.removeEventListener('keydown', onKey); }
  function onKey(e) { if (e.key === 'Escape') { e.preventDefault(); close(); } }
  okBtn.addEventListener('click', function () {
    const w = window.open(okBtn.dataset.printUrl, '_blank', 'width=420,height=760');
    if (!w) { window.location.href = okBtn.dataset.printUrl; return; }
    close();
  });
  skipBtn.addEventListener('click', close);
  modal.addEventListener('click', function (e) { if (e.target === modal) close(); });
  document.addEventListener('keydown', onKey);
  setTimeout(function () { okBtn.focus(); }, 30);
})();
</script>
@endif

@if ($has('collect_fee'))
<div class="card">
  <div class="card-header">
    <div>
      <h2>Take payment (Cash / Mobile Banking / Bank)</h2>
      <p class="mute" style="margin-top:.15rem">Check or uncheck fees to collect and print together (e.g. School + Session + Coaching together, or Coaching separately).</p>
    </div>
    @if (session('receipt'))
      <a class="btn sm" href="{{ route('fees.receipt', ['payment' => session('receipt'), 'autoprint' => 1]) }}" target="_blank">Print last receipt (80mm) &rarr;</a>
    @endif
  </div>

  @if (! empty($data['collect_fee']['open']))
    <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-bottom:.75rem">
      <button type="button" class="sec sm" data-fee-preset="all">Select all</button>
      <button type="button" class="sec sm" data-fee-preset="school">School &amp; Session (without Coaching)</button>
      <button type="button" class="sec sm" data-fee-preset="coaching">Coaching fee only</button>
      <button type="button" class="ghost sm" id="printSlipBtn" data-slip-base="{{ route('fees.slip', $student->uid) }}">Print selected due slip</button>
    </div>

    <form method="post" action="{{ route('fees.collect_batch') }}" id="batchCollectForm">@csrf
      <div class="table-wrap" style="margin-bottom:.85rem">
        <table>
          <thead>
            <tr>
              <th style="width:2.5rem">Pay</th>
              <th>Fee item</th>
              <th>Type</th>
              <th class="num">Due balance</th>
              <th style="width:9.5rem">Amount (৳)</th>
            </tr>
          </thead>
          <tbody>
          @foreach ($data['collect_fee']['open'] as $row)
            @php($inv = $row['invoice'])
            <tr data-fee-row data-fee-type="{{ $inv->fee_type }}">
              <td>
                <input type="checkbox" name="selected[]" value="{{ $inv->id }}" checked data-fee-check>
              </td>
              <td>
                <strong>{{ $inv->title }}</strong>
                @if ($row['sum']['late_fee'] > 0)
                  <div class="mute num">Includes late fee ৳ {{ number_format($row['sum']['late_fee'], 2) }}</div>
                @endif
              </td>
              <td><span class="tag">{{ $inv->typeLabel() }}</span></td>
              <td class="num"><strong>৳ {{ number_format($row['sum']['due'], 2) }}</strong></td>
              <td>
                <input type="number" step="0.01" min="0.01" max="{{ $row['sum']['due'] }}" class="num" style="width:100%" name="amounts[{{ $inv->id }}]" value="{{ number_format($row['sum']['due'], 2, '.', '') }}" data-fee-amount>
              </td>
            </tr>
          @endforeach
          </tbody>
        </table>
      </div>

      <?php
        $payAccounts = [
            'cash' => 'Cash Counter',
            'bkash' => (string) \App\Models\Setting::get('fees.bkash_account', ''),
            'nagad' => (string) \App\Models\Setting::get('fees.nagad_account', ''),
            'rocket' => (string) \App\Models\Setting::get('fees.rocket_account', ''),
            'bank' => (string) \App\Models\Setting::get('fees.bank_account', ''),
        ];
      ?>
      <div class="row inset-panel" style="align-items:flex-end;margin-bottom:.6rem" id="payChannelPanel">
        <div>
          <label for="payMethodSelect">Payment Method</label>
          <select name="method" id="payMethodSelect" style="width:100%">
            <option value="cash" data-account="{{ $payAccounts['cash'] }}" @selected(old('method', 'cash') === 'cash')>Cash (ক্যাশ)</option>
            <option value="bkash" data-account="{{ $payAccounts['bkash'] }}" @selected(old('method') === 'bkash')>bKash (বিকাশ)</option>
            <option value="nagad" data-account="{{ $payAccounts['nagad'] }}" @selected(old('method') === 'nagad')>Nagad (নগদ)</option>
            <option value="rocket" data-account="{{ $payAccounts['rocket'] }}" @selected(old('method') === 'rocket')>Rocket (রকেট)</option>
            <option value="bank" data-account="{{ $payAccounts['bank'] }}" @selected(old('method') === 'bank')>Bank (ব্যাংক)</option>
          </select>
        </div>
        <div>
          <label for="payReceivedAccount">Received Into Account</label>
          <input name="received_account" id="payReceivedAccount" maxlength="120" value="{{ old('received_account', 'Cash Counter') }}" placeholder="e.g. Cash Counter / 017XXXXXXXX / Bank A/C" style="width:100%">
        </div>
        <div>
          <label for="payPayerPhone">Sender / Guardian Mobile</label>
          <input name="payer_phone" id="payPayerPhone" maxlength="30" inputmode="tel" value="{{ old('payer_phone') }}" data-guardian-phone="{{ $data['contact']['guardian_phone'] ?? '' }}" placeholder="{{ ! empty($data['contact']['guardian_phone']) ? $data['contact']['guardian_phone'] : '01XXXXXXXXX (for bKash/Nagad/Rocket)' }}" style="width:100%">
        </div>
        <div>
          <label for="payTrxRef">Transaction ID / Slip Ref</label>
          <input name="transaction_ref" id="payTrxRef" maxlength="100" value="{{ old('transaction_ref') }}" placeholder="TrxID / Cheque / Bank Slip No." style="width:100%">
        </div>
      </div>

      <div class="row inset-panel" style="align-items:center">
        <div style="flex:2">
          <label for="batch-note">Note (optional)</label>
          <input id="batch-note" name="note" maxlength="200" placeholder="e.g. December tuition paid by father" style="width:100%">
        </div>
        <div>
          <div class="stat-label">Selected total</div>
          <div class="stat num" style="font-size:1.35rem" id="batchSelectedTotal">৳ 0.00</div>
        </div>
        <div class="fit">
          <button type="submit">Receive Payment</button>
          <button type="submit" class="sec" name="print_now" value="1">Receive &amp; Print Immediately</button>
        </div>
      </div>
    </form>

    <script>
    (function () {
      const form = document.getElementById('batchCollectForm');
      if (!form) return;
      const rows = Array.from(form.querySelectorAll('[data-fee-row]'));
      const totalEl = document.getElementById('batchSelectedTotal');
      const slipBtn = document.getElementById('printSlipBtn');

      function recalc() {
        let sum = 0;
        rows.forEach((r) => {
          const cb = r.querySelector('[data-fee-check]');
          const amt = r.querySelector('[data-fee-amount]');
          amt.disabled = !cb.checked;
          r.style.opacity = cb.checked ? '1' : '0.52';
          if (cb.checked) {
            sum += parseFloat(amt.value || '0') || 0;
          }
        });
        totalEl.textContent = '৳ ' + sum.toFixed(2);
      }

      rows.forEach((r) => {
        r.querySelector('[data-fee-check]').addEventListener('change', recalc);
        r.querySelector('[data-fee-amount]').addEventListener('input', recalc);
      });

      document.querySelectorAll('[data-fee-preset]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const mode = btn.dataset.feePreset;
          rows.forEach((r) => {
            const type = r.dataset.feeType;
            const cb = r.querySelector('[data-fee-check]');
            if (mode === 'all') cb.checked = true;
            else if (mode === 'coaching') cb.checked = (type === 'coaching');
            else if (mode === 'school') cb.checked = (type !== 'coaching');
          });
          recalc();
        });
      });

      if (slipBtn) {
        slipBtn.addEventListener('click', () => {
          const ids = rows
            .filter((r) => r.querySelector('[data-fee-check]').checked)
            .map((r) => 'invoices[]=' + encodeURIComponent(r.querySelector('[data-fee-check]').value));
          const url = slipBtn.dataset.slipBase + (ids.length ? '?' + ids.join('&') : '');
          window.open(url, '_blank');
        });
      }

      // Payment method → default receiving account / sender phone
      const methodSel = document.getElementById('payMethodSelect');
      const accInput = document.getElementById('payReceivedAccount');
      const phoneInput = document.getElementById('payPayerPhone');
      if (methodSel && accInput) {
        const defaults = Array.from(methodSel.options).map((o) => o.dataset.account || '');
        let lastAuto = accInput.value;
        function applyMethod() {
          const opt = methodSel.options[methodSel.selectedIndex];
          const cur = accInput.value.trim();
          const userTyped = cur !== '' && cur !== lastAuto && !defaults.includes(cur);
          if (!userTyped) {
            accInput.value = opt.dataset.account || '';
            lastAuto = accInput.value;
          }
          const mobile = ['bkash', 'nagad', 'rocket'].includes(methodSel.value);
          if (phoneInput && mobile && !phoneInput.value && phoneInput.dataset.guardianPhone) {
            phoneInput.value = phoneInput.dataset.guardianPhone;
          }
        }
        methodSel.addEventListener('change', applyMethod);
      }

      recalc();
    })();
    </script>
  @else
    <p class="mute">Nothing is due.</p>
  @endif

  @can('fees.invoice')
    @php($curE = $student->currentEnrollment())
    @if ($curE)
    <details class="apple-disclosure">
      <summary>+ Add custom fee / invoice</summary>
      <form method="post" action="{{ route('fees.invoice') }}" class="row">@csrf
        <input type="hidden" name="enrollment_id" value="{{ $curE->id }}">
        <div><label>Description</label><input name="title" placeholder="e.g. Hostel / Lab / Custom fee" required style="width:100%"></div>
        <div><label>Taka</label><input type="number" step="0.01" min="1" name="amount" required style="width:100%"></div>
        <div><label>Due date</label><input type="date" name="due_date" value="{{ today()->addDays(7)->toDateString() }}" required style="width:100%"></div>
        <div class="fit"><button class="sec">Add fee</button></div>
      </form>
    </details>
    @endif
  @endcan
</div>
@endif

@if ($has('payments'))
<div class="card">
  <h2>Recent payments</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Receipt</th><th>Date</th><th>Invoice</th><th>Method</th><th>Account / TrxID</th><th>Received by</th><th class="num">Taka</th><th></th></tr></thead>
      <tbody>
      @forelse ($data['payments'] as $p)
        <tr>
          <td><a class="uid" href="{{ route('fees.receipt', $p) }}">{{ $p->batch_no ?? $p->receipt_no }}</a></td>
          <td class="num">{{ $p->paid_at->copy()->setTimezone(\App\Support\SchoolTime::timezone())->format('Y-m-d') }} {{ \App\Support\SchoolTime::fmt($p->paid_at) }}</td>
          <td>{{ $p->invoice->title }}</td>
          <td><span class="tag">{{ method_exists($p, 'methodLabel') ? $p->methodLabel() : strtoupper((string) $p->method) }}</span></td>
          <td>
            {{ $p->received_account ?: '-' }}
            @if (! empty($p->transaction_ref))<div class="mute num" style="font-size:.76rem">TrxID: {{ $p->transaction_ref }}</div>@endif
          </td>
          <td>{{ $p->receiver?->name ?? '-' }}</td>
          <td class="num"><strong>{{ number_format($p->amount, 2) }}</strong></td>
          <td><a class="btn sm sec" href="{{ route('fees.receipt', ['payment' => $p->id, 'autoprint' => 1]) }}" target="_blank">Print</a></td>
        </tr>
      @empty
        <tr><td colspan="8" class="mute">No payments yet.</td></tr>
      @endforelse
      </tbody>
    </table>
  </div>
</div>
@endif

@if ($has('attendance'))
<div class="card">
  <div class="card-header">
    <h2>Attendance ({{ $data['attendance']['month'] }})</h2>
    <div style="display:flex;gap:.4rem">
      <span class="tag ok num">Present: {{ $data['attendance']['present'] }}</span>
      <span class="tag warn num">Late: {{ $data['attendance']['late'] }}</span>
    </div>
  </div>
  @if ($data['attendance']['recent'])
    <div class="table-wrap">
      <table>
        <thead><tr><th>Date</th><th>Status</th><th>In</th></tr></thead>
        <tbody>
        @foreach ($data['attendance']['recent'] as $a)
          <tr><td class="num">{{ $a['date'] }}</td><td><span class="tag {{ $a['status'] === 'late' ? 'warn' : 'ok' }}">{{ $a['status'] }}</span></td><td class="num">{{ $a['in'] }}</td></tr>
        @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>
@endif

@if ($has('results'))
<div class="card">
  <h2>Results (previous and current)</h2>
  @forelse ($data['results'] as $r)
    <div class="inset-panel" style="margin-bottom:.75rem">
      <p style="margin-bottom:.5rem">
        <strong>{{ $r['exam'] }}</strong> — {{ $r['class'] }} ({{ $r['year'] }}) &middot;
        <span class="tag {{ $r['status'] === 'PASS' ? 'ok' : ($r['status'] === 'INCOMPLETE' ? 'warn' : 'bad') }}">{{ $r['status'] }}</span>
        @if ($r['gpa'] !== null) <span class="num">GPA <strong>{{ number_format($r['gpa'], 2) }}</strong> ({{ $r['letter'] }}) &middot; Total {{ $r['total_got'] }}/{{ $r['total_max'] }}</span>@endif
      </p>
      <div class="table-wrap">
        <table>
          <thead><tr>@foreach ($r['units'] as $u)<th>{{ $u['name'] }}</th>@endforeach</tr></thead>
          <tbody><tr>@foreach ($r['units'] as $u)<td><strong>{{ $u['grade'] }}</strong><br><span class="mute num">{{ $u['got'] }}/{{ $u['max'] }}</span></td>@endforeach</tr></tbody>
        </table>
      </div>
    </div>
  @empty
    <p class="mute">No results yet.</p>
  @endforelse
</div>
@endif

@if ($has('history'))
<div class="card">
  <h2>Full history (same ID {{ $data['identity']['uid'] ?? '' }})</h2>
  <div class="table-wrap">
    <table>
      <thead><tr><th>Academic year</th><th>Class</th><th>Roll</th><th>Group</th></tr></thead>
      <tbody>
      @foreach ($data['history']['enrollments'] as $h)
        <tr><td class="num">{{ $h['year'] }}</td><td>{{ $h['class'] }}</td><td class="num">{{ $h['roll'] }}</td><td>{{ $h['group'] ?? '-' }}</td></tr>
      @endforeach
      </tbody>
    </table>
  </div>
  <h2 style="margin-top:1.1rem">Timeline</h2>
  <div class="table-wrap">
    <table>
      <tbody>
      @foreach ($data['history']['events'] as $ev)
        <tr>
          <td class="num" style="width:7.5rem">{{ $ev['on'] }}</td>
          <td><strong>{{ $ev['event'] }}</strong>
            @if ($ev['details']) <span class="mute">{{ collect($ev['details'])->filter()->map(fn ($v, $k) => $k . ': ' . (is_array($v) ? implode(',', $v) : $v))->implode(' · ') }}</span>@endif
          </td>
        </tr>
      @endforeach
      </tbody>
    </table>
  </div>
</div>
@endif
