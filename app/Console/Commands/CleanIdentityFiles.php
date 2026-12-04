<?php

namespace App\Console\Commands;

use App\Models\KycVerification;
use App\Models\User;
use App\Services\IdentityFileCleanup;
use App\Services\IdentityReviewService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class CleanIdentityFiles extends Command
{
    protected $signature = 'kyc:clean-files
        {--limit=500 : Maksimum antrean yang dicoba per proses}
        {--orphan-hours=24 : Usia minimum (jam) berkas .enc yatim tanpa referensi DB sebelum disapu}';
    protected $description = 'Mencoba ulang penghapusan dokumen verifikasi yang sudah selesai, diganti, atau yatim';

    public function handle(): int
    {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000]]);
        if ($limit === false) {
            $this->error('Limit harus 1 sampai 10000.');
            return self::FAILURE;
        }
        $orphanHours = filter_var($this->option('orphan-hours'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8760]]);
        if ($orphanHours === false) {
            $this->error('Usia minimum berkas yatim harus 1 sampai 8760 jam.');
            return self::FAILURE;
        }

        // Recover references left by older releases, or a process stopped after commit.
        foreach ([
            KycVerification::whereIn('status', ['approved', 'rejected'])->where(fn ($q) => $q->whereNotNull('ktp_image_path')->orWhereNotNull('face_image_path')),
            User::whereIn('verification_status', ['verified', 'rejected'])->where(fn ($q) => $q->whereNotNull('ktp_photo_path')->orWhereNotNull('face_photo_path')),
        ] as $query) {
            foreach ($query->orderBy('id')->limit($limit)->get() as $record) {
                app(IdentityReviewService::class)->cleanup($record);
            }
        }

        $prunedOrphans = $this->enqueueSafeOrphanFiles($orphanHours, $limit);

        $paths = DB::table('identity_cleanup_queue')->orderBy('last_attempt_at')->orderBy('id')->limit($limit)->pluck('path');
        foreach ($paths as $path) {
            app(IdentityFileCleanup::class)->attempt($path);
        }
        $remaining = DB::table('identity_cleanup_queue')->count();
        $this->info("Berkas yatim dijadwalkan: {$prunedOrphans}. Antrean penghapusan identitas tersisa: {$remaining}.");

        return $remaining ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Sapu aman berkas .enc yatim peninggalan lama di folder identitas privat
     * yang usianya sudah melewati ambang aman dan tidak direferensikan di DB mana pun.
     */
    private function enqueueSafeOrphanFiles(int $orphanHours, int $limit): int
    {
        $disk = Storage::disk('private');
        $cutoff = now()->subHours($orphanHours)->getTimestamp();

        $referenced = array_flip(array_filter(array_merge(
            KycVerification::whereNotNull('ktp_image_path')->pluck('ktp_image_path')->all(),
            KycVerification::whereNotNull('face_image_path')->pluck('face_image_path')->all(),
            User::whereNotNull('ktp_photo_path')->pluck('ktp_photo_path')->all(),
            User::whereNotNull('face_photo_path')->pluck('face_photo_path')->all(),
            DB::table('identity_cleanup_queue')->pluck('path')->all(),
        )));

        $enqueued = 0;
        foreach (['kyc/ktp', 'kyc/face', 'verifications/ktp', 'verifications/face'] as $directory) {
            try {
                $files = $disk->files($directory);
            } catch (\Throwable) {
                continue;
            }

            foreach ($files as $path) {
                if ($enqueued >= $limit) {
                    return $enqueued;
                }
                $normalized = str_replace('\\', '/', ltrim((string) $path, '/'));
                if (! preg_match('#^(kyc|verifications)/(ktp|face)/[A-Za-z0-9._-]+\.enc$#', $normalized)) {
                    continue;
                }
                if (isset($referenced[$normalized])) {
                    continue;
                }
                try {
                    if ($disk->lastModified($normalized) >= $cutoff) {
                        continue;
                    }
                } catch (\Throwable) {
                    continue;
                }

                app(IdentityFileCleanup::class)->enqueue($normalized);
                $enqueued++;
            }
        }

        return $enqueued;
    }
}
