<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

#[Fillable([
    'id', 'disk', 'entity_type', 'entity_id', 'collection', 'detail_path', 'thumbnail_path',
    'mime_type', 'width', 'height', 'thumbnail_width', 'thumbnail_height',
    'detail_size_bytes', 'thumbnail_size_bytes', 'original_filename', 'sha256',
])]
class Media extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected static function booted(): void
    {
        static::creating(function (self $media): void {
            $media->id ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'thumbnail_width' => 'integer',
            'thumbnail_height' => 'integer',
            'detail_size_bytes' => 'integer',
            'thumbnail_size_bytes' => 'integer',
        ];
    }
}
