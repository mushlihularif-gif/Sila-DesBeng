<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\{
    DomicileTransferApiController,
    FasilitasBookingApiController,
    GasBookingController as ApiGasBookingController,
    MobilBookingApiController,
    PartnerApplicationApiController,
    RentalBookingApiController
};
use App\Http\Controllers\PartnerApplicationController;
use App\Http\Controllers\User\{
    FasilitasUmumBookingController,
    GasBookingController,
    GasSalesUserController,
    MobilBookingController,
    RentalBookingController
};
use App\Models\{Barang, FasilitasUmum, Gas, Mobil, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Schema};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\EditorialDatabase;
use Tests\TestCase;

class KycAccessGateTest extends TestCase
{
    use EditorialDatabase { setUp as editorialSetUp; }

    protected function setUp(): void
    {
        $this->editorialSetUp();
        Schema::table('users', fn (Blueprint $t) => $t->string('status')->default('aktif'));
        Schema::table('regions', function (Blueprint $t) {
            $t->json('settings')->nullable();
            $t->json('payment_info')->nullable();
            $t->boolean('is_gas_crisis')->default(false);
            $t->timestamps();
        });
        foreach ([
            '2026_06_15_182007_create_services_table.php',
            '2026_06_15_182008_create_region_services_table.php',
            '2026_06_22_151200_add_is_exclusive_to_region_services_table.php',
        ] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        Schema::create('gas', function (Blueprint $t) {
            $t->id();
            $t->integer('region_id');
            $t->string('jenis_gas');
            $t->integer('stok')->default(10);
            $t->decimal('harga_satuan', 10, 2)->default(21000);
            $t->string('status')->default('tersedia');
            $t->timestamps();
        });
        Schema::create('barang', function (Blueprint $t) {
            $t->id();
            $t->integer('region_id');
            $t->string('nama_barang');
            $t->integer('stok')->default(10);
            $t->decimal('harga_sewa', 10, 2)->default(50000);
            $t->string('status')->default('tersedia');
            $t->string('billing_basis')->default('per_day');
            $t->timestamps();
        });
        Schema::create('mobils', function (Blueprint $t) {
            $t->id();
            $t->integer('region_id');
            $t->string('nama_mobil');
            $t->integer('stok')->default(3);
            $t->decimal('harga_sewa', 10, 2)->default(150000);
            $t->string('status')->default('tersedia');
            $t->timestamps();
        });
        Schema::create('fasilitas_umums', function (Blueprint $t) {
            $t->id();
            $t->integer('region_id');
            $t->string('nama_fasilitas');
            $t->integer('stok')->default(3);
            $t->decimal('harga_sewa', 10, 2)->default(100000);
            $t->string('status_biaya')->default('gratis');
            $t->string('status')->default('tersedia');
            $t->timestamps();
        });

        Gas::create(['id' => 1, 'region_id' => 1, 'jenis_gas' => 'LPG 3 Kg', 'stok' => 10, 'harga_satuan' => 21000, 'status' => 'tersedia']);
        Barang::create(['id' => 1, 'region_id' => 1, 'nama_barang' => 'Tenda', 'stok' => 10, 'harga_sewa' => 50000, 'status' => 'tersedia']);
        Mobil::create(['id' => 1, 'region_id' => 1, 'nama_mobil' => 'Pick Up', 'stok' => 3, 'harga_sewa' => 150000, 'status' => 'tersedia']);
        FasilitasUmum::create(['id' => 1, 'region_id' => 1, 'nama_fasilitas' => 'Balai Desa', 'stok' => 3, 'harga_sewa' => 100000, 'status_biaya' => 'gratis', 'status' => 'tersedia']);
    }

    private function assertForbidden(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Permintaan pengguna belum terverifikasi seharusnya ditolak 403.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_unverified_and_pending_users_cannot_open_any_booking_form_and_get_kyc_modal(): void
    {
        foreach (['unverified', 'pending', 'rejected'] as $status) {
            DB::table('users')->where('id', 8)->update(['verification_status' => $status]);
            $user = $this->user(8);
            $this->actingAs($user);

            $gasResp = app(GasSalesUserController::class)->booking(1);
            $this->assertSame(route('gas.sales.show', 1), $gasResp->getTargetUrl());
            $this->assertTrue((bool) $gasResp->getSession()->get('show_kyc_modal'));

            $rentalResp = app(RentalBookingController::class)->create(1);
            $this->assertSame(route('rental.equipment.show', 1), $rentalResp->getTargetUrl());
            $this->assertTrue((bool) $rentalResp->getSession()->get('show_kyc_modal'));

            $mobilResp = app(MobilBookingController::class)->create(1);
            $this->assertSame(route('mobil.rental.show', 1), $mobilResp->getTargetUrl());
            $this->assertTrue((bool) $mobilResp->getSession()->get('show_kyc_modal'));

            $fasResp = app(FasilitasUmumBookingController::class)->create(1);
            $this->assertSame(route('user.fasilitas-umum.show', 1), $fasResp->getTargetUrl());
            $this->assertTrue((bool) $fasResp->getSession()->get('show_kyc_modal'));
        }
    }

    public function test_unverified_users_are_blocked_403_on_all_web_and_api_booking_submissions(): void
    {
        $unverified = $this->user(8);
        $this->actingAs($unverified);
        Auth::setUser($unverified);

        $makeReq = function (string $uri, array $data) use ($unverified): Request {
            $r = Request::create($uri, 'POST', $data);
            $r->setUserResolver(fn () => $unverified);
            $r->headers->set('Accept', 'application/json');
            return $r;
        };

        $gasPayload = [
            'gas_id' => 1, 'quantity' => 1, 'delivery_method' => 'jemput',
            'buyer_name' => 'Warga Belum Verif', 'payment_method' => 'tunai',
        ];
        $this->assertForbidden(fn () => app(GasBookingController::class)->store($makeReq('/gas/booking', $gasPayload)));
        $this->assertForbidden(fn () => app(ApiGasBookingController::class)->store($makeReq('/api/gas/booking', $gasPayload)));

        $rentalPayload = [
            'barang_id' => 1, 'quantity' => 1, 'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(), 'delivery_method' => 'jemput',
            'recipient_name' => 'Warga Belum Verif', 'rental_purpose' => 'Acara',
            'payment_method' => 'tunai', 'sop_accepted' => '1',
        ];
        $this->assertForbidden(fn () => app(RentalBookingController::class)->store($makeReq('/rental/booking', $rentalPayload)));
        $this->assertForbidden(fn () => app(RentalBookingApiController::class)->store($makeReq('/api/rental/booking', $rentalPayload)));

        $mobilPayload = [
            'mobil_id' => 1, 'jenis_sewa' => 'harian', 'quantity' => 1,
            'start_date' => now()->addDay()->toDateString(), 'end_date' => now()->addDay()->toDateString(),
            'recipient_name' => 'Warga Belum Verif', 'payment_method' => 'tunai', 'rental_purpose' => 'Angkutan',
        ];
        $this->assertForbidden(fn () => app(MobilBookingController::class)->store($makeReq('/mobil-rental/booking', $mobilPayload)));
        $this->assertForbidden(fn () => app(MobilBookingApiController::class)->store($makeReq('/api/mobil/booking', $mobilPayload)));

        $fasPayload = [
            'fasilitas_id' => 1, 'quantity' => 1, 'start_date' => now()->addDay()->toDateString(),
            'end_date' => now()->addDay()->toDateString(), 'rental_purpose' => 'Rapat', 'jenis_acara' => 'sosial',
        ];
        $this->assertForbidden(fn () => app(FasilitasUmumBookingController::class)->store($makeReq('/fasilitas-umum/booking', $fasPayload)));
        $this->assertForbidden(fn () => app(FasilitasBookingApiController::class)->store($makeReq('/api/fasilitas/booking', $fasPayload)));
    }

    public function test_unverified_users_are_blocked_403_on_mutasi_api_and_partnership_submissions(): void
    {
        $unverified = $this->user(8);
        $this->actingAs($unverified);

        $mutasiReq = Request::create('/api/mutasi', 'POST', [
            'nama' => 'Warga', 'nik' => '1403010101010001', 'desa_tujuan' => 'Desa B', 'alasan' => 'Pindah', 'tipe' => 'keluar',
        ]);
        $mutasiReq->setUserResolver(fn () => $unverified);
        $this->assertForbidden(fn () => app(DomicileTransferApiController::class)->store($mutasiReq));

        $partnerReq = Request::create('/kemitraan/gabung', 'POST', ['region_type' => 'rt']);
        $partnerReq->setUserResolver(fn () => $unverified);
        $this->assertForbidden(fn () => app(PartnerApplicationController::class)->store($partnerReq));
        $this->assertForbidden(fn () => app(PartnerApplicationApiController::class)->store($partnerReq));
    }

    public function test_kyc_modal_in_layout_distinguishes_unverified_pending_and_rejected_states(): void
    {
        $compiled = app('blade.compiler')->compileString(file_get_contents(resource_path('views/layouts/app.blade.php')));
        $this->assertNotEmpty(token_get_all($compiled, TOKEN_PARSE));

        $cases = [
            'unverified' => ['Verifikasi Identitas Diperlukan', 'Mulai Verifikasi KTP Sekarang'],
            'pending' => ['Verifikasi Identitas Sedang Ditinjau', 'Lihat Status Verifikasi'],
            'rejected' => ['Verifikasi Identitas Perlu Diperbaiki', 'Ajukan Ulang Verifikasi KTP'],
        ];

        foreach ($cases as $status => [$expectedTitle, $expectedCta]) {
            DB::table('users')->where('id', 8)->update(['verification_status' => $status]);
            $this->actingAs($this->user(8));
            session()->flash('show_kyc_modal', true);
            $html = view('layouts.app')->render();
            $this->assertStringContainsString($expectedTitle, $html);
            $this->assertStringContainsString($expectedCta, $html);
        }
    }
}
