<?php

namespace App\Services;

use App\Exceptions\InvalidMedia;
use App\Models\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaPipeline
{
    public function __construct(
        private readonly ImageNormalizer $normalizer,
        private readonly MediaAuthorization $authorization,
    ) {}

    public function store(UploadedFile $upload, User $actor, string $entityType, string $entityId): Media
    {
        if (! $this->authorization->canAccess($actor, $entityType, $entityId)) {
            abort(403);
        }

        if (($upload->getSize() ?? 0) > (int) config('media.max_upload_bytes')) {
            throw new InvalidMedia('Uploaded image is too large.');
        }

        $diskName = (string) config('media.disk', 'private');
        $disk = Storage::disk($diskName);
        $tempKey = 'media/.tmp/'.Str::uuid().'.upload';
        $localSource = tempnam(sys_get_temp_dir(), 'crm-upload-');
        $localDetail = tempnam(sys_get_temp_dir(), 'crm-detail-');
        $localThumbnail = tempnam(sys_get_temp_dir(), 'crm-thumb-');
        $mediaId = (string) Str::uuid();
        $detailPath = "media/{$mediaId}/detail.jpg";
        $thumbnailPath = "media/{$mediaId}/thumbnail.jpg";

        try {
            $stream = fopen($upload->getRealPath(), 'rb');
            if ($stream === false || ! $disk->put($tempKey, $stream, ['visibility' => 'private'])) {
                throw new InvalidMedia('Upload could not be stored temporarily.');
            }
            if (is_resource($stream)) {
                fclose($stream);
            }

            $sourceStream = $disk->readStream($tempKey);
            if ($sourceStream === false) {
                throw new InvalidMedia('Temporary upload could not be read.');
            }
            $contents = stream_get_contents($sourceStream);
            fclose($sourceStream);
            if ($contents === false || file_put_contents($localSource, $contents) === false) {
                throw new InvalidMedia('Temporary upload could not be copied.');
            }

            $metadata = $this->normalizer->normalize($localSource, $localDetail, $localThumbnail);
            if (! $this->putFile($disk, $detailPath, $localDetail)) {
                throw new InvalidMedia('Detail image could not be stored.');
            }
            if (! $this->putFile($disk, $thumbnailPath, $localThumbnail)) {
                throw new InvalidMedia('Thumbnail could not be stored.');
            }

            return Media::create([
                'id' => $mediaId,
                'disk' => $diskName,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'collection' => 'default',
                'detail_path' => $detailPath,
                'thumbnail_path' => $thumbnailPath,
                'mime_type' => $metadata['mime_type'],
                'width' => $metadata['width'],
                'height' => $metadata['height'],
                'thumbnail_width' => $metadata['thumbnail_width'],
                'thumbnail_height' => $metadata['thumbnail_height'],
                'detail_size_bytes' => $disk->size($detailPath),
                'thumbnail_size_bytes' => $disk->size($thumbnailPath),
                'original_filename' => $upload->getClientOriginalName(),
                'sha256' => hash_file('sha256', $localSource),
            ]);
        } catch (\Throwable $exception) {
            $disk->delete([$detailPath, $thumbnailPath]);
            throw $exception;
        } finally {
            $disk->delete($tempKey);
            foreach ([$localSource, $localDetail, $localThumbnail] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    private function putFile(mixed $disk, string $path, string $localPath): bool
    {
        $stream = fopen($localPath, 'rb');
        if ($stream === false) {
            return false;
        }

        try {
            return $disk->put($path, $stream, ['visibility' => 'private']);
        } finally {
            fclose($stream);
        }
    }
}
