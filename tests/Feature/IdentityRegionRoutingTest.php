<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\KycReviewController;
use App\Http\Controllers\Api\KycController as ApiKycController;
use App\Http\Controllers\KycController;
use App\Http\Controllers\MediaController;
use App\Models\KycVerification;
use App\Models\User;
use App\Services\IdentityRegionResolver;
use App\Services\IdentityReviewService;
use App\Services\OcrService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Support\IdentityDatabase;
use Tests\TestCase;

class IdentityRegionRoutingTest extends TestCase
{
    use IdentityDatabase;

    private function seedBengkalisScope(): void
    {
        DB::table('regions')->insert([
            ['id' => 10, 'name' => 'Kecamatan Bengkalis', 'type' => 'kecamatan', 'parent_id' => null],
            ['id' => 11, 'name' => 'Desa Ketam Putih', 'type' => 'desa', 'parent_id' => 10],
            ['id' => 12, 'name' => 'Desa Penebal', 'type' => 'desa', 'parent_id' => 10],
            ['id' => 13, 'name' => 'Desa Pematang Duku Timur', 'type' => 'desa', 'parent_id' => 10],
            ['id' => 14, 'name' => 'Desa Damai', 'type' => 'desa', 'parent_id' => 10],
            ['id' => 15, 'name' => 'Kelurahan Bengkalis Kota', 'type' => 'kelurahan', 'parent_id' => 10],
        ]);
    }

    public function test_citizen_registered_in_ketam_putih_with_penebal_ktp_routes_exclusively_to_penebal_admin(): void
    {
        $this->seedBengkalisScope();

        DB::table('users')->insert([
            ['id' => 3, 'name' => 'Admin Ketam Putih', 'role' => 'admin_desa', 'status' => 'aktif', 'region_id' => 11],
            ['id' => 4, 'name' => 'Admin Penebal', 'role' => 'admin_desa', 'status' => 'aktif', 'region_id' => 12],
        ]);

        $this->mock(OcrService::class)->shouldReceive('extractKtpData')->twice()->andReturn([
            'nik' => '1403011234560001',
            'name' => 'BUDI SANTOSO',
            'address' => 'JL. UTAMA PENEBAL',
            'rt' => '003',
            'rw' => '002',
            'desa' => 'PENEBAL',
            'kecamatan' => 'BENGKALIS',
            'gender' => 'laki-laki',
        ]);

        foreach ([KycController::class, ApiKycController::class] as $index => $controllerClass) {
            // Reset warga: mendaftar palsu sebagai "Naruto" di Desa Ketam Putih
            $citizen = User::findOrFail(1);
            $citizen->forceFill([
                'name' => 'Naruto',
                'nik' => null,
                'region_id' => 11, // Desa Ketam Putih
                'rt' => '01',
                'rw' => '02',
                'verification_status' => 'unverified',
                'verified_at' => null,
            ])->save();
            KycVerification::query()->delete();
            DB::table('admin_notifications')->delete();
            Auth::setUser($citizen);

            $controller = app($controllerClass);

            // 1. Proses OCR e-KTP (Desa Penebal)
            $processResp = $controller->process($this->request(
                ['desa' => 'Desa Ketam Putih', 'kecamatan' => 'Kecamatan Bengkalis'], // uji anti-spoof klien API
                ['ktp_image' => UploadedFile::fake()->image("ktp_{$index}.jpg")]
            ));
            $this->assertSame(200, $processResp->getStatusCode(), $controllerClass);
            $processPayload = $processResp->getData(true);
            $resolved = $controllerClass === ApiKycController::class
                ? $processPayload['data']['resolved_region']
                : $processPayload['resolved_region'];
            $this->assertSame(12, $resolved['id']);
            $this->assertSame('Desa Penebal', $resolved['name']);
            $this->assertTrue($resolved['changed']);

            $kyc = KycVerification::latest('id')->firstOrFail();
            $this->assertSame('Desa Penebal', $kyc->desa_from_ocr);

            // 2. Submit wajah — coba akali edited_desa kembali ke Ketam Putih (harus diabaikan, tetap terkunci ke Penebal!)
            $submitData = [
                'kyc_id' => $kyc->id,
                'face_data' => ['camera' => true],
                'edited_desa' => 'Desa Ketam Putih',
                'desa' => 'Desa Ketam Putih',
            ];
            if ($controllerClass === KycController::class) {
                $submitData['face_image'] = 'data:image/jpeg;base64,'.base64_encode($this->image());
                $submitReq = $this->request($submitData);
            } else {
                $submitReq = $this->request($submitData, ['face_image' => UploadedFile::fake()->image("face_{$index}.jpg")]);
            }

            $submitResp = $controller->submit($submitReq);
            $this->assertSame(200, $submitResp->getStatusCode(), $controllerClass);

            $citizen->refresh();
            $kyc->refresh();
            $this->assertSame('pending', $citizen->verification_status);
            $this->assertSame(12, (int) $citizen->region_id, 'Wilayah akun harus berpindah ke Desa Penebal sesuai KTP.');
            $this->assertNull($citizen->rt);
            $this->assertNull($citizen->rw);
            $this->assertSame('Desa Penebal', $kyc->desa_from_ocr);
            $this->assertSame(12, (int) DB::table('admin_notifications')->where('reference_id', $kyc->id)->value('region_id'));

            // 3. Admin Desa Ketam Putih TIDAK boleh melihat detail, foto KTP/wajah, atau meninjau (403)
            $adminKetamPutih = User::findOrFail(3);
            Auth::setUser($adminKetamPutih);
            $this->deny(fn () => app(KycReviewController::class)->show($kyc->id), 403);
            $this->deny(fn () => app(MediaController::class)->secureKtpImage(basename($kyc->ktp_image_path)), 403);
            $this->deny(fn () => app(MediaController::class)->secureFaceImage(basename($kyc->face_image_path)), 403);
            $this->deny(fn () => app(IdentityReviewService::class)->reviewKyc($kyc->id, $adminKetamPutih, true, 'Coba ACC'), 403);

            // 4. Admin Desa Penebal BOLEH membuka foto (ChaCha20-Poly1305 AAD v2 + watermark) dan menyetujui
            $adminPenebal = User::findOrFail(4);
            Auth::setUser($adminPenebal);
            $this->assertSame(200, app(MediaController::class)->secureKtpImage(basename($kyc->ktp_image_path))->getStatusCode());
            $this->assertSame(200, app(MediaController::class)->secureFaceImage(basename($kyc->face_image_path))->getStatusCode());

            $paths = [$kyc->ktp_image_path, $kyc->face_image_path];
            $this->assertTrue(app(IdentityReviewService::class)->reviewKyc($kyc->id, $adminPenebal, true, 'Sesuai KTP Desa Penebal'));

            $citizen->refresh();
            $this->assertSame('verified', $citizen->verification_status);
            $this->assertSame('BUDI SANTOSO', $citizen->name);
            $this->assertSame(12, (int) $citizen->region_id);
            $this->assertSame('003', $citizen->rt);
            $this->assertSame('002', $citizen->rw);
            $this->assertSame('JL. UTAMA PENEBAL', $citizen->address);
            Storage::disk('private')->assertMissing($paths);
        }
    }

    public function test_outside_bengkalis_ktp_is_rejected_at_ocr_stage_without_storing_files_or_notifying_admins(): void
    {
        $this->seedBengkalisScope();

        $outsideCases = [
            ['nik' => '1403021234560001', 'name' => 'WARGA BANTAN', 'desa' => 'Selat Baru', 'kecamatan' => 'Bantan'],
            ['nik' => '1471011234560002', 'name' => 'WARGA PEKANBARU', 'desa' => 'Sukajadi', 'kecamatan' => 'Pekanbaru'],
            ['nik' => '1472011234560003', 'name' => 'WARGA DUMAI', 'desa' => 'Dumai', 'kecamatan' => null],
            ['nik' => '1403021234560004', 'name' => 'DESA LUAR', 'desa' => 'Selat Baru', 'kecamatan' => 'Bengkalis'],
        ];

        $mock = $this->mock(OcrService::class);
        foreach ($outsideCases as $case) {
            $mock->shouldReceive('extractKtpData')->twice()->andReturn($case);
        }

        foreach ($outsideCases as $idx => $case) {
            foreach ([KycController::class, ApiKycController::class] as $controllerClass) {
                $resp = app($controllerClass)->process($this->request([], [
                    'ktp_image' => UploadedFile::fake()->image("outside_{$idx}.jpg"),
                ]));
                $this->assertSame(422, $resp->getStatusCode(), "{$controllerClass} harus menolak kasus {$case['name']}");
                $this->assertFalse($resp->getData(true)['success']);
            }
        }

        $this->assertCount(0, Storage::disk('private')->allFiles());
        $this->assertSame(0, KycVerification::count());
        $this->assertSame(0, DB::table('admin_notifications')->count());
    }

    public function test_village_matching_handles_spacing_prefixes_and_minor_ocr_typos(): void
    {
        $this->seedBengkalisScope();
        $resolver = app(IdentityRegionResolver::class);

        $this->assertSame(11, $resolver->matchVillage('KETAMPUTIH')?->id);
        $this->assertSame(11, $resolver->matchVillage('Desa Ketam Putih')?->id);
        $this->assertSame(13, $resolver->matchVillage('DESA PEMATANG DUKU TIMUR')?->id);
        $this->assertSame(15, $resolver->matchVillage('KEL. BENGKALIS KOTA')?->id);
        $this->assertSame(12, $resolver->matchVillage('PENEBA1')?->id);
        $this->assertNull($resolver->matchVillage('Dumai'));
        $this->assertNull($resolver->matchVillage('Selat Baru'));
        $this->assertTrue($resolver->isOutsideBengkalisDistrict('Bantan'));
        $this->assertFalse($resolver->isOutsideBengkalisDistrict('Kec. Bengkalis'));
    }

    public function test_blank_ocr_village_must_still_supply_valid_bengkalis_village_on_submit(): void
    {
        $this->seedBengkalisScope();

        $citizen = User::findOrFail(1);
        $citizen->forceFill(['region_id' => 12, 'verification_status' => 'unverified'])->save();
        Auth::setUser($citizen);

        $this->mock(OcrService::class)->shouldReceive('extractKtpData')->once()->andReturn([
            'nik' => '1403011234560099',
            'name' => 'WARGA OCR KOSONG',
            'desa' => null,
            'kecamatan' => null,
        ]);

        $controller = app(KycController::class);
        $this->assertSame(200, $controller->process($this->request([], ['ktp_image' => UploadedFile::fake()->image('blur.jpg')]))->getStatusCode());
        $kyc = KycVerification::latest('id')->firstOrFail();

        // Submit dengan desa di luar Bengkalis harus gagal 422 (ValidationException)
        try {
            $controller->submit($this->request([
                'kyc_id' => $kyc->id,
                'face_data' => [],
                'face_image' => 'data:image/jpeg;base64,'.base64_encode($this->image()),
                'edited_desa' => 'Selat Baru',
                'edited_kecamatan' => 'Bantan',
            ]));
            $this->fail('Desa di luar Kecamatan Bengkalis seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertNotEmpty($e->errors());
        }

        $this->assertSame('draft', $kyc->fresh()->status);
        $this->assertSame('unverified', $citizen->fresh()->verification_status);
        $this->assertSame(0, DB::table('admin_notifications')->count());

        // Submit ulang dengan desa valid Kecamatan Bengkalis (Ketamputih) harus berhasil dan arahkan ke Admin Ketam Putih
        $okResp = $controller->submit($this->request([
            'kyc_id' => $kyc->id,
            'face_data' => [],
            'face_image' => 'data:image/jpeg;base64,'.base64_encode($this->image()),
            'edited_desa' => 'Ketamputih',
            'edited_kecamatan' => 'Bengkalis',
        ]));
        $this->assertSame(200, $okResp->getStatusCode());
        $this->assertSame(11, (int) $citizen->fresh()->region_id);
        $this->assertSame(11, (int) DB::table('admin_notifications')->where('reference_id', $kyc->id)->value('region_id'));
    }

    public function test_super_admin_can_view_all_bengkalis_villages_reassign_citizen_to_ktp_village_and_approve(): void
    {
        $this->seedBengkalisScope();
        DB::table('regions')->insert([
            ['id' => 98, 'name' => 'Kecamatan Bantan', 'type' => 'kecamatan', 'parent_id' => null],
            ['id' => 99, 'name' => 'Desa Selat Baru', 'type' => 'desa', 'parent_id' => 98],
        ]);
        DB::table('users')->insert([
            ['id' => 3, 'name' => 'Admin Ketam Putih', 'role' => 'admin_desa', 'status' => 'aktif', 'region_id' => 11],
            ['id' => 4, 'name' => 'Admin Penebal', 'role' => 'admin_desa', 'status' => 'aktif', 'region_id' => 12],
            ['id' => 5, 'name' => 'Super Admin', 'role' => 'super_admin', 'status' => 'aktif', 'region_id' => null],
        ]);

        $citizen = User::findOrFail(1);
        $citizen->forceFill([
            'name' => 'Naruto',
            'region_id' => 11, // Salah pilih Desa Ketam Putih
            'rt' => '01',
            'rw' => '02',
            'verification_status' => 'pending',
        ])->save();

        $kyc = $this->pending();
        $kyc->update([
            'nik_from_ocr' => '1403019999880001',
            'name_from_ocr' => 'AHMAD PENEBAL',
            'desa_from_ocr' => 'Desa Penebal',
            'kecamatan_from_ocr' => 'Kecamatan Bengkalis',
        ]);
        DB::table('admin_notifications')->insert([
            'type' => 'kyc', 'reference_id' => $kyc->id, 'region_id' => 11,
            'title' => 'KYC', 'message' => 'Uji', 'is_read' => false,
        ]);

        // Admin Desa tidak boleh memakai fitur pindah wilayah milik Super Admin (403)
        $adminKetamPutih = User::findOrFail(3);
        Auth::setUser($adminKetamPutih);
        $this->deny(fn () => app(KycReviewController::class)->updateRegion($this->request(['target_region_id' => 12]), $kyc->id), 403);

        // Super Admin dapat membuka foto KTP & wajah lintas desa Kecamatan Bengkalis
        $superAdmin = User::findOrFail(5);
        Auth::setUser($superAdmin);
        $ktpResp = app(MediaController::class)->secureKtpImage(basename($kyc->ktp_image_path));
        $this->assertSame(200, $ktpResp->getStatusCode());
        $this->assertStringContainsString('no-store', $ktpResp->headers->get('Cache-Control'));
        $this->assertSame(200, app(MediaController::class)->secureFaceImage(basename($kyc->face_image_path))->getStatusCode());

        // Super Admin tidak boleh memindahkan warga ke desa di luar Kecamatan Bengkalis
        try {
            app(IdentityReviewService::class)->reassignPendingRegion($kyc->id, $superAdmin, 99);
            $this->fail('Pemindahan ke luar Kecamatan Bengkalis seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('target_region_id', $e->errors());
        }

        // Super Admin memindahkan warga ke Desa Penebal (12) sesuai KTP
        $moved = app(IdentityReviewService::class)->reassignPendingRegion($kyc->id, $superAdmin, 12);
        $this->assertSame(12, (int) $moved->id);
        $citizen->refresh();
        $this->assertSame(12, (int) $citizen->region_id);
        $this->assertNull($citizen->rt);
        $this->assertNull($citizen->rw);
        $this->assertSame(12, (int) DB::table('admin_notifications')->where('reference_id', $kyc->id)->value('region_id'));

        // Setelah dipindahkan, Admin Ketam Putih langsung diblokir (403), sedangkan Admin Penebal boleh melihat (200)
        Auth::setUser($adminKetamPutih);
        $this->deny(fn () => app(MediaController::class)->secureKtpImage(basename($kyc->ktp_image_path)), 403);

        $adminPenebal = User::findOrFail(4);
        Auth::setUser($adminPenebal);
        $this->assertSame(200, app(MediaController::class)->secureKtpImage(basename($kyc->ktp_image_path))->getStatusCode());

        // Super Admin juga dapat langsung menyetujui KYC dan menghapus kedua berkas .enc
        Auth::setUser($superAdmin);
        $paths = [$kyc->ktp_image_path, $kyc->face_image_path];
        $this->assertTrue(app(IdentityReviewService::class)->reviewKyc($kyc->id, $superAdmin, true, 'Disetujui Super Admin'));
        $citizen->refresh();
        $this->assertSame('verified', $citizen->verification_status);
        $this->assertSame('AHMAD PENEBAL', $citizen->name);
        $this->assertSame(12, (int) $citizen->region_id);
        Storage::disk('private')->assertMissing($paths);

        // Warga di luar cakupan Kecamatan Bengkalis tetap diblokir 403 bahkan bagi Super Admin
        $outsider = User::findOrFail(2);
        $outsider->forceFill(['region_id' => 99, 'verification_status' => 'pending'])->save();
        $outsideKyc = KycVerification::create(['user_id' => 2, 'status' => 'pending']);
        app(\App\Services\IdentityDocumentStorage::class)->save($outsideKyc, ['ktp' => $this->image(), 'face' => $this->image()]);
        $this->deny(fn () => app(MediaController::class)->secureKtpImage(basename($outsideKyc->ktp_image_path)), 403);
        $this->deny(fn () => app(IdentityReviewService::class)->reviewKyc($outsideKyc->id, $superAdmin, true, 'uji'), 403);
    }

    public function test_super_admin_can_reassign_village_and_approve_in_one_step(): void
    {
        $this->seedBengkalisScope();
        DB::table('users')->insert([
            ['id' => 5, 'name' => 'Super Admin', 'role' => 'super_admin', 'status' => 'aktif', 'region_id' => null],
        ]);

        $citizen = User::findOrFail(1);
        $citizen->forceFill([
            'name' => 'Sasuke',
            'region_id' => 11, // Ketam Putih
            'rt' => '05',
            'rw' => '01',
            'verification_status' => 'pending',
        ])->save();

        $kyc = $this->pending();
        $kyc->update([
            'nik_from_ocr' => '1403018888770002',
            'name_from_ocr' => 'SITI PEMATANG DUKU TIMUR',
        ]);

        $superAdmin = User::findOrFail(5);
        Auth::setUser($superAdmin);

        $paths = [$kyc->ktp_image_path, $kyc->face_image_path];
        $this->assertTrue(app(IdentityReviewService::class)->reviewKyc(
            $kyc->id,
            $superAdmin,
            true,
            'Dipindahkan ke Pematang Duku Timur sesuai KTP dan disetujui',
            13
        ));

        $citizen->refresh();
        $this->assertSame('verified', $citizen->verification_status);
        $this->assertSame('SITI PEMATANG DUKU TIMUR', $citizen->name);
        $this->assertSame(13, (int) $citizen->region_id);
        $this->assertNull($citizen->rt);
        $this->assertNull($citizen->rw);
        Storage::disk('private')->assertMissing($paths);
    }

    public function test_super_admin_receives_kyc_bell_notification_only_for_bengkalis_villages_without_active_admin_desa(): void
    {
        $this->seedBengkalisScope();
        DB::table('regions')->insert([
            ['id' => 98, 'name' => 'Kecamatan Bantan', 'type' => 'kecamatan', 'parent_id' => null],
            ['id' => 99, 'name' => 'Desa Selat Baru', 'type' => 'desa', 'parent_id' => 98],
        ]);
        DB::table('users')->insert([
            ['id' => 3, 'name' => 'Admin Ketam Putih', 'role' => 'admin_desa', 'status' => 'aktif', 'region_id' => 11],
            ['id' => 4, 'name' => 'Admin Penebal Nonaktif', 'role' => 'admin_desa', 'status' => 'non_aktif', 'region_id' => 12],
            ['id' => 5, 'name' => 'Super Admin', 'role' => 'super_admin', 'status' => 'aktif', 'region_id' => null],
            ['id' => 6, 'name' => 'Staf Platform', 'role' => 'staff', 'status' => 'aktif', 'region_id' => null],
        ]);

        $superAdmin = User::findOrFail(5);
        $adminKetamPutih = User::findOrFail(3);
        $platformStaff = User::findOrFail(6);

        $penebalKycNotif = \App\Models\AdminNotification::create([
            'type' => 'kyc', 'reference_id' => 101, 'region_id' => 12,
            'title' => 'KYC Penebal', 'message' => 'Desa tanpa admin aktif', 'is_read' => false,
        ]);
        $ketamPutihKycNotif = \App\Models\AdminNotification::create([
            'type' => 'kyc', 'reference_id' => 102, 'region_id' => 11,
            'title' => 'KYC Ketam Putih', 'message' => 'Desa sudah punya admin aktif', 'is_read' => false,
        ]);
        $penebalGasNotif = \App\Models\AdminNotification::create([
            'type' => 'gas_order', 'reference_id' => 103, 'region_id' => 12,
            'title' => 'Order Gas', 'message' => 'Bukan KYC', 'is_read' => false,
        ]);
        $outsideKycNotif = \App\Models\AdminNotification::create([
            'type' => 'kyc', 'reference_id' => 104, 'region_id' => 99,
            'title' => 'KYC Luar Bengkalis', 'message' => 'Luar cakupan', 'is_read' => false,
        ]);
        $globalNotif = \App\Models\AdminNotification::create([
            'type' => 'layanan_baru', 'reference_id' => 105, 'region_id' => null,
            'title' => 'Global', 'message' => 'Notif platform', 'is_read' => false,
        ]);

        // Super Admin melihat notifikasi global + KYC Desa Penebal (belum punya admin_desa aktif).
        $superIds = \App\Models\AdminNotification::untukPengguna($superAdmin)->pluck('id')->all();
        $this->assertContains($globalNotif->id, $superIds);
        $this->assertContains($penebalKycNotif->id, $superIds);
        $this->assertNotContains($ketamPutihKycNotif->id, $superIds);
        $this->assertNotContains($penebalGasNotif->id, $superIds);
        $this->assertNotContains($outsideKycNotif->id, $superIds);

        // Admin Ketam Putih hanya melihat KYC desanya sendiri.
        $ketamIds = \App\Models\AdminNotification::untukPengguna($adminKetamPutih)->pluck('id')->all();
        $this->assertSame([$ketamPutihKycNotif->id], $ketamIds);

        // Staf Platform tidak boleh menerima notifikasi KYC wilayah.
        $staffIds = \App\Models\AdminNotification::untukPengguna($platformStaff)->pluck('id')->all();
        $this->assertNotContains($penebalKycNotif->id, $staffIds);

        // Begitu Admin Desa Penebal diaktifkan, notifikasi KYC Penebal berpindah dari lonceng Super Admin ke Admin Penebal.
        DB::table('users')->where('id', 4)->update(['status' => 'aktif']);
        $this->assertNotContains($penebalKycNotif->id, \App\Models\AdminNotification::untukPengguna($superAdmin)->pluck('id')->all());
        $this->assertContains($penebalKycNotif->id, \App\Models\AdminNotification::untukPengguna(User::findOrFail(4))->pluck('id')->all());
    }
}
