@extends('admin.layouts.admin')

@section('title', 'Detail Pengajuan')

@section('content')
<div class="container-fluid py-4">
    <style>
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: .5; }
        }
        .animate-pulse {
            animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-in-up {
            animation: fadeInUp 0.5s ease-out forwards;
        }
    </style>
    <div class="row justify-content-center">
        <div class="col-12 col-lg-10">
            <!-- HEADER -->
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-start align-items-sm-center gap-3 mb-4">
                <div>
                    <h4 class="fw-bold mb-1 text-dark">
                        <span class="text-muted fw-normal">Pesanan &amp; Booking /</span> Detail Pengajuan
                    </h4>
                    <p class="text-muted small mb-0">Kelola status, pembayaran, dan informasi lengkap pesanan warga</p>
                </div>
                <a href="{{ route('admin.aktivitas.permintaan-pengajuan.index') }}" class="segi-back btn btn-outline-secondary rounded-pill px-4 w-100 w-sm-auto">
                     Kembali
                </a>
            </div>

            <!-- FLASH MESSAGES -->
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-4 mb-4" role="alert">
                    <i class="bx bx-check-circle me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-4 mb-4" role="alert">
                    <i class="bx bx-error-circle me-2"></i>{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-4 mb-4" role="alert">
                    <i class="bx bx-error-circle me-2"></i><strong>Periksa Pembayaran:</strong> {{ $errors->first() }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <!-- ALERT CANCELLATION -->
            @if($request->cancellation_status === 'pending')
            <div class="alert alert-warning border-0 shadow-sm rounded-4 mb-4 d-flex flex-column flex-md-row align-items-start align-items-md-center gap-3" role="alert">
                <i class="bx bx-error-circle fs-1 flex-shrink-0"></i>
                <div class="flex-grow-1">
                    <h6 class="alert-heading fw-bold mb-1">Permintaan Pembatalan Diajukan</h6>
                    <p class="mb-0 small">User mengajukan pembatalan dengan alasan: <strong>"{{ $request->cancellation_reason ?? $request->cancellation_reason_user }}"</strong></p>
                </div>
                <div class="d-flex flex-wrap gap-2 w-100 w-md-auto">
                    <button class="btn btn-sm btn-danger rounded-pill px-3 flex-grow-1 flex-md-grow-0" onclick="handleCancellation({{ $request->id }}, '{{ $type }}', 'approve')">
                        Setujui Pembatalan
                    </button>
                    <button class="btn btn-sm btn-secondary rounded-pill px-3 flex-grow-1 flex-md-grow-0" onclick="showCancellationRejectModal({{ $request->id }}, '{{ $type }}')">
                        Tolak Pembatalan
                    </button>
                </div>
            </div>
            @endif

            <div class="row g-4">
                <!-- LEFT COLUMN -->
                <div class="col-lg-8">
                    <!-- MAIN CARD -->
                    <div class="card shadow-sm border-0 rounded-4 mb-4">
                        <div class="card-header bg-white border-bottom py-3">
                            <div class="d-flex justify-content-between align-items-center">
                                <h5 class="mb-0 fw-bold text-dark">
                                    <i class="bx bx-package me-2 text-primary"></i>Informasi Pesanan
                                </h5>
                                <div>
                                    <span class="badge bg-light text-dark border rounded-pill px-3 me-2">
                                        {{ $request->order_number }}
                                    </span>
                                    @if($request->handled_by && $request->handler)
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3" data-bs-toggle="tooltip" title="Ditangani Oleh">
                                            <i class="bx bx-user-check me-1"></i> {{ $request->handler->name }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="d-flex flex-column flex-sm-row align-items-start gap-4 mb-4">
                                @php
                                    $imgSrc = null;
                                    if ($type === 'rental' && $request->barang && $request->barang->foto) {
                                        $imgSrc = asset('storage/' . $request->barang->foto);
                                    } elseif ($type === 'gas' && $request->gas && $request->gas->foto) {
                                        $imgSrc = asset('storage/' . $request->gas->foto);
                                    } elseif ($type === 'mobil' && $request->mobil && $request->mobil->foto) {
                                        $imgSrc = asset('storage/' . $request->mobil->foto);
                                    } elseif ($type === 'fasilitas' && $request->fasilitas && $request->fasilitas->foto) {
                                        $imgSrc = asset('storage/' . $request->fasilitas->foto);
                                    }

                                    $detailItemTitle = match ($type) {
                                        'rental' => $request->barang->nama_barang ?? 'Alat',
                                        'gas' => $request->item_name ?? ($request->gas->jenis_gas ?? 'Gas LPG'),
                                        'mobil' => $request->mobil->nama_mobil ?? 'Transportasi',
                                        'fasilitas' => $request->fasilitas->nama_fasilitas ?? 'Fasilitas Umum',
                                        default => 'Layanan',
                                    };
                                    $detailServiceLabel = match ($type) {
                                        'rental' => 'Penyewaan Alat',
                                        'gas' => 'Pembelian Gas LPG',
                                        'mobil' => 'Penyewaan Transportasi',
                                        'fasilitas' => 'Peminjaman Fasilitas Umum',
                                        default => 'Layanan Desa',
                                    };
                                    $detailSubtotal = $request->subtotalAmount();
                                    $detailPaid = $request->paidAmount();
                                    $detailRemaining = $request->remainingAmount();
                                    $detailPayLabel = $request->paymentStatusLabel();
                                    $detailPayBadge = $request->paymentStatusBadgeClass();
                                @endphp
                                
                                @if($imgSrc)
                                    <img src="{{ $imgSrc }}" alt="Product" class="rounded-3 object-fit-cover shadow-sm flex-shrink-0" style="width: 100px; height: 100px;">
                                @else
                                    <div class="rounded-3 shadow-sm bg-light border d-flex align-items-center justify-content-center flex-shrink-0" style="width: 100px; height: 100px;">
                                        <i class="bx bx-image text-muted fs-1"></i>
                                    </div>
                                @endif
                                <div class="flex-grow-1 min-w-0">
                                    <h4 class="fw-bold mb-1">{{ $detailItemTitle }}</h4>
                                    <p class="text-muted mb-2">{{ $detailServiceLabel }}</p>
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        @if($detailSubtotal > 0)
                                            <h5 class="text-primary fw-bold mb-0">Rp {{ number_format($detailSubtotal, 0, ',', '.') }}</h5>
                                            <span class="badge {{ $detailPayBadge }} rounded-pill px-3">{{ $detailPayLabel }}</span>
                                        @else
                                            <span class="badge bg-label-info rounded-pill px-3 py-2 fw-bold">Gratis (Acara Sosial)</span>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            @if($detailSubtotal > 0)
                            <div class="row g-2 mb-4 p-3 rounded-3 bg-light border">
                                <div class="col-4">
                                    <small class="text-muted d-block" style="font-size: 0.72rem;">Subtotal Tagihan</small>
                                    <div class="fw-bold text-dark">Rp {{ number_format($detailSubtotal, 0, ',', '.') }}</div>
                                </div>
                                <div class="col-4">
                                    <small class="text-muted d-block" style="font-size: 0.72rem;">Nominal Dibayarkan</small>
                                    <div class="fw-bold {{ $detailPaid >= $detailSubtotal ? 'text-success' : ($detailPaid > 0 ? 'text-danger' : 'text-secondary') }}">
                                        Rp {{ number_format($detailPaid, 0, ',', '.') }}
                                    </div>
                                </div>
                                <div class="col-4">
                                    <small class="text-muted d-block" style="font-size: 0.72rem;">Sisa Tagihan</small>
                                    <div class="fw-bold {{ $detailRemaining > 0.01 ? 'text-danger' : 'text-success' }}">
                                        Rp {{ number_format($detailRemaining, 0, ',', '.') }}
                                    </div>
                                </div>
                            </div>
                            @endif

                            <div class="row g-4">
                                <div class="col-md-6">
                                    <p class="text-muted mb-1 text-uppercase small ls-1">Tanggal Pemesanan</p>
                                    <p class="fw-semibold">{{ $request->created_at->isoFormat('D MMMM Y, HH:mm') }} WIB</p>
                                </div>
                                <div class="col-md-6">
                                    <p class="text-muted mb-1 text-uppercase small ls-1">Jumlah</p>
                                    <p class="fw-semibold">{{ $request->quantity }} Unit</p>
                                </div>
                                <div class="col-md-6">
                                    <p class="text-muted mb-1 text-uppercase small ls-1">Metode Pembayaran</p>
                                    <p class="fw-semibold">
                                        @php
                                            // Normalisasi variasi format metode pembayaran lama agar
                                            // riwayat transaksi tetap dapat dibaca secara konsisten.
                                            $kunciBayar = strtolower(str_replace(' ', '_', (string) ($request->payment_method ?? '')));

                                            $petaBayar = [
                                                'tunai'                 => ['Tunai', 'success'],
                                                'transfer'              => ['Transfer Manual', 'primary'],
                                                'transfer_manual'       => ['Transfer Manual', 'primary'],
                                                'ewallet'               => ['E-Wallet', 'info'],
                                                'gopay'                 => ['GoPay (metode lama)', 'info'],
                                                'qris'                  => ['QRIS manual', 'danger'],
                                                'bank_transfer_bca'     => ['Transfer BCA (metode lama)', 'primary'],
                                                'bank_transfer_bni'     => ['Transfer BNI (metode lama)', 'primary'],
                                                'bank_transfer_bri'     => ['Transfer BRI (metode lama)', 'primary'],
                                                'bank_transfer_mandiri' => ['Transfer Mandiri (metode lama)', 'primary'],
                                                'bank_transfer_bsi'     => ['Transfer BSI (metode lama)', 'primary'],
                                            ];

                                            [$labelBayar, $warnaBayar] = $petaBayar[$kunciBayar]
                                                ?? [
                                                    $kunciBayar === ''
                                                        ? 'Belum ditentukan'
                                                        : ucwords(str_replace('_', ' ', $kunciBayar)),
                                                    'secondary',
                                                ];
                                        @endphp
                                        <span class="badge bg-{{ $warnaBayar }}-subtle text-{{ $warnaBayar }}">{{ $labelBayar }}</span>
                                    </p>
                                </div>
                                <div class="col-md-6">
                                    <p class="text-muted mb-1 text-uppercase small ls-1">Metode Pengiriman</p>
                                    <p class="fw-semibold">
                                        @if($request->delivery_method == 'antar')
                                            <span class="badge bg-primary-subtle text-primary">Diantar</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning">Jemput Sendiri</span>
                                        @endif
                                    </p>
                                </div>
                            </div>

                            @if($type !== 'gas' && ($request->start_date || $request->end_date))
                            <hr class="my-4 border-light">

                            <h6 class="fw-bold mb-3">Jadwal Sewa</h6>
                            <div class="row g-3">
                                <div class="col-md-{{ $request->return_time ? '4' : '6' }}">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <small class="text-muted d-block mb-1">Mulai</small>
                                        <span class="fw-bold text-dark">{{ \Carbon\Carbon::parse($request->start_date)->isoFormat('D MMMM Y') }}</span>
                                    </div>
                                </div>
                                <div class="col-md-{{ $request->return_time ? '4' : '6' }}">
                                    <div class="p-3 bg-light rounded-3 border">
                                        <small class="text-muted d-block mb-1">Selesai</small>
                                        <span class="fw-bold text-dark">{{ \Carbon\Carbon::parse($request->end_date)->isoFormat('D MMMM Y') }}</span>
                                    </div>
                                </div>
                                @if($request->return_time)
                                <div class="col-md-4">
                                    <div class="p-3 bg-success-subtle rounded-3 border border-success-subtle">
                                        <small class="text-success-emphasis d-block mb-1">Dikembalikan</small>
                                        <span class="fw-bold text-dark">{{ \Carbon\Carbon::parse($request->return_time)->isoFormat('D MMMM Y HH:mm') }}</span>
                                        <p class="small mt-2 mb-0">Layak pakai: {{ $request->returned_quantity ?? $request->quantity }} unit. {{ $request->return_notes }}</p>
                                    </div>
                                </div>
                                @endif
                            </div>
                            @endif

                        </div>
                    </div>

                    <!-- Rental controls are grouped in the status card. -->


                    <!-- PROOF OF PAYMENT -->
                    @if($request->proof_of_payment || $request->payment_proof)
                    @php
                        $proof = $request->proof_of_payment ?? $request->payment_proof;
                        $detailReceiptUrl = match ($type) {
                            'rental' => route('receipt.rental.view', $request->id),
                            'gas' => route('receipt.gas.view', $request->id),
                            'mobil' => route('receipt.mobil.view', $request->id),
                            'fasilitas' => route('receipt.fasilitas.view', $request->id),
                            default => null,
                        };
                    @endphp
                    <div class="card shadow-sm border-0 rounded-4">

                        <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="mb-0 fw-bold text-dark">
                                <i class="bx bx-receipt me-2 text-primary"></i>Bukti Pembayaran Transfer Pengguna
                            </h5>
                            <span class="badge bg-label-warning rounded-pill px-3 py-1">
                                <i class="bx bx-search-alt me-1"></i>Wajib Cocokkan Nominal
                            </span>
                        </div>
                        <div class="card-body p-4">
                            <div class="alert alert-warning border-warning-subtle rounded-3 mb-3 d-flex align-items-start gap-2.5 text-start" role="alert">
                                <i class="bx bx-error-circle fs-4 text-warning flex-shrink-0 mt-1"></i>
                                <div class="small text-dark" style="line-height: 1.5;">
                                    <strong>Mohon cek kembali bukti pembayaran transfer yang diunggah oleh pengguna!</strong><br>
                                    Pastikan nominal transfer pada foto bukti dan mutasi rekening desa <strong>benar-benar sama</strong> dengan nominal <strong>Subtotal pada Bukti Transaksi yang dicetak oleh SegiDaerah (Rp {{ number_format($request->subtotalAmount(), 0, ',', '.') }})</strong>. Jika berbeda atau kurang bayar, jangan konfirmasi lunas — catat selisih / tolak bukti agar warga melunasi kekurangannya.
                                </div>
                            </div>
                            <div class="position-relative text-center">
                                <img src="{{ asset('storage/' . $proof) }}" 
                                     alt="Bukti Pembayaran" 
                                     class="img-fluid rounded shadow-sm mb-3" 
                                     style="max-height: 500px; width: 100%; object-fit: contain;">
                                <div class="mt-2 d-flex flex-wrap justify-content-center gap-2">
                                     <a href="{{ asset('storage/' . $proof) }}" target="_blank" class="btn btn-outline-primary rounded-pill px-4">
                                        <i class="bx bx-fullscreen me-2"></i>Lihat Ukuran Penuh
                                    </a>
                                    <a href="{{ asset('storage/' . $proof) }}" download class="btn btn-primary rounded-pill px-4">
                                        <i class="bx bx-download me-2"></i>Unduh Bukti
                                    </a>
                                    @if($detailReceiptUrl)
                                    <a href="{{ $detailReceiptUrl }}" target="_blank" class="btn btn-outline-info rounded-pill px-4">
                                        <i class="bx bx-receipt me-2"></i>Bandingkan dgn Bukti Transaksi SegiDaerah
                                    </a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif
                    </div>

                <!-- RIGHT COLUMN -->
                <div class="col-lg-4">
                    <!-- CUSTOMER INFO CARD -->
                    <div class="card shadow-sm border-0 rounded-4 mb-4">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="mb-0 fw-bold text-dark">Data Pemesan</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center mb-4">
                                <div class="bg-primary-subtle text-primary rounded-circle p-3 me-3">
                                    <i class="bx bx-user fs-4"></i>
                                </div>
                                <div>
                                    <h6 class="fw-bold mb-0">{{ $request->full_name ?? $request->recipient_name ?? $request->user->name }}</h6>
                                    <small class="text-muted">Pelanggan</small>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <small class="text-muted d-block uppercase ls-1 mb-1">NIK (KTP)</small>
                                <span class="fw-medium text-dark">{{ $request->user?->nik ? substr($request->user->nik, 0, 4).'********'.substr($request->user->nik, -4) : '-' }}</span>
                            </div>
                            
                            <div class="mb-3">
                                <small class="text-muted d-block uppercase ls-1 mb-1">Email</small>
                                <span class="fw-medium text-dark">{{ $request->email ?? $request->user->email }}</span>
                            </div>
                            
                            <div class="mb-3">
                                <small class="text-muted d-block uppercase ls-1 mb-1">Alamat</small>
                                <p class="fw-medium text-dark mb-0">{{ $request->address ?? $request->delivery_address }}</p>

                                {{-- Titik antar. Nama kolomnya berbeda antar unit:
                                     pasar_orders memakai delivery_latitude, unit lain
                                     memakai latitude — jadi keduanya diperiksa.
                                     Hanya ditampilkan untuk pesanan yang diantar;
                                     pesanan yang diambil sendiri memang tidak punya. --}}
                                @php
                                    $tLat = $request->latitude ?? $request->delivery_latitude ?? null;
                                    $tLng = $request->longitude ?? $request->delivery_longitude ?? null;
                                    $diantar = ($request->delivery_method ?? null) === 'antar';
                                @endphp

                                @if(is_numeric($tLat) && is_numeric($tLng) && abs((float) $tLat) <= 90 && abs((float) $tLng) <= 180)
                                    <div class="mt-2 d-flex flex-wrap gap-2">
                                        <a href="https://www.google.com/maps/dir/?api=1&destination={{ $tLat }},{{ $tLng }}"
                                           target="_blank" rel="noopener"
                                           class="btn btn-sm btn-primary rounded-pill">
                                            <i class="bx bx-navigation me-1"></i> Petunjuk Arah (Google Maps)
                                        </a>
                                        <a href="https://www.google.com/maps/search/?api=1&query={{ $tLat }},{{ $tLng }}"
                                           target="_blank" rel="noopener"
                                           class="btn btn-sm btn-outline-primary rounded-pill">
                                            <i class="bx bx-map-pin me-1"></i> Buka Titik Antar di Peta
                                        </a>
                                    </div>
                                    <div class="small text-muted mt-1">
                                        {{ number_format((float) $tLat, 6) }}, {{ number_format((float) $tLng, 6) }}
                                    </div>

                                    @if(config('services.google_maps.api_key'))
                                        <div class="mt-2 rounded-3 border overflow-hidden"
                                             id="peta-titik-pesanan" style="height: 220px; background:#f5f5f9;"
                                             data-lat="{{ $tLat }}" data-lng="{{ $tLng }}"></div>
                                    @endif
                                @elseif($diantar)
                                    {{-- Dikatakan terus terang. Pesanan lama dibuat sebelum
                                         kolom koordinat ada, dan petugas perlu tahu bahwa
                                         yang kosong itu memang tidak pernah terisi. --}}
                                    <div class="small text-warning mt-2">
                                        <i class="bx bx-error-circle"></i>
                                        Titik antar tidak disertakan pemesan.
                                    </div>
                                @endif
                            </div>

                            @if($request->notes)
                            <div class="mt-4 p-3 bg-light rounded-3 border border-warning-subtle">
                                <small class="text-warning-emphasis fw-bold d-block mb-1">
                                    <i class="bx bx-note me-1"></i>Catatan
                                </small>
                                <p class="mb-0 text-dark small">{{ $request->notes }}</p>
                            </div>
                            @endif

                            @if($type === 'rental' && $request->rental_purpose)
                            <div class="mt-4 p-3 bg-light rounded-3 border border-primary-subtle">
                                <small class="text-primary-emphasis fw-bold d-block mb-1">
                                    <i class="bx bx-info-circle me-1"></i>Tujuan Penyewaan
                                </small>
                                <p class="mb-0 text-dark small">{{ $request->rental_purpose }}</p>
                            </div>
                            @endif
                        </div>
                    </div>

                    <!-- STATUS CARD -->
                    <div class="card shadow-sm border-0 rounded-4 mb-4">
                        <div class="card-header bg-white border-bottom py-3">
                            <h5 class="mb-0 fw-bold text-dark">Status Pesanan</h5>
                        </div>
                        <div class="card-body p-4">
                            @php
                                $statusLabels = [
                                    'pending' => ['Menunggu', 'bg-warning'],
                                    'approved' => ['Disetujui', 'bg-success'],
                                    'rejected' => ['Ditolak', 'bg-danger'],
                                    'cancelled' => ['Dibatalkan', 'bg-dark'],
                                    'confirmed' => ['Dikonfirmasi', 'bg-info'],
                                    'being_prepared' => ['Sedang Dipersiapkan', 'bg-info'],
                                    'in_delivery' => ['Dalam Pengiriman', 'bg-primary'],
                                    'arrived' => ['Tiba di Lokasi', 'bg-primary'],
                                    'completed' => ['Selesai', 'bg-success'],
                                ];
                                $currentStatus = $statusLabels[$request->status] ?? [$request->status, 'bg-secondary'];
                            @endphp
                            <div class="text-center mb-4">
                                <span class="badge {{ $currentStatus[1] }} fs-6 px-4 py-2 rounded-pill">
                                    {{ $currentStatus[0] }}
                                </span>
                            </div>

                            @if($type === 'gas')
                                @include('admin.aktivitas.partials.gas-actions')
                            @elseif($type === 'rental')
                                @include('admin.aktivitas.partials.rental-actions')
                            @elseif($request->cancellation_status === 'pending')
                                <div class="d-grid gap-2">
                                    <button class="btn btn-danger rounded-pill py-2" onclick="handleCancellation({{ $request->id }}, '{{ $type }}', 'approve')">
                                        <i class="bx bx-check-double me-2"></i>Setujui Pembatalan
                                    </button>
                                    <button class="btn btn-secondary rounded-pill py-2" onclick="showCancellationRejectModal({{ $request->id }}, '{{ $type }}')">
                                        <i class="bx bx-x-circle me-2"></i>Tolak Pembatalan
                                    </button>
                                </div>
                            @elseif(!in_array($request->status, ['completed', 'cancelled', 'rejected']))
                                @include('admin.aktivitas.partials.payment-verify-controls', ['verifyType' => $type])
                                @if($request->status === 'pending')
                                    @php
                                        $canApproveOther = $request->subtotalAmount() <= 0
                                            || strtolower((string) $request->payment_method) === 'tunai'
                                            || $request->paymentReceived();
                                    @endphp
                                    <div class="d-grid gap-2">
                                        @if($canApproveOther)
                                            <button class="btn btn-success rounded-pill py-2" onclick="confirmApprove({{ $request->id }}, '{{ $type }}')">
                                                <i class="bx bx-check me-2"></i>Setujui Pengajuan
                                            </button>
                                        @else
                                            <div class="alert alert-info py-2 px-3 small rounded-3 mb-0">
                                                <i class="bx bx-lock-alt me-1"></i>Konfirmasi pembayaran lunas terlebih dahulu sebelum menyetujui pengajuan ini.
                                            </div>
                                        @endif
                                        <button class="btn btn-outline-danger rounded-pill py-2" onclick="showRejectModal({{ $request->id }}, '{{ $type }}')">
                                            <i class="bx bx-x me-2"></i>Tolak Pengajuan
                                        </button>
                                    </div>
                                @else
                                    @php
                                        $otherPaid = $request->subtotalAmount() <= 0 || $request->paymentReceived();
                                    @endphp
                                    @if($request->supir)
                                        <div class="alert alert-light border rounded-3 py-2 px-3 small mb-3 d-flex align-items-center gap-2">
                                            <i class="bx bx-user-check text-primary fs-5"></i>
                                            <div>
                                                <span class="text-muted d-block" style="font-size: 0.72rem;">Petugas / Supir Ditugaskan</span>
                                                <strong class="text-dark">{{ $request->supir->nama }}</strong>
                                            </div>
                                        </div>
                                    @endif
                                    <div class="d-grid gap-2">
                                        @if(in_array($request->status, ['confirmed', 'approved']))
                                            @if($request->dengan_supir || $request->delivery_method === 'antar')
                                                <button type="button" class="btn btn-warning rounded-pill py-2" onclick="updateStatus('being_prepared')">
                                                    <i class="bx bx-package me-2"></i>Siapkan Layanan
                                                </button>
                                                <button type="button" class="btn btn-primary rounded-pill py-2" data-bs-toggle="modal" data-bs-target="#pilihSupirModal">
                                                    <i class="bx bx-car me-2"></i>Tugaskan Petugas &amp; Berangkatkan
                                                </button>
                                            @else
                                                <button type="button" class="btn btn-primary rounded-pill py-2" onclick="updateStatus('arrived')">
                                                    <i class="bx bx-check-circle me-2"></i>Tandai Mulai Digunakan / Diserahkan
                                                </button>
                                                @if($otherPaid)
                                                    <button type="button" class="btn btn-success rounded-pill py-2" onclick="updateStatus('completed')">
                                                        <i class="bx bx-check-double me-2"></i>Selesaikan Pesanan
                                                    </button>
                                                @else
                                                    <div class="alert alert-warning py-2 px-3 small rounded-3 mb-0">
                                                        <i class="bx bx-lock-alt me-1"></i>Konfirmasi pembayaran diterima sebelum menyelesaikan layanan.
                                                    </div>
                                                @endif
                                            @endif
                                        @elseif(in_array($request->status, ['being_prepared', 'process']))
                                            <button type="button" class="btn btn-primary rounded-pill py-2" data-bs-toggle="modal" data-bs-target="#pilihSupirModal">
                                                <i class="bx bx-car me-2"></i>Tugaskan Petugas &amp; Berangkatkan
                                            </button>
                                            <button type="button" class="btn btn-outline-primary rounded-pill py-2" onclick="updateStatus('in_delivery')">
                                                <i class="bx bx-send me-2"></i>Berangkatkan Tanpa Pilih Supir
                                            </button>
                                        @elseif(in_array($request->status, ['in_delivery', 'delivering']))
                                            <button type="button" class="btn btn-primary rounded-pill py-2" onclick="updateStatus('arrived')">
                                                <i class="bx bx-map-pin me-2"></i>Tandai Tiba / Sedang Digunakan
                                            </button>
                                        @elseif(in_array($request->status, ['arrived', 'ongoing']))
                                            @if($otherPaid)
                                                <button type="button" class="btn btn-success rounded-pill py-2" onclick="updateStatus('completed')">
                                                    <i class="bx bx-check-double me-2"></i>Selesaikan Pesanan
                                                </button>
                                            @else
                                                <div class="alert alert-warning py-2 px-3 small rounded-3 mb-0">
                                                    <i class="bx bx-lock-alt me-1"></i>Konfirmasi pembayaran diterima sebelum menyelesaikan layanan.
                                                </div>
                                            @endif
                                        @endif

                                        @if(in_array($request->status, ['confirmed', 'approved', 'being_prepared', 'process']))
                                            <hr class="my-1 opacity-25">
                                            <button type="button" class="btn btn-outline-danger rounded-pill py-2" onclick="showAdminCancelModal({{ $request->id }}, '{{ $type }}')">
                                                <i class="bx bx-x-circle me-2"></i>Batalkan Pesanan (Admin)
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            @elseif($request->status === 'rejected')
                                <div class="alert alert-danger mb-0">
                                    <small class="fw-bold d-block mb-1">Alasan Penolakan:</small>
                                    {{ $request->rejection_reason }}
                                </div>
                            @elseif($request->status === 'cancelled')
                                <div class="alert alert-secondary mb-0">
                                    <small class="fw-bold d-block mb-1">Dibatalkan karena:</small>
                                    {{ $request->cancellation_reason ?? $request->cancellation_reason_user }}
                                </div>
                            @endif
                        </div>
                    </div>


                </div>
            </div>
        </div>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold" id="rejectModalLabel">Tolak Permintaan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="rejectForm" method="POST">
                @csrf
                <div class="modal-body">
                    <input type="hidden" name="id" id="rejectId">
                    <input type="hidden" name="type" id="rejectType">
                    <div class="mb-3">
                        <label for="reason" class="form-label text-muted">Berikan alasan penolakan</label>
                        <textarea name="reason" id="reason" class="form-control bg-light border-0 py-3" rows="4" placeholder="Contoh: Stok barang habis atau pembayaran tidak valid..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger rounded-pill px-4">Tolak Permintaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Admin Force-Cancel Modal (Pesanan Terlanjur Diterima) -->
<div class="modal fade" id="adminCancelModal" tabindex="-1" aria-labelledby="adminCancelModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form id="adminCancelForm" method="POST" class="modal-content rounded-4 border-0 shadow-lg">
            @csrf
            <div class="modal-header border-bottom py-3 px-4">
                <div class="d-flex align-items-center gap-2">
                    <span class="avatar avatar-sm bg-label-danger text-danger rounded-3 d-inline-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                        <i class="bx bx-x-circle fs-5"></i>
                    </span>
                    <div>
                        <h5 class="modal-title fw-bold mb-0 fs-6" id="adminCancelModalLabel">Batalkan Pesanan (Admin)</h5>
                        <small class="text-muted">Untuk pesanan terlanjur diterima namun batal dipenuhi</small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4">
                <input type="hidden" name="id" id="adminCancelId">
                <input type="hidden" name="type" id="adminCancelType">
                <div class="alert alert-warning border-0 rounded-3 small mb-3 d-flex align-items-start gap-2">
                    <i class="bx bx-info-circle fs-5 flex-shrink-0 mt-1"></i>
                    <div>
                        Stok/unit akan <strong>otomatis dikembalikan</strong>. Jika pembayaran warga sudah diverifikasi lunas, pendapatan otomatis dicabut dan pesanan langsung masuk ke menu <strong>Pengembalian Dana</strong> agar Anda dapat mengunggah bukti transfer balik.
                    </div>
                </div>
                <div class="mb-0">
                    <label for="adminCancelReason" class="form-label fw-semibold small text-dark">Alasan Pembatalan <span class="text-danger">*</span></label>
                    <textarea name="reason" id="adminCancelReason" class="form-control bg-light border py-2" rows="3" minlength="5" maxlength="500" placeholder="Contoh: Maaf, barang/unit sudah terlanjur disewa secara manual offline — dana akan dikembalikan penuh." required></textarea>
                    <small class="text-muted">Minimal 5 karakter. Alasan ini akan dikirim langsung sebagai notifikasi ke warga.</small>
                </div>
            </div>
            <div class="modal-footer border-top py-3 px-4 d-flex justify-content-between">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
                <button type="submit" class="btn btn-danger rounded-pill px-4">
                    <i class="bx bx-x-circle me-1"></i>Ya, Batalkan Pesanan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Cancellation Reject Modal -->
<div class="modal fade" id="cancellationRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold">Tolak Pembatalan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="cancelRejectId">
                <input type="hidden" id="cancelRejectType">
                <div class="mb-3">
                    <label class="form-label text-muted">Mengapa Anda menolak pembatalan ini?</label>
                    <textarea id="cancelRejectReason" class="form-control bg-light border-0 py-3" rows="4" placeholder="Berikan alasan kepada user..." required></textarea>
                </div>
            </div>
            <div class="modal-footer border-top-0 pt-0">
                <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-danger rounded-pill px-4" onclick="submitCancellationReject()">Kirim Penolakan</button>
            </div>
        </div>
    </div>
</div>

<!-- Upload Proof Modal -->
<div class="modal fade" id="uploadProofModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold">{{ $request->delivery_method == 'jemput' ? 'Upload Bukti Penjemputan' : 'Upload Bukti Pengiriman' }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="uploadProofForm" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label text-muted">{{ $request->delivery_method == 'jemput' ? 'Foto Bukti Pengambilan Barang' : 'Foto Bukti Penerimaan Barang' }}</label>
                        <input type="file" name="delivery_proof" class="form-control" accept="image/*" required>
                        <div class="form-text">Upload foto saat barang {{ $request->delivery_method == 'jemput' ? 'diambil' : 'diterima' }} oleh pelanggan</div>
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4">Upload dan Update Status</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Return Modal -->
<div class="modal fade" id="returnModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header border-bottom-0 pb-0">
                <h5 class="modal-title fw-bold">Pengembalian Alat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="returnForm">
                <div class="px-4 pt-3">
                    <label class="form-label" for="returned-quantity">Jumlah kembali layak pakai (dari {{ $request->quantity }})</label>
                    <input id="returned-quantity" type="number" name="returned_quantity" min="0" max="{{ $request->quantity }}" value="{{ $request->quantity }}" required class="form-control">
                    <label class="form-label mt-3" for="return-notes">Keterangan alat rusak/hilang dan penyelesaiannya</label>
                    <textarea id="return-notes" name="return_notes" maxlength="1000" class="form-control" placeholder="Wajib bila jumlah layak pakai lebih sedikit dari jumlah sewa"></textarea>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info border-0 d-flex align-items-center mb-3">
                        <i class="bx bx-info-circle fs-4 me-2"></i>
                        <div>
                            Pastikan seluruh alat sudah diperiksa. Hanya jumlah yang kembali layak pakai akan ditambahkan ke stok. Alat rusak/hilang harus dicatat pada keterangan.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label text-muted">Waktu Pengembalian</label>
                        <input type="datetime-local" name="return_time" class="form-control" required value="{{ now()->format('Y-m-d\TH:i') }}">
                    </div>
                </div>
                <div class="modal-footer border-top-0 pt-0">
                    <button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success rounded-pill px-4">Konfirmasi Pengembalian</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if(in_array($type, ['mobil', 'fasilitas'], true))
<!-- Modal Pilih Supir -->
<div class="modal fade" id="pilihSupirModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom bg-light">
                <h5 class="modal-title fw-bold"><i class="bx bx-user me-2 text-primary"></i>Pilih Supir / Petugas</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-muted mb-4">Silakan pilih supir atau petugas yang akan ditugaskan untuk pesanan ini sebelum diberangkatkan.</p>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="assigned_supir_id">Daftar Supir / Petugas Tersedia</label>
                    <select id="assigned_supir_id" class="form-select form-select-lg">
                        <option value="">-- Pilih Supir / Petugas --</option>
                        @php
                            $allSupirs = \App\Services\ServiceAssignment::eligible($type, (int) auth()->user()->region_id)->get();
                            $tersedia = $allSupirs->where('status', 'Tersedia');
                            $bertugas = $allSupirs->where('status', 'Sedang Bertugas');
                            $tidakAktif = $allSupirs->where('status', 'Tidak Aktif');
                        @endphp

                        @if($tersedia->count() > 0)
                            <optgroup label="Tersedia (Bisa Dipilih)">
                                @foreach($tersedia as $supir)
                                    <option value="{{ $supir->id }}" {{ (int) $request->assigned_supir_id === (int) $supir->id ? 'selected' : '' }}>{{ $supir->nama }} - {{ $supir->kategori_layanan }}</option>
                                @endforeach
                            </optgroup>
                        @endif

                        @if($bertugas->count() > 0)
                            <optgroup label="Sedang Bertugas (Tidak Bisa Dipilih)">
                                @foreach($bertugas as $supir)
                                    <option value="{{ $supir->id }}" {{ (int) $request->assigned_supir_id === (int) $supir->id ? 'selected' : 'disabled' }}>{{ $supir->nama }} - {{ $supir->kategori_layanan }}</option>
                                @endforeach
                            </optgroup>
                        @endif

                        @if($tidakAktif->count() > 0)
                            <optgroup label="Tidak Aktif / Cuti (Tidak Bisa Dipilih)">
                                @foreach($tidakAktif as $supir)
                                    <option value="{{ $supir->id }}" disabled>{{ $supir->nama }} - {{ $supir->kategori_layanan }}</option>
                                @endforeach
                            </optgroup>
                        @endif
                    </select>
                </div>
            </div>
            <div class="modal-footer border-top bg-light">
                <button type="button" class="btn btn-secondary rounded-pill" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary rounded-pill px-4" onclick="submitInDeliveryWithSupir()">Tugaskan dan Berangkatkan</button>
            </div>
        </div>
    </div>
</div>
@endif

@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
function confirmApprove(id, type) {
    Swal.fire({
        title: 'Setujui Pesanan?',
        text: "Pesanan akan diproses ke tahap selanjutnya",
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#198754',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Ya, Setujui',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            // Show Loading
            Swal.fire({
                title: 'Memproses...',
                allowOutsideClick: false,
                didOpen: () => {
                     Swal.showLoading();
                }
            });

            // Note: We use the blade variables directly for the URL as this is a detail page
            const url = `{{ route('admin.aktivitas.permintaan-pengajuan.approve', ['id' => $request->id, 'type' => $type]) }}`;

            fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({})
            })
            .then(async response => {
                const isJson = response.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await response.json() : null;

                if (!response.ok) {
                    const errorMessage = (data && data.message) || response.statusText || 'Terjadi kesalahan sistem';
                    throw new Error(errorMessage);
                }
                
                return data;
            })
            .then(data => {
                if(data.success) {
                    Swal.fire({
                        title: 'Berhasil',
                        text: data.message || 'Permintaan berhasil disetujui',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire('Gagal', data.message || 'Gagal menyetujui permintaan', 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire('Gagal', error.message, 'error');
            });
        }
    });
}

function showRejectModal(id, type) {
    document.getElementById('rejectId').value = id;
    document.getElementById('rejectType').value = type;
    const modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
}

document.getElementById('rejectForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    const url = `{{ route('admin.aktivitas.permintaan-pengajuan.reject', ['id' => ':id', 'type' => ':type']) }}`
        .replace(':id', formData.get('id'))
        .replace(':type', formData.get('type'));

    // Show Loading
    Swal.fire({
        title: 'Memproses...',
        allowOutsideClick: false,
        didOpen: () => {
             Swal.showLoading();
        }
    });

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            reason: formData.get('reason')
        })
    })
    .then(async response => {
        const isJson = response.headers.get('content-type')?.includes('application/json');
        const data = isJson ? await response.json() : null;

        if (!response.ok) {
            const errorMessage = (data && data.message) || response.statusText || 'Terjadi kesalahan sistem';
            throw new Error(errorMessage);
        }
        
        return data;
    })
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: 'Berhasil',
                text: data.message || 'Permintaan berhasil ditolak',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => {
                location.reload();
            });
        } else {
            Swal.fire('Gagal', data.message || 'Gagal menolak permintaan', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('Gagal', error.message, 'error');
    });
});

function showAdminCancelModal(id, type) {
    document.getElementById('adminCancelId').value = id;
    document.getElementById('adminCancelType').value = type;
    const reasonEl = document.getElementById('adminCancelReason');
    if (reasonEl) reasonEl.value = '';
    const modalEl = document.getElementById('adminCancelModal');
    (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).show();
}

document.getElementById('adminCancelForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    const id = formData.get('id');
    const type = formData.get('type');
    const reason = (formData.get('reason') || '').toString().trim();

    if (reason.length < 5) {
        Swal.fire('Alasan Terlalu Singkat', 'Tuliskan alasan pembatalan minimal 5 karakter.', 'warning');
        return;
    }

    const url = `{{ route('admin.aktivitas.permintaan-pengajuan.admin-cancel', ['id' => ':id', 'type' => ':type']) }}`
        .replace(':id', id)
        .replace(':type', type);

    Swal.fire({
        title: 'Membatalkan Pesanan...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); }
    });

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({ reason })
    })
    .then(async response => {
        const isJson = response.headers.get('content-type')?.includes('application/json');
        const data = isJson ? await response.json() : null;
        if (!response.ok) {
            let errMsg = (data && data.message) || response.statusText || 'Terjadi kesalahan sistem';
            if (data && data.errors) {
                const keys = Object.keys(data.errors);
                if (keys.length > 0 && Array.isArray(data.errors[keys[0]])) {
                    errMsg = data.errors[keys[0]][0];
                }
            }
            throw new Error(errMsg);
        }
        return data;
    })
    .then(data => {
        const modalEl = document.getElementById('adminCancelModal');
        bootstrap.Modal.getInstance(modalEl)?.hide();

        if (data.refund_pending && data.refund_url) {
            Swal.fire({
                title: 'Pesanan Dibatalkan',
                text: data.message,
                icon: 'success',
                showCancelButton: true,
                confirmButtonText: 'Buka Pengembalian Dana',
                cancelButtonText: 'Tetap di Halaman Ini',
                confirmButtonColor: '#696cff'
            }).then((res) => {
                if (res.isConfirmed) {
                    window.location.href = data.refund_url;
                } else {
                    location.reload();
                }
            });
        } else {
            Swal.fire({
                title: 'Pesanan Dibatalkan',
                text: data.message || 'Pesanan berhasil dibatalkan.',
                icon: 'success',
                timer: 1800,
                showConfirmButton: false
            }).then(() => location.reload());
        }
    })
    .catch(error => {
        console.error('Error:', error);
        Swal.fire('Gagal Membatalkan', error.message, 'error');
    });
});

// Cancellation Logic
function handleCancellation(id, type, action) {
    const title = action === 'approve' ? 'Setujui Pembatalan?' : 'Tolak Pembatalan?';
    const text = action === 'approve' ? 'Pesanan akan dibatalkan permanen.' : 'Pesanan akan tetap dilanjutkan.';
    
    Swal.fire({
        title: title,
        text: text,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: action === 'approve' ? '#dc3545' : '#6c757d',
        confirmButtonText: 'Ya, Lanjutkan',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            submitCancellation(id, type, action);
        }
    });
}

function showCancellationRejectModal(id, type) {
    document.getElementById('cancelRejectId').value = id;
    document.getElementById('cancelRejectType').value = type;
    new bootstrap.Modal(document.getElementById('cancellationRejectModal')).show();
}

function submitCancellationReject() {
    const id = document.getElementById('cancelRejectId').value;
    const type = document.getElementById('cancelRejectType').value;
    const reason = document.getElementById('cancelRejectReason').value;

    if (!reason) {
        Swal.fire('Error', 'Mohon isi alasan penolakan', 'error');
        return;
    }

    submitCancellation(id, type, 'reject', reason);
}

function submitCancellation(id, type, action, reason = null) {
    const url = `{{ url('admin/aktivitas/permintaan-pengajuan') }}/${type}/${id}/cancellation/${action}`;

    // Show Loading
    Swal.fire({
        title: 'Memproses...',
        allowOutsideClick: false,
        didOpen: () => {
             Swal.showLoading();
        }
    });

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Content-Type': 'application/json',
                        'Accept': 'application/json'
        },
        body: JSON.stringify({ admin_response: reason })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: 'Berhasil',
                text: data.message,
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Gagal', data.message, 'error');
        }
    })
    .catch(err => Swal.fire('Error', 'Terjadi kesalahan sistem', 'error'));
}

function updateStatus(newStatus) {
    const url = `{{ route('admin.aktivitas.update-status', ['type' => $type, 'id' => $request->id]) }}`;
    
    Swal.fire({
        title: 'Update Status?',
        text: 'Anda yakin ingin mengubah status pesanan?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#0d6efd',
        cancelButtonColor: '#6c757d',
        confirmButtonText: 'Ya, Update'
    }).then((result) => {
        if (result.isConfirmed) {
            // Show Loading
            Swal.fire({
                title: 'Memproses...',
                allowOutsideClick: false,
                didOpen: () => {
                     Swal.showLoading();
                }
            });

            fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ status: newStatus })
            })
            .then(response => {
                if (!response.ok) {
                    return response.json().then(data => { throw new Error(data.message || 'Perubahan belum dapat disimpan.'); });
                }
                return response.json();
            })
            .then(data => {
                if(data.success) {
                    Swal.fire({
                        title: 'Berhasil',
                        text: 'Status berhasil diperbarui',
                        icon: 'success',
                        timer: 1500,
                        showConfirmButton: false
                    })
                    .then(() => location.reload());
                } else {
                    Swal.fire('Error', data.message || 'Gagal update status', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                Swal.fire('Error', err.message || 'Terjadi kesalahan sistem', 'error');
            });
        }
    });
}

document.getElementById('uploadProofForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);
    const url = `{{ route('admin.aktivitas.delivery-proof', ['type' => $type, 'id' => $request->id]) }}`;
    
    // Show loading
    Swal.fire({
        title: 'Mengupload...',
        didOpen: () => {
             Swal.showLoading();
        }
    });

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Accept': 'application/json'
        },
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if(data.success) {
            Swal.fire('Berhasil', data.message, 'success')
            .then(() => location.reload());
        } else {
            Swal.fire('Error', data.message || 'Gagal upload bukti', 'error');
        }
    })
    .catch(err => {
        Swal.fire('Error', err.message || 'Terjadi kesalahan sistem', 'error');
    });
});
const returnForm = document.getElementById('returnForm');
if (returnForm) {
    returnForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const formData = new FormData(this);
        const url = `{{ route('admin.aktivitas.permintaan-pengajuan.return', ['id' => $request->id]) }}`;
        
        // Show confirmation
        Swal.fire({
            title: 'Konfirmasi Pengembalian?',
            text: "Pastikan alat sudah diterima dengan baik. Stok akan ditambahkan.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#198754',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Ya, Konfirmasi'
        }).then((result) => {
            if (result.isConfirmed) {
                // Show Loading
                Swal.fire({
                    title: 'Memproses...',
                    allowOutsideClick: false,
                    didOpen: () => {
                         Swal.showLoading();
                    }
                });

                fetch(url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        return_time: formData.get('return_time'),
                        returned_quantity: formData.get('returned_quantity'),
                        return_notes: formData.get('return_notes')
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if(data.success) {
                        Swal.fire('Berhasil', data.message, 'success')
                        .then(() => location.reload());
                    } else {
                        Swal.fire('Error', data.message || 'Gagal memproses pengembalian', 'error');
                    }
                })
                .catch(err => {
                    Swal.fire('Error', err.message || 'Terjadi kesalahan sistem', 'error');
                });
            }
        });
    });
}
function submitInDeliveryWithSupir() {
    const supirEl = document.getElementById('assigned_supir_id');
    const supirId = supirEl ? supirEl.value : '';
    if (!supirId) {
        Swal.fire('Perhatian', 'Silakan pilih supir atau petugas yang tersedia terlebih dahulu.', 'warning');
        return;
    }

    const url = `{{ route('admin.aktivitas.update-status', ['type' => $type, 'id' => $request->id]) }}`;
    Swal.fire({
        title: 'Memproses...',
        allowOutsideClick: false,
        didOpen: () => { Swal.showLoading(); }
    });

    fetch(url, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': '{{ csrf_token() }}',
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: JSON.stringify({
            status: 'in_delivery',
            assigned_supir_id: supirId
        })
    })
    .then(async response => {
        const isJson = response.headers.get('content-type')?.includes('application/json');
        const data = isJson ? await response.json() : null;
        if (!response.ok) {
            throw new Error((data && data.message) || 'Gagal menugaskan petugas dan memperbarui status.');
        }
        return data;
    })
    .then(data => {
        if (data && data.success) {
            Swal.fire({
                title: 'Berhasil',
                text: data.message || 'Petugas berhasil ditugaskan dan pesanan diberangkatkan.',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false
            }).then(() => location.reload());
        } else {
            Swal.fire('Error', (data && data.message) || 'Gagal memperbarui status.', 'error');
        }
    })
    .catch(err => {
        Swal.fire('Error', err.message || 'Terjadi kesalahan sistem.', 'error');
    });
}
</script>
@endsection

@push('scripts')
{{-- Peta kecil titik antar. Hanya dimuat kalau petanya memang dirender, supaya
     halaman detail pesanan yang diambil sendiri tidak memanggil Google Maps
     tanpa keperluan. --}}
@if(config('services.google_maps.api_key'))
@include('partials.google-maps-loader')
<script>SegiMaps.display(document.getElementById('peta-titik-pesanan'));</script>
@endif
@endpush
