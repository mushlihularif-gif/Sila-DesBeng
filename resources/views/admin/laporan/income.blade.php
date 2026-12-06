@extends('admin.layouts.admin')

@section('title', 'Laporan Pendapatan & Kas')

@section('content')
<style>
    .inc-hero-card {
        border-radius: 18px;
        background: linear-gradient(135deg, #4338ca 0%, #5b5ef7 56%, #7c83ff 100%);
        color: #fff;
        position: relative;
        overflow: hidden;
    }
    .inc-hero-amount {
        font-size: clamp(1.55rem, 3.1vw, 2.2rem);
        letter-spacing: -0.6px;
        line-height: 1.15;
    }
    .inc-hero-subcard {
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.22);
        border-radius: 14px;
        backdrop-filter: blur(6px);
        transition: background 0.18s ease;
    }
    .inc-hero-subcard:hover {
        background: rgba(255, 255, 255, 0.19);
    }
    .inc-unit-card {
        border-radius: 14px;
        border: 1px solid #eef1f6;
        background: #fff;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }
    .inc-unit-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(67, 89, 113, 0.08) !important;
    }
    .inc-detail-row {
        border: 1px solid #eef1f6;
        border-radius: 12px;
        padding: 0.9rem 1rem;
        transition: all 0.2s ease;
    }
    .inc-detail-row:hover {
        border-color: rgba(105, 108, 255, 0.35);
        background-color: #f9faff;
    }
    .inc-manual-card {
        border: 1px solid #eef1f6;
        border-radius: 14px;
        padding: 1rem;
        background: #fff;
        margin-bottom: 0.75rem;
    }
    .inc-filter-pill {
        border: 1px solid #e2e8f0;
        background: #fff;
        color: #566a7f;
        font-size: 0.78rem;
        font-weight: 600;
        transition: all 0.18s ease;
    }
    .inc-filter-pill:hover {
        background: #f5f6fa;
    }
    .inc-filter-pill.active-all {
        background: #5b5ef7;
        border-color: #5b5ef7;
        color: #fff;
    }
    .inc-filter-pill.active-income {
        background: #10b981;
        border-color: #10b981;
        color: #fff;
    }
    .inc-filter-pill.active-expense {
        background: #ef4444;
        border-color: #ef4444;
        color: #fff;
    }

    /* Segmented Mode Switcher inside Modal */
    .inc-segment-track {
        background: #f1f5f9;
        border-radius: 14px;
        padding: 4px;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 6px;
    }
    .inc-mode-btn {
        border: 1.5px solid transparent;
        background: transparent;
        color: #64748b;
        border-radius: 10px;
        padding: 0.55rem 0.75rem;
        font-size: 0.85rem;
        font-weight: 600;
        transition: all 0.18s ease;
    }
    .inc-mode-btn:hover {
        color: #334155;
    }
    .inc-mode-btn.active-income {
        background: #ffffff;
        border-color: #10b981;
        color: #059669;
        box-shadow: 0 2px 8px rgba(16, 185, 129, 0.16);
    }
    .inc-mode-btn.active-expense {
        background: #ffffff;
        border-color: #ef4444;
        color: #dc2626;
        box-shadow: 0 2px 8px rgba(239, 68, 68, 0.16);
    }

    /* Bulletproof Modal Flex Scrolling (Never Clips Footer on Laptop or Mobile) */
    #manualTransactionModal .modal-dialog {
        max-height: calc(100dvh - 1.75rem);
    }
    #manualTransactionModal .modal-content {
        max-height: calc(100dvh - 1.75rem);
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    #manualTransactionModal .modal-header,
    #manualTransactionModal .modal-footer {
        flex-shrink: 0;
        background: #fff;
    }
    #manualTransactionModal .modal-body {
        flex: 1 1 auto;
        overflow-y: auto;
        min-height: 0;
        -webkit-overflow-scrolling: touch;
    }
    .inc-modal-section-title {
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        color: #64748b;
    }
    .inc-total-box {
        border-radius: 14px;
        padding: 0.9rem 1rem;
        transition: all 0.2s ease;
    }
    .inc-total-box.is-income {
        background: #ecfdf5;
        border: 1px solid #a7f3d0;
    }
    .inc-total-box.is-expense {
        background: #fef2f2;
        border: 1px solid #fecaca;
    }
    .upload-zone-slim {
        border: 1.5px dashed #cbd5e1;
        border-radius: 12px;
        background: #fff;
        padding: 0.7rem 0.9rem;
        transition: all 0.18s ease;
        cursor: pointer;
    }
    .upload-zone-slim:hover {
        border-color: #5b5ef7;
        background: #f8faff;
    }

    /* Clean ApexCharts Custom Tooltip */
    .apexcharts-tooltip {
        background: #ffffff !important;
        border: 1px solid #e2e8f0 !important;
        box-shadow: 0 10px 25px rgba(15, 23, 42, 0.12) !important;
        border-radius: 12px !important;
        pointer-events: none !important;
    }
    .inc-chart-tooltip {
        padding: 10px 13px;
        min-width: 195px;
        font-family: inherit;
    }
    .inc-chart-tooltip-title {
        font-weight: 700;
        font-size: 0.8rem;
        color: #1e293b;
        margin-bottom: 6px;
        padding-bottom: 5px;
        border-bottom: 1px solid #f1f5f9;
    }
    .inc-chart-tooltip-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        font-size: 0.78rem;
        margin-bottom: 3px;
    }
    .inc-chart-tooltip-net {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        font-size: 0.8rem;
        font-weight: 700;
        margin-top: 6px;
        padding-top: 5px;
        border-top: 1px dashed #e2e8f0;
    }

    @media (max-width: 991.98px) {
        #manualTransactionModal .border-end-lg {
            border-right: none !important;
            border-bottom: 1px solid #eceef1;
        }
    }
    @media (min-width: 992px) {
        #manualTransactionModal .border-end-lg {
            border-right: 1px solid #eceef1;
        }
    }
    @media (max-width: 575.98px) {
        #manualTransactionModal .modal-dialog {
            margin: 0.5rem;
            max-height: calc(100dvh - 1rem);
        }
        #manualTransactionModal .modal-content {
            max-height: calc(100dvh - 1rem);
        }
        #manualTransactionModal .modal-footer {
            gap: 0.5rem;
        }
        #manualTransactionModal .modal-footer .btn {
            flex: 1 1 0;
            justify-content: center;
            padding-left: 0.75rem !important;
            padding-right: 0.75rem !important;
        }
        .inc-header-actions {
            display: grid !important;
            grid-template-columns: 1fr 1fr;
            width: 100%;
            gap: 0.5rem !important;
        }
        .inc-header-actions .dropdown,
        .inc-header-actions .dropdown > button,
        .inc-header-actions > a,
        .inc-header-actions > button {
            width: 100%;
            justify-content: center;
        }
        .inc-header-actions .inc-action-full {
            grid-column: 1 / -1;
        }
    }
</style>

@php
    $activeServices = $activeServices ?? [];
    $isRentalActive = collect($activeServices)->contains(fn($name) => str_contains(strtolower($name), 'alat'));
    $isGasActive = collect($activeServices)->contains(fn($name) => str_contains(strtolower($name), 'gas'));
    $isMobilActive = collect($activeServices)->contains(fn($name) => str_contains(strtolower($name), 'mobil') || str_contains(strtolower($name), 'transportasi'));
    $isFasilitasActive = collect($activeServices)->contains(fn($name) => str_contains(strtolower($name), 'fasilitas'));
    $totalActive = collect([$isRentalActive, $isGasActive, $isMobilActive, $isFasilitasActive])->filter()->count();

    $totalTrxYear = $totalTrxYear ?? (($rentalCount ?? 0) + ($gasCount ?? 0) + ($mobilCount ?? 0) + ($fasilitasCount ?? 0) + ($pasarCount ?? 0));
    $totalPengeluaran = (float) ($totalPengeluaran ?? 0);
    $expenseCount = (int) ($expenseCount ?? 0);
    $kasBersih = (float) ($kasBersih ?? ((float) $totalPendapatan - $totalPengeluaran));
    $kasBersihSign = $kasBersih < 0 ? '-' : '';
    $kasBersihAbs = abs($kasBersih);
    $incomeManualCount = (int) ($incomeManualCount ?? $manualReports->filter(fn($r) => ! $r->isExpense())->count());
    $expenseManualCount = (int) ($expenseManualCount ?? $manualReports->filter(fn($r) => $r->isExpense())->count());
    $pendingRefunds = $pendingRefunds ?? ['count' => 0, 'amount' => 0];
    $monthlyExpense = $monthlyExpense ?? array_fill_keys(array_keys($monthlyIncome ?? []), 0);
    $canWriteManual = auth()->user()?->role === 'admin_desa' && ! empty(auth()->user()?->region_id);

    $availableYearsList = is_array($availableYears) ? $availableYears : $availableYears->all();
    $hasPrevYearData = in_array((int) ($year - 1), array_map('intval', $availableYearsList), true);
    $hasAnyYearlyChartData = collect($monthlyIncome)->sum() > 0 || collect($monthlyExpense)->sum() > 0;
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <!-- Page Header -->
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold mb-1">
                <span class="text-muted fw-light">Laporan /</span> Laporan Pendapatan &amp; Kas
            </h4>
            <p class="text-muted small mb-0">Buku kas layanan desa: pemasukan terverifikasi, pengeluaran operasional, dan kas bersih tahun {{ $year }}.</p>
        </div>

        <div class="d-flex flex-wrap gap-2 align-items-center justify-content-start justify-content-lg-end inc-header-actions no-print">
            <!-- Tahun Dropdown -->
            <div class="dropdown inc-action-full">
                <button class="btn btn-white border shadow-sm rounded-pill px-3 d-inline-flex align-items-center gap-1" type="button" data-bs-toggle="dropdown">
                    <i class="bx bx-calendar text-primary"></i>
                    <span>Tahun {{ $year }}</span>
                    <i class="bx bx-chevron-down"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3">
                    @foreach($availableYears as $optYear)
                        <li>
                            <a class="dropdown-item {{ $optYear == $year ? 'active' : '' }}" href="{{ route('admin.laporan.pendapatan', ['year' => $optYear]) }}">
                                Tahun {{ $optYear }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>

            @if($totalActive > 0 && $canWriteManual)
            <button type="button" class="btn btn-success shadow-sm rounded-pill px-3 d-inline-flex align-items-center gap-1" onclick="openManualModal('income')">
                <i class="bx bx-plus"></i>
                <span>Pemasukan</span>
            </button>
            <button type="button" class="btn btn-danger shadow-sm rounded-pill px-3 d-inline-flex align-items-center gap-1" onclick="openManualModal('expense')">
                <i class="bx bx-minus"></i>
                <span>Pengeluaran</span>
            </button>
            @endif

            <a href="{{ route('admin.laporan.pendapatan.riwayat') }}" class="btn btn-outline-primary shadow-sm rounded-pill px-3 d-inline-flex align-items-center gap-1">
                <i class="bx bx-history"></i>
                <span>Riwayat</span>
            </a>

            <button type="button" class="btn btn-primary shadow-sm rounded-pill px-3 d-inline-flex align-items-center gap-1" onclick="window.print()">
                <i class="bx bx-printer"></i>
                <span>Cetak</span>
            </button>
        </div>
    </div>

    <!-- Concise Info Note -->
    <div class="card bg-label-primary border-0 shadow-none rounded-4 mb-3">
        <div class="card-body py-3 px-3 px-md-4 d-flex align-items-start gap-3">
            <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" style="width: 36px; height: 36px;">
                <i class="bx bx-info-circle fs-5"></i>
            </div>
            <div class="small text-primary" style="line-height: 1.55; opacity: 0.95;">
                <strong>Rumus Buku Kas:</strong> <strong>Kas Bersih</strong> = <strong>Total Pemasukan</strong> (pembayaran terverifikasi + pemasukan manual) &minus; <strong>Total Pengeluaran Operasional</strong> (belanja stok, servis, biaya harian). Pesanan lunas yang dibatalkan otomatis dicabut dari pemasukan dan diproses di menu <a href="{{ route('admin.refunds.index') }}" class="fw-bold text-decoration-underline">Pengembalian Dana</a>.
            </div>
        </div>
    </div>

    @if(($pendingRefunds['count'] ?? 0) > 0)
    <!-- Pending Refund Reminder Banner -->
    <div class="card bg-label-warning border-0 shadow-none rounded-4 mb-4 no-print">
        <div class="card-body py-3 px-3 px-md-4 d-flex flex-column flex-md-row align-items-start align-items-md-center justify-content-between gap-3">
            <div class="d-flex align-items-start gap-3">
                <div class="bg-warning text-white rounded-circle d-flex align-items-center justify-content-center flex-shrink-0 shadow-sm" style="width: 36px; height: 36px;">
                    <i class="bx bx-undo fs-5"></i>
                </div>
                <div class="small text-dark" style="line-height: 1.5;">
                    <strong class="text-warning-emphasis">Ada {{ $pendingRefunds['count'] }} Pengembalian Dana Warga Belum Diselesaikan (Rp {{ number_format($pendingRefunds['amount'], 0, ',', '.') }})</strong><br>
                    <span class="text-muted">Nominal pesanan batal ini sudah otomatis dikeluarkan dari pemasukan desa. Kembalikan uangnya ke warga lalu unggah bukti di menu Pengembalian Dana.</span>
                </div>
            </div>
            <a href="{{ route('admin.refunds.index') }}" class="btn btn-warning btn-sm rounded-pill px-3 fw-semibold text-white flex-shrink-0">
                <i class="bx bx-right-arrow-alt me-1"></i>Kelola Pengembalian
            </a>
        </div>
    </div>
    @endif

    @if($totalActive === 0)
        <div class="card border-0 shadow-sm rounded-4 p-4 p-md-5 text-center mt-4">
            <div class="avatar avatar-lg bg-label-warning text-warning rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 64px;">
                <i class="bx bx-info-circle fs-1"></i>
            </div>
            <h5 class="fw-bold text-dark mb-2">Saat Ini Layanan Belum Diaktifkan</h5>
            <p class="text-muted mb-3">Silakan aktifkan minimal satu layanan pada menu Aktivasi &amp; Katalog Unit.</p>
            @if(auth()->user()->role === 'admin_desa')
                <div>
                    <a href="{{ route('admin.region-settings.index') }}" class="btn btn-primary rounded-pill px-4">
                        <i class="bx bx-slider-alt me-1"></i>Aktivasi Unit Layanan
                    </a>
                </div>
            @endif
        </div>
    @else

    <!-- Hero Buku Kas (Kas Bersih + Pemasukan + Pengeluaran) -->
    <div class="card inc-hero-card border-0 shadow-sm mb-4 mt-2">
        <div class="position-absolute rounded-circle" style="width: 260px; height: 260px; right: -70px; top: -100px; background: rgba(255,255,255,0.09); pointer-events: none;"></div>
        <div class="position-absolute rounded-circle" style="width: 180px; height: 180px; right: 70px; bottom: -90px; background: rgba(255,255,255,0.07); pointer-events: none;"></div>
        <div class="card-body p-3 p-md-4 position-relative">
            <div class="row align-items-center g-3 mb-3">
                <div class="col-12 col-md-8">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <span class="badge rounded-pill px-3 py-1" style="background: rgba(255,255,255,0.22); font-size: 0.74rem;">
                            <i class="bx bx-wallet me-1"></i>Kas Bersih Layanan Tahun {{ $year }}
                        </span>
                        @if($kasBersih < 0)
                            <span class="badge bg-danger rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                <i class="bx bx-error-circle me-1"></i>Pengeluaran Melebihi Pemasukan
                            </span>
                        @elseif($hasPrevYearData)
                            @if($growth['total'] > 0)
                                <span class="badge bg-success rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                    <i class="bx bx-trending-up me-1"></i>Pemasukan +{{ number_format($growth['total'], 1) }}% vs {{ $year - 1 }}
                                </span>
                            @elseif($growth['total'] < 0)
                                <span class="badge bg-danger rounded-pill px-2 py-1" style="font-size: 0.72rem;">
                                    <i class="bx bx-trending-down me-1"></i>Pemasukan {{ number_format($growth['total'], 1) }}% vs {{ $year - 1 }}
                                </span>
                            @endif
                        @endif
                    </div>
                    <h2 class="fw-bold text-white inc-hero-amount mb-1">
                        {{ $kasBersihSign }}Rp <span class="count-up-rupiah" data-value="{{ $kasBersihAbs }}">{{ number_format($kasBersihAbs, 0, ',', '.') }}</span>
                    </h2>
                    <small style="opacity: 0.88;">
                        Selisih Total Pemasukan ({{ $totalTrxYear }} transaksi) &minus; Total Pengeluaran Operasional ({{ $expenseCount }} catatan)
                    </small>
                </div>
                <div class="col-12 col-md-4 text-start text-md-end no-print">
                    <a href="{{ route('admin.laporan.pendapatan.riwayat') }}" class="btn btn-light rounded-pill px-4 fw-semibold text-primary shadow-sm mb-2">
                        <i class="bx bx-list-ul me-1"></i>Lihat Rincian Kas
                    </a>
                    <div class="d-flex flex-wrap gap-1 justify-content-start justify-content-md-end">
                        <a href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => 'hari_ini']) }}" class="badge rounded-pill text-white text-decoration-none px-2 py-1" style="background: rgba(255,255,255,0.2); font-size: 0.72rem;">Hari Ini</a>
                        <a href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => 'minggu_ini']) }}" class="badge rounded-pill text-white text-decoration-none px-2 py-1" style="background: rgba(255,255,255,0.2); font-size: 0.72rem;">Minggu Ini</a>
                        <a href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => 'bulan_ini']) }}" class="badge rounded-pill text-white text-decoration-none px-2 py-1" style="background: rgba(255,255,255,0.2); font-size: 0.72rem;">Bulan Ini</a>
                    </div>
                </div>
            </div>

            <!-- Breakdown Pemasukan vs Pengeluaran -->
            <div class="row g-2 g-md-3">
                <div class="col-12 col-sm-6">
                    <div class="inc-hero-subcard p-3 h-100 d-flex align-items-center justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="small fw-semibold text-uppercase mb-1" style="font-size: 0.68rem; opacity: 0.86;">
                                <i class="bx bx-down-arrow-circle me-1"></i>Total Pemasukan
                            </div>
                            <h5 class="fw-bold text-white mb-0">
                                +Rp <span class="count-up-rupiah" data-value="{{ $totalPendapatan }}">{{ number_format($totalPendapatan, 0, ',', '.') }}</span>
                            </h5>
                            <small style="font-size: 0.73rem; opacity: 0.85;">
                                {{ $totalActive }} unit aktif &amp; {{ $incomeManualCount }} manual ({{ $totalTrxYear }} trx)
                            </small>
                        </div>
                        <span class="badge rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px; background: rgba(16, 185, 129, 0.32); color: #d1fae5;">
                            <i class="bx bx-trending-up fs-5"></i>
                        </span>
                    </div>
                </div>
                <div class="col-12 col-sm-6">
                    <div class="inc-hero-subcard p-3 h-100 d-flex align-items-center justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="small fw-semibold text-uppercase mb-1" style="font-size: 0.68rem; opacity: 0.86;">
                                <i class="bx bx-up-arrow-circle me-1"></i>Total Pengeluaran Operasional
                            </div>
                            <h5 class="fw-bold text-white mb-0">
                                -Rp <span class="count-up-rupiah" data-value="{{ $totalPengeluaran }}">{{ number_format($totalPengeluaran, 0, ',', '.') }}</span>
                            </h5>
                            <small style="font-size: 0.73rem; opacity: 0.85;">
                                {{ $expenseCount }} catatan belanja stok, perawatan &amp; operasional
                            </small>
                        </div>
                        <span class="badge rounded-circle d-flex align-items-center justify-content-center flex-shrink-0" style="width: 38px; height: 38px; background: rgba(239, 68, 68, 0.32); color: #fee2e2;">
                            <i class="bx bx-trending-down fs-5"></i>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Per-Unit Summary Cards (Pemasukan per Unit Layanan) -->
    <div class="row g-3 mb-4">
        @if($isRentalActive)
        <div class="col-6 col-lg-3">
            <div class="card inc-unit-card shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">Penyewaan Alat</span>
                        <div class="avatar avatar-sm bg-label-warning rounded-3 d-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                            <img src="{{ asset('User/img/elemen/F1.png') }}" style="width: 20px; height: 20px; object-fit: contain;" alt="">
                        </div>
                    </div>
                    <h5 class="fw-bold text-dark mb-1" style="font-size: 1.05rem;">
                        Rp <span class="count-up-rupiah" data-value="{{ $totalPenyewaan }}">{{ number_format($totalPenyewaan, 0, ',', '.') }}</span>
                    </h5>
                    <div class="small text-muted d-flex align-items-center gap-1" style="font-size: 0.74rem;">
                        @if($growth['rental'] > 0)
                            <span class="text-success fw-semibold"><i class="bx bx-trending-up"></i> +{{ number_format($growth['rental'], 1) }}%</span>
                        @elseif($growth['rental'] < 0)
                            <span class="text-danger fw-semibold"><i class="bx bx-trending-down"></i> {{ number_format($growth['rental'], 1) }}%</span>
                        @else
                            <span class="text-secondary fw-semibold">0%</span>
                        @endif
                        <span>&middot; {{ $rentalCount ?? 0 }} trx</span>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($isGasActive)
        <div class="col-6 col-lg-3">
            <div class="card inc-unit-card shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">Penjualan Gas</span>
                        <div class="avatar avatar-sm bg-label-info rounded-3 d-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                            <img src="{{ asset('User/img/elemen/F2.png') }}" style="width: 20px; height: 20px; object-fit: contain;" alt="">
                        </div>
                    </div>
                    <h5 class="fw-bold text-dark mb-1" style="font-size: 1.05rem;">
                        Rp <span class="count-up-rupiah" data-value="{{ $totalGas }}">{{ number_format($totalGas, 0, ',', '.') }}</span>
                    </h5>
                    <div class="small text-muted d-flex align-items-center gap-1" style="font-size: 0.74rem;">
                        @if($growth['gas'] > 0)
                            <span class="text-success fw-semibold"><i class="bx bx-trending-up"></i> +{{ number_format($growth['gas'], 1) }}%</span>
                        @elseif($growth['gas'] < 0)
                            <span class="text-danger fw-semibold"><i class="bx bx-trending-down"></i> {{ number_format($growth['gas'], 1) }}%</span>
                        @else
                            <span class="text-secondary fw-semibold">0%</span>
                        @endif
                        <span>&middot; {{ $gasCount ?? 0 }} trx</span>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($isMobilActive)
        <div class="col-6 col-lg-3">
            <div class="card inc-unit-card shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">Transportasi</span>
                        <div class="avatar avatar-sm bg-label-danger rounded-3 d-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                            <img src="{{ asset('User/img/elemen/mobil.png') }}" style="width: 20px; height: 20px; object-fit: contain;" alt="">
                        </div>
                    </div>
                    <h5 class="fw-bold text-dark mb-1" style="font-size: 1.05rem;">
                        Rp <span class="count-up-rupiah" data-value="{{ $totalMobil }}">{{ number_format($totalMobil, 0, ',', '.') }}</span>
                    </h5>
                    <div class="small text-muted d-flex align-items-center gap-1" style="font-size: 0.74rem;">
                        @if($growth['mobil'] > 0)
                            <span class="text-success fw-semibold"><i class="bx bx-trending-up"></i> +{{ number_format($growth['mobil'], 1) }}%</span>
                        @elseif($growth['mobil'] < 0)
                            <span class="text-danger fw-semibold"><i class="bx bx-trending-down"></i> {{ number_format($growth['mobil'], 1) }}%</span>
                        @else
                            <span class="text-secondary fw-semibold">0%</span>
                        @endif
                        <span>&middot; {{ $mobilCount ?? 0 }} trx</span>
                    </div>
                </div>
            </div>
        </div>
        @endif

        @if($isFasilitasActive)
        <div class="col-6 col-lg-3">
            <div class="card inc-unit-card shadow-sm h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">Fasilitas Umum</span>
                        <div class="avatar avatar-sm bg-label-success rounded-3 d-flex align-items-center justify-content-center" style="width: 34px; height: 34px;">
                            <img src="{{ asset('User/img/elemen/fasilitas.png') }}" style="width: 20px; height: 20px; object-fit: contain;" alt="">
                        </div>
                    </div>
                    <h5 class="fw-bold text-dark mb-1" style="font-size: 1.05rem;">
                        Rp <span class="count-up-rupiah" data-value="{{ $totalFasilitas ?? 0 }}">{{ number_format($totalFasilitas ?? 0, 0, ',', '.') }}</span>
                    </h5>
                    <div class="small text-muted d-flex align-items-center gap-1" style="font-size: 0.74rem;">
                        @if(($growth['fasilitas'] ?? 0) > 0)
                            <span class="text-success fw-semibold"><i class="bx bx-trending-up"></i> +{{ number_format($growth['fasilitas'] ?? 0, 1) }}%</span>
                        @elseif(($growth['fasilitas'] ?? 0) < 0)
                            <span class="text-danger fw-semibold"><i class="bx bx-trending-down"></i> {{ number_format($growth['fasilitas'] ?? 0, 1) }}%</span>
                        @else
                            <span class="text-secondary fw-semibold">0%</span>
                        @endif
                        <span>&middot; {{ $fasilitasCount ?? 0 }} trx</span>
                    </div>
                </div>
            </div>
        </div>
        @endif
    </div>

    <!-- Grafik Perbandingan Arus Kas Bulanan (Grouped Bar Chart) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-bottom py-3 px-3 px-md-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-2">
                    <div>
                        <h5 class="fw-bold mb-0 fs-6">Grafik Arus Kas Bulanan {{ $year }}</h5>
                        <small class="text-muted">Perbandingan batang berdampingan: <span class="text-success fw-semibold">Pemasukan</span> vs <span class="text-danger fw-semibold">Pengeluaran</span> tiap bulan</small>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-1 no-print">
                        <button type="button" class="btn btn-sm rounded-pill px-3 inc-filter-pill active-all" data-chart-mode="both" onclick="switchCashflowChart('both', this)">Gabungan</button>
                        <button type="button" class="btn btn-sm rounded-pill px-3 inc-filter-pill" data-chart-mode="income" onclick="switchCashflowChart('income', this)">Pemasukan</button>
                        <button type="button" class="btn btn-sm rounded-pill px-3 inc-filter-pill" data-chart-mode="expense" onclick="switchCashflowChart('expense', this)">Pengeluaran</button>
                    </div>
                </div>
                <div class="card-body p-3 p-md-4">
                    @if(! $hasAnyYearlyChartData)
                        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 bg-light rounded-3 px-3 py-2 mb-2 small text-muted">
                            <span><i class="bx bx-bar-chart-alt-2 text-primary me-1"></i>Belum ada transaksi tercatat di tahun {{ $year }}. Grafik akan terisi otomatis saat ada pemasukan atau pengeluaran.</span>
                        </div>
                    @endif
                    <div id="kinerjaChart" style="min-height: 300px;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Rincian Per Unit (Bulan Terpilih) + Proporsi Donut -->
    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-bottom py-3 px-3 px-md-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="fw-bold mb-0 fs-6">Detail Pendapatan &amp; Kas Bulanan</h5>
                        <small class="text-muted">Kontribusi tiap unit dan kas bersih pada bulan terpilih</small>
                    </div>
                    <select id="pendapatan-month" class="form-select form-select-sm bg-light border fw-medium no-print" style="width: auto;">
                        @foreach(['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'] as $index => $month)
                            <option value="{{ $index + 1 }}" {{ ($index + 1) == ($totalPendapatanData['month'] ?? date('m')) ? 'selected' : '' }}>
                                {{ $month }} {{ $totalPendapatanData['year'] ?? $year }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="card-body p-3 p-md-4 d-flex flex-column gap-3">
                    @if($isRentalActive)
                    <div class="inc-detail-row d-flex align-items-center gap-3">
                        <div class="avatar bg-label-warning rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                            <img src="{{ asset('User/img/elemen/F1.png') }}" style="width: 24px; height: 24px; object-fit: contain;" alt="">
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                <span class="fw-bold text-dark">Unit Penyewaan Alat</span>
                                <span class="fw-bold text-dark">Rp <span class="count-up-rupiah" data-value="{{ $totalPendapatanData['rental']['revenue'] ?? 0 }}">{{ number_format($totalPendapatanData['rental']['revenue'] ?? 0, 0, ',', '.') }}</span></span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-warning" role="progressbar" style="width: {{ $totalPendapatanData['rental']['percentage'] ?? 0 }}%"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted small">
                                <span><span class="count-up" data-value="{{ $totalPendapatanData['rental']['transactions'] ?? 0 }}">{{ $totalPendapatanData['rental']['transactions'] ?? 0 }}</span> Transaksi</span>
                                <span>{{ $totalPendapatanData['rental']['percentage'] ?? 0 }}% dari Total</span>
                            </div>
                        </div>
                    </div>
                    @endif

                    @if($isGasActive)
                    <div class="inc-detail-row d-flex align-items-center gap-3">
                        <div class="avatar bg-label-info rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                            <img src="{{ asset('User/img/elemen/F2.png') }}" style="width: 24px; height: 24px; object-fit: contain;" alt="">
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                <span class="fw-bold text-dark">Unit Penjualan Gas</span>
                                <span class="fw-bold text-dark">Rp <span class="count-up-rupiah" data-value="{{ $totalPendapatanData['gas']['revenue'] ?? 0 }}">{{ number_format($totalPendapatanData['gas']['revenue'] ?? 0, 0, ',', '.') }}</span></span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-info" role="progressbar" style="width: {{ $totalPendapatanData['gas']['percentage'] ?? 0 }}%"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted small">
                                <span><span class="count-up" data-value="{{ $totalPendapatanData['gas']['transactions'] ?? 0 }}">{{ $totalPendapatanData['gas']['transactions'] ?? 0 }}</span> Transaksi</span>
                                <span>{{ $totalPendapatanData['gas']['percentage'] ?? 0 }}% dari Total</span>
                            </div>
                        </div>
                    </div>
                    @endif

                    @if($isMobilActive)
                    <div class="inc-detail-row d-flex align-items-center gap-3">
                        <div class="avatar bg-label-danger rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                            <img src="{{ asset('User/img/elemen/mobil.png') }}" style="width: 24px; height: 24px; object-fit: contain;" alt="">
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                <span class="fw-bold text-dark">Unit Sewa Transportasi</span>
                                <span class="fw-bold text-dark">Rp <span class="count-up-rupiah" data-value="{{ $totalPendapatanData['mobil']['revenue'] ?? 0 }}">{{ number_format($totalPendapatanData['mobil']['revenue'] ?? 0, 0, ',', '.') }}</span></span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-danger" role="progressbar" style="width: {{ $totalPendapatanData['mobil']['percentage'] ?? 0 }}%"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted small">
                                <span><span class="count-up" data-value="{{ $totalPendapatanData['mobil']['transactions'] ?? 0 }}">{{ $totalPendapatanData['mobil']['transactions'] ?? 0 }}</span> Transaksi</span>
                                <span>{{ $totalPendapatanData['mobil']['percentage'] ?? 0 }}% dari Total</span>
                            </div>
                        </div>
                    </div>
                    @endif

                    @if($isFasilitasActive)
                    <div class="inc-detail-row d-flex align-items-center gap-3">
                        <div class="avatar bg-label-success rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                            <img src="{{ asset('User/img/elemen/fasilitas.png') }}" style="width: 24px; height: 24px; object-fit: contain;" alt="">
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                <span class="fw-bold text-dark">Unit Fasilitas Umum</span>
                                <span class="fw-bold text-dark">Rp <span class="count-up-rupiah" data-value="{{ $totalPendapatanData['fasilitas']['revenue'] ?? 0 }}">{{ number_format($totalPendapatanData['fasilitas']['revenue'] ?? 0, 0, ',', '.') }}</span></span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-success" role="progressbar" style="width: {{ $totalPendapatanData['fasilitas']['percentage'] ?? 0 }}%"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted small">
                                <span><span class="count-up" data-value="{{ $totalPendapatanData['fasilitas']['transactions'] ?? 0 }}">{{ $totalPendapatanData['fasilitas']['transactions'] ?? 0 }}</span> Transaksi</span>
                                <span>{{ $totalPendapatanData['fasilitas']['percentage'] ?? 0 }}% dari Total</span>
                            </div>
                        </div>
                    </div>
                    @endif

                    @if(($totalPendapatanData['lainnya']['revenue'] ?? 0) > 0)
                    <div class="inc-detail-row d-flex align-items-center gap-3">
                        <div class="avatar bg-label-secondary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 42px; height: 42px;">
                            <i class="bx bx-money fs-4 text-secondary"></i>
                        </div>
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-1 mb-1">
                                <span class="fw-bold text-dark">Pendapatan Lainnya (Manual)</span>
                                <span class="fw-bold text-dark">Rp <span class="count-up-rupiah" data-value="{{ $totalPendapatanData['lainnya']['revenue'] ?? 0 }}">{{ number_format($totalPendapatanData['lainnya']['revenue'] ?? 0, 0, ',', '.') }}</span></span>
                            </div>
                            <div class="progress mb-2" style="height: 6px;">
                                <div class="progress-bar bg-secondary" role="progressbar" style="width: {{ $totalPendapatanData['lainnya']['percentage'] ?? 0 }}%"></div>
                            </div>
                            <div class="d-flex justify-content-between text-muted small">
                                <span><span class="count-up" data-value="{{ $totalPendapatanData['lainnya']['transactions'] ?? 0 }}">{{ $totalPendapatanData['lainnya']['transactions'] ?? 0 }}</span> Transaksi</span>
                                <span>{{ $totalPendapatanData['lainnya']['percentage'] ?? 0 }}% dari Total</span>
                            </div>
                        </div>
                    </div>
                    @endif

                    @php
                        $mIncome = (float) ($totalPendapatanData['total']['revenue'] ?? 0);
                        $mExpense = (float) ($totalPendapatanData['expenses']['total'] ?? 0);
                        $mNet = (float) ($totalPendapatanData['net_balance'] ?? ($mIncome - $mExpense));
                        $mNetSign = $mNet < 0 ? '-' : '';
                    @endphp
                    <div class="row g-2 pt-2 mt-1 border-top">
                        <div class="col-12 col-sm-4">
                            <div class="rounded-3 bg-label-success px-3 py-2 h-100">
                                <small class="text-success fw-semibold d-block" style="font-size: 0.7rem;">Pemasukan Bulan Ini</small>
                                <div class="fw-bold text-success">+Rp {{ number_format($mIncome, 0, ',', '.') }}</div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-4">
                            <div class="rounded-3 bg-label-danger px-3 py-2 h-100">
                                <small class="text-danger fw-semibold d-block" style="font-size: 0.7rem;">Pengeluaran Bulan Ini</small>
                                <div class="fw-bold text-danger">-Rp {{ number_format($mExpense, 0, ',', '.') }}</div>
                            </div>
                        </div>
                        <div class="col-12 col-sm-4">
                            <div class="rounded-3 {{ $mNet < 0 ? 'bg-label-danger' : 'bg-label-primary' }} px-3 py-2 h-100">
                                <small class="{{ $mNet < 0 ? 'text-danger' : 'text-primary' }} fw-semibold d-block" style="font-size: 0.7rem;">Kas Bersih Bulan Ini</small>
                                <div class="fw-bold {{ $mNet < 0 ? 'text-danger' : 'text-primary' }}">{{ $mNetSign }}Rp {{ number_format(abs($mNet), 0, ',', '.') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-bottom py-3 px-3 px-md-4">
                    <h5 class="fw-bold mb-0 fs-6">Proporsi Pendapatan</h5>
                    <small class="text-muted">Distribusi bulan terpilih</small>
                </div>
                <div class="card-body d-flex align-items-center justify-content-center p-3 p-md-4">
                    <div id="pendapatanPieChart" style="width: 100%;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Buku Catatan Manual (Pemasukan & Pengeluaran Operasional) -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">
        <div class="card-header bg-white border-bottom py-3 px-3 px-md-4 d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3">
            <div>
                <h5 class="fw-bold mb-0 fs-6">Buku Catatan Manual (Pemasukan &amp; Pengeluaran)</h5>
                <small class="text-muted">Pemasukan offline di luar pesanan aplikasi dan pengeluaran operasional desa tahun {{ $year }}</small>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 no-print">
                <div class="d-inline-flex flex-wrap gap-1" role="group" aria-label="Filter catatan manual">
                    <button type="button" class="btn btn-sm rounded-pill px-3 inc-filter-pill active-all" data-manual-filter="all" onclick="filterManualRows('all', this)">
                        Semua ({{ $manualReports->count() }})
                    </button>
                    <button type="button" class="btn btn-sm rounded-pill px-3 inc-filter-pill" data-manual-filter="income" onclick="filterManualRows('income', this)">
                        Pemasukan ({{ $incomeManualCount }})
                    </button>
                    <button type="button" class="btn btn-sm rounded-pill px-3 inc-filter-pill" data-manual-filter="expense" onclick="filterManualRows('expense', this)">
                        Pengeluaran ({{ $expenseManualCount }})
                    </button>
                </div>
                @if($canWriteManual)
                <div class="d-inline-flex gap-1">
                    <button type="button" class="btn btn-sm btn-success rounded-pill px-3" onclick="openManualModal('income')">
                        <i class="bx bx-plus me-1"></i>Pemasukan
                    </button>
                    <button type="button" class="btn btn-sm btn-danger rounded-pill px-3" onclick="openManualModal('expense')">
                        <i class="bx bx-minus me-1"></i>Pengeluaran
                    </button>
                </div>
                @endif
            </div>
        </div>

        <div class="card-body p-0">
            @if($manualReports->isEmpty())
                <div class="text-center py-5 px-3">
                    <div class="avatar avatar-lg bg-light text-muted rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 60px; height: 60px;">
                        <i class="bx bx-notepad fs-2 opacity-50"></i>
                    </div>
                    <h6 class="text-dark fw-bold mb-1">Belum Ada Catatan Kas Manual</h6>
                    <p class="text-muted small mb-3">Catat pemasukan di luar pesanan aplikasi atau pengeluaran operasional desa (beli stok gas, servis mobil, konsumsi, dll.) lengkap dengan kategorinya.</p>
                    @if($canWriteManual)
                    <div class="d-flex flex-wrap justify-content-center gap-2 no-print">
                        <button type="button" class="btn btn-sm btn-success rounded-pill px-4" onclick="openManualModal('income')">
                            <i class="bx bx-plus me-1"></i>Catat Pemasukan
                        </button>
                        <button type="button" class="btn btn-sm btn-danger rounded-pill px-4" onclick="openManualModal('expense')">
                            <i class="bx bx-minus me-1"></i>Catat Pengeluaran
                        </button>
                    </div>
                    @endif
                </div>
            @else
                <!-- Desktop Table -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4 py-3 text-secondary text-uppercase small fw-bold">Tanggal</th>
                                <th class="py-3 text-secondary text-uppercase small fw-bold">Jenis</th>
                                <th class="py-3 text-secondary text-uppercase small fw-bold">Item, Kategori &amp; Keterangan</th>
                                <th class="py-3 text-secondary text-uppercase small fw-bold">Nominal</th>
                                <th class="py-3 text-secondary text-uppercase small fw-bold">Bukti</th>
                                @if($canWriteManual)
                                <th class="text-end pe-4 py-3 text-secondary text-uppercase small fw-bold no-print">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($manualReports as $report)
                            @php
                                $isExp = $report->isExpense();
                                $rowType = $isExp ? 'expense' : 'income';
                                $lineTotal = (float) ($report->amount * $report->quantity);
                            @endphp
                            <tr class="manual-entry-row" data-entry-type="{{ $rowType }}">
                                <td class="ps-4">
                                    <div class="fw-semibold text-dark">{{ $report->transaction_date->format('d M Y') }}</div>
                                    <small class="text-muted">{{ $report->created_at ? $report->created_at->format('H:i') : '-' }}</small>
                                </td>
                                <td>
                                    @if($isExp)
                                        <span class="badge bg-label-danger rounded-pill px-2 py-1 fw-bold" style="font-size: 0.7rem;">
                                            <i class="bx bx-up-arrow-alt me-1"></i>KELUAR
                                        </span>
                                    @else
                                        <span class="badge bg-label-success rounded-pill px-2 py-1 fw-bold" style="font-size: 0.7rem;">
                                            <i class="bx bx-down-arrow-alt me-1"></i>MASUK
                                        </span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex align-items-start gap-2">
                                        <span class="avatar avatar-sm {{ $isExp ? 'bg-label-danger' : 'bg-light' }} rounded-circle d-inline-flex align-items-center justify-content-center flex-shrink-0 mt-1" style="width: 34px; height: 34px;">
                                            @if($report->category == 'belanja_stok') <i class="bx bx-cart-alt text-danger"></i>
                                            @elseif($report->category == 'perawatan') <i class="bx bx-cog text-warning"></i>
                                            @elseif($report->category == 'operasional') <i class="bx bx-briefcase text-primary"></i>
                                            @elseif($report->category == 'penyewaan') <i class="bx bx-wrench text-warning"></i>
                                            @elseif($report->category == 'gas') <i class="bx bxs-gas-pump text-info"></i>
                                            @elseif($report->category == 'mobil') <i class="bx bx-car text-danger"></i>
                                            @elseif($report->category == 'fasilitas') <i class="bx bx-buildings text-success"></i>
                                            @else <i class="bx bx-tag-alt text-secondary"></i> @endif
                                        </span>
                                        <div>
                                            <div class="fw-semibold text-dark">{{ $report->name }}</div>
                                            <small class="text-muted d-block">{{ $report->category_label }} &bull; {{ $report->quantity }} Unit &times; Rp {{ number_format($report->amount, 0, ',', '.') }}</small>
                                            @if(filled($report->description))
                                                <div class="small text-secondary mt-1" style="max-width: 420px; line-height: 1.4;">
                                                    <i class="bx bx-note text-muted me-1"></i>{{ $report->description }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold {{ $isExp ? 'text-danger' : 'text-success' }}">
                                        {{ $isExp ? '-' : '+' }}Rp {{ number_format($lineTotal, 0, ',', '.') }}
                                    </div>
                                    <small class="text-muted">{{ ucfirst($report->payment_method) }}</small>
                                </td>
                                <td>
                                    @if($report->proof_image)
                                        <button type="button" class="btn btn-sm btn-light border rounded-pill px-3"
                                                data-proof="{{ route('admin.laporan.manual.proof', $report->id) }}"
                                                data-title="{{ $report->name }}"
                                                onclick="viewProof(this.dataset.proof, this.dataset.title)">
                                            <i class="bx bx-image-alt me-1"></i>Lihat
                                        </button>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                                @if($canWriteManual)
                                <td class="text-end pe-4 no-print">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-2"
                                                title="Edit"
                                                data-id="{{ $report->id }}"
                                                data-entry-type="{{ $rowType }}"
                                                data-name="{{ $report->name }}"
                                                data-category="{{ $report->category }}"
                                                data-custom-category="{{ $report->custom_category ?? '' }}"
                                                data-payment-method="{{ $report->payment_method }}"
                                                data-description="{{ $report->description }}"
                                                data-amount="{{ $report->amount }}"
                                                data-quantity="{{ $report->quantity }}"
                                                data-date="{{ $report->transaction_date->format('Y-m-d') }}"
                                                onclick="editManualTransaction(this)">
                                            <i class="bx bx-edit"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2"
                                                title="Hapus"
                                                onclick="deleteManualTransaction({{ $report->id }})">
                                            <i class="bx bx-trash"></i>
                                        </button>
                                    </div>
                                </td>
                                @endif
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="d-md-none p-3">
                    @foreach($manualReports as $report)
                    @php
                        $isExp = $report->isExpense();
                        $rowType = $isExp ? 'expense' : 'income';
                        $lineTotal = (float) ($report->amount * $report->quantity);
                    @endphp
                    <div class="inc-manual-card shadow-xs manual-entry-row" data-entry-type="{{ $rowType }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div>
                                <div class="d-flex align-items-center gap-1 mb-1">
                                    <span class="badge {{ $isExp ? 'bg-label-danger' : 'bg-label-success' }} rounded-pill" style="font-size: 0.68rem;">
                                        {{ $isExp ? 'KELUAR' : 'MASUK' }}
                                    </span>
                                    <span class="badge bg-label-secondary rounded-pill" style="font-size: 0.68rem;">{{ ucfirst($report->payment_method) }}</span>
                                </div>
                                <div class="fw-bold text-dark">{{ $report->name }}</div>
                                <small class="text-muted">{{ $report->category_label }} &bull; {{ $report->quantity }} Unit &bull; {{ $report->transaction_date->format('d M Y') }}</small>
                            </div>
                        </div>
                        @if(filled($report->description))
                            <div class="small text-secondary bg-light rounded-3 px-2 py-1 mb-2">
                                <i class="bx bx-note text-muted me-1"></i>{{ $report->description }}
                            </div>
                        @endif
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <div class="fw-bold {{ $isExp ? 'text-danger' : 'text-success' }}">
                                {{ $isExp ? '-' : '+' }}Rp {{ number_format($lineTotal, 0, ',', '.') }}
                            </div>
                            <div class="d-flex gap-1 no-print">
                                @if($report->proof_image)
                                    <button type="button" class="btn btn-sm btn-light border rounded-pill px-2"
                                            data-proof="{{ route('admin.laporan.manual.proof', $report->id) }}"
                                            data-title="{{ $report->name }}"
                                            onclick="viewProof(this.dataset.proof, this.dataset.title)">
                                        <i class="bx bx-image-alt"></i>
                                    </button>
                                @endif
                                @if($canWriteManual)
                                <button type="button" class="btn btn-sm btn-outline-warning rounded-pill px-2"
                                        data-id="{{ $report->id }}"
                                        data-entry-type="{{ $rowType }}"
                                        data-name="{{ $report->name }}"
                                        data-category="{{ $report->category }}"
                                        data-custom-category="{{ $report->custom_category ?? '' }}"
                                        data-payment-method="{{ $report->payment_method }}"
                                        data-description="{{ $report->description }}"
                                        data-amount="{{ $report->amount }}"
                                        data-quantity="{{ $report->quantity }}"
                                        data-date="{{ $report->transaction_date->format('Y-m-d') }}"
                                        onclick="editManualTransaction(this)">
                                    <i class="bx bx-edit"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-2"
                                        onclick="deleteManualTransaction({{ $report->id }})">
                                    <i class="bx bx-trash"></i>
                                </button>
                                @endif
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>

                <div id="manualFilterEmpty" class="text-center py-4 px-3 d-none">
                    <p class="text-muted small mb-0">Tidak ada catatan yang cocok pada filter ini.</p>
                </div>
            @endif
        </div>
    </div>
    @endif
</div>

@push('modals')
<!-- Redesigned Manual Transaction Modal (Direct Flex Form = Footer Always Pinned & Clickable!) -->
<div class="modal fade" id="manualTransactionModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <form id="manualTransactionForm" class="modal-content border-0 shadow-lg rounded-4" enctype="multipart/form-data">
            <!-- Fixed Modal Header -->
            <div class="modal-header border-bottom py-3 px-3 px-md-4">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    <div id="modalHeaderIcon" class="avatar bg-label-success text-success rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 40px; height: 40px;">
                        <i class="bx bx-receipt fs-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h5 class="modal-title fw-bold text-dark mb-0 fs-6 text-truncate" id="modalTitle">Catat Pemasukan Manual</h5>
                        <small class="text-muted d-block text-truncate" id="modalSubtitle">Pemasukan tunai/transfer di luar pesanan aplikasi</small>
                    </div>
                </div>
                <button type="button" class="btn-close flex-shrink-0" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <!-- Scrollable Modal Body -->
            <div class="modal-body p-0">
                <input type="hidden" id="transactionId" name="id">
                <input type="hidden" id="entry_type" name="entry_type" value="income">

                <!-- Segmented Mode Switcher -->
                <div class="px-3 px-md-4 py-3 border-bottom bg-white">
                    <div class="inc-segment-track">
                        <button type="button" id="btnModeIncome" class="btn inc-mode-btn active-income d-flex align-items-center justify-content-center gap-2" onclick="setManualEntryType('income')">
                            <i class="bx bx-down-arrow-circle fs-5"></i>
                            <span>Pemasukan</span>
                        </button>
                        <button type="button" id="btnModeExpense" class="btn inc-mode-btn d-flex align-items-center justify-content-center gap-2" onclick="setManualEntryType('expense')">
                            <i class="bx bx-up-arrow-circle fs-5"></i>
                            <span>Pengeluaran</span>
                        </button>
                    </div>
                </div>

                <div class="row g-0">
                    <!-- Panel Kiri: Informasi Transaksi -->
                    <div class="col-12 col-lg-7 border-end-lg p-3 p-md-4 bg-white">
                        <div class="inc-modal-section-title mb-3 d-flex align-items-center gap-1">
                            <i class="bx bx-detail text-primary fs-6"></i>
                            <span>Rincian Transaksi</span>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-sm-5">
                                <label class="form-label fw-semibold text-dark small mb-1" for="transaction_date">Tanggal <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="transaction_date" name="transaction_date" value="{{ date('Y-m-d') }}" max="{{ date('Y-m-d') }}" required>
                            </div>
                            <div class="col-12 col-sm-7">
                                <label class="form-label fw-semibold text-dark small mb-1" for="category" id="categoryLabel">Kategori Pemasukan <span class="text-danger">*</span></label>
                                <select class="form-select" id="category" name="category" required onchange="toggleCustomCategoryField(true)">
                                    <option value="">Pilih Kategori...</option>
                                    <option value="belanja_stok" data-scope="expense" hidden disabled>Belanja Stok Barang / Gas</option>
                                    <option value="perawatan" data-scope="expense" hidden disabled>Perawatan &amp; Servis Aset</option>
                                    <option value="operasional" data-scope="expense" hidden disabled>Biaya Operasional Desa</option>
                                    @if($isRentalActive || $totalActive === 0)
                                        <option value="penyewaan" data-scope="both">Penyewaan Alat</option>
                                    @endif
                                    @if($isGasActive || $totalActive === 0)
                                        <option value="gas" data-scope="both">Penjualan Gas LPG</option>
                                    @endif
                                    @if($isMobilActive || $totalActive === 0)
                                        <option value="mobil" data-scope="both">Transportasi</option>
                                    @endif
                                    @if($isFasilitasActive || $totalActive === 0)
                                        <option value="fasilitas" data-scope="both">Fasilitas Umum</option>
                                    @endif
                                    <option value="lainnya" data-scope="both" id="categoryLainnyaOpt">Lainnya (Ketik Sendiri...)</option>
                                </select>
                            </div>

                            <!-- Dynamic Custom Category Input (Appears when "Lainnya" selected) -->
                            <div class="col-12 d-none" id="customCategoryWrap">
                                <div class="p-2 px-3 rounded-3 border bg-light">
                                    <label class="form-label fw-semibold text-dark small mb-1" for="custom_category">
                                        <i class="bx bx-edit-alt text-primary me-1"></i>Tulis Kategori Sendiri <span class="text-muted fw-normal">(Opsional)</span>
                                    </label>
                                    <input type="text" class="form-control form-control-sm bg-white" id="custom_category" name="custom_category" maxlength="80" placeholder="Contoh: Sumbangan Warga, Denda Sewa, Lapak Bazaar...">
                                </div>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold text-dark small mb-1" for="name" id="nameLabel">Nama Barang / Layanan <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="name" name="name" placeholder="Contoh: Sewa Tenda Pernikahan, Penjualan Gas Offline" required>
                            </div>

                            <div class="col-12">
                                <label class="form-label fw-semibold text-dark small mb-1" for="description" id="descriptionLabel">
                                    Keterangan Tambahan <span class="text-muted fw-normal">(Opsional)</span>
                                </label>
                                <textarea class="form-control" id="description" name="description" rows="2" placeholder="Contoh: Pelanggan Bpk. Budi RT 02, lunas dibayar tunai..."></textarea>
                                <small class="text-muted d-none mt-1" id="descriptionHelp">Wajib diisi minimal 5 karakter agar tujuan penggunaan uang kas tercatat jelas.</small>
                            </div>
                        </div>
                    </div>

                    <!-- Panel Kanan: Nominal & Bukti -->
                    <div class="col-12 col-lg-5 p-3 p-md-4" style="background: #f8fafc;">
                        <div class="inc-modal-section-title mb-3 d-flex align-items-center gap-1">
                            <i class="bx bx-calculator text-primary fs-6"></i>
                            <span>Nominal &amp; Bukti</span>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold text-dark small mb-1" for="quantity">Qty <span class="text-danger">*</span></label>
                                <div class="input-group input-group-sm">
                                    <button class="btn btn-white border px-2 text-primary" type="button" onclick="changeQty(-1)"><i class="bx bx-minus"></i></button>
                                    <input type="number" class="form-control text-center fw-bold bg-white px-1" id="quantity" name="quantity" min="1" value="1" oninput="calculateTotal()" required>
                                    <button class="btn btn-white border px-2 text-primary" type="button" onclick="changeQty(1)"><i class="bx bx-plus"></i></button>
                                </div>
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold text-dark small mb-1" for="payment_method">Metode <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm bg-white fw-medium" id="payment_method" name="payment_method" required>
                                    <option value="tunai">Tunai</option>
                                    <option value="transfer">Transfer Bank</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold text-dark small mb-1" for="amount">Nominal Satuan <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-white fw-bold text-muted">Rp</span>
                                <input type="number" class="form-control bg-white fw-semibold" id="amount" name="amount" min="0" placeholder="0" oninput="calculateTotal()" required>
                            </div>
                        </div>

                        <!-- Live Total Box -->
                        <div id="calcSummaryBox" class="inc-total-box is-income text-center mb-3">
                            <small class="text-uppercase fw-bold text-success d-block" id="calcSummaryLabel" style="font-size: 0.68rem; letter-spacing: 0.04em;">Total Pemasukan</small>
                            <div class="fw-bold text-success fs-4 lh-sm my-1" id="displayTotal">+Rp 0</div>
                            <small class="text-muted" id="calcFormula" style="font-size: 0.74rem;">1 Unit &times; Rp 0</small>
                        </div>

                        <!-- Slim Upload Zone -->
                        <div>
                            <label class="form-label fw-semibold text-dark small mb-1">Bukti Foto / Nota <span class="text-muted fw-normal">(Opsional)</span></label>
                            <div class="upload-zone-slim d-flex align-items-center gap-3" onclick="document.getElementById('proof_image').click()">
                                <input type="file" class="d-none" id="proof_image" name="proof_image" accept="image/*" onchange="previewUploadFile(this)">
                                <div id="uploadPrompt" class="d-flex align-items-center gap-2 w-100">
                                    <span class="avatar avatar-sm bg-label-primary text-primary rounded-3 d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 36px; height: 36px;">
                                        <i class="bx bx-cloud-upload fs-5"></i>
                                    </span>
                                    <div class="text-start min-w-0">
                                        <div class="fw-semibold text-dark small text-truncate">Pilih Foto Struk / Nota</div>
                                        <small class="text-muted d-block" style="font-size: 0.7rem;">JPG, PNG, WebP (Maks 2 MB)</small>
                                    </div>
                                </div>
                                <div id="uploadSuccess" class="d-none align-items-center gap-2 w-100">
                                    <span class="avatar avatar-sm bg-label-success text-success rounded-3 d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 36px; height: 36px;">
                                        <i class="bx bx-check-circle fs-5"></i>
                                    </span>
                                    <div class="text-start min-w-0 flex-grow-1">
                                        <div class="fw-semibold text-dark text-truncate small" id="uploadFileName"></div>
                                        <small class="text-success" style="font-size: 0.7rem;">Klik untuk ganti file</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Fixed Modal Footer (Always Visible & Clickable) -->
            <div class="modal-footer border-top py-3 px-3 px-md-4 d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm d-inline-flex align-items-center gap-1" id="submitBtn">
                    <i class="bx bx-save"></i>
                    <span>Simpan Pemasukan</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Image Preview Modal -->
<div class="modal fade" id="imagePreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom bg-white py-3 px-4">
                <h6 class="modal-title fw-bold mb-0" id="previewImageTitle">Bukti Transaksi</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-3 bg-light text-center">
                <img src="" id="previewImage" class="img-fluid rounded-3 shadow-sm" style="max-height: 75vh;" alt="Bukti Transaksi">
            </div>
        </div>
    </div>
</div>
@endpush

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/apexcharts@latest/dist/apexcharts.min.js"></script>
<script>
    let cashflowChartInstance = null;
    const cashflowIncomeData = {!! json_encode(array_values($monthlyIncome)) !!};
    const cashflowExpenseData = {!! json_encode(array_values($monthlyExpense)) !!};
    const cashflowLabels = {!! json_encode(array_keys($monthlyIncome)) !!};

    function formatIdr(val) {
        return new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
    }

    function calculateTotal() {
        const qty = parseInt(document.getElementById('quantity').value) || 0;
        const price = parseFloat(document.getElementById('amount').value) || 0;
        const total = qty * price;
        const isExpense = (document.getElementById('entry_type')?.value || 'income') === 'expense';
        const prefix = isExpense ? '-Rp ' : '+Rp ';
        document.getElementById('displayTotal').innerText = prefix + formatIdr(total);
        const subCalc = document.getElementById('calcFormula');
        if (subCalc) {
            subCalc.innerText = qty + ' Unit × Rp ' + formatIdr(price);
        }
    }

    function changeQty(delta) {
        const input = document.getElementById('quantity');
        let val = parseInt(input.value) || 1;
        val = Math.max(1, val + delta);
        input.value = val;
        calculateTotal();
    }

    function previewUploadFile(input) {
        if (input.files && input.files[0]) {
            document.getElementById('uploadFileName').innerText = input.files[0].name;
            document.getElementById('uploadPrompt').classList.add('d-none');
            document.getElementById('uploadPrompt').classList.remove('d-flex');
            document.getElementById('uploadSuccess').classList.remove('d-none');
            document.getElementById('uploadSuccess').classList.add('d-flex');
        }
    }

    function toggleCustomCategoryField(shouldFocus = false) {
        const categorySelect = document.getElementById('category');
        const wrap = document.getElementById('customCategoryWrap');
        const customInput = document.getElementById('custom_category');
        if (!categorySelect || !wrap) return;

        const isCustom = categorySelect.value === 'lainnya';
        wrap.classList.toggle('d-none', !isCustom);
        if (isCustom && customInput) {
            const isExpense = (document.getElementById('entry_type')?.value || 'income') === 'expense';
            customInput.placeholder = isExpense
                ? 'Contoh: Konsumsi Rapat, Beli BBM Generator, Listrik Balai...'
                : 'Contoh: Sumbangan Warga, Denda Sewa, Sewa Lapak Bazaar...';
            if (shouldFocus) customInput.focus();
        }
    }

    function setManualEntryType(type, isEditing = false) {
        const isExpense = type === 'expense';
        const entryInput = document.getElementById('entry_type');
        if (entryInput) entryInput.value = isExpense ? 'expense' : 'income';

        const btnIncome = document.getElementById('btnModeIncome');
        const btnExpense = document.getElementById('btnModeExpense');
        if (btnIncome && btnExpense) {
            btnIncome.classList.toggle('active-income', !isExpense);
            btnExpense.classList.toggle('active-expense', isExpense);
        }

        const iconBox = document.getElementById('modalHeaderIcon');
        if (iconBox) {
            iconBox.className = 'avatar rounded-3 d-flex align-items-center justify-content-center flex-shrink-0 ' + (isExpense ? 'bg-label-danger text-danger' : 'bg-label-success text-success');
        }

        const titleEl = document.getElementById('modalTitle');
        const subEl = document.getElementById('modalSubtitle');
        if (titleEl) {
            titleEl.innerText = isEditing
                ? (isExpense ? 'Edit Catatan Pengeluaran' : 'Edit Catatan Pemasukan')
                : (isExpense ? 'Catat Pengeluaran Operasional' : 'Catat Pemasukan Manual');
        }
        if (subEl) {
            subEl.innerText = isExpense
                ? 'Belanja stok, perawatan aset, servis, atau biaya operasional desa'
                : 'Pemasukan tunai/transfer di luar pesanan aplikasi';
        }

        const categorySelect = document.getElementById('category');
        if (categorySelect) {
            Array.from(categorySelect.options).forEach(opt => {
                if (opt.dataset.scope === 'expense') {
                    opt.hidden = !isExpense;
                    opt.disabled = !isExpense;
                }
            });
            if (!isExpense && ['belanja_stok', 'perawatan', 'operasional'].includes(categorySelect.value)) {
                categorySelect.value = '';
            }
        }

        const catLabel = document.getElementById('categoryLabel');
        if (catLabel) {
            catLabel.innerHTML = (isExpense ? 'Kategori Pengeluaran' : 'Kategori Pemasukan') + ' <span class="text-danger">*</span>';
        }

        const nameLabel = document.getElementById('nameLabel');
        const nameInput = document.getElementById('name');
        if (nameLabel) {
            nameLabel.innerHTML = (isExpense ? 'Nama Belanja / Keperluan' : 'Nama Barang / Layanan') + ' <span class="text-danger">*</span>';
        }
        if (nameInput) {
            nameInput.placeholder = isExpense
                ? 'Contoh: Beli Stok Gas LPG 3Kg, Servis Mobil Desa'
                : 'Contoh: Sewa Tenda Pernikahan, Penjualan Gas Offline';
        }

        const descInput = document.getElementById('description');
        const descLabel = document.getElementById('descriptionLabel');
        const descHelp = document.getElementById('descriptionHelp');
        if (descInput) {
            descInput.required = isExpense;
            descInput.placeholder = isExpense
                ? 'Contoh: Beli ulang 15 tabung gas LPG 3kg di Agen Pangkalan untuk stok desa...'
                : 'Contoh: Pelanggan Bpk. Budi RT 02, lunas dibayar tunai...';
        }
        if (descLabel) {
            descLabel.innerHTML = isExpense
                ? 'Keterangan / Tujuan Pengeluaran <span class="text-danger">*</span>'
                : 'Keterangan Tambahan <span class="text-muted fw-normal">(Opsional)</span>';
        }
        if (descHelp) {
            descHelp.classList.toggle('d-none', !isExpense);
        }

        const calcBox = document.getElementById('calcSummaryBox');
        const calcLabel = document.getElementById('calcSummaryLabel');
        const dispTotal = document.getElementById('displayTotal');
        if (calcBox && calcLabel && dispTotal) {
            calcBox.className = 'inc-total-box text-center mb-3 ' + (isExpense ? 'is-expense' : 'is-income');
            calcLabel.className = 'text-uppercase fw-bold d-block ' + (isExpense ? 'text-danger' : 'text-success');
            calcLabel.innerText = isExpense ? 'Total Pengeluaran' : 'Total Pemasukan';
            dispTotal.className = 'fw-bold fs-4 lh-sm my-1 ' + (isExpense ? 'text-danger' : 'text-success');
        }

        const submitBtn = document.getElementById('submitBtn');
        if (submitBtn) {
            submitBtn.className = 'btn rounded-pill px-4 shadow-sm d-inline-flex align-items-center gap-1 ' + (isExpense ? 'btn-danger' : 'btn-success');
            submitBtn.innerHTML = isEditing
                ? '<i class="bx bx-save"></i><span>Simpan Perubahan</span>'
                : (isExpense ? '<i class="bx bx-save"></i><span>Simpan Pengeluaran</span>' : '<i class="bx bx-save"></i><span>Simpan Pemasukan</span>');
        }

        toggleCustomCategoryField(false);
        calculateTotal();
    }

    window.openManualModal = function(type = 'income') {
        const form = document.getElementById('manualTransactionForm');
        form?.reset();
        document.getElementById('transactionId').value = '';
        document.getElementById('transaction_date').value = '{{ date('Y-m-d') }}';
        document.getElementById('payment_method').value = 'tunai';
        document.getElementById('quantity').value = 1;
        const customInput = document.getElementById('custom_category');
        if (customInput) customInput.value = '';
        setManualEntryType(type, false);
        const modalEl = document.getElementById('manualTransactionModal');
        (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).show();
    };

    window.switchCashflowChart = function(mode, clickedBtn) {
        document.querySelectorAll('[data-chart-mode]').forEach(btn => {
            btn.classList.remove('active-all', 'active-income', 'active-expense');
        });
        if (clickedBtn) {
            clickedBtn.classList.add(mode === 'income' ? 'active-income' : (mode === 'expense' ? 'active-expense' : 'active-all'));
        }
        if (!cashflowChartInstance) return;

        if (mode === 'income') {
            cashflowChartInstance.updateOptions({ colors: ['#10b981'] }, false, false);
            cashflowChartInstance.updateSeries([{ name: 'Pemasukan', data: cashflowIncomeData }]);
        } else if (mode === 'expense') {
            cashflowChartInstance.updateOptions({ colors: ['#ef4444'] }, false, false);
            cashflowChartInstance.updateSeries([{ name: 'Pengeluaran', data: cashflowExpenseData }]);
        } else {
            cashflowChartInstance.updateOptions({ colors: ['#10b981', '#ef4444'] }, false, false);
            cashflowChartInstance.updateSeries([
                { name: 'Pemasukan', data: cashflowIncomeData },
                { name: 'Pengeluaran', data: cashflowExpenseData }
            ]);
        }
    };

    window.filterManualRows = function(filterType, clickedBtn) {
        document.querySelectorAll('[data-manual-filter]').forEach(btn => {
            btn.classList.remove('active-all', 'active-income', 'active-expense');
        });
        if (clickedBtn) {
            clickedBtn.classList.add(filterType === 'income' ? 'active-income' : (filterType === 'expense' ? 'active-expense' : 'active-all'));
        }

        let visibleCount = 0;
        document.querySelectorAll('.manual-entry-row').forEach(el => {
            const matches = filterType === 'all' || el.getAttribute('data-entry-type') === filterType;
            el.style.display = matches ? '' : 'none';
            if (matches) visibleCount++;
        });

        const emptyEl = document.getElementById('manualFilterEmpty');
        if (emptyEl) emptyEl.classList.toggle('d-none', visibleCount > 0);
    };

    document.addEventListener('DOMContentLoaded', function() {
        const maxMonthly = Math.max(0, ...cashflowIncomeData.map(Number), ...cashflowExpenseData.map(Number));

        const kinerjaEl = document.querySelector("#kinerjaChart");
        if (kinerjaEl) {
            cashflowChartInstance = new ApexCharts(kinerjaEl, {
                series: [
                    { name: 'Pemasukan', data: cashflowIncomeData },
                    { name: 'Pengeluaran', data: cashflowExpenseData }
                ],
                chart: {
                    type: 'bar',
                    height: 300,
                    toolbar: { show: false },
                    fontFamily: 'inherit'
                },
                colors: ['#10b981', '#ef4444'],
                plotOptions: {
                    bar: {
                        horizontal: false,
                        columnWidth: '56%',
                        borderRadius: 6,
                        borderRadiusApplication: 'end'
                    }
                },
                dataLabels: { enabled: false },
                stroke: { show: true, width: 2, colors: ['transparent'] },
                legend: { position: 'top', horizontalAlign: 'right', fontSize: '12px', markers: { radius: 12 } },
                xaxis: {
                    categories: cashflowLabels,
                    tooltip: { enabled: false },
                    labels: {
                        style: { colors: '#64748b', fontSize: '11px' },
                        formatter: function(val) {
                            return window.innerWidth < 576 && typeof val === 'string' ? val.slice(0, 3) : val;
                        }
                    },
                    axisBorder: { show: false },
                    axisTicks: { show: false }
                },
                yaxis: {
                    min: 0,
                    max: maxMonthly > 0 ? undefined : 100000,
                    labels: {
                        style: { colors: '#64748b', fontSize: '11px' },
                        formatter: function(val) {
                            if (val >= 1000000) return 'Rp ' + (val / 1000000).toFixed(1).replace('.0', '') + ' jt';
                            if (val >= 1000) return 'Rp ' + Math.round(val / 1000) + ' rb';
                            return 'Rp ' + Math.round(val);
                        }
                    }
                },
                grid: { borderColor: '#f1f5f9', strokeDashArray: 4 },
                tooltip: {
                    shared: true,
                    intersect: false,
                    custom: function({ dataPointIndex }) {
                        const month = cashflowLabels[dataPointIndex] || '';
                        const inc = Number(cashflowIncomeData[dataPointIndex] || 0);
                        const exp = Number(cashflowExpenseData[dataPointIndex] || 0);
                        const net = inc - exp;
                        const netSign = net < 0 ? '-' : '';
                        const netColor = net < 0 ? '#dc2626' : '#4338ca';
                        return `
                            <div class="inc-chart-tooltip">
                                <div class="inc-chart-tooltip-title">${month} {{ $year }}</div>
                                <div class="inc-chart-tooltip-row">
                                    <span style="color:#64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#10b981;margin-right:6px;"></span>Pemasukan</span>
                                    <strong style="color:#059669;">+Rp ${formatIdr(inc)}</strong>
                                </div>
                                <div class="inc-chart-tooltip-row">
                                    <span style="color:#64748b;"><span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:#ef4444;margin-right:6px;"></span>Pengeluaran</span>
                                    <strong style="color:#dc2626;">-Rp ${formatIdr(exp)}</strong>
                                </div>
                                <div class="inc-chart-tooltip-net">
                                    <span style="color:#334155;">Kas Bersih</span>
                                    <span style="color:${netColor};">${netSign}Rp ${formatIdr(Math.abs(net))}</span>
                                </div>
                            </div>
                        `;
                    }
                },
                responsive: [{
                    breakpoint: 576,
                    options: {
                        chart: { height: 255 },
                        plotOptions: { bar: { columnWidth: '68%', borderRadius: 4 } },
                        xaxis: { labels: { style: { fontSize: '10px' } } }
                    }
                }]
            });
            cashflowChartInstance.render();
        }

        const pieEl = document.querySelector("#pendapatanPieChart");
        if (pieEl) {
            const rawItems = [
                { label: 'Penyewaan Alat', value: {{ $totalPendapatanData['rental']['revenue'] ?? 0 }}, color: '#ffab00', active: {{ $isRentalActive ? 'true' : 'false' }} },
                { label: 'Gas LPG', value: {{ $totalPendapatanData['gas']['revenue'] ?? 0 }}, color: '#03c3ec', active: {{ $isGasActive ? 'true' : 'false' }} },
                { label: 'Transportasi', value: {{ $totalPendapatanData['mobil']['revenue'] ?? 0 }}, color: '#ff3e1d', active: {{ $isMobilActive ? 'true' : 'false' }} },
                { label: 'Fasilitas Umum', value: {{ $totalPendapatanData['fasilitas']['revenue'] ?? 0 }}, color: '#71dd37', active: {{ $isFasilitasActive ? 'true' : 'false' }} },
                { label: 'Arsip Terdahulu', value: {{ $totalPendapatanData['pasar']['revenue'] ?? 0 }}, color: '#696cff', active: false },
                { label: 'Lainnya (Manual)', value: {{ $totalPendapatanData['lainnya']['revenue'] ?? 0 }}, color: '#8592a3', active: false }
            ].filter(item => item.value > 0);

            const totalPieRevenue = rawItems.reduce((acc, item) => acc + item.value, 0);

            if (totalPieRevenue === 0) {
                pieEl.innerHTML = '<div class="text-center py-4"><i class="bx bx-pie-chart-alt fs-1 text-muted opacity-25 d-block mb-2"></i><span class="text-muted small">Belum ada pendapatan tercatat pada bulan ini</span></div>';
            } else {
                new ApexCharts(pieEl, {
                    series: rawItems.map(i => i.value),
                    chart: { type: 'donut', height: 270 },
                    labels: rawItems.map(i => i.label),
                    colors: rawItems.map(i => i.color),
                    dataLabels: { enabled: false },
                    plotOptions: {
                        pie: {
                            donut: {
                                size: '70%',
                                labels: {
                                    show: true,
                                    total: {
                                        show: true,
                                        showAlways: true,
                                        label: 'Total',
                                        fontSize: '13px',
                                        color: '#8592a3',
                                        formatter: function (w) {
                                            return "Rp " + formatIdr(w.globals.seriesTotals.reduce((a, b) => a + b, 0));
                                        }
                                    }
                                }
                            }
                        }
                    },
                    tooltip: {
                        y: {
                            formatter: function (val) {
                                return "Rp " + formatIdr(val);
                            }
                        }
                    },
                    legend: { position: 'bottom', fontSize: '12px' }
                }).render();
            }
        }

        const manualForm = document.getElementById('manualTransactionForm');
        const modalEl = document.getElementById('manualTransactionModal');
        const modal = modalEl ? new bootstrap.Modal(modalEl) : null;

        if (manualForm) {
            manualForm.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                const id = document.getElementById('transactionId').value;
                const url = id
                    ? `{{ route('admin.laporan.manual.update', ':id') }}`.replace(':id', id)
                    : `{{ route('admin.laporan.manual.store') }}`;

                if (id) formData.append('_method', 'PUT');

                const btn = document.getElementById('submitBtn');
                const originalText = btn.innerHTML;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Menyimpan...';
                btn.disabled = true;

                fetch(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: formData
                })
                .then(async res => {
                    const data = await res.json().catch(() => ({}));
                    return { ok: res.ok, data };
                })
                .then(({ ok, data }) => {
                    if (ok && data.success) {
                        if (modal) modal.hide();
                        Swal.fire({ icon: 'success', title: 'Berhasil!', text: data.message, timer: 1500, showConfirmButton: false }).then(() => location.reload());
                    } else {
                        let firstError = data.message || 'Periksa kembali data yang dimasukkan.';
                        if (data.errors) {
                            const keys = Object.keys(data.errors);
                            if (keys.length > 0 && Array.isArray(data.errors[keys[0]])) {
                                firstError = data.errors[keys[0]][0];
                            }
                        }
                        Swal.fire('Gagal Menyimpan', firstError, 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    Swal.fire('Error', 'Terjadi kesalahan jaringan atau sistem.', 'error');
                })
                .finally(() => {
                    btn.innerHTML = originalText;
                    btn.disabled = false;
                });
            });
        }

        if (modalEl) {
            modalEl.addEventListener('hidden.bs.modal', function () {
                manualForm?.reset();
                document.getElementById('transactionId').value = '';
                document.getElementById('transaction_date').value = '{{ date('Y-m-d') }}';
                document.getElementById('payment_method').value = 'tunai';
                const customInput = document.getElementById('custom_category');
                if (customInput) customInput.value = '';
                setManualEntryType('income', false);
                document.getElementById('uploadPrompt')?.classList.remove('d-none');
                document.getElementById('uploadPrompt')?.classList.add('d-flex');
                document.getElementById('uploadSuccess')?.classList.add('d-none');
                document.getElementById('uploadSuccess')?.classList.remove('d-flex');
                const fn = document.getElementById('uploadFileName');
                if (fn) fn.innerText = '';
            });
        }

        document.getElementById('pendapatan-month')?.addEventListener('change', function() {
            window.location.href = `{{ route('admin.laporan.pendapatan') }}?month=${this.value}&year={{ $year }}`;
        });
    });

    window.editManualTransaction = function(btn) {
        const entryType = btn.getAttribute('data-entry-type') || 'income';
        setManualEntryType(entryType, true);
        document.getElementById('transactionId').value = btn.getAttribute('data-id');
        document.getElementById('transaction_date').value = btn.getAttribute('data-date');
        document.getElementById('category').value = btn.getAttribute('data-category');
        const customInput = document.getElementById('custom_category');
        if (customInput) customInput.value = btn.getAttribute('data-custom-category') || '';
        toggleCustomCategoryField(false);
        document.getElementById('payment_method').value = btn.getAttribute('data-payment-method') || 'tunai';
        document.getElementById('name').value = btn.getAttribute('data-name');
        document.getElementById('description').value = btn.getAttribute('data-description') || '';
        document.getElementById('amount').value = btn.getAttribute('data-amount');
        document.getElementById('quantity').value = btn.getAttribute('data-quantity');
        calculateTotal();
        const modalEl = document.getElementById('manualTransactionModal');
        (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).show();
    };

    window.deleteManualTransaction = function(id) {
        Swal.fire({
            title: 'Batalkan Catatan Kas?',
            text: "Catatan tidak akan dihitung lagi di Buku Kas, namun arsip dan buktinya tetap tersimpan untuk audit.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#ef4444',
            cancelButtonColor: '#8592a3',
            confirmButtonText: 'Ya, Batalkan!',
            cancelButtonText: 'Tutup'
        }).then((result) => {
            if (result.isConfirmed) {
                fetch(`{{ route('admin.laporan.manual.destroy', ':id') }}`.replace(':id', id), {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
                })
                .then(res => res.json())
                .then(data => {
                    if (data.success) {
                        Swal.fire('Berhasil!', data.message, 'success').then(() => location.reload());
                    } else {
                        Swal.fire('Gagal', data.message, 'error');
                    }
                });
            }
        });
    };

    window.viewProof = function(url, title) {
        document.getElementById('previewImage').src = url;
        const titleEl = document.getElementById('previewImageTitle');
        if (titleEl) titleEl.textContent = title ? ('Bukti: ' + title) : 'Bukti Transaksi';
        const modalEl = document.getElementById('imagePreviewModal');
        (bootstrap.Modal.getInstance(modalEl) || new bootstrap.Modal(modalEl)).show();
    };
</script>
@endsection
