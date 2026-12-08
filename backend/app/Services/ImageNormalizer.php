<?php

namespace App\Services;

use App\Exceptions\InvalidMedia;
use Symfony\Component\Process\Process;

class ImageNormalizer
{
    /**
     * @return array{mime_type: string, width: int, height: int, thumbnail_width?: int, thumbnail_height?: int}
     */
    public function normalize(string $sourcePath, string $detailPath, ?string $thumbnailPath = null): array
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($sourcePath);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/heic', 'image/heif'], true)) {
            throw new InvalidMedia('Unsupported image MIME type.');
        }

        $workingPath = $sourcePath;
        $convertedPath = null;

        try {
            if (in_array($mime, ['image/heic', 'image/heif'], true)) {
                $convertedPath = tempnam(sys_get_temp_dir(), 'crm-heif-');
                if ($convertedPath === false) {
                    throw new InvalidMedia('Temporary HEIC file could not be created.');
                }
                unlink($convertedPath);
                $convertedPath .= '.png';
                $process = new Process([
                    (string) config('media.heif_converter', 'heif-convert'),
                    $sourcePath,
                    $convertedPath,
                ]);
                $process->setTimeout(30);
                $process->run();
                if (! $process->isSuccessful() || ! is_file($convertedPath)) {
                    throw new InvalidMedia('HEIC/HEIF image could not be decoded.');
                }
                $workingPath = $convertedPath;
            }

            $size = @getimagesize($workingPath);
            if ($size === false || ($size[0] * $size[1]) > (int) config('media.max_pixels')) {
                throw new InvalidMedia('Image dimensions exceed the allowed limit.');
            }

            $image = $this->decode($workingPath, $mime === 'image/jpeg' ? 'jpeg' : 'png');
            if ($mime === 'image/jpeg') {
                $image = $this->orient($image, $sourcePath);
            }

            $detail = $this->resize($image, (int) config('media.detail_long_edge'));
            $this->encodeJpeg($detail, $detailPath);

            $metadata = [
                'mime_type' => 'image/jpeg',
                'width' => imagesx($detail),
                'height' => imagesy($detail),
            ];

            if ($thumbnailPath !== null) {
                $thumbnail = $this->resize($image, (int) config('media.thumbnail_long_edge'));
                $this->encodeJpeg($thumbnail, $thumbnailPath);
                $metadata['thumbnail_width'] = imagesx($thumbnail);
                $metadata['thumbnail_height'] = imagesy($thumbnail);
            }

            return $metadata;
        } finally {
            if ($convertedPath !== null && is_file($convertedPath)) {
                unlink($convertedPath);
            }
        }
    }

    private function decode(string $path, string $format): \GdImage
    {
        $image = $format === 'jpeg' ? @imagecreatefromjpeg($path) : @imagecreatefrompng($path);
        if (! $image instanceof \GdImage) {
            throw new InvalidMedia('Image could not be decoded.');
        }

        return $image;
    }

    private function orient(\GdImage $image, string $sourcePath): \GdImage
    {
        $orientation = @exif_read_data($sourcePath, 'IFD0', true)['IFD0']['Orientation'] ?? 1;
        $rotation = match ((int) $orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($rotation === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $rotation, 0);

        if (! $rotated instanceof \GdImage) {
            throw new InvalidMedia('Image orientation could not be normalized.');
        }

        return $rotated;
    }

    private function resize(\GdImage $source, int $maxEdge): \GdImage
    {
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $scale = min(1, $maxEdge / max($sourceWidth, $sourceHeight));
        $width = max(1, (int) round($sourceWidth * $scale));
        $height = max(1, (int) round($sourceHeight * $scale));
        $result = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($result, 255, 255, 255);
        imagefill($result, 0, 0, $white);
        imagecopyresampled($result, $source, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);

        return $result;
    }

    private function encodeJpeg(\GdImage $image, string $path): void
    {
        if (! imagejpeg($image, $path, (int) config('media.jpeg_quality', 84))) {
            throw new InvalidMedia('Processed image could not be written.');
        }
    }
}
