<div class="segmented-wrap">
  <nav class="segmented" data-segmented aria-label="Fees sections">
    <a class="{{ request()->routeIs('fees.index') ? 'is-active' : '' }}" href="{{ route('fees.index') }}">Overview</a>
    <a class="{{ request()->routeIs('fees.structure') ? 'is-active' : '' }}" href="{{ route('fees.structure') }}">Fee structure</a>
    <a class="{{ request()->routeIs('fees.generate') ? 'is-active' : '' }}" href="{{ route('fees.generate') }}">Generate invoices</a>
    <a class="{{ request()->routeIs('fees.dues') ? 'is-active' : '' }}" href="{{ route('fees.dues') }}">Dues</a>
    <a class="{{ request()->routeIs('fees.collection') ? 'is-active' : '' }}" href="{{ route('fees.collection') }}">Collection report</a>
  </nav>
</div>
