<?php

namespace App\Http\Controllers;

use App\Models\KycVerification;
use App\Services\OcrService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KycController extends Controller
{
    protected $ocrService;

    public function __construct(OcrService $ocrService)
    {
        $this->ocrService = $ocrService;
    }

    public function index()
    {
        $user = Auth::user();

        // Warga yang sudah terverifikasi dulu dilempar balik ke beranda, sehingga
        // halaman ini lenyap begitu prosesnya selesai — bersama menunya di
        // dropdown profil. Padahal setelah terverifikasi pun warga masih perlu
        // melihat statusnya, kapan disetujui, dan data apa yang tersimpan.
        if ($user->verification_status === 'verified') {
            return view('kyc.selesai', [
                'kyc' => \App\Models\KycVerification::where('user_id', $user->id)
                    ->where('status', 'approved')
                    ->latest()
                    ->first(),
            ]);
        }

        if ($user->verification_status === 'pending') {
            return view('kyc.pending');
        }

        // Ditolak: warga perlu tahu alasannya sebelum mengulang, bukan langsung
        // disodori formulir unggah lagi tanpa penjelasan.
        $penolakan = $user->verification_status === 'rejected'
            ? \App\Models\KycVerification::where('user_id', $user->id)
                ->where('status', 'rejected')
                ->latest()
                ->first()
            : null;

        $bengkalisVillages = app(\App\Services\IdentityRegionResolver::class)->bengkalisVillages();

        return view('kyc.index', compact('penolakan', 'bengkalisVillages'));
    }

    public function process(Request $request)
    {
        $request->validate([
            'ktp_image' => 'required|image|max:5120', // Max 5MB
        ]);

        $user = Auth::user();

        // Ambil isi file asli
        $ktpFile = $request->file('ktp_image');
        
        // --- BACA GAMBAR KTP ---
        $manager = new \Intervention\Image\ImageManager(new \Intervention\Image\Drivers\Gd\Driver());
        $image = $manager->read($ktpFile->getRealPath());

        // Encode image ke jpg
        $ktpJpeg = (string) $image->encodeByExtension('jpg', 80);

        // Proses OCR menggunakan file temporer asli (belum terenkripsi)
        $ocrData = $this->ocrService->extractKtpData($ktpFile->getRealPath());

        // Pemeriksaan kelengkapan hasil OCR, bukan pembuktian keaslian KTP.
        if (empty($ocrData) || empty($ocrData['nik'])) {
            return response()->json([
                'success' => false,
                'message' => 'Gambar tidak terdeteksi sebagai e-KTP yang valid. Pastikan gambar jelas dan NIK terlihat.'
            ], 400);
        }

        // Validasi cakupan wilayah Kecamatan Bengkalis (31 desa/kelurahan) sejak tahap OCR.
        $regionCheck = app(\App\Services\IdentityRegionResolver::class)->validateOcrRegion(
            $ocrData['desa'] ?? null,
            $ocrData['kecamatan'] ?? null
        );
        if (! $regionCheck['allowed']) {
            return response()->json([
                'success' => false,
                'message' => $regionCheck['reason'],
            ], 422);
        }

        $matchedRegion = $regionCheck['region'];
        $resolvedDesa = $matchedRegion?->name ?? ($ocrData['desa'] ?? null);
        $resolvedKecamatan = $matchedRegion
            ? \App\Services\IdentityRegionResolver::BENGKALIS_DISTRICT_NAME
            : ($ocrData['kecamatan'] ?? null);

        $kyc = app(\App\Services\IdentityDocumentStorage::class)->createDraft($user, [
            'nik_from_ocr' => $ocrData['nik'] ?? null,
            'name_from_ocr' => $ocrData['name'] ?? null,
            'address_from_ocr' => $ocrData['address'] ?? null,
            'rt_from_ocr' => $ocrData['rt'] ?? null,
            'rw_from_ocr' => $ocrData['rw'] ?? null,
            'kecamatan_from_ocr' => $resolvedKecamatan,
            'desa_from_ocr' => $resolvedDesa,
            'gender_from_ocr' => $ocrData['gender'] ?? null,
        ], $ktpJpeg);

        if ($matchedRegion) {
            $ocrData['desa'] = $matchedRegion->name;
            $ocrData['kecamatan'] = \App\Services\IdentityRegionResolver::BENGKALIS_DISTRICT_NAME;
        }

        return response()->json([
            'success' => true,
            'kyc_id' => $kyc->id,
            'ocr_data' => $ocrData,
            'resolved_region' => $matchedRegion ? [
                'id' => $matchedRegion->id,
                'name' => $matchedRegion->name,
                'changed' => (int) $user->region_id !== (int) $matchedRegion->id,
            ] : null,
        ]);
    }

    public function submit(Request $request)
    {
        $request->validate([
            'kyc_id' => 'required|exists:kyc_verifications,id',
            'face_data' => 'nullable|array',
            'face_image' => 'nullable|string|max:7000000',
            'edited_nik' => 'nullable|digits:16',
            'edited_nama' => 'nullable|string|max:255',
            'edited_alamat' => 'nullable|string|max:2000',
            'edited_rt' => 'nullable|string|max:20',
            'edited_rw' => 'nullable|string|max:20',
            'edited_desa' => 'nullable|string|max:255',
            'edited_kecamatan' => 'nullable|string|max:255',
        ]);

        try {
            $kyc = KycVerification::where('id', $request->kyc_id)
                ->where('user_id', Auth::id())
                ->firstOrFail();

            // Process base64 face_image
            $documents = [];
            if ($request->face_image) {
                $image_parts = explode(";base64,", $request->face_image);
                if (count($image_parts) == 2) {
                    $image_base64 = base64_decode($image_parts[1]);
                    
                    // --- BACA SELFIE ---
                    $manager = new \Intervention\Image\ImageManager(new \Intervention\Image\Drivers\Gd\Driver());
                    $image = $manager->read($image_base64);
                    
                    $faceJpeg = (string) $image->encodeByExtension('jpg', 80);

                    $documents['face'] = $faceJpeg;
                }
            }

            $updateData = [
                'face_scan_data' => $request->face_data ?? [],
                'status' => 'pending', // Status resmi diajukan setelah scan wajah lengkap
            ];
            
            if ($request->filled('edited_nik')) {
                $cleanNik = preg_replace('/[^0-9]/', '', $request->edited_nik);
                $updateData['nik_from_ocr'] = !empty($cleanNik) ? $cleanNik : $request->edited_nik;
            }
            if ($request->filled('edited_nama')) {
                $updateData['name_from_ocr'] = $request->edited_nama;
            }
            if ($request->filled('edited_alamat')) {
                $updateData['address_from_ocr'] = $request->edited_alamat;
            }
            if ($request->filled('edited_rt')) {
                $updateData['rt_from_ocr'] = $request->edited_rt;
            }
            if ($request->filled('edited_rw')) {
                $updateData['rw_from_ocr'] = $request->edited_rw;
            }
            if ($request->filled('edited_desa')) {
                $updateData['desa_from_ocr'] = $request->edited_desa;
            }
            if ($request->filled('edited_kecamatan')) {
                $updateData['kecamatan_from_ocr'] = $request->edited_kecamatan;
            }

            if (empty($documents['face']) && !$kyc->face_image_path) {
                throw \Illuminate\Validation\ValidationException::withMessages(['face_image' => 'Lampirkan foto wajah sebelum mengirim pengajuan.']);
            }
            app(\App\Services\IdentityDocumentStorage::class)->save($kyc, $documents, $updateData);

            $userRegionName = Auth::user()->fresh()?->region?->name;

            return response()->json([
                'success' => true,
                'message' => $userRegionName
                    ? "Data verifikasi berhasil dikirim ke Admin {$userRegionName} dan menunggu persetujuan."
                    : 'Data verifikasi berhasil dikirim dan menunggu persetujuan Admin.',
                'resolved_region_name' => $userRegionName,
            ]);
        } catch (\Illuminate\Validation\ValidationException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Log::error('KYC Submit Error', ['exception' => get_class($e)]);
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses data verifikasi. Silakan coba kembali.'
            ], 500);
        }
    }
}
