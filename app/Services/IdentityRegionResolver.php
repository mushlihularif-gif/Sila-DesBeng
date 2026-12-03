<?php

namespace App\Services;

use App\Models\KycVerification;
use App\Models\Region;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Mencocokkan desa/kelurahan dan kecamatan hasil OCR e-KTP terhadap
 * cakupan resmi 31 desa/kelurahan Kecamatan Bengkalis agar pengajuan KYC
 * hanya diteruskan ke Admin Desa yang sesuai dengan e-KTP dan menolak
 * e-KTP di luar wilayah Kecamatan Bengkalis sejak awal.
 */
class IdentityRegionResolver
{
    public const BENGKALIS_DISTRICT_NAME = 'Kecamatan Bengkalis';

    public function bengkalisRoot(): ?Region
    {
        return Region::where('type', 'kecamatan')
            ->where('name', self::BENGKALIS_DISTRICT_NAME)
            ->first();
    }

    /**
     * @return Collection<int, Region>
     */
    public function bengkalisVillages(): Collection
    {
        $root = $this->bengkalisRoot();
        if (! $root) {
            return collect();
        }

        return Region::where('parent_id', $root->id)
            ->whereIn('type', ['desa', 'kelurahan'])
            ->orderBy('name')
            ->get();
    }

    /**
     * Seluruh region_id dalam cakupan Kecamatan Bengkalis (31 desa/kelurahan
     * beserta RW/RT turunannya) untuk batas akses Super Admin.
     *
     * @return array<int>
     */
    public function bengkalisScopeRegionIds(): array
    {
        $root = $this->bengkalisRoot();
        if (! $root) {
            return [];
        }

        return array_values(array_unique(array_map('intval', Region::getDescendantIds($root->id))));
    }

    /**
     * Pastikan target region_id adalah salah satu dari 31 desa/kelurahan Kecamatan Bengkalis.
     */
    public function findBengkalisVillageById(int $regionId): ?Region
    {
        $root = $this->bengkalisRoot();
        if (! $root) {
            return Region::where('id', $regionId)
                ->whereIn('type', ['desa', 'kelurahan'])
                ->first();
        }

        return Region::where('id', $regionId)
            ->where('parent_id', $root->id)
            ->whereIn('type', ['desa', 'kelurahan'])
            ->first();
    }

    /**
     * Aktif apabila data wilayah Kecamatan Bengkalis beserta desa/kelurahannya
     * tersedia di database (selalu aktif di produksi; memungkinkan fixture unit
     * test terisolasi tanpa data Bengkalis tetap berjalan).
     */
    public function isScopeActive(): bool
    {
        return $this->bengkalisVillages()->isNotEmpty();
    }

    public function isOutsideBengkalisDistrict(?string $kecamatan): bool
    {
        if ($kecamatan === null || trim($kecamatan) === '') {
            return false;
        }

        $clean = $this->stripDistrictPrefix($this->normalizeBase($kecamatan));
        if ($clean === '') {
            return false;
        }

        $compact = str_replace(' ', '', $clean);
        if ($compact === 'bengkalis') {
            return false;
        }

        // Toleransi maksimal 1 huruf salah baca OCR (mis. "bengkal1s"),
        // tetap menolak kecamatan lain (Bantan, Bukit Batu, Mandau, Pekanbaru, dll.).
        if (strlen($compact) >= 8 && levenshtein($compact, 'bengkalis') <= 1) {
            return false;
        }

        return true;
    }

    public function matchVillage(?string $desa): ?Region
    {
        if ($desa === null || trim($desa) === '') {
            return null;
        }

        $clean = $this->stripVillagePrefix($this->normalizeBase($desa));
        if ($clean === '') {
            return null;
        }

        $compact = str_replace(' ', '', $clean);
        $villages = $this->bengkalisVillages();
        if ($villages->isEmpty()) {
            return null;
        }

        foreach ($villages as $region) {
            $candidate = $this->stripVillagePrefix($this->normalizeBase($region->name));
            $candidateCompact = str_replace(' ', '', $candidate);

            if ($clean === $candidate || $compact === $candidateCompact) {
                return $region;
            }
        }

        // Toleransi 1 karakter salah baca OCR hanya untuk nama desa >= 7 huruf
        // agar tidak salah cocok (mis. "dumai" tidak akan pernah cocok dengan "damai").
        if (strlen($compact) >= 7) {
            $fuzzy = [];
            foreach ($villages as $region) {
                $candidate = $this->stripVillagePrefix($this->normalizeBase($region->name));
                $candidateCompact = str_replace(' ', '', $candidate);
                if (strlen($candidateCompact) >= 7 && levenshtein($compact, $candidateCompact) === 1) {
                    $fuzzy[] = $region;
                }
            }
            if (count($fuzzy) === 1) {
                return $fuzzy[0];
            }
        }

        return null;
    }

    /**
     * Validasi tahap 1 (saat unggah & OCR e-KTP).
     *
     * @return array{allowed: bool, region: ?Region, reason: ?string}
     */
    public function validateOcrRegion(?string $desa, ?string $kecamatan): array
    {
        if (! $this->isScopeActive()) {
            return ['allowed' => true, 'region' => null, 'reason' => null];
        }

        if ($this->isOutsideBengkalisDistrict($kecamatan)) {
            return [
                'allowed' => false,
                'region' => null,
                'reason' => 'Verifikasi identitas ditolak: Kecamatan pada e-KTP ('.trim((string) $kecamatan).') berada di luar wilayah Kecamatan Bengkalis. Layanan SegiDaerah khusus untuk warga 31 desa/kelurahan Kecamatan Bengkalis.',
            ];
        }

        $matched = $this->matchVillage($desa);
        if ($matched) {
            return ['allowed' => true, 'region' => $matched, 'reason' => null];
        }

        if ($desa !== null && trim($desa) !== '') {
            return [
                'allowed' => false,
                'region' => null,
                'reason' => 'Verifikasi identitas ditolak: Desa/Kelurahan pada e-KTP ('.trim($desa).') tidak termasuk dalam 31 desa/kelurahan wilayah Kecamatan Bengkalis.',
            ];
        }

        // Desa belum terbaca oleh OCR dan kecamatan tidak terdeteksi di luar Bengkalis;
        // warga wajib memilih/melengkapi salah satu dari 31 desa Bengkalis sebelum submit.
        return ['allowed' => true, 'region' => null, 'reason' => null];
    }

    /**
     * Resolusi tahap 2 (saat kirim pengajuan draft -> pending).
     * Memprioritaskan hasil OCR asli dari draft agar warga tidak dapat memalsukan
     * tujuan desa lewat pengeditan bebas.
     *
     * @throws ValidationException
     */
    public function resolveForSubmission(KycVerification $draft, ?string $submittedDesa, ?string $submittedKecamatan): ?Region
    {
        if (! $this->isScopeActive()) {
            return null;
        }

        // 1. Jika hasil OCR asli pada draft sudah cocok dengan salah satu dari 31 desa Bengkalis,
        //    kunci tujuan peninjauan ke desa hasil OCR asli tersebut (anti-manipulasi edited_desa).
        $ocrLocked = $this->matchVillage($draft->desa_from_ocr);
        if ($ocrLocked) {
            if ($this->isOutsideBengkalisDistrict($submittedKecamatan)) {
                throw ValidationException::withMessages([
                    'edited_kecamatan' => 'Verifikasi identitas ditolak: e-KTP harus berasal dari wilayah Kecamatan Bengkalis.',
                ]);
            }

            return $ocrLocked;
        }

        // 2. Jika OCR tahap 1 belum sempat membaca nama desa, validasi ketat input tahap 2.
        if ($this->isOutsideBengkalisDistrict($submittedKecamatan)) {
            throw ValidationException::withMessages([
                'edited_kecamatan' => 'Verifikasi identitas ditolak: Kecamatan pada e-KTP berada di luar wilayah Kecamatan Bengkalis.',
            ]);
        }

        $matched = $this->matchVillage($submittedDesa);
        if (! $matched) {
            throw ValidationException::withMessages([
                'edited_desa' => 'Verifikasi identitas ditolak: Desa/Kelurahan pada e-KTP harus termasuk dalam 31 desa/kelurahan wilayah Kecamatan Bengkalis.',
            ]);
        }

        return $matched;
    }

    private function normalizeBase(string $value): string
    {
        $lower = mb_strtolower(trim($value), 'UTF-8');
        $clean = preg_replace('/[^a-z0-9]+/u', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $clean) ?? '');
    }

    private function stripVillagePrefix(string $normalized): string
    {
        $prev = '';
        $current = $normalized;
        while ($prev !== $current) {
            $prev = $current;
            $current = trim((string) preg_replace('/^(?:desa|kelurahan|kel|ds|kampung|kp)\s+/i', '', $current));
        }

        return $current;
    }

    private function stripDistrictPrefix(string $normalized): string
    {
        $prev = '';
        $current = $normalized;
        while ($prev !== $current) {
            $prev = $current;
            $current = trim((string) preg_replace('/^(?:kecamatan|kec)\s+/i', '', $current));
        }

        return $current;
    }
}
