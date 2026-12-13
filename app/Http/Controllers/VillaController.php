<?php
namespace App\Http\Controllers;
use App\Models\Booking;
use App\Models\Villa;
use App\Models\Maintenance;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use App\Models\VillaView;
class VillaController extends Controller
{
    public function show(string $villaID, Request $request)
    {
        $villa = Villa::with(['villaPhotos', 'prices', 'facilities'])
            ->where('villaID', $villaID)
            ->where('is_active', true)
            ->has('villaPhotos')
            ->firstOrFail();
        $availability = $this->getAvailability($villaID);

        $prefillCheckIn  = $request->query('check_in'); 
        $prefillCheckOut = $request->query('check_out'); 

        $this->recordView($villa->villaID, $request); // catat satu klik pada halaman detail

        return view('villa.show', compact('villa', 'availability', 'prefillCheckIn', 'prefillCheckOut'));
    }
    public function search(Request $request)
    {
        $request->validate([ // Tolak input aneh sebelum menyentuh query
            'q'         => ['nullable', 'string', 'max:100'], // string saja, maksimal 100 karakter (server-side, bukan hanya maxlength HTML)
            'lokasi'    => ['nullable', 'string', 'max:100'],
            'check_in'  => ['nullable', 'date_format:Y-m-d'],
            'check_out' => ['nullable', 'date_format:Y-m-d'],
            'capacity'  => ['nullable', 'integer', 'min:1', 'max:999'],
            'sort'      => ['nullable', 'in:terbaru,harga-asc,harga-desc,nama-asc,nama-desc'],
        ]);

        $q = mb_substr(mb_scrub(trim((string) $request->query('q', ''))), 0, 100); // kata kunci dari navbar
        $applyAvailability = $q === '' || $request->filled('check_in') || $request->filled('check_out'); // ada kata kunci tanpa tanggal, filter ketersediaan dilewati
        $firstWord = collect(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY))->first(fn ($w) => mb_strtolower($w) !== 'villa') ?? $q; // kata pertama selain "villa", untuk urutan relevansi
        $likeFirst = '%' . addcslashes($firstWord, '%_\\') . '%';

        $checkIn  = $request->filled('check_in') ? Carbon::parse($request->check_in) : Carbon::today();
        $checkOut = $request->filled('check_out') ? Carbon::parse($request->check_out) : Carbon::tomorrow();
        $sort = in_array($request->query('sort'), ['terbaru', 'harga-asc', 'harga-desc', 'nama-asc', 'nama-desc'], true) ? $request->query('sort') : null;
        $capacity = $request->filled('capacity') ? max(1, (int) $request->capacity) : null;

        $isGlobalBlocked = $applyAvailability && Maintenance::whereNull('villaID')
            ->whereBetween('date', [$checkIn->toDateString(), $checkOut->copy()->subDay()->toDateString()])
            ->exists();

        $villas = Villa::with(['primaryPhoto', 'prices'])
            ->where('is_active', true)
            ->has('villaPhotos')
            ->searchKeyword($q)
            ->when($request->filled('lokasi'), function ($x) use ($request) {
                $x->where('location', 'like', '%' . $request->lokasi . '%');
            })
            ->when($capacity, function ($x) use ($capacity) {
                $x->where('capacity', '>=', $capacity);
            })
            ->when($applyAvailability, function ($x) use ($checkIn, $checkOut, $isGlobalBlocked) { 
                if ($isGlobalBlocked) { $x->whereRaw('1 = 0'); return; }
                $x->whereDoesntHave('bookings', function ($q2) use ($checkIn, $checkOut) {
                        $q2->locking()
                        ->where('check_in', '<', $checkOut)
                        ->where('check_out', '>', $checkIn);
                    })
                    ->whereDoesntHave('Maintenance', function ($q2) use ($checkIn, $checkOut) {
                        $q2->whereBetween('date', [$checkIn->toDateString(), $checkOut->copy()->subDay()->toDateString()]);
                    });
            })
            ->when($sort, function ($x) use ($sort) {
                match ($sort) {
                    'terbaru'    => $x->orderByDesc('created_at'),
                    'harga-asc'  => $x->withMin('prices as min_price', 'price')->orderBy('min_price'),
                    'harga-desc' => $x->withMin('prices as min_price', 'price')->orderByDesc('min_price'),
                    'nama-asc'   => $x->orderBy('name'),
                    'nama-desc'  => $x->orderByDesc('name'),
                };
                $x->orderBy('name');
            })
            ->when($q !== '' && !$sort, function ($x) use ($likeFirst) {
                $x->orderByRaw('CASE WHEN name LIKE ? THEN 0 WHEN location LIKE ? THEN 1 ELSE 2 END', [$likeFirst, $likeFirst])
                ->orderBy('name');
            })
            ->get();

        $lokasi = Villa::where('is_active', true)
            ->has('villaPhotos')
            ->whereNotNull('location')
            ->distinct()
            ->pluck('location');

        $rekomendasi = collect();
        if ($villas->isEmpty()) {
            $rekomendasi = Villa::with(['primaryPhoto', 'prices'])
                ->where('is_active', true)
                ->has('villaPhotos')
                ->inRandomOrder()
                ->limit(8)
                ->get();
        }

        return view('villa.villa', [
            'villas'    => $villas,
            'lokasi'    => $lokasi,
            'checkIn'   => $checkIn->toDateString(),
            'checkOut'  => $checkOut->toDateString(),
            'lokasiTerpilih' => $request->lokasi ?? '',
            'capacity' => $capacity ?? '',
            'rekomendasi' => $rekomendasi,
            'sudahSearch' => $request->filled('check_in') || $request->filled('lokasi') || $q !== '',
            'sort' => $sort,
            'q' => $q,
            'tanggalAktif' => $applyAvailability,
        ]);
    }
    private function getAvailability(string $villaID): array
        {
            $bookings = Booking::where('villaID', $villaID)
                ->locking()
                ->where('check_out', '>=', Carbon::today())
                ->get(['check_in', 'check_out']);
            $occupiedDates = [];
            foreach ($bookings as $booking) {
                $checkIn  = Carbon::parse($booking->check_in);
                $checkOut = Carbon::parse($booking->check_out);
                $period = CarbonPeriod::create($checkIn, $checkOut->copy()->subDay());
                foreach ($period as $date) {
                    $occupiedDates[$date->toDateString()] = true;
                }
            }

            // gabungkan tanggal maintenance (khusus villa ini + yang berlaku semua villa)
            $maintenanceDates = Maintenance::where(function ($q) use ($villaID) {
                    $q->where('villaID', $villaID)
                    ->orWhereNull('villaID');
                })
                ->where('date', '>=', Carbon::today())
                ->pluck('date');

            foreach ($maintenanceDates as $date) {
                $occupiedDates[Carbon::parse($date)->toDateString()] = true;
            }

            return $occupiedDates;
        }
    private function recordView(string $villaID, Request $request): void
    {
        $agent = strtolower((string) $request->userAgent()); // untuk menyaring bot

        if ($request->user()?->role === 'admin' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit/', $agent)) {
            return; // klik admin dan bot tidak dihitung
        }

        $key  = 'viewed_villa.' . $villaID;
        $last = (int) $request->session()->get($key, 0);

        if (now()->timestamp - $last < 1800) {
            return; // pengunjung yang sama dalam 30 menit dihitung satu kali, refresh tidak menggelembungkan angka
        }

        $request->session()->put($key, now()->timestamp);

        try {
            VillaView::create([
                'villaID'      => $villaID,
                'visitor_hash' => hash('sha256', $request->session()->getId()), // tidak menyimpan IP
                'viewed_at'    => now(),
            ]);
        } catch (\Throwable $e) {
            report($e); // gagal mencatat tidak boleh merusak halaman villa
        }
    }
}