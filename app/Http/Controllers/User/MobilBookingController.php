<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Mobil;
use App\Models\MobilBooking;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class MobilBookingController extends Controller
{
    public function create($itemId)
    {
        // Validasi KYC: Pengguna harus sudah terverifikasi
        if (Auth::user()->verification_status !== 'verified') {
            return redirect()->route('mobil.rental.show', $itemId)->with('show_kyc_modal', true);
        }

        $item = Mobil::inCatalog()->findOrFail($itemId);

        // Validasi: Warga hanya bisa memesan layanan di wilayahnya sendiri
        if ($item->region_id && Auth::user()->region_id && ! in_array($item->region_id, \App\Models\Region::wilayahLayananTerlihat(Auth::user()->region_id, 'Penyewaan Mobil'))) {
            return redirect()->back()->with('error', 'Layanan khusus warga lokal. Silakan sesuaikan wilayah Anda.');
        }
        
        // Rekening & metode pembayaran milik WILAYAH layanan ini, bukan rekening
        // pusat. Pemasukan tiap daerah menjadi tanggung jawab daerahnya sendiri.
        $setting = \App\Support\ProfilPembayaranWilayah::untuk($item->region_id);
        
        // Ambil SOP Penyewaan Mobil milik wilayah pemilik kendaraan
        $region = $item->region ?? \App\Models\Region::find(Auth::user()->region_id);
        $paymentInfo = $region ? ($region->payment_info ?? []) : [];
        
        $activeSop = $paymentInfo['sop_mobil_active'] ?? 'ditanggung';
        
        $defaultSopDitanggung = "1. Penyewa wajib menjaga mobil sewaan dengan baik.\n2. Jika terjadi KERUSAKAN atau KEHILANGAN mobil selama masa penyewaan, maka SEPENUHNYA menjadi tanggung jawab PENGGUNA (penyewa) untuk mengganti rugi atau memperbaiki mobil tersebut sesuai dengan kerusakan.\n3. Keterlambatan pengembalian dapat dikenakan denda sesuai ketentuan yang berlaku.";
        $defaultSopTidakDitanggung = "1. Penyewa wajib menjaga mobil sewaan dengan baik.\n2. Jika terjadi kerusakan atau kehilangan mobil selama masa penyewaan yang diakibatkan oleh faktor ketidaksengajaan/bencana, maka TIDAK DITANGGUNG oleh pengguna (penyewa) karena telah didukung oleh dana operasional/APBD.\n3. Namun pengguna tetap diwajibkan melaporkan kejadian tersebut secara transparan.";
        
        $sop_mobil = $paymentInfo['sop_mobil_' . $activeSop] ?? ($activeSop == 'ditanggung' ? $defaultSopDitanggung : $defaultSopTidakDitanggung);
        
        $quantity = max(1, (int) request()->get('quantity', 1));

        $isWilayah = ($item->tipe_tarif_borongan ?? 'jarak') === 'wilayah';
        $tarifWilayah = json_decode($item->tarif_borongan_wilayah, true) ?? [];
        $adaGateway = false;

        $alamatTersimpan = \App\Models\AlamatWarga::milik(auth()->id())
            ->with('region')
            ->orderByDesc('is_utama')
            ->orderBy('id')
            ->get();
        
        return view('users.mobil-rental-booking', compact('item', 'setting', 'quantity', 'sop_mobil', 'isWilayah', 'tarifWilayah', 'adaGateway', 'alamatTersimpan'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()?->verification_status === 'verified', 403, 'Verifikasi identitas terlebih dahulu sebelum menyewa kendaraan.');

        $validated = $request->validate([
            'mobil_id' => 'required|exists:mobils,id',
            'jenis_sewa' => 'required|in:harian,borongan',
            'opsi_layanan_supir' => 'nullable|in:sendiri,pengelola',
            'delivery_method' => 'nullable|in:antar,jemput',
            'dengan_supir' => 'nullable|boolean',
            'quantity' => 'required|integer|min:1|max:50',
            'start_date' => 'required|date|after_or_equal:today',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'distance_km' => 'nullable|integer|min:1',
            'tujuan_wilayah' => 'nullable|in:dalam_desa,luar_desa',
            // 'transfer' = transfer manual ke rekening wilayah, dibuktikan lewat
            // unggahan yang ditinjau petugas. Sebelumnya terkunci 'tunai' saja,
            // sehingga rekening wilayah tidak pernah bisa dipakai di unit ini.
            'payment_method' => 'required|in:tunai,transfer,ewallet',
            
            'recipient_name' => 'nullable|string|max:255',
            'delivery_address' => 'nullable|string|max:1000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            
            // Bukti wajib kalau warga memilih transfer - tanpa itu petugas tidak
            // punya dasar untuk memverifikasi pembayarannya.
            'payment_proof' => 'required_if:payment_method,transfer,ewallet|nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
            
            'rental_purpose' => 'required|string|max:1000',
        ], ['payment_proof.required_if'=>'Unggah bukti pembayaran untuk melanjutkan pembayaran transfer atau e-wallet.', 'payment_proof.mimes'=>'Bukti pembayaran harus berupa JPG, PNG, atau PDF.', 'payment_proof.max'=>'Ukuran bukti pembayaran maksimal 5 MB.']);

        $item = Mobil::inCatalog()->findOrFail($validated['mobil_id']);
        if ($item->region_id
            && \Illuminate\Support\Facades\Schema::hasTable('regions')
            && \Illuminate\Support\Facades\Schema::hasTable('services')
            && \Illuminate\Support\Facades\Schema::hasTable('region_services')
            && \App\Models\Region::whereKey($item->region_id)->exists()) {
            $allowed = \App\Models\Region::wilayahLayananTerlihat(Auth::user()?->region_id, 'Penyewaan Mobil');
            abort_unless(in_array((int) $item->region_id, array_map('intval', $allowed), true), 403, 'Layanan ini tidak tersedia untuk wilayah akun Anda.');
        }
        $profile = \App\Support\ProfilPembayaranWilayah::untuk($item->region_id);
        if ($profile->region() && ! in_array($validated['payment_method'], $profile->metodeTersedia(), true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_method' => 'Metode pembayaran ini tidak diaktifkan oleh pengelola wilayah.',
            ]);
        }
        $validated['recipient_name'] = ($validated['recipient_name'] ?? null) ?: Auth::user()->name;
        $validated['end_date'] = $validated['end_date'] ?? $validated['start_date'];
        
        // Validate availability before proceeding
        if ($item->status !== 'tersedia') {
            return response()->json([
                'success' => false,
                'message' => "Mohon maaf, mobil sedang tidak tersedia saat ini."
            ], 400);
        }

        // Tentukan nilai dengan_supir & delivery_method berdasarkan opsi_layanan_supir
        $denganSupir = ($request->input('opsi_layanan_supir') === 'pengelola') 
            || $request->boolean('dengan_supir') 
            || ($request->input('delivery_method') === 'antar');
        $deliveryMethod = $denganSupir ? 'antar' : 'jemput';

        $deliveryAddress = trim((string) ($validated['delivery_address'] ?? ''));
        if ($deliveryMethod === 'antar' && $deliveryAddress === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'delivery_address' => 'Alamat penjemputan wajib diisi jika menggunakan supir pengelola.',
            ]);
        }
        if ($deliveryMethod === 'jemput' && $deliveryAddress === '') {
            $deliveryAddress = \App\Support\ServiceLocation::pickupAddressText($item);
        }
        $validated['delivery_address'] = $deliveryAddress;

        // Hitung totalAmount berdasarkan jenis sewa
        if ($validated['jenis_sewa'] === 'harian') {
            $startDate = \Carbon\Carbon::parse($validated['start_date']);
            $endDate = \Carbon\Carbon::parse($validated['end_date'] ?? $validated['start_date']);
            $days = $startDate->diffInDays($endDate) + 1; // Minimal 1 hari
            $totalAmount = $item->harga_sewa * $validated['quantity'] * $days;
        } else {
            // Borongan
            if (($item->tipe_tarif_borongan ?? 'jarak') === 'wilayah') {
                $tarifWilayah = json_decode($item->tarif_borongan_wilayah, true) ?? [];
                $tujuan = $validated['tujuan_wilayah'] ?? 'dalam_desa';
                
                if ($tujuan === 'dalam_desa') {
                    $pricePerUnit = $tarifWilayah['harga_dalam_desa'] ?? 0;
                } elseif ($tujuan === 'luar_desa') {
                    $pricePerUnit = $tarifWilayah['harga_luar_desa'] ?? 0;
                } else {
                    $pricePerUnit = $tarifWilayah['harga_dalam_desa'] ?? 0;
                }
            } else {
                // Berdasarkan Jarak
                $dist = $validated['distance_km'] ?? 1;
                
                if ($item->batas_km_dalam_desa > 0 && $dist <= $item->batas_km_dalam_desa) {
                    $pricePerUnit = $item->harga_dalam_desa;
                } elseif ($item->batas_km_luar_desa > 0 && $dist <= $item->batas_km_luar_desa) {
                    $pricePerUnit = $item->harga_luar_desa;
                } else {
                    $pricePerUnit = $item->harga_luar_kota;
                }
            }
            
            $totalAmount = $pricePerUnit * $validated['quantity'];
            
            // Samakan end_date dengan start_date untuk borongan jika kosong
            if (empty($validated['end_date'])) {
                $validated['end_date'] = $validated['start_date'];
            }
        }

        $paymentProofPath = null;
        if ($request->hasFile('payment_proof')) {
            $paymentProofPath = $request->file('payment_proof')->store('payment_proofs', 'public');
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $validated, $item, $denganSupir, $deliveryMethod, $paymentProofPath, $totalAmount) {
            $booking = MobilBooking::create([
                'user_id' => Auth::id(),
                'mobil_id' => $validated['mobil_id'],
                'region_id' => $item->region_id ?? Auth::user()->region_id,
                'jenis_sewa' => $validated['jenis_sewa'],
                'dengan_supir' => $denganSupir,
                'delivery_method' => $deliveryMethod,
                'rental_purpose' => $validated['rental_purpose'],
                'quantity' => $validated['quantity'],
                'start_date' => $validated['start_date'],
                'end_date' => $validated['end_date'],
                'distance_km' => $validated['distance_km'] ?? 1,
                'tujuan_wilayah' => $validated['tujuan_wilayah'] ?? null,
                'recipient_name' => $validated['recipient_name'],
                'delivery_address' => $validated['delivery_address'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'payment_method' => $validated['payment_method'],
                'payment_proof' => $paymentProofPath,
                'total_amount' => $totalAmount,
                'status' => 'pending',
            ]);

            // Catat pergerakan dana ke ledger wilayah — sebelumnya tidak tercatat
            // sama sekali di sini, lihat catatan yang sama di RentalBookingController.
            \App\Models\WalletTransaction::catatPemasukan(
                regionId: $item->region_id,
                referenceType: 'mobil',
                referenceId: $booking->id,
                amount: $totalAmount,
                paymentMethod: $validated['payment_method'],
                proofPath: $paymentProofPath,
            );
            if ($paymentProofPath) {
                $bookingId = $booking->id;
                \Illuminate\Support\Facades\DB::afterCommit(function () use ($bookingId, $paymentProofPath, $totalAmount) {
                    try {
                        app(\App\Services\PaymentProofAnalyzerService::class)->analyzeAndStore('mobil', $bookingId, $paymentProofPath, (float) $totalAmount);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Mobil proof scan skipped: '.$e->getMessage());
                    }
                });
            }

            // Buat notifikasi admin
            \App\Models\AdminNotification::create([
                'type' => 'mobil_order',
                'reference_id' => $booking->id,
                'region_id' => $item->region_id,
                'title' => 'Permintaan Penyewaan Transportasi Baru',
                'message' => 'Permintaan sewa transportasi ' . ($item->nama_mobil ?? $item->nama_barang) . ' (' . ($denganSupir ? 'Dengan Supir' : 'Lepas Kunci') . ') dari ' . Auth::user()->name,
                'is_read' => false,
            ]);

            // Notifikasi ke pemesan
            \App\Services\NotificationService::notifyOrderCreated('mobil', $booking, ($item->nama_mobil ?? $item->nama_barang));

            if ($request->wantsJson() || $request->ajax()) {
                $response = [
                    'success' => true,
                    'message' => 'Pemesanan transportasi berhasil dibuat! Menunggu konfirmasi admin.',
                    'booking_id' => $booking->id,
                    'receipt_id' => $booking->id,
                    'receipt_number' => $booking->order_number,
                ];

                return response()->json($response);
            }

            return redirect()->route('user.activity')
                ->with('success', 'Pemesanan transportasi berhasil dibuat! Menunggu konfirmasi admin.')
                ->with('show_receipt', $booking->id);
        });
    }
}
