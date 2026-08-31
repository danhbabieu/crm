<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidMedia;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\MediaAuthorization;
use App\Services\MediaPipeline;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function __construct(
        private readonly MediaPipeline $pipeline,
        private readonly MediaAuthorization $authorization,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'entity_type' => ['required', 'string', 'max:80'],
            'entity_id' => ['required', 'string', 'max:100'],
            'image' => ['required', 'file'],
        ]);

        try {
            $media = $this->pipeline->store(
                $request->file('image'),
                $request->user(),
                $validated['entity_type'],
                $validated['entity_id'],
            );
        } catch (InvalidMedia $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $this->payload($media)], 201);
    }

    public function show(Request $request, Media $media): mixed
    {
        abort_unless($this->authorization->canRead($request->user(), $media), 403);
        $variant = $request->string('variant')->value() ?: 'detail';
        abort_unless(in_array($variant, ['detail', 'thumbnail'], true), 404);

        $path = $variant === 'thumbnail' ? $media->thumbnail_path : $media->detail_path;
        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($path), 404);

        return response()->stream(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if ($stream !== false) {
                fpassthru($stream);
                fclose($stream);
            }
        }, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) $disk->size($path),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(Media $media): array
    {
        return [
            'id' => $media->id,
            'entity_type' => $media->entity_type,
            'entity_id' => $media->entity_id,
            'mime_type' => $media->mime_type,
            'width' => $media->width,
            'height' => $media->height,
            'thumbnail_width' => $media->thumbnail_width,
            'thumbnail_height' => $media->thumbnail_height,
            'detail_size_bytes' => $media->detail_size_bytes,
            'thumbnail_size_bytes' => $media->thumbnail_size_bytes,
        ];
    }
}
