<?php

namespace App\Http\Controllers\Admin;

use App\Models\RentalBooking;
use App\Models\GasOrder;
use App\Models\Gas;
use App\Models\Barang;
use App\Models\MobilBooking;
use App\Models\FasilitasUmumBooking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\ActivityLog;
use App\Services\NotificationService;

class RequestController extends Controller
{
    /**
     * Jenis permintaan -> kunci izin unit staf.
     * Nilai $type datang dari route {type} di admin.aktivitas.permintaan-pengajuan.*
     */
    private const IZIN_PER_TIPE = [
        'rental'    => 'sewa_alat',
        'gas'       => 'gas',
        'mobil'     => 'sewa_mobil',
        'fasilitas' => 'fasilitas_umum',
    ];

    /**
     * Jenis permintaan -> [model, nama relasi yang memuat region_id].
     * Nama relasinya harus sama persis dengan yang dipakai index(), supaya
     * yang boleh DIPROSES tidak pernah lebih luas dari yang boleh DILIHAT.
     */
    private const WILAYAH_PER_TIPE = [
        'rental'    => [RentalBooking::class, 'barang'],
        'gas'       => [GasOrder::class, 'gas'],
        'mobil'     => [MobilBooking::class, 'mobil'],
        'fasilitas' => [FasilitasUmumBooking::class, 'fasilitas'],
    ];

    /**
     * Penjaga untuk aksi yang mengubah data: setujui, tolak, ubah status.
     *
     * Menggantikan `abort_unless($user->role === 'admin')` yang dulu mengunci
     * ketiganya ke satu role saja — kepala desa dan camat pun ikut kena 403 di
     * dashboard mereka sendiri, dan staf unit hanya bisa menonton pesanan
     * menumpuk tanpa bisa memprosesnya.
     *
     * Dua hal diperiksa, dan keduanya wajib:
     *
     * 1. IZIN UNIT — hasUnitPermission() otomatis true untuk admin kabupaten,
     *    camat, dan kepala desa; untuk staf diperiksa dari centang izinnya.
     *    Jadi staf gas tidak bisa memproses pesanan sewa alat.
     *
     * 2. KEPEMILIKAN WILAYAH — WAJIB ada sekarang. Dulu hanya admin kabupaten
     *    yang bisa bertindak sehingga lintas wilayah bukan masalah. Begitu
     *    kepala desa dan staf ikut bisa, tanpa pemeriksaan ini staf Desa A
     *    dapat menyetujui pesanan Desa B cukup dengan mengganti id di URL.
     */
    private function pastikanBolehMenangani(string $type, $id): void
    {
        $user = auth()->user();

        $izin = self::IZIN_PER_TIPE[$type] ?? null;
        abort_if($izin === null, 404, 'Jenis permintaan tidak dikenal.');

        abort_unless(
            $user && $user->isAdmin() && $user->hasUnitPermission($izin),
            403,
            'Anda tidak memiliki izin untuk memproses permintaan unit ini.'
        );

        [$model, $relasi] = self::WILAYAH_PER_TIPE[$type];

        $milikWilayahIni = $this->applyRegionFilter($model::withTrashed(), $relasi, true)
            ->whereKey($id)
            ->exists();

        abort_unless($milikWilayahIni, 404, 'Permintaan tidak ditemukan di wilayah Anda.');
    }

    public function index(Request $request)
    {
        // Ambil parameter filter
        $status = $request->get('status', 'all');
        $request->validate(['category' => 'sometimes|in:all,latest,rental,gas,mobil,fasilitas']);
        $category = $request->get('category', 'all');

        $user = auth()->user();
        $isStaff = $user->isStaff();
        
        $canViewRental = !$isStaff || $user->hasUnitPermission('sewa_alat');
        $canViewGas = !$isStaff || $user->hasUnitPermission('gas');
        $canViewMobil = !$isStaff || $user->hasUnitPermission('sewa_mobil');
        $canViewFasilitas = !$isStaff || $user->hasUnitPermission('fasilitas_umum');

        // Buat query untuk pemesanan penyewaan (Include deleted for history)
        $rentalQuery = $this->applyRegionFilter(RentalBooking::withTrashed(), 'barang', true)->with(['user', 'barang']);
        if ($status !== 'all') {
            if ($status === 'cancellation_pending') {
                $rentalQuery->where('cancellation_status', 'pending');
            } elseif ($status === 'in_process') {
                $rentalQuery->whereIn('status', ['confirmed', 'approved', 'being_prepared', 'in_delivery', 'arrived']);
            } elseif ($status === 'completed') {
                $rentalQuery->whereIn('status', ['completed', 'resolved', 'returned']);
            } elseif ($status === 'rejected') {
                $rentalQuery->whereIn('status', ['cancelled', 'rejected']);
            } else {
                $rentalQuery->where('status', $status);
            }
        }

        // Buat query untuk pesanan gas (Include deleted for history)
        $gasQuery = $this->applyRegionFilter(GasOrder::withTrashed(), 'gas', true)->with('user');
        if ($status !== 'all') {
            if ($status === 'cancellation_pending') {
                $gasQuery->where('cancellation_status', 'pending');
            } elseif ($status === 'in_process') {
                $gasQuery->whereIn('status', ['confirmed', 'approved', 'being_prepared', 'in_delivery', 'arrived']);
            } elseif ($status === 'completed') {
                $gasQuery->whereIn('status', ['completed', 'resolved']);
            } elseif ($status === 'rejected') {
                $gasQuery->whereIn('status', ['cancelled', 'rejected']);
            } else {
                $gasQuery->where('status', $status);
            }
        }

        // Buat query untuk mobil
        $mobilQuery = $this->applyRegionFilter(MobilBooking::withTrashed(), 'mobil', true)->with(['user', 'mobil']);
        if ($status !== 'all') {
            if ($status === 'cancellation_pending') {
                $mobilQuery->where('cancellation_status', 'pending');
            } elseif ($status === 'in_process') {
                $mobilQuery->whereIn('status', ['confirmed', 'approved', 'process', 'delivering', 'arrived']);
            } elseif ($status === 'completed') {
                $mobilQuery->whereIn('status', ['completed', 'resolved']);
            } elseif ($status === 'rejected') {
                $mobilQuery->whereIn('status', ['cancelled', 'rejected']);
            } else {
                $mobilQuery->where('status', $status);
            }
        }

        // Buat query untuk fasilitas umum
        $fasilitasQuery = $this->applyRegionFilter(FasilitasUmumBooking::withTrashed(), 'fasilitas', true)->with(['user', 'fasilitas']);
        if ($status !== 'all') {
            if ($status === 'cancellation_pending') {
                $fasilitasQuery->where('cancellation_status', 'pending');
            } elseif ($status === 'in_process') {
                $fasilitasQuery->whereIn('status', ['confirmed', 'approved', 'ongoing', 'delivering', 'arrived']);
            } elseif ($status === 'completed') {
                $fasilitasQuery->whereIn('status', ['completed', 'resolved']);
            } elseif ($status === 'rejected') {
                $fasilitasQuery->whereIn('status', ['cancelled', 'rejected']);
            } else {
                $fasilitasQuery->where('status', $status);
            }
        }


        // Apply staff permission filters
        if (!$canViewRental) $rentalQuery->whereRaw('1 = 0');
        if (!$canViewGas) $gasQuery->whereRaw('1 = 0');
        if (!$canViewMobil) $mobilQuery->whereRaw('1 = 0');
        if (!$canViewFasilitas) $fasilitasQuery->whereRaw('1 = 0');

        // Urutan prioritas status:
        // 1. Menunggu / Proses (pending, confirmed, approved, process, delivering, dll)
        // 2. Lainnya
        // 3. Selesai (completed, resolved, returned)
        // 4. Batal/Ditolak (cancelled, rejected)
        // Setelah diurutkan berdasarkan status, urutkan berdasarkan waktu terbaru (created_at DESC)
        $statusOrder = "
            CASE 
                WHEN status IN ('pending', 'confirmed', 'approved', 'process', 'delivering', 'arrived', 'ongoing', 'being_prepared', 'in_delivery') THEN 1
                WHEN status IN ('completed', 'resolved', 'returned') THEN 3
                WHEN status IN ('cancelled', 'rejected') THEN 4
                ELSE 2
            END ASC, created_at DESC
        ";

        // Ambil hasil berdasarkan filter kategori
        if ($category === 'rental') {
            $rentalRequests = $rentalQuery->orderByRaw($statusOrder)->get();
            $gasOrders = collect();
            $mobilRequests = collect();
            $fasilitasRequests = collect();
        } elseif ($category === 'gas') {
            $rentalRequests = collect();
            $gasOrders = $gasQuery->orderByRaw($statusOrder)->get();
            $mobilRequests = collect();
            $fasilitasRequests = collect();
        } elseif ($category === 'mobil') {
            $rentalRequests = collect();
            $gasOrders = collect();
            $mobilRequests = $mobilQuery->orderByRaw($statusOrder)->get();
            $fasilitasRequests = collect();
        } elseif ($category === 'fasilitas') {
            $rentalRequests = collect();
            $gasOrders = collect();
            $mobilRequests = collect();
            $fasilitasRequests = $fasilitasQuery->orderByRaw($statusOrder)->get();
        } elseif ($category === 'latest') {
            // Filter terbaru (7 hari terakhir)
            $rentalRequests = $rentalQuery->where('created_at', '>=', now()->subDays(7))->orderByRaw($statusOrder)->get();
            $gasOrders = $gasQuery->where('created_at', '>=', now()->subDays(7))->orderByRaw($statusOrder)->get();
            $mobilRequests = $mobilQuery->where('created_at', '>=', now()->subDays(7))->orderByRaw($statusOrder)->get();
            $fasilitasRequests = $fasilitasQuery->where('created_at', '>=', now()->subDays(7))->orderByRaw($statusOrder)->get();
        } else {
            $rentalRequests = $rentalQuery->orderByRaw($statusOrder)->get();
            $gasOrders = $gasQuery->orderByRaw($statusOrder)->get();
            $mobilRequests = $mobilQuery->orderByRaw($statusOrder)->get();
            $fasilitasRequests = $fasilitasQuery->orderByRaw($statusOrder)->get();
        }

        // Helper untuk stats agar filter wilayah selalu diterapkan
        $qRental = clone $rentalQuery; $qRental->getQuery()->orders = null;
        $qGas = clone $gasQuery; $qGas->getQuery()->orders = null;
        $qMobil = clone $mobilQuery; $qMobil->getQuery()->orders = null;
        $qFasilitas = clone $fasilitasQuery; $qFasilitas->getQuery()->orders = null;

        $baseRT = $this->applyRegionFilter(RentalBooking::withTrashed(), 'barang', true);
        $baseGT = $this->applyRegionFilter(GasOrder::withTrashed(), 'gas', true);
        $baseMT = $this->applyRegionFilter(MobilBooking::withTrashed(), 'mobil', true);
        $baseFT = $this->applyRegionFilter(FasilitasUmumBooking::withTrashed(), 'fasilitas', true);

        foreach ([[$baseRT, $canViewRental], [$baseGT, $canViewGas], [$baseMT, $canViewMobil], [$baseFT, $canViewFasilitas]] as [$query, $allowed]) {
            if (!$allowed) $query->whereRaw('1 = 0');
        }

        // Hitung statistik (Include deleted for history functionality)
        $stats = [
            'total' => $baseRT->clone()->count() + $baseGT->clone()->count() + $baseMT->clone()->count() + $baseFT->clone()->count(),
            'pending' => $baseRT->clone()->where('status', 'pending')->count() + $baseGT->clone()->where('status', 'pending')->count() + $baseMT->clone()->where('status', 'pending')->count() + $baseFT->clone()->where('status', 'pending')->count(),
            'approved' => $baseRT->clone()->where('status', 'approved')->count() + $baseGT->clone()->where('status', 'approved')->count() + $baseMT->clone()->where('status', 'approved')->count() + $baseFT->clone()->where('status', 'approved')->count(),
            'rejected' => $baseRT->clone()->whereIn('status', ['cancelled', 'rejected'])->count() + $baseGT->clone()->whereIn('status', ['cancelled', 'rejected'])->count() + $baseMT->clone()->whereIn('status', ['cancelled', 'rejected'])->count() + $baseFT->clone()->whereIn('status', ['cancelled', 'rejected'])->count(),
            'cancellation_pending' => $baseRT->clone()->where('cancellation_status', 'pending')->count() + $baseGT->clone()->where('cancellation_status', 'pending')->count() + $baseMT->clone()->where('cancellation_status', 'pending')->count() + $baseFT->clone()->where('cancellation_status', 'pending')->count(),
            'rental_total' => $baseRT->clone()->count(),
            'gas_total' => $baseGT->clone()->count(),
            'mobil_total' => $baseMT->clone()->count(),
            'fasilitas_total' => $baseFT->clone()->count(),
            'active_rental_count' => $baseRT->clone()->whereIn('status', ['confirmed', 'being_prepared', 'in_delivery', 'arrived'])->sum('quantity'),
        ];

        // Hitung notifikasi detail
        $notificationCounts = [
            'rental' => [
                'pending' => $baseRT->clone()->where('status', 'pending')->count(),
                'cancellation' => $baseRT->clone()->where('cancellation_status', 'pending')->count(),
                'total' => $baseRT->clone()->where(function($q) { $q->where('status', 'pending')->orWhere('cancellation_status', 'pending'); })->count()
            ],
            'gas' => [
                'pending' => $baseGT->clone()->where('status', 'pending')->count(),
                'cancellation' => $baseGT->clone()->where('cancellation_status', 'pending')->count(),
                'total' => $baseGT->clone()->where(function($q) { $q->where('status', 'pending')->orWhere('cancellation_status', 'pending'); })->count()
            ],
            'mobil' => [
                'pending' => $baseMT->clone()->where('status', 'pending')->count(),
                'cancellation' => $baseMT->clone()->where('cancellation_status', 'pending')->count(),
                'total' => $baseMT->clone()->where(function($q) { $q->where('status', 'pending')->orWhere('cancellation_status', 'pending'); })->count()
            ],
            'fasilitas' => [
                'pending' => $baseFT->clone()->where('status', 'pending')->count(),
                'cancellation' => $baseFT->clone()->where('cancellation_status', 'pending')->count(),
                'total' => $baseFT->clone()->where(function($q) { $q->where('status', 'pending')->orWhere('cancellation_status', 'pending'); })->count()
            ]
        ];

        $activeServices = $this->getActivatedServices();

        if ($request->ajax()) {
            return response()
                ->view('admin.aktivitas.partials.requests_content', compact('rentalRequests', 'gasOrders', 'mobilRequests', 'fasilitasRequests', 'stats', 'status', 'category', 'notificationCounts', 'activeServices'))
                ->withHeaders([
                    'Cache-Control' => 'no-cache, no-store, must-revalidate',
                    'Pragma' => 'no-cache',
                    'Expires' => '0',
                ]);
        }

        return response()
            ->view('admin.aktivitas.requests', compact('rentalRequests', 'gasOrders', 'mobilRequests', 'fasilitasRequests', 'stats', 'status', 'category', 'notificationCounts', 'activeServices'))
            ->withHeaders([
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
    }

    public function getCounts()
    {
        $counts = [];
        foreach (self::WILAYAH_PER_TIPE as $type => [$model, $relation]) {
            $query = $this->applyRegionFilter($model::query(), $relation, true);
            if (!auth()->user()->hasUnitPermission(self::IZIN_PER_TIPE[$type])) $query->whereRaw('1 = 0');
            $counts[$type] = [
                'pending' => (clone $query)->where('status', 'pending')->count(),
                'cancellation' => (clone $query)->where('cancellation_status', 'pending')->count(),
                'total' => (clone $query)->where(fn ($q) => $q->where('status', 'pending')->orWhere('cancellation_status', 'pending'))->count(),
            ];
        }

        return response()->json($counts);
    }

    public function show($id, $type)
    {
        // Aturannya sama dengan memproses: yang boleh dibuka detailnya hanya
        // unit yang dipegang dan pesanan dari wilayah sendiri. Tanpa ini,
        // findOrFail() polos membocorkan nama, alamat, dan telepon warga
        // lintas desa hanya dengan mengganti id di URL.
        $this->pastikanBolehMenangani($type, $id);

        if ($type === 'rental') {
            $request = RentalBooking::withTrashed()->with(['user', 'barang', 'walletEntries'])->findOrFail($id);
        } elseif ($type === 'mobil') {
            $request = MobilBooking::withTrashed()->with(['user', 'mobil', 'walletEntries'])->findOrFail($id);
        } elseif ($type === 'fasilitas') {
            $request = FasilitasUmumBooking::withTrashed()->with(['user', 'fasilitas', 'walletEntries'])->findOrFail($id);
        } else {
            $request = GasOrder::withTrashed()->with(['user', 'gas', 'walletEntries'])->findOrFail($id);
        }

        return view('admin.aktivitas.request-detail', compact('request', 'type'));
    }

    public function approve(Request $request, $id, $type)
    {
        if ($type === 'rental') return app(\App\Services\RentalOrderActions::class)->admin($request, (int) $id, 'confirmed');
        if ($type === 'gas') return app(\App\Services\GasOrderActions::class)->admin($request, (int) $id, 'confirmed');

        $this->pastikanBolehMenangani($type, $id);

        $notificationService = new NotificationService();

        try {
            DB::beginTransaction();

            if ($type === 'rental') {
                $model = RentalBooking::with('barang')->lockForUpdate()->findOrFail($id);
                
                // Periksa apakah sudah disetujui
                if ($model->status !== 'pending') {
                    throw new \Exception("Permintaan sudah diproses sebelumnya.");
                }

                // Ambil barang dan validasi stok dengan PESSIMISTIC LOCK (mencegah race condition)
                $barang = \App\Models\Barang::where('id', $model->barang_id)->lockForUpdate()->firstOrFail();
                $quantity = $model->quantity;

                if (!$barang->hasStock($quantity)) {
                    // Kirim notifikasi tentang stok tidak mencukupi
                    $notificationService->notifyStockInsufficient($model, 'rental', $barang->stok, $quantity);
                    
                    throw new \Exception("Stok tidak mencukupi. Tersedia: {$barang->stok}, diminta: {$quantity}");
                }

                // Kurangi stok
                $barang->decreaseStock($quantity);

                // Periksa apakah stok rendah setelah pengurangan
                if ($barang->stok < 5) {
                    $notificationService->notifyLowStock($barang, 'barang', $barang->stok);
                }

                // Periksa apakah stok habis
                if ($barang->stok == 0) {
                    $notificationService->notifyStockDepleted($barang, 'barang');
                }

                // Perbarui status pemesanan
                $newStatus = 'confirmed';
                $updateData = [
                    'status' => $newStatus,
                    'confirmed_at' => now()
                ];
                
                // Generate order number if not exists
                if (!$model->order_number) {
                    $updateData['order_number'] = \App\Models\RentalBooking::generateOrderNumber();
                }
                
                $model->update($updateData);

            } elseif ($type === 'mobil') {
                $model = MobilBooking::with('mobil')->lockForUpdate()->findOrFail($id);
                abort_if($model->cancellation_status === 'pending', 409, 'Tanggapi permintaan pembatalan terlebih dahulu.');
                abort_unless($model->status === 'pending', 409, 'Permintaan sudah diproses sebelumnya.');
                if ($model->subtotalAmount() > 0 && strtolower((string) $model->payment_method) !== 'tunai') {
                    abort_unless($model->paymentReceived(), 409, 'Periksa dan konfirmasi pembayaran warga terlebih dahulu sebelum menyetujui pesanan.');
                }

                // PESSIMISTIC LOCK
                $mobil = \App\Models\Mobil::where('id', $model->mobil_id)->lockForUpdate()->firstOrFail();
                abort_unless($mobil->status === 'tersedia', 409, 'Mobil sedang tidak tersedia.');
                
                $mobil->update(['status' => 'disewa']);

                $newStatus = 'confirmed';
                $updateData = ['status' => $newStatus, 'confirmed_at' => now()];
                $model->update($updateData);

            } elseif ($type === 'fasilitas') {
                $model = FasilitasUmumBooking::with('fasilitas')->lockForUpdate()->findOrFail($id);
                abort_if($model->cancellation_status === 'pending', 409, 'Tanggapi permintaan pembatalan terlebih dahulu.');
                abort_unless($model->status === 'pending', 409, 'Permintaan sudah diproses sebelumnya.');
                if ($model->subtotalAmount() > 0 && strtolower((string) $model->payment_method) !== 'tunai') {
                    abort_unless($model->paymentReceived(), 409, 'Periksa dan konfirmasi pembayaran warga terlebih dahulu sebelum menyetujui pesanan.');
                }

                // PESSIMISTIC LOCK
                $fasilitas = \App\Models\FasilitasUmum::where('id', $model->fasilitas_id)->lockForUpdate()->firstOrFail();
                abort_if($model->quantity < 1 || $fasilitas->status !== 'tersedia' || $fasilitas->stok < $model->quantity, 409, 'Fasilitas sedang tidak tersedia.');
                
                $fasilitas->decrement('stok', $model->quantity);
                if ($fasilitas->stok == 0) {
                    $fasilitas->update(['status' => 'disewa']);
                }

                $newStatus = 'confirmed';
                $updateData = ['status' => $newStatus, 'confirmed_at' => now()];
                $model->update($updateData);

            } else {
                $model = GasOrder::lockForUpdate()->findOrFail($id);
                
                // Periksa apakah sudah disetujui
                if ($model->status !== 'pending') {
                    throw new \Exception("Permintaan sudah diproses sebelumnya.");
                }

                // Ambil gas dan validasi stok dengan PESSIMISTIC LOCK
                $gas = \App\Models\Gas::where('id', $model->gas_id)->lockForUpdate()->firstOrFail();
                $quantity = $model->quantity;

                if (!$gas->hasStock($quantity)) {
                    // Send notifications about insufficient stock
                    $notificationService->notifyStockInsufficient($model, 'gas', $gas->stok, $quantity);
                    
                    throw new \Exception("Stok tidak mencukupi. Tersedia: {$gas->stok}, diminta: {$quantity}");
                }

                // Kurangi stok (PERMANEN untuk gas)
                $gas->decreaseStock($quantity);

                // Check if stock is low after decrease
                if ($gas->stok < 5) {
                    $notificationService->notifyLowStock($gas, 'gas', $gas->stok);
                }

                // Check if stock is depleted
                if ($gas->stok == 0) {
                    $notificationService->notifyStockDepleted($gas, 'gas');
                }

                // Perbarui status pesanan
                $newStatus = 'confirmed';
                $updateData = [
                    'status' => $newStatus,
                    'confirmed_at' => now()
                ];
                
                // Buat nomor pesanan jika belum ada
                if (!$model->order_number) {
                    $updateData['order_number'] = GasOrder::generateOrderNumber();
                }

                $model->update($updateData);
            }

            // Kirim notifikasi persetujuan berhasil ke pengguna
            $notificationService->notifyOrderApproved($model, $type);

            // Audit log for approval
            ActivityLog::create([
                'action' => 'approve_request',
                'description' => "Admin approved {$type} request #{$id}",
                'user_id' => auth()->id(),
                'ip_address' => $request->ip(),
            ]);

            DB::commit();

            $message = "Permintaan {$type} berhasil disetujui dan stok telah diperbarui.";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'status' => $newStatus
                ]);
            }

            session()->flash('success', $message);
            return redirect()->back();

        } catch (\Exception $e) {
            DB::rollBack();

            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            \Illuminate\Support\Facades\Log::error('Persetujuan pesanan gagal', ['exception'=>$e]);
            $errorMessage = 'Pesanan belum dapat disetujui. Silakan coba lagi atau hubungi pengelola.';

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $errorMessage
                ], 400);
            }

            session()->flash('error', $errorMessage);
            return redirect()->back();
        }
    }

    public function reject(Request $request, $id, $type)
    {
        if ($type === 'rental') return app(\App\Services\RentalOrderActions::class)->admin($request, (int) $id, 'reject');
        if ($type === 'gas') return app(\App\Services\GasOrderActions::class)->admin($request, (int) $id, 'reject');

        $this->pastikanBolehMenangani($type, $id);

        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        return DB::transaction(function () use ($request, $id, $type) {
            [$modelClass] = self::WILAYAH_PER_TIPE[$type];
            $locked = $modelClass::lockForUpdate()->findOrFail($id);
            abort_unless($locked->status === 'pending', 409, 'Hanya permintaan pending yang dapat ditolak.');
            $notificationService = new NotificationService();

            if ($type === 'rental') {
                $model = $locked;
                // RentalBooking menggunakan ENUM Ketat: pending, confirmed, in_progress, completed, cancelled
                // Kami menggunakan 'cancelled' untuk mewakili Penolakan oleh Admin, dan menjelaskan dalam catatan
                $newStatus = 'cancelled';
                $model->update([
                    'status' => $newStatus,
                    'admin_notes' => "Ditolak: " . $request->reason,
                    'cancellation_reason' => "Ditolak Admin: " . $request->reason,
                    // Pastikan cancellation_status tidak 'pending' untuk menghindari kebingungan
                    'cancellation_status' => null
                ]);
            } elseif ($type === 'mobil') {
                $model = $locked;
                $newStatus = 'rejected';
                $model->update([
                    'status' => $newStatus,
                    'admin_notes' => "Ditolak: " . $request->reason,
                    'cancellation_reason' => "Ditolak Admin: " . $request->reason,
                    'cancellation_status' => null
                ]);
            } elseif ($type === 'fasilitas') {
                $model = $locked;
                $newStatus = 'rejected';
                $model->update([
                    'status' => $newStatus,
                    'admin_notes' => "Ditolak: " . $request->reason,
                    'cancellation_reason' => "Ditolak Admin: " . $request->reason,
                    'cancellation_status' => null
                ]);
            } else {
                $model = $locked;
                // GasOrder menggunakan status string, kemungkinan mendukung 'rejected'
                $newStatus = 'rejected';
                $model->update([
                    'status' => $newStatus,
                    'rejection_reason' => $request->reason,
                    'handled_by' => auth()->id()
                ]);
            }

            // Batalkan pemasukannya DAN kembalikan uangnya ke dompet warga bila
            // pesanan ini sudah terbayar. Dulu di sini hanya ditandai 'rejected' —
            // uangnya lenyap dari saldo wilayah tanpa pernah menjadi milik siapa pun,
                        // padahal pembayarannya langsung ke rekening wilayah.
            $walletRefType = $type === 'gas' ? 'gas' : $type;
            \App\Models\WalletTransaction::batalkanDanRefund(
                $walletRefType,
                $model->id,
                'Pesanan ditolak admin: ' . $request->reason
            );

            // Otomatis bebaskan Supir jika order ditolak
            if (in_array($type, ['mobil', 'fasilitas']) && isset($model->assigned_supir_id)) {
                \App\Services\ServiceAssignment::release($model);
            }

            // Kirim notifikasi penolakan ke pengguna
            $notificationService->notifyOrderRejected($model, $request->reason, $type);

            // Audit log for rejection
            ActivityLog::create([
                'action' => 'reject_request',
                'description' => "Admin rejected {$type} request #{$id}. Reason: {$request->reason}",
                'user_id' => auth()->id(),
                'ip_address' => $request->ip(),
            ]);

            $message = "Permintaan {$type} ditolak dengan alasan: {$request->reason}";

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'status' => $newStatus
                ]);
            }

            session()->flash('warning', $message);
            return redirect()->back();
        });
    }

    /**
     * Pembatalan langsung oleh Admin/Pengelola untuk pesanan yang sudah terlanjur
     * diterima/dipersiapkan (sebelum dikirim atau diserahkan), misal karena stok
     * terlanjur terpakai secara offline/manual.
     */
    public function cancelByAdmin(Request $request, $id, $type)
    {
        if ($type === 'rental') {
            return app(\App\Services\RentalOrderActions::class)->admin($request, (int) $id, 'admin_cancel');
        }
        if ($type === 'gas') {
            return app(\App\Services\GasOrderActions::class)->admin($request, (int) $id, 'admin_cancel');
        }

        $this->pastikanBolehMenangani($type, $id);

        $request->validate([
            'reason' => 'required|string|min:5|max:500',
        ], [
            'reason.required' => 'Alasan pembatalan wajib diisi agar jelas bagi pemesan.',
            'reason.min' => 'Alasan pembatalan minimal 5 karakter.',
        ]);

        return DB::transaction(function () use ($request, $id, $type) {
            [$modelClass] = self::WILAYAH_PER_TIPE[$type];
            $locked = $modelClass::lockForUpdate()->findOrFail($id);

            abort_if($locked->cancellation_status === 'pending', 409, 'Pemesan sudah mengajukan pembatalan. Gunakan tombol Setujui Pembatalan.');
            abort_unless(
                in_array($locked->status, ['confirmed', 'approved', 'being_prepared', 'process'], true),
                409,
                'Pembatalan oleh admin hanya dapat dilakukan pada pesanan yang sudah diterima namun belum dikirim atau diserahkan.'
            );

            $hadVerifiedManualPayment = \App\Models\WalletTransaction::where('reference_type', $type)
                ->where('reference_id', $locked->id)
                ->where('status', 'verified')
                ->where('source', 'manual')
                ->exists();

            // Kembalikan ketersediaan aset / stok unit & bebaskan supir jika ditugaskan
            if ($type === 'mobil' && $locked->mobil) {
                $locked->mobil->update(['status' => 'tersedia']);
            } elseif ($type === 'fasilitas' && $locked->fasilitas) {
                $locked->fasilitas->increment('stok', max(1, (int) ($locked->quantity ?? 1)));
                $locked->fasilitas->update(['status' => 'tersedia']);
            }

            if (in_array($type, ['mobil', 'fasilitas'], true) && $locked->assigned_supir_id) {
                \App\Services\ServiceAssignment::release($locked);
            }

            $locked->update([
                'status' => 'cancelled',
                'admin_notes' => 'Dibatalkan pengelola: '.$request->reason,
                'cancellation_reason' => 'Dibatalkan pengelola: '.$request->reason,
                'admin_cancellation_response' => $request->reason,
                'cancellation_status' => null,
            ]);

            \App\Models\WalletTransaction::batalkanDanRefund(
                $type,
                $locked->id,
                'Dibatalkan pengelola: '.$request->reason
            );

            $orderCode = $locked->order_number ?? ('#'.$locked->id);
            Notification::create([
                'title' => 'Pesanan Dibatalkan Pengelola',
                'message' => 'Pesanan '.$orderCode.' dibatalkan oleh pengelola desa dengan alasan: '.$request->reason
                    .($hadVerifiedManualPayment ? '. Pembayaran Anda otomatis masuk antrean pengembalian dana.' : '.'),
                'type' => 'status_berubah',
                'user_id' => $locked->user_id,
                'link' => \App\Services\NotificationService::orderLink($locked, $type),
                'admin_id' => auth()->id(),
                'is_read' => false,
            ]);

            ActivityLog::create([
                'action' => 'admin_cancel_request',
                'description' => "Admin cancelled confirmed {$type} request #{$id}. Reason: {$request->reason}",
                'user_id' => auth()->id(),
                'ip_address' => $request->ip(),
            ]);

            $message = $hadVerifiedManualPayment
                ? 'Pesanan dibatalkan, ketersediaan unit dikembalikan, dan dana lunas otomatis masuk antrean Pengembalian Dana.'
                : 'Pesanan dibatalkan dan ketersediaan unit telah dikembalikan.';

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => $message,
                    'status' => 'cancelled',
                    'refund_pending' => $hadVerifiedManualPayment,
                    'refund_url' => $hadVerifiedManualPayment ? route('admin.refunds.index') : null,
                ]);
            }

            session()->flash('warning', $message);
            return redirect()->back();
        });
    }

    public function updateStatus(Request $request, $type, $id)
    {
        if ($type === 'rental') {
            $request->validate(['status'=>'required|string']);
            return app(\App\Services\RentalOrderActions::class)->admin($request, (int) $id, $request->input('status'));
        }
        if ($type === 'gas') return app(\App\Services\GasOrderActions::class)->admin($request, (int) $id, (string) $request->status);

        $this->pastikanBolehMenangani($type, $id);

        $request->validate([
            'status' => 'required|string|in:confirmed,being_prepared,in_delivery,arrived,completed,approved',
            'assigned_supir_id' => 'nullable|exists:supirs,id',
        ]);

        if (in_array($request->status, ['confirmed', 'approved'], true)) {
            return $this->approve($request, $id, $type);
        }
        $notificationService = new NotificationService();

        if ($type === 'rental') {
            $order = \App\Models\RentalBooking::with('barang')->findOrFail($id);
        } elseif ($type === 'mobil') {
            $order = MobilBooking::findOrFail($id);
        } elseif ($type === 'fasilitas') {
            $order = FasilitasUmumBooking::findOrFail($id);
        } else {
            $order = GasOrder::findOrFail($id);
        }

        $oldStatus = $order->status;
        $newStatus = $request->status;

        // Catat siapa yang memproses
        $order->handled_by = auth()->id();

        try {
            DB::beginTransaction();
            $order = $order->newQuery()->lockForUpdate()->findOrFail($id);
            $oldStatus = $order->status;
            if (in_array($oldStatus, ['pending', 'completed', 'returned', 'cancelled', 'rejected'], true)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Status pesanan tidak dapat diubah dari keadaan ini.'], 409);
            }
            abort_if($order->cancellation_status === 'pending', 409, 'Tanggapi permintaan pembatalan terlebih dahulu.');
            $progress = ['confirmed'=>1, 'approved'=>1, 'being_prepared'=>2, 'process'=>2, 'in_delivery'=>3, 'delivering'=>3, 'arrived'=>4, 'ongoing'=>4, 'completed'=>5];
            abort_unless(isset($progress[$oldStatus]) && $progress[$newStatus] >= $progress[$oldStatus], 409, 'Status pesanan tidak dapat dimundurkan.');
            if ($newStatus === $oldStatus && (!$request->filled('assigned_supir_id') || (int)$request->assigned_supir_id === (int)$order->assigned_supir_id)) {
                DB::commit();
                return $request->expectsJson() ? response()->json(['success'=>true, 'message'=>'Status sudah tersimpan.']) : back()->with('success', 'Status sudah tersimpan.');
            }
            $order->handled_by = auth()->id();

            // Buat stempel waktu otomatis berdasarkan status
            switch ($newStatus) {
                case 'confirmed':
                    if (!$order->confirmed_at) {
                        $order->confirmed_at = now();
                    }
                    // Buat nomor pesanan jika belum ada
                    if (!$order->order_number) {
                        $order->order_number = $type === 'rental' 
                            ? \App\Models\RentalBooking::generateOrderNumber()
                            : GasOrder::generateOrderNumber();
                    }
                    break;
                case 'being_prepared':
                    // Tidak ada kolom khusus, hanya pembaruan status
                    break;
                case 'in_delivery':
                    if ($type === 'mobil' && !$order->delivery_time) {
                        $order->delivery_time = now();
                    }
                    break;
                case 'arrived':
                    // Validasi bukti pengiriman harus ada jika status diubah ke arrived
                    // Kecuali jika metode pengiriman adalah jemput sendiri/diambil
                    
                    // Kita cek metode pengiriman
                    $isDelivery = false;
                    if ($type === 'rental') {
                        $isDelivery = $order->delivery_method == 'antar';
                    } else {
                        // Untuk gas, biasanya diantar, tapi check logic
                        $isDelivery = true; // Asumsi default gas diantar, sesuaikan jika ada field delivery_method di GasOrder
                        if (isset($order->delivery_method) && $order->delivery_method == 'jemput') {
                            $isDelivery = false;
                        }
                    }

                    if ($isDelivery && !$order->delivery_proof_image && !$request->hasFile('delivery_proof') && $oldStatus != 'arrived') {
                         // Jika ingin strict, uncomment baris ini. 
                         // Tapi karena kita handled upload terpisah, kita biarkan saja, tapi idealnya update ke arrived dilakukan via upload.
                         // throw new \Exception("Bukti pengiriman wajib diupload sebelum mengubah status ke Tiba.");
                    }

                    if ($type === 'mobil' && !$order->arrival_time) {
                        $order->arrival_time = now();
                    }
                    break;
                case 'completed':
                    if (!$order->completion_time) {
                        $order->completion_time = now();
                    }

                    if ((float)$order->total_amount > 0) {
                        $paidRows = \App\Models\WalletTransaction::where('reference_type',$type)->where('reference_id',$order->id)->lockForUpdate()->get();
                        abort_unless($paidRows->isNotEmpty() && $paidRows->every(fn($r)=>$r->status==='verified' && (int)$r->region_id===(int)auth()->user()->region_id)
                            && abs((float)$paidRows->sum('amount')-(float)$order->total_amount)<0.005,409,'Konfirmasi pembayaran diterima sebelum menyelesaikan layanan.');
                    }

                    // FIX: Return stock when admin marks rental as completed
                    if ($type === 'rental' && $oldStatus !== 'completed') {
                        // Ensure barang is loaded
                        if (!$order->relationLoaded('barang')) {
                            $order->load('barang');
                        }
                        
                        if ($order->barang) {
                            $order->barang->increment('stok', $order->quantity);
                            
                            // Check if stock is still low even after return (rare but possible)
                            if ($order->barang->stok < 5 && $order->barang->stok > 0) {
                                $notificationService->notifyLowStock($order->barang, 'barang', $order->barang->stok);
                            }
                        }
                    } elseif ($type === 'mobil' && $oldStatus !== 'completed') {
                        if (!$order->relationLoaded('mobil')) $order->load('mobil');
                        if ($order->mobil) {
                            $order->mobil->update(['status' => 'tersedia']);
                        }
                    } elseif ($type === 'fasilitas' && $oldStatus !== 'completed') {
                        if (!$order->relationLoaded('fasilitas')) $order->load('fasilitas');
                        if ($order->fasilitas) {
                            $order->fasilitas->increment('stok', $order->quantity);
                            $order->fasilitas->update(['status' => 'tersedia']);
                        }
                    }
                    
                    // Otomatis bebaskan Supir (kembali Tersedia) saat pesanan selesai
                    if (in_array($type, ['mobil', 'fasilitas']) && $order->assigned_supir_id && $oldStatus !== 'completed') {
                        \App\Services\ServiceAssignment::release($order);
                    }
                    break;
            }

            if ($request->filled('assigned_supir_id') && $newStatus !== 'completed') {
                \App\Services\ServiceAssignment::assign($order, $type, (int)$request->assigned_supir_id);
            }

            // Perbarui status utama order
            $order->status = $newStatus;
            $order->save();

            // Hanya kirim notifikasi pembaruan status tertentu jika bukan 'completed'
            // (untuk completed kita mungkin ingin menanganinya secara berbeda atau mengizinkan switch case di service untuk menanganinya)
            // Berdasarkan permintaan pengguna completed juga memiliki pesan khusus
            
            $notificationService->notifyOrderStatusUpdate($order, $newStatus);

            // Log Activity
            \App\Models\ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => 'Update Status',
                'description' => "Mengubah status pesanan #{$order->order_number} dari {$oldStatus} menjadi {$newStatus}",
                'ip_address' => $request->ip()
            ]);

            DB::commit();

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Status berhasil diperbarui',
                    'order' => $order
                ]);
            }

            return redirect()->back()->with('success', 'Status berhasil diperbarui');

        } catch (\Exception $e) {
            DB::rollBack();
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            \Illuminate\Support\Facades\Log::error('Error updating status: ' . $e->getMessage());

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Status belum tersimpan. Silakan coba lagi atau hubungi pengelola.'
                ], 500);
            }

            return redirect()->back()->with('error', 'Status belum tersimpan. Silakan coba lagi atau hubungi pengelola.');
        }
    }

    public function uploadDeliveryProof(Request $request, $type, $id)
    {
        $this->pastikanBolehMenangani($type, $id);
        abort_unless(in_array($type, ['rental', 'gas', 'mobil'], true), 404);
        $request->validate([
            'delivery_proof' => 'required|image|mimes:jpeg,png,jpg|max:5120',
        ]);

        $path = null;
        try {
            DB::beginTransaction();

            [$model] = self::WILAYAH_PER_TIPE[$type];
            $order = $model::query()->lockForUpdate()->findOrFail($id);
            if (in_array($order->status, ['pending', 'cancelled', 'rejected', 'completed', 'returned'], true)) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Pesanan belum aktif atau sudah selesai.'], 409);
            }

            if (in_array($type, ['gas', 'rental'], true)) {
                abort_unless(in_array($order->status, ['in_delivery', 'arrived'], true) && $order->delivery_method === 'antar' && $order->cancellation_status !== 'pending', 409, 'Pesanan harus dalam pengiriman dan tidak sedang dibatalkan.');
            }

            // Simpan gambar
            if ($request->hasFile('delivery_proof')) {
                // Hapus bukti lama jika ada
                $oldPath = $order->delivery_proof_image;

                $path = $request->file('delivery_proof')->store('delivery_proofs', 'public');
                
                if (!$path) {
                    throw new \Exception("Gagal menyimpan file gambar.");
                }

                $order->delivery_proof_image = $path;
                
                // Perbarui status otomatis ke arrived jika belum
                if ($order->status !== 'arrived' && $order->status !== 'completed') {
                    $order->status = 'arrived';
                    if (!$order->arrival_time) {
                        $order->arrival_time = now();
                    }
                }
                
                $order->save();

                // Kirim notifikasi ke pengguna
                Notification::create([
                    'title' => 'Bukti Pengiriman Tersedia',
                    'message' => "Bukti pengiriman untuk pesanan #{$order->order_number} telah tersedia.",
                    'type' => 'delivery_proof',
                    'user_id' => $order->user_id,
                    'link' => \App\Services\NotificationService::orderLink($order),
                    'admin_id' => auth()->id(),
                ]);
                
                // Log Activity
                \App\Models\ActivityLog::create([
                    'user_id' => auth()->id(),
                    'action' => 'Upload Proof',
                    'description' => "Upload bukti pengiriman untuk pesanan #{$order->order_number}",
                    'ip_address' => $request->ip()
                ]);

                DB::afterCommit(function () use ($oldPath) { if ($oldPath) Storage::disk('public')->delete($oldPath); });
                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => 'Bukti pengiriman berhasil diunggah',
                    'path' => $path
                ]);
            }

            throw new \Exception("Tidak ada file yang diunggah.");

        } catch (\Exception $e) {
            DB::rollBack();
            if ($path) Storage::disk('public')->delete($path);
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            \Illuminate\Support\Facades\Log::error('Upload Proof Error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Bukti pengiriman gagal disimpan. Silakan coba kembali.'
            ], 500);
        }
    }

    public function handleCancellation(Request $request, $type, $id, $action)
    {
        $this->pastikanBolehMenangani($type, $id);
        $request->validate(['admin_response' => 'nullable|string|max:2000']);
        if (!in_array($action, ['approve', 'reject'])) {
            return response()->json([
                'success' => false,
                'message' => 'Aksi tidak valid'
            ], 400);
        }

        return DB::transaction(function () use ($request, $type, $id, $action) {
            [$model] = self::WILAYAH_PER_TIPE[$type];
            $order = $model::query()->lockForUpdate()->findOrFail($id);

            if ($order->cancellation_status !== 'pending') {
                return response()->json([
                    'success' => false,
                    'message' => 'Tidak ada permintaan pembatalan yang pending'
                ], 400);
            }

            abort_if(in_array($order->status, ['cancelled', 'rejected', 'completed', 'returned'], true), 409);
            $previousStatus = $order->status;
            $order->cancellation_status = $action === 'approve' ? 'approved' : 'rejected';
            $order->admin_cancellation_response = $request->admin_response;
            $order->handled_by = auth()->id();

            $message = '';
            if ($action === 'approve') {
                $order->status = 'cancelled'; // Update status utama jadi cancelled
                $message = 'Permintaan pembatalan disetujui';
            
                // Logika pengembalian dana atau stok jika perlu (biasanya stok dikembalikan jika dibatalkan)
                 if ($type === 'rental' && $previousStatus !== 'pending') {
                    $order->load('barang');
                    if ($order->barang) {
                        $order->barang->increment('stok', $order->quantity);
                    }
                }
            
                if ($previousStatus !== 'pending' && $type === 'fasilitas' && $order->fasilitas) {
                    $order->fasilitas->increment('stok', $order->quantity);
                    $order->fasilitas->update(['status' => 'tersedia']);
                }
                if ($previousStatus !== 'pending' && $type === 'gas' && $order->gas) {
                    $order->gas->increment('stok', $order->quantity);
                }
                if ($previousStatus !== 'pending' && $type === 'mobil' && $order->mobil) {
                    $order->mobil->update(['status' => 'tersedia']);
                }
                // Otomatis bebaskan Supir jika batal
                if (in_array($type, ['mobil', 'fasilitas']) && $order->assigned_supir_id) {
                    \App\Services\ServiceAssignment::release($order);
                }
            
                \App\Models\WalletTransaction::batalkanDanRefund($type, $order->id, 'Pembatalan disetujui');
                // Kirim notifikasi ke pengguna
                Notification::create([
                    'title' => 'Pembatalan Disetujui',
                    'message' => "Permintaan pembatalan pesanan #{$order->order_number} Anda telah disetujui.",
                    'type' => 'cancellation_approved',
                    'user_id' => $order->user_id,
                    'link' => \App\Services\NotificationService::orderLink($order),
                    'admin_id' => auth()->id(),
                ]);

            } else {
                // Jika ditolak, status utama tetap seperti sebelumnya (misal: pending atau confirmed)
                // Tidak perlu ubah $order->status
                $message = 'Permintaan pembatalan ditolak';
            
                // Kirim notifikasi ke pengguna
                Notification::create([
                    'title' => 'Pembatalan Ditolak',
                    'message' => "Permintaan pembatalan pesanan #{$order->order_number} ditolak. Alasan: {$request->admin_response}",
                    'type' => 'cancellation_rejected',
                    'user_id' => $order->user_id,
                    'link' => \App\Services\NotificationService::orderLink($order),
                    'admin_id' => auth()->id(),
                ]);
            }

            // Log Activity
            \App\Models\ActivityLog::create([
                'user_id' => auth()->id(),
                'action' => 'Cancellation Review',
                'description' => ucfirst($action) . " permintaan pembatalan pesanan #{$order->order_number}",
                'ip_address' => $request->ip()
            ]);

            $order->save();

            return response()->json([
                'success' => true,
                'message' => $message
            ]);
        });
    }
    public function returnRental(Request $request, $id)
    {
        return app(\App\Services\RentalOrderActions::class)->admin($request, (int) $id, 'returned');
    }
}
