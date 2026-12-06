@extends('admin.layouts.admin')

@section('title', 'Riwayat Buku Kas')

@section('content')
<style>
    .hist-mobile-card {
        border: 1px solid #eef1f6;
        border-radius: 14px;
        background: #fff;
        padding: 1rem;
        margin-bottom: 0.75rem;
    }
    .hist-type-pill {
        border: 1px solid #e2e8f0;
        background: #fff;
        color: #566a7f;
        font-size: 0.78rem;
        font-weight: 600;
    }
    .hist-type-pill.active-all {
        background: #696cff;
        border-color: #696cff;
        color: #fff;
    }
    .hist-type-pill.active-income {
        background: #28c76f;
        border-color: #28c76f;
        color: #fff;
    }
    .hist-type-pill.active-expense {
        background: #ff3e1d;
        border-color: #ff3e1d;
        color: #fff;
    }
</style>

@php
    $filterLabels = [
        'hari_ini' => 'Hari Ini',
        'minggu_ini' => 'Minggu Ini',
        'bulan_ini' => 'Bulan Ini',
        'tahun_ini' => 'Tahun Ini',
        'semua' => 'Semua Waktu',
    ];
    $entryFilter = $entryFilter ?? 'all';
    $totalPemasukan = (float) ($totalPemasukan ?? $history->where('entry_type', 'income')->sum('amount'));
    $totalPengeluaran = (float) ($totalPengeluaran ?? $history->where('entry_type', 'expense')->sum('amount'));
    $kasBersih = (float) ($kasBersih ?? ($totalPemasukan - $totalPengeluaran));
    $kasSign = $kasBersih < 0 ? '-' : '';
    $kasAbs = abs($kasBersih);
    $totalRows = $history->count();
@endphp

<div class="container-xxl flex-grow-1 container-p-y">
    <!-- Page Header -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
        <div>
            <div class="mb-2">
                <a href="{{ route('admin.laporan.pendapatan') }}" class="segi-back no-print">
                    <i class="bx bx-arrow-back me-1"></i>Kembali ke Laporan Pendapatan &amp; Kas
                </a>
            </div>
            <h4 class="fw-bold mb-1">
                <span class="text-muted fw-light">Laporan Kas /</span> Riwayat Pemasukan &amp; Pengeluaran
            </h4>
            <p class="text-muted small mb-0">Rincian seluruh arus kas masuk terverifikasi dan catatan pengeluaran operasional desa.</p>
        </div>
        <div class="d-flex flex-wrap gap-2 w-100 w-md-auto justify-content-start justify-content-md-end no-print">
            <div class="dropdown flex-grow-1 flex-md-grow-0">
                <button class="btn btn-white border shadow-sm rounded-pill px-4 w-100 d-inline-flex align-items-center justify-content-center gap-2" type="button" data-bs-toggle="dropdown">
                    <i class="bx bx-filter-alt text-primary"></i>
                    <span>Periode: {{ $filterLabels[$filter] ?? str_replace('_', ' ', ucwords($filter)) }}</span>
                    <i class="bx bx-chevron-down"></i>
                </button>
                <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3">
                    @foreach($filterLabels as $key => $label)
                        <li>
                            <a class="dropdown-item {{ $filter == $key ? 'active' : '' }}" href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => $key, 'type' => $entryFilter]) }}">
                                {{ $label }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
            <button type="button" class="btn btn-primary rounded-pill px-3 shadow-sm" onclick="window.print()">
                <i class="bx bx-printer me-1"></i>Cetak
            </button>
        </div>
    </div>

    <!-- Summary Strip: Pemasukan, Pengeluaran, Kas Bersih -->
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex align-items-center gap-3">
                    <div class="avatar bg-label-success text-success rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                        <i class="bx bx-down-arrow-circle fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted fw-semibold d-block">Total Pemasukan ({{ $filterLabels[$filter] ?? 'Terpilih' }})</small>
                        <h5 class="fw-bold text-success mb-0">+Rp {{ number_format($totalPemasukan, 0, ',', '.') }}</h5>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex align-items-center gap-3">
                    <div class="avatar bg-label-danger text-danger rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                        <i class="bx bx-up-arrow-circle fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted fw-semibold d-block">Total Pengeluaran ({{ $filterLabels[$filter] ?? 'Terpilih' }})</small>
                        <h5 class="fw-bold text-danger mb-0">-Rp {{ number_format($totalPengeluaran, 0, ',', '.') }}</h5>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body p-3 d-flex align-items-center gap-3">
                    <div class="avatar {{ $kasBersih < 0 ? 'bg-label-danger text-danger' : 'bg-label-primary text-primary' }} rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 44px; height: 44px;">
                        <i class="bx bx-wallet fs-4"></i>
                    </div>
                    <div>
                        <small class="text-muted fw-semibold d-block">Kas Bersih ({{ $totalRows }} Baris Ditampilkan)</small>
                        <h5 class="fw-bold {{ $kasBersih < 0 ? 'text-danger' : 'text-primary' }} mb-0">{{ $kasSign }}Rp {{ number_format($kasAbs, 0, ',', '.') }}</h5>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Data Card -->
    <div class="card border-0 shadow-sm rounded-4 overflow-hidden">
        <div class="card-header bg-white border-bottom py-3 px-3 px-md-4 d-flex flex-column flex-md-row justify-content-between align-items-stretch align-items-md-center gap-2 no-print">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h6 class="fw-bold mb-0 me-2">Daftar Arus Kas</h6>
                <div class="d-inline-flex gap-1">
                    <a href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => $filter, 'type' => 'all']) }}"
                       class="btn btn-sm rounded-pill px-3 hist-type-pill {{ $entryFilter === 'all' ? 'active-all' : '' }}">
                        Semua
                    </a>
                    <a href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => $filter, 'type' => 'income']) }}"
                       class="btn btn-sm rounded-pill px-3 hist-type-pill {{ $entryFilter === 'income' ? 'active-income' : '' }}">
                        Pemasukan
                    </a>
                    <a href="{{ route('admin.laporan.pendapatan.riwayat', ['filter' => $filter, 'type' => 'expense']) }}"
                       class="btn btn-sm rounded-pill px-3 hist-type-pill {{ $entryFilter === 'expense' ? 'active-expense' : '' }}">
                        Pengeluaran
                    </a>
                </div>
            </div>
            @if(!$history->isEmpty())
            <div style="min-width: 240px;">
                <div class="input-group input-group-sm input-group-merge rounded-pill overflow-hidden border">
                    <span class="input-group-text bg-light border-0"><i class="bx bx-search text-muted"></i></span>
                    <input type="text" id="hist-search-input" class="form-control bg-light border-0 ps-1" placeholder="Cari layanan, item, keterangan...">
                </div>
            </div>
            @endif
        </div>

        <div class="card-body p-0">
            @if($history->isEmpty())
                <div class="text-center py-5 px-3">
                    <div class="avatar avatar-lg bg-light text-muted rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center" style="width: 64px; height: 64px;">
                        <i class="bx bx-history fs-1 opacity-50"></i>
                    </div>
                    <h6 class="text-dark fw-bold mb-1">Belum Ada Riwayat Arus Kas</h6>
                    <p class="text-muted small mb-0">Belum ada transaksi tercatat untuk filter dan rentang waktu {{ strtolower($filterLabels[$filter] ?? 'ini') }}.</p>
                </div>
            @else
                <!-- Desktop Table -->
                <div class="table-responsive d-none d-md-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4 py-3 text-uppercase text-secondary small fw-bold">Tanggal &amp; Waktu</th>
                                <th class="py-3 text-uppercase text-secondary small fw-bold">Kategori, Item &amp; Keterangan</th>
                                <th class="py-3 text-uppercase text-secondary small fw-bold">Metode</th>
                                <th class="py-3 text-uppercase text-secondary small fw-bold">Nominal</th>
                                <th class="py-3 text-uppercase text-secondary small fw-bold">Status</th>
                                <th class="text-center pe-4 py-3 text-uppercase text-secondary small fw-bold no-print">Bukti</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($history as $item)
                            @php
                                $isExpense = ($item->entry_type ?? 'income') === 'expense';
                                $typeColor = $isExpense ? 'danger' : 'primary';
                                $sLower = strtolower($item->type);
                                if (! $isExpense) {
                                    if (str_contains($sLower, 'gas')) $typeColor = 'warning';
                                    elseif (str_contains($sLower, 'mobil') || str_contains($sLower, 'transportasi')) $typeColor = 'info';
                                    elseif (str_contains($sLower, 'fasilitas')) $typeColor = 'success';
                                    elseif (str_contains($sLower, 'manual')) $typeColor = 'secondary';
                                }

                                $payMethod = strtolower($item->payment_method ?? 'manual');
                                $payBadge = 'bg-label-primary';
                                $payIcon = 'bx-credit-card';
                                $payLabel = ucfirst($item->payment_method ?? 'Transfer / Tunai');
                                if (str_contains($payMethod, 'tunai') || str_contains($payMethod, 'cash')) {
                                    $payBadge = 'bg-label-success';
                                    $payIcon = 'bx-money';
                                    $payLabel = str_contains($payMethod, 'manual') ? 'Manual (Tunai/Transfer)' : 'Tunai';
                                } elseif (str_contains($payMethod, 'transfer')) {
                                    $payBadge = 'bg-label-info';
                                    $payIcon = 'bx-transfer-alt';
                                    $payLabel = 'Transfer Bank';
                                }
                                $searchKey = strtolower($item->type . ' ' . $item->item_name . ' ' . ($item->description ?? '') . ' ' . $payLabel . ' ' . ($item->user_name ?? ''));
                            @endphp
                            <tr class="hist-searchable" data-search="{{ $searchKey }}">
                                <td class="ps-4">
                                    <div class="fw-bold text-dark small">{{ \Carbon\Carbon::parse($item->date)->translatedFormat('d M Y') }}</div>
                                    <small class="text-muted">{{ \Carbon\Carbon::parse($item->date)->format('H:i') }} WIB</small>
                                </td>
                                <td>
                                    <span class="badge bg-label-{{ $typeColor }} rounded-pill px-2 py-1 mb-1 fw-semibold" style="font-size: 0.72rem;">
                                        {{ $item->type }}
                                    </span>
                                    <div class="text-dark small fw-semibold">{{ $item->item_name }}</div>
                                    @if(filled($item->description ?? null))
                                        <div class="text-muted small mt-1" style="max-width: 420px; line-height: 1.4;">
                                            <i class="bx bx-note me-1"></i>{{ $item->description }}
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $payBadge }} rounded-pill px-2 py-1 fw-medium" style="font-size: 0.74rem;">
                                        <i class="bx {{ $payIcon }} me-1"></i>{{ $payLabel }}
                                    </span>
                                </td>
                                <td>
                                    <span class="{{ $isExpense ? 'text-danger' : 'text-success' }} fw-bold">
                                        {{ $isExpense ? '-' : '+' }}Rp {{ number_format($item->amount, 0, ',', '.') }}
                                    </span>
                                </td>
                                <td>
                                    @if($isExpense)
                                        <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-3 py-2 rounded-pill fw-normal shadow-sm">
                                            <i class="bx bx-up-arrow-circle me-1"></i> Kas Keluar
                                        </span>
                                    @elseif($item->status === 'verified')
                                        <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2 rounded-pill fw-normal shadow-sm">
                                            <i class="bx bx-check-shield me-1"></i> Terverifikasi
                                        </span>
                                    @else
                                        @include('admin.partials.status-badge', ['status' => $item->status])
                                    @endif
                                </td>
                                <td class="text-center pe-4 no-print">
                                    @if($item->proof_route)
                                        <a href="{{ $item->proof_download ?? $item->proof_route }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                            <i class="bx bx-image-alt me-1"></i>Lihat
                                        </a>
                                    @else
                                        <span class="text-muted small">-</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <!-- Mobile Cards -->
                <div class="d-md-none p-3">
                    @foreach($history as $item)
                    @php
                        $isExpense = ($item->entry_type ?? 'income') === 'expense';
                        $typeColor = $isExpense ? 'danger' : 'primary';
                        $sLower = strtolower($item->type);
                        if (! $isExpense) {
                            if (str_contains($sLower, 'gas')) $typeColor = 'warning';
                            elseif (str_contains($sLower, 'mobil') || str_contains($sLower, 'transportasi')) $typeColor = 'info';
                            elseif (str_contains($sLower, 'fasilitas')) $typeColor = 'success';
                            elseif (str_contains($sLower, 'manual')) $typeColor = 'secondary';
                        }

                        $payMethod = strtolower($item->payment_method ?? 'manual');
                        $payLabel = str_contains($payMethod, 'manual')
                            ? 'Manual (Tunai/Transfer)'
                            : (str_contains($payMethod, 'transfer') ? 'Transfer Bank' : ucfirst($item->payment_method ?? 'Tunai'));
                        $searchKey = strtolower($item->type . ' ' . $item->item_name . ' ' . ($item->description ?? '') . ' ' . $payLabel . ' ' . ($item->user_name ?? ''));
                    @endphp
                    <div class="hist-mobile-card shadow-xs hist-searchable" data-search="{{ $searchKey }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <span class="badge bg-label-{{ $typeColor }} rounded-pill px-2 py-1 fw-semibold" style="font-size: 0.72rem;">
                                {{ $item->type }}
                            </span>
                            <div>
                                @if($isExpense)
                                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 rounded-pill fw-normal">
                                        <i class="bx bx-up-arrow-circle me-1"></i>Kas Keluar
                                    </span>
                                @elseif($item->status === 'verified')
                                    <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1 rounded-pill fw-normal">
                                        <i class="bx bx-check-shield me-1"></i>Terverifikasi
                                    </span>
                                @else
                                    @include('admin.partials.status-badge', ['status' => $item->status])
                                @endif
                            </div>
                        </div>
                        <div class="fw-semibold text-dark mb-1">{{ $item->item_name }}</div>
                        @if(filled($item->description ?? null))
                            <div class="small text-secondary bg-light rounded-3 px-2 py-1 mb-2">
                                <i class="bx bx-note text-muted me-1"></i>{{ $item->description }}
                            </div>
                        @endif
                        <div class="small text-muted mb-2">
                            <i class="bx bx-calendar me-1"></i>{{ \Carbon\Carbon::parse($item->date)->translatedFormat('d M Y, H:i') }} WIB
                            &bull; {{ $payLabel }}
                        </div>
                        <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                            <span class="{{ $isExpense ? 'text-danger' : 'text-success' }} fw-bold">
                                {{ $isExpense ? '-' : '+' }}Rp {{ number_format($item->amount, 0, ',', '.') }}
                            </span>
                            @if($item->proof_route)
                                <a href="{{ $item->proof_download ?? $item->proof_route }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary rounded-pill px-3 no-print">
                                    <i class="bx bx-image-alt me-1"></i>Bukti
                                </a>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const input = document.getElementById('hist-search-input');
    if (!input) return;
    input.addEventListener('input', function() {
        const kw = this.value.trim().toLowerCase();
        document.querySelectorAll('.hist-searchable').forEach(function(el) {
            const hay = (el.getAttribute('data-search') || el.textContent || '').toLowerCase();
            el.style.display = kw === '' || hay.includes(kw) ? '' : 'none';
        });
    });
});
</script>
@endpush
@endsection
