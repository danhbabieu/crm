<?php

return [
    'disk' => env('PRIVATE_MEDIA_DISK', 'private'),
    'heif_converter' => env('HEIF_CONVERTER', 'heif-convert'),
    'max_upload_bytes' => (int) env('MEDIA_MAX_UPLOAD_BYTES', 20 * 1024 * 1024),
    'max_pixels' => (int) env('MEDIA_MAX_PIXELS', 40_000_000),
    'detail_long_edge' => 1600,
    'thumbnail_long_edge' => 420,
    'jpeg_quality' => 84,
];
