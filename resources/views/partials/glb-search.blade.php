@php $searchLocked = request()->routeIs('booking.nota', 'booking.confirm'); @endphp {{-- halaman bayar QRIS sampai bukti pembayaran: pencarian dimatikan --}}
<form class="glb-search {{ $searchLocked ? 'is-locked' : '' }}" action="/cari" method="GET" role="search" data-no-loading @if($searchLocked) aria-disabled="true" onsubmit="return false" @endif>
<i class="ti ti-search"></i>
    <input type="search" name="q" maxlength="100" autocomplete="off" aria-label="Cari villa"
           placeholder="{{ $searchLocked ? '...' : 'Cari villa...' }}"
           value="{{ $searchLocked ? '' : request('q') }}" {{ $searchLocked ? 'disabled' : '' }}> {{-- Enter langsung submit, tanpa tombol --}}
</form>