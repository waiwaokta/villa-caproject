@extends('layouts.app')

@section('title', 'Cari Villa')

@push('styles')
@endpush

@section('content')

<div class="villa-page">
    <div class="villa-page-header">
        <h1>Cari Villa</h1>
        <p>Pilih lokasi dan tanggal untuk melihat villa yang tersedia</p>
    </div>

    <form class="search-box villa-box-standalone" method="GET" action="{{ route('villa.search') }}">
        <div class="sf sf-lokasi">
            <label>Lokasi</label>
            <select name="lokasi">
                <option value="">Semua lokasi</option>
                @foreach($lokasi as $l)
                    <option value="{{ $l }}" {{ $lokasiTerpilih == $l ? 'selected' : '' }}>{{ $l }}</option>
                @endforeach
            </select>
        </div>
        <div class="sf sf-checkin">
            <label>Check-in</label>
            <div class="date-field">
                <span class="date-display" data-for="filter-checkin" data-placeholder="Pilih tanggal"></span>
                <input type="date" id="filter-checkin" name="check_in" aria-label="Check-in" min="{{ date('Y-m-d') }}" value="{{ request('check_in') }}">
            </div>
        </div>
         <div class="sf sf-checkout">
            <label>Check-out</label>
            <div class="date-field">
                <span class="date-display" data-for="filter-checkout" data-placeholder="Pilih tanggal"></span>
                <input type="date" id="filter-checkout" name="check_out" aria-label="Check-out" value="{{ request('check_out') }}">
            </div>
        </div>
        <div class="sf sf-capacity">
            <label>Kapasitas</label>
            <input type="number" id="filter-capacity" name="capacity" min="1" max="999" inputmode="numeric" placeholder="Orang" value="{{ $capacity }}">
        </div>
        <button type="submit" class="search-btn" aria-label="Cari">
            <i class="ti ti-search"></i><span class="search-btn-text"> Cari</span>
        </button>
        @if ($sort) <input type="hidden" name="sort" value="{{ $sort }}"> @endif
        @if ($q !== '') <input type="hidden" name="q" value="{{ $q }}"> @endif {{-- kata kunci ikut terkirim saat lokasi atau kapasitas diubah --}}
    </form>

    <div class="villa-result-info">
        <p>
            @if ($q !== '' && !$tanggalAktif) {{-- BARU: pencarian kata kunci, tanggal tidak disebut --}}
                <span class="result-full">{{ $villas->count() }} villa ditemukan untuk "{{ $q }}"</span>
                <span class="result-short">{{ $villas->count() }} villa ditemukan</span>
            @else
                <span class="result-full">{{ count($villas) }} villa tersedia untuk tanggal {{ \Carbon\Carbon::parse($checkIn)->translatedFormat('d M Y') }} — {{ \Carbon\Carbon::parse($checkOut)->translatedFormat('d M Y') }}@if($capacity), kapasitas minimal {{ $capacity }} orang @endif</span>
                <span class="result-short">{{ $villas->count() }} villa tersedia dari pencarian</span>
            @endif
        </p>
        @if ($villas->count() > 1) {{-- sortir tidak berguna untuk satu hasil --}}
            @php
                $sortOptions = [
                    'terbaru'    => 'Terbaru',
                    'harga-asc'  => 'Harga terendah',
                    'harga-desc' => 'Harga tertinggi',
                    'nama-asc'   => 'Nama A–Z',
                    'nama-desc'  => 'Nama Z–A',
                ];
            @endphp
            <div class="sort-control" id="sortControl">
                <button type="button" class="sort-btn" id="sortBtn" aria-haspopup="listbox" aria-expanded="false">
                    <i class="ti ti-arrows-sort" aria-hidden="true"></i>
                    @php
                        $sortOptions = [
                            'terbaru'    => 'Terbaru',
                            'harga-asc'  => 'Harga (terendah)',
                            'harga-desc' => 'Harga (tertinggi)',
                            'nama-asc'   => 'Nama (A–Z)',
                            'nama-desc'  => 'Nama (Z–A)',
                        ];
                        $sortLabel = $sortOptions[(string) ($sort ?? '')] ?? 'Urutkan'; // label tombol, aman saat $sort kosong
                    @endphp
                    <span>{{ $sortLabel }}</span>
                    <i class="ti ti-chevron-down sort-caret" aria-hidden="true"></i>
                </button>
                <div class="sort-menu" role="listbox" aria-label="Urutkan villa">
                    @foreach ($sortOptions as $value => $label)
                        <button type="button" role="option" data-value="{{ $value }}"
                                class="sort-option {{ $sort === $value ? 'is-selected' : '' }}"
                                aria-selected="{{ $sort === $value ? 'true' : 'false' }}">
                            <span>{{ $label }}</span>
                            <i class="ti ti-check" aria-hidden="true"></i>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    @if($villas->isEmpty())
        <div class="villa-empty">
            @if ($q !== '' && !$tanggalAktif) {{-- BARU: kata kunci tidak cocok --}}
                <i class="ti ti-search-off"></i>
                <p>Tidak ada villa yang cocok dengan "{{ $q }}".</p>
                <p class="villa-empty-sub">Periksa ejaan atau coba kata kunci lain, misalnya nama villa atau lokasi.</p>
            @elseif ($q !== '') {{-- BARU: kata kunci cocok, tapi tanggal atau filter lain tidak memenuhi --}}
                <i class="ti ti-calendar-off"></i>
                <p>Tidak ada villa "{{ $q }}" yang tersedia untuk tanggal dan filter yang dipilih.</p>
                <p class="villa-empty-sub">Coba ganti tanggal, lokasi, atau kapasitas.</p>
            @else
                <i class="ti ti-calendar-off"></i>
                <p>Villa tidak tersedia untuk tanggal, lokasi{{ $capacity ? ', dan kapasitas' : '' }} yang dipilih.</p>
                <p class="villa-empty-sub">Coba ganti tanggal atau lokasi pencarian.</p>
            @endif
        </div>
        @if ($rekomendasi->isNotEmpty())
            <div class="villa-rekomendasi">
                <p class="villa-rekomendasi-label">Villa Lain yang Tersedia</p>

                <div class="ticker-card-wrap">
                    <div class="ticker-card-track" id="rekomendasiTrack">
                        @foreach ($rekomendasi as $villa)
                            @php
                                $harga = $villa->prices->where('day_type', 'weekday')->first();
                            @endphp
                            <a href="{{ route('villa.show', $villa->villaID) }}" class="ticker-card">
                                <div class="ticker-card-img">
                                    @if ($villa->primaryPhoto)
                                        <img src="{{ route('dokumen.foto', $villa->primaryPhoto->photoID) }}" alt="{{ $villa->name }}" loading="lazy">
                                    @else
                                        <div class="ticker-card-img-fill"><i class="ti ti-home-2"></i></div>
                                    @endif
                                </div>
                                <div class="ticker-card-body">
                                    <p class="ticker-card-name">{{ $villa->name }}</p>
                                    <p class="ticker-card-location"><i class="ti ti-map-pin"></i> {{ $villa->location }}</p>
                                    @if ($harga)
                                        <p class="ticker-card-price">Mulai Rp {{ number_format($harga->price, 0, ',', '.') }} <span>/ malam</span></p>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    @else
        <div class="villa-result-list">
            @foreach($villas as $villa)
                @php
                    $foto = $villa->primaryPhoto;
                    $harga = $villa->prices->where('day_type', 'weekday')->first();
                    $urlDetail = route('villa.show', $villa->villaID) . '?check_in=' . $checkIn . '&check_out=' . $checkOut;
                @endphp
                <div class="villa-card" data-href="{{ $urlDetail }}">
                    <div class="villa-card-img">
                        @if($foto)
                            <img src="{{ route('dokumen.foto', $foto->photoID) }}" alt="{{ $villa->name }}" loading="lazy">
                        @else
                            <div class="villa-card-img-fill">
                                <i class="ti ti-home-2"></i>
                            </div>
                        @endif
                    </div>
                    <div class="villa-card-body">
                        <h3 class="villa-card-title">{{ $villa->name }}</h3>
                        @if($villa->location || $villa->capacity)
                            <div class="villa-card-meta">
                                @if($villa->location)
                                    <p class="villa-card-location">
                                        <i class="ti ti-map-pin"></i> {{ $villa->location }}
                                    </p>
                                @endif
                                @if($villa->capacity)
                                    <p class="villa-card-location">
                                        <i class="ti ti-users"></i> {{ $villa->capacity }} orang
                                    </p>
                                @endif
                            </div>
                        @endif
                        @if($villa->desc)
                            <p class="villa-card-desc">{{ Str::limit($villa->desc, 30) }}</p>
                        @endif
                        <div class="villa-card-footer">
                            @if($harga)
                                <div class="villa-card-price">
                                    <span>Mulai dari</span>
                                    <strong>Rp {{ number_format($harga->price, 0, ',', '.') }}</strong>
                                    <span>/ malam</span>
                                </div>
                            @endif
                           <a href="{{ route('booking.create', $villa->villaID) }}?check_in={{ $checkIn }}&check_out={{ $checkOut }}" class="villa-card-btn" data-stop-card-click="1">Pesan sekarang</a>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

@endsection

@push('scripts')
@endpush