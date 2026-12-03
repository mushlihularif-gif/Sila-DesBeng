<?php

namespace App\Services;

use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class IdentityMediaService
{
    public function authorize(User $owner, bool $legacy = false): void
    {
        $viewer = auth()->user();
        abort_unless($viewer, 401);
        abort_if($viewer->status === 'non_aktif', 403);
        if ((int) $viewer->id === (int) $owner->id) {
            return;
        }
        $roles = ['super_admin', 'admin_desa'];
        abort_unless(in_array($viewer->role, $roles, true), 403);
        if ($viewer->role === 'super_admin') {
            $resolver = app(IdentityRegionResolver::class);
            if (! $legacy && $resolver->isScopeActive()) {
                $allowedRegions = $resolver->bengkalisScopeRegionIds();
                abort_unless($owner->region_id && in_array((int) $owner->region_id, $allowedRegions, true), 403);
            }

            return;
        }
        abort_unless($viewer->region_id && $owner->region_id
            && in_array($viewer->region?->type, ['desa', 'kelurahan'], true), 403);
        $regions = array_merge([$viewer->region_id], Region::getDescendantIds($viewer->region_id));
        abort_unless(in_array($owner->region_id, $regions), 403);
    }

    /** Call only after the controller authorizes this database record. */
    public function renderIdentity(Model $record, string $type)
    {
        $column = IdentityDocumentContext::pathColumn($record, $type);
        $versionColumn = IdentityDocumentContext::versionColumn($record, $type);
        $path = $record->$column;
        abort_unless($path, 404);
        $version = (int) ($record->$versionColumn ?? 1);
        $aad = $version === 2 ? IdentityDocumentContext::aad($record, $type, $path) : null;
        return $this->render($path, $type, $aad, $version);
    }

    public function render(string $path, string $type, ?string $additionalData = null, int $expectedVersion = 1)
    {
        abort_unless(in_array($type, ['ktp', 'face'], true), 404);
        abort_if(str_contains($path, '..') || str_contains($path, "\0") || str_contains($path, '\\'), 404);
        $disk = Storage::disk('private');
        abort_unless($disk->exists($path), 404);
        try {
            $bytes = FileEncryptionService::decrypt($disk->get($path), $additionalData, $expectedVersion);
            if (!$bytes) {
                throw new \RuntimeException('Invalid encrypted image');
            }
            $manager = \Intervention\Image\ImageManager::gd();
            $image = $manager->read($bytes);
            if ($type === 'ktp') {
                $watermark = $manager->read(public_path('Admin/img/watermarkprivasi/WatermarkPrivasiFIX.png'));
                $watermark->scaleDown(width: max(1, (int) ($image->width() * 0.9)));
                $image->place($watermark, 'center');
            }
            $jpeg = $image->toJpeg(85)->toString();
        } catch (\Throwable $e) {
            // Jangan pernah mengirim dokumen asli saat dekripsi/watermark gagal.
            \Log::warning('Dokumen identitas gagal diproses.', ['exception' => get_class($e)]);
            abort(404, 'Dokumen tidak dapat ditampilkan.');
        }
        return response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
