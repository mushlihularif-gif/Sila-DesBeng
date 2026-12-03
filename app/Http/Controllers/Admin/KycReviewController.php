<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KycVerification;
use App\Models\Region;
use App\Services\IdentityRegionResolver;
use App\Services\IdentityReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KycReviewController extends Controller
{
    /** Keputusan identitas menjadi kewenangan Admin Desa (wilayahnya) dan Super Admin (se-Kecamatan Bengkalis). */
    private function pastikanPeninjau(): void
    {
        $admin = auth()->user();
        abort_unless(
            $admin && $admin->status !== 'non_aktif' && in_array($admin->role, ['admin_desa', 'super_admin'], true),
            403,
            'Peninjauan verifikasi identitas hanya untuk Admin Desa dan Super Admin.'
        );
    }

    /**
     * Wilayah yang boleh ditinjau peninjau:
     * - super_admin: seluruh 31 desa/kelurahan Kecamatan Bengkalis beserta RT/RW turunannya (null jika cakupan tidak aktif di fixture uji).
     * - admin_desa: desanya sendiri beserta RW dan RT di bawahnya.
     *
     * @return array<int>|null
     */
    private function wilayahDitinjau(): ?array
    {
        $admin = Auth::user();

        if ($admin->role === 'super_admin') {
            $resolver = app(IdentityRegionResolver::class);

            return $resolver->isScopeActive()
                ? $resolver->bengkalisScopeRegionIds()
                : null;
        }

        return $admin->region_id
            ? array_merge([$admin->region_id], Region::getDescendantIds($admin->region_id))
            : [];
    }

    /** Tolak pengajuan milik wilayah di luar jangkauan peninjau. */
    private function pastikanDalamJangkauan(KycVerification $kyc): void
    {
        $wilayah = $this->wilayahDitinjau();
        if ($wilayah === null) {
            return;
        }

        abort_unless(
            in_array((int) $kyc->user?->region_id, array_map('intval', $wilayah), true),
            403,
            'Pengajuan ini milik warga wilayah lain.'
        );
    }

    public function index(Request $request)
    {
        $this->pastikanPeninjau();

        $admin = Auth::user();
        $isSuperAdmin = $admin->role === 'super_admin';
        $resolver = app(IdentityRegionResolver::class);
        $bengkalisVillages = $isSuperAdmin ? $resolver->bengkalisVillages() : collect();
        $selectedRegionId = $isSuperAdmin && $request->filled('region_id') ? (int) $request->query('region_id') : null;

        $wilayah = $this->wilayahDitinjau();
        $filterRegionIds = $wilayah;
        $selectedVillage = null;

        if ($isSuperAdmin && $selectedRegionId) {
            $selectedVillage = $resolver->findBengkalisVillageById($selectedRegionId);
            if ($selectedVillage) {
                $filterRegionIds = array_merge([$selectedVillage->id], Region::getDescendantIds($selectedVillage->id));
            }
        }

        $query = KycVerification::with(['user.region'])
            ->whereIn('status', ['pending', 'approved', 'rejected'])
            ->latest();

        if ($filterRegionIds !== null) {
            $query->whereHas('user', fn ($q) => $q->whereIn('region_id', $filterRegionIds));
        }

        $all = $query->get();
        $pending = $all->where('status', 'pending')->values();
        $approved = $all->where('status', 'approved')->values();
        $rejected = $all->where('status', 'rejected')->values();

        $counts = [
            'all' => $all->count(),
            'pending' => $pending->count(),
            'approved' => $approved->count(),
            'rejected' => $rejected->count(),
        ];

        $wilayahSendiri = $admin->region_id;
        if ($isSuperAdmin) {
            $lingkup = $selectedVillage
                ? $selectedVillage->name.' (Filter Super Admin)'
                : 'seluruh desa/kelurahan Kecamatan Bengkalis ('.$bengkalisVillages->count().' wilayah)';
        } else {
            $lingkup = (Region::find($wilayahSendiri)?->name ?? 'wilayah Anda').' dan wilayah di bawahnya';
        }

        return view('admin.kyc.index', compact(
            'all', 'pending', 'approved', 'rejected', 'counts', 'wilayahSendiri', 'lingkup',
            'isSuperAdmin', 'bengkalisVillages', 'selectedRegionId'
        ));
    }

    public function show($id)
    {
        $this->pastikanPeninjau();

        $kyc = KycVerification::with(['user.region.parent'])->findOrFail($id);
        $this->pastikanDalamJangkauan($kyc);

        $isSuperAdmin = Auth::user()->role === 'super_admin';
        $resolver = app(IdentityRegionResolver::class);
        $bengkalisVillages = $isSuperAdmin ? $resolver->bengkalisVillages() : collect();
        $suggestedRegion = $isSuperAdmin ? $resolver->matchVillage($kyc->desa_from_ocr) : null;

        return view('admin.kyc.show', compact('kyc', 'isSuperAdmin', 'bengkalisVillages', 'suggestedRegion'));
    }

    public function updateRegion(Request $request, $id)
    {
        $this->pastikanPeninjau();
        abort_unless(Auth::user()->role === 'super_admin', 403, 'Pemindahan wilayah pengajuan KYC hanya untuk Super Admin.');

        $data = $request->validate([
            'target_region_id' => 'required|integer',
        ]);

        $targetRegion = app(IdentityReviewService::class)
            ->reassignPendingRegion((int) $id, Auth::user(), (int) $data['target_region_id']);

        return redirect()
            ->route('admin.kyc.show', $id)
            ->with('success', "Wilayah akun warga berhasil dipindahkan ke {$targetRegion->name} sesuai e-KTP.");
    }

    public function approve(Request $request, $id)
    {
        $this->pastikanPeninjau();
        $data = $request->validate([
            'admin_notes' => 'nullable|string|max:1000',
            'target_region_id' => 'nullable|integer',
        ]);
        $targetRegionId = Auth::user()->role === 'super_admin' && ! empty($data['target_region_id'])
            ? (int) $data['target_region_id']
            : null;

        $cleaned = app(IdentityReviewService::class)
            ->reviewKyc((int) $id, Auth::user(), true, $data['admin_notes'] ?? null, $targetRegionId);

        return $this->reviewResponse($cleaned, 'Verifikasi disetujui.');
    }

    public function reject(Request $request, $id)
    {
        $this->pastikanPeninjau();
        $data = $request->validate(['admin_notes' => 'required|string|max:1000']);
        $cleaned = app(IdentityReviewService::class)
            ->reviewKyc((int) $id, Auth::user(), false, $data['admin_notes']);

        return $this->reviewResponse($cleaned, 'Verifikasi ditolak.');
    }

    private function reviewResponse(bool $cleaned, string $message)
    {
        return redirect()->route('admin.kyc.index')->with($cleaned ? 'success' : 'warning', $message.' '.($cleaned
            ? 'Berkas foto telah dihapus dari penyimpanan aplikasi.'
            : 'Pembersihan berkas belum selesai. Hubungi pengelola untuk mengulang pembersihan.'));
    }
}
