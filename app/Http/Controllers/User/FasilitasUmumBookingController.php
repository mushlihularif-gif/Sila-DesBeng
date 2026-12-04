<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\FasilitasUmum;
use App\Models\FasilitasUmumBooking;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FasilitasUmumBookingController extends Controller
{
    public function create($itemId)
    {
        // Validasi KYC: Pengguna harus sudah terverifikasi
        if (Auth::user()->verification_status !== 'verified') {
            return redirect()->route('user.fasilitas-umum.show', $itemId)->with('show_kyc_modal', true);
        }

        $item = FasilitasUmum::inCatalog()->with('pengurus')->findOrFail($itemId);

        // Validasi: Warga hanya bisa memesan layanan di wilayahnya sendiri
        $userRegionId = Auth::user()->region_id;
        $allowedRegions = \App\Models\Region::wilayahLayananTerlihat($userRegionId, 'Fasilitas Umum');
        $userRegionAncestors = $userRegionId ? array_merge([$userRegionId], \App\Models\Region::getAncestorIds($userRegionId)) : [];
        if ($item->region_id && !in_array($item->region_id, $allowedRegions) && !in_array($item->region_id, $userRegionAncestors)) {
            return redirect()->back()->with('error', 'Layanan khusus warga lokal. Silakan sesuaikan wilayah Anda.');
        }
        
        // Rekening & metode pembayaran milik WILAYAH layanan ini, bukan rekening
        // pusat. Pemasukan tiap daerah menjadi tanggung jawab daerahnya sendiri.
        $setting = \App\Support\ProfilPembayaranWilayah::untuk($item->region_id);
        
        // Ambil SOP Fasilitas Umum & pengaturan kontak wilayah layanan
        $region = $item->region ?? \App\Models\Region::find(Auth::user()->region_id);
        $regionSettings = $region ? ($region->settings ?? []) : [];
        $sop_fasilitas = \App\Support\ServiceTerms::forRegion($item->region, 'facility');
        $sop_fasilitas_umum = $sop_fasilitas;
        
        $quantity = max(1, (int) request()->get('quantity', 1));
        

        // Buku alamat warga, supaya alamat pengiriman tidak perlu diketik ulang
        // di setiap unit layanan.
        $alamatTersimpan = \App\Models\AlamatWarga::milik(auth()->id())
            ->with('region')
            ->orderByDesc('is_utama')
            ->orderBy('id')
            ->get();

        $adaGateway = false;

        return view('users.fasilitas-umum-booking', compact('item', 'setting', 'quantity', 'sop_fasilitas', 'sop_fasilitas_umum', 'region', 'regionSettings', 'alamatTersimpan', 'adaGateway'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()?->verification_status === 'verified', 403, 'Verifikasi identitas terlebih dahulu sebelum meminjam fasilitas umum.');

        $validated = $request->validate([
            'fasilitas_id' => 'required|exists:fasilitas_umums,id',
            'delivery_method' => 'nullable|string|in:antar,jemput,lokasi,ditempat,ambil_sendiri',
            'quantity' => 'required|integer|min:1|max:50',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'required|date|after_or_equal:start_date',
            'rental_purpose' => 'required|string|max:1000',
            'jenis_acara' => 'required|in:sosial,komersial',
            'surat_pengantar' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'recipient_name' => 'nullable|string|max:255',
            'delivery_address' => 'nullable|string',

            // Acara komersial di fasilitas berbayar menagih uang sungguhan.
            // Sebelumnya kolom payment_method/payment_proof ada di tabel tetapi
            // tidak pernah diisi, sehingga tagihannya tidak punya jejak bayar.
            'payment_method' => 'nullable|in:tunai,transfer,ewallet',
            'payment_proof' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ], ['payment_proof.mimes'=>'Bukti pembayaran harus berupa JPG, PNG, atau PDF.', 'payment_proof.max'=>'Ukuran bukti pembayaran maksimal 5 MB.']);

        $item = FasilitasUmum::inCatalog()->findOrFail($validated['fasilitas_id']);
        if ($item->region_id
            && \Illuminate\Support\Facades\Schema::hasTable('regions')
            && \Illuminate\Support\Facades\Schema::hasTable('services')
            && \Illuminate\Support\Facades\Schema::hasTable('region_services')
            && \App\Models\Region::whereKey($item->region_id)->exists()) {
            $allowed = \App\Models\Region::wilayahLayananTerlihat(Auth::user()?->region_id, 'Fasilitas Umum');
            abort_unless(in_array((int) $item->region_id, array_map('intval', $allowed), true), 403, 'Layanan ini tidak tersedia untuk wilayah akun Anda.');
        }
        
        $deliveryMethod = $validated['delivery_method'] ?? 'lokasi';
        $recipientName = $validated['recipient_name'] ?? (Auth::user()->name ?? 'Warga');
        $deliveryAddress = $validated['delivery_address'] ?? ($item->lokasi ?? 'Lokasi Gedung / Ruang Publik');

        if ($deliveryMethod === 'antar') {
            $request->validate([
                'recipient_name' => 'required|string|max:255',
                'delivery_address' => 'required|string',
            ]);
            $recipientName = $request->recipient_name;
            $deliveryAddress = $request->delivery_address;
        }
        
        // Validate stock before proceeding
        if ($item->stok < $validated['quantity']) {
            return response()->json([
                'success' => false,
                'message' => "Mohon maaf, fasilitas sedang tidak tersedia. Sisa stok: {$item->stok}"
            ], 400);
        }

        $totalAmount = 0;
        if ($item->isPaidForEvent($validated['jenis_acara'])) {
            $startDate = \Carbon\Carbon::parse($validated['start_date']);
            $endDate = \Carbon\Carbon::parse($validated['end_date']);
            $days = $startDate->diffInDays($endDate) + 1;
            $totalAmount = $days * (float) $item->harga_sewa * $validated['quantity'];
        }

        // Metode bayar hanya bermakna kalau pesanannya memang ditagih.
        $metodeBayar = $totalAmount > 0 ? ($validated['payment_method'] ?? 'tunai') : null;
        if ($totalAmount > 0) {
            $profile = \App\Support\ProfilPembayaranWilayah::untuk($item->region_id);
            if ($profile->region() && ! in_array($metodeBayar, $profile->metodeTersedia(), true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payment_method' => 'Metode pembayaran ini tidak diaktifkan oleh pengelola wilayah.',
                ]);
            }
        }
        if ($totalAmount > 0 && in_array($metodeBayar, ['transfer', 'ewallet'], true) && ! $request->hasFile('payment_proof')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_proof' => ['Unggah bukti pembayaran untuk melanjutkan pembayaran transfer atau e-wallet.'],
            ]);
        }

        $suratPath = null;
        if ($request->hasFile('surat_pengantar')) {
            $suratPath = $request->file('surat_pengantar')->store('surat_pengantar', 'public');
        }

        $buktiBayar = null;
        if (in_array($metodeBayar, ['tunai', 'transfer', 'ewallet'], true) && $request->hasFile('payment_proof')) {
            $buktiBayar = $request->file('payment_proof')->store('payment_proofs', 'public');
        }

        $booking = FasilitasUmumBooking::create([
            'user_id' => Auth::id(),
            'fasilitas_id' => $validated['fasilitas_id'],
            'delivery_method' => $deliveryMethod,
            'payment_method' => $metodeBayar,
            'payment_proof' => $buktiBayar,
            'recipient_name' => $recipientName,
            'delivery_address' => $deliveryAddress,
            'quantity' => $validated['quantity'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'rental_purpose' => $validated['rental_purpose'],
            'jenis_acara' => $validated['jenis_acara'],
            'surat_pengantar' => $suratPath ?? null,
            'butuh_gudang' => $request->has('butuh_gudang'),
            'total_amount' => $totalAmount,
            'status' => 'pending',
            'region_id' => $item->region_id,
        ]);

        // Catat pergerakan dana ke ledger wilayah - hanya untuk peminjaman
        // berbayar. Peminjaman gratis (acara sosial) tidak menghasilkan
        // pemasukan apa pun, jadi tidak ada yang perlu dibukukan.
        if ($totalAmount > 0) {
            \App\Models\WalletTransaction::catatPemasukan(
                regionId: $item->region_id,
                referenceType: 'fasilitas',
                referenceId: $booking->id,
                amount: $totalAmount,
                paymentMethod: $metodeBayar,
                proofPath: $buktiBayar,
            );
            if ($buktiBayar) {
                try {
                    app(\App\Services\PaymentProofAnalyzerService::class)->analyzeAndStore('fasilitas', $booking->id, $buktiBayar, (float) $totalAmount);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Fasilitas proof scan skipped: '.$e->getMessage());
                }
            }
        }

        // Buat notifikasi admin
        \App\Models\AdminNotification::create([
            'type' => 'fasilitas_order',
            'reference_id' => $booking->id,
            'region_id' => $item->region_id,
            'title' => 'Peminjaman Fasilitas Umum Baru',
            'message' => 'Permohonan peminjaman ' . ($item->nama_fasilitas ?? 'Fasilitas Umum') . ' dari ' . (Auth::user()->name ?? 'Warga'),
            'is_read' => false,
        ]);

        // Notifikasi ke pemohon
        \App\Services\NotificationService::notifyOrderCreated('fasilitas', $booking, ($item->nama_fasilitas ?? 'Fasilitas Umum'));

        // We can just rely on the normal flow for now, the user can check their activity dashboard
        // If we want a separate payment page, we can build it later.
        
        $response = [
            'success' => true,
            'message' => 'Pengajuan Peminjaman Fasilitas Umum berhasil dibuat! ' . ($totalAmount > 0 ? 'Silakan periksa detail tagihan Anda.' : 'Menunggu konfirmasi admin.'),
            'receipt_id' => $booking->id,
            'booking_id' => $booking->id,
        ];

        return response()->json($response);
    }
}
