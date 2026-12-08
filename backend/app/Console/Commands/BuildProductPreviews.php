<?php

namespace App\Console\Commands;

use App\Models\Media;
use App\Services\ImageNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class BuildProductPreviews extends Command
{
    protected $signature = 'media:product-previews';
    protected $description = 'Tạo ảnh xem trước riêng cho các ảnh sản phẩm còn dùng chung tệp.';

    public function handle(ImageNormalizer $normalizer): int
    {
        $created = 0;
        $errors = 0;
        $media = Media::where('entity_type','product')->whereColumn('detail_path','thumbnail_path');
        foreach ($media->lazyById(50) as $item) {
            $disk = Storage::disk($item->disk);
            $preview = 'media/'.$item->id.'/preview-'.Str::uuid().'.jpg';
            $source = tmpfile();
            $detail = tmpfile();
            $thumb = tmpfile();
            try {
                $input = $disk->readStream($item->detail_path);
                if (!$input) throw new RuntimeException('Missing source');
                try {
                    if (stream_copy_to_stream($input,$source) !== $item->detail_size_bytes) throw new RuntimeException('Incomplete source');
                } finally { fclose($input); }
                $meta = $normalizer->normalize(stream_get_meta_data($source)['uri'],stream_get_meta_data($detail)['uri'],stream_get_meta_data($thumb)['uri']);
                rewind($thumb);
                if (!$disk->put($preview,$thumb,['visibility'=>'private'])) throw new RuntimeException('Write failed');
                $size = $disk->size($preview);
                if (!$size || $size !== fstat($thumb)['size']) throw new RuntimeException('Incomplete preview');
                $updated = Media::whereKey($item->id)->where('detail_path',$item->detail_path)->whereColumn('detail_path','thumbnail_path')->update([
                    'thumbnail_path'=>$preview,'thumbnail_size_bytes'=>$size,
                    'thumbnail_width'=>$meta['thumbnail_width'],'thumbnail_height'=>$meta['thumbnail_height'],
                ]);
                if ($updated) $created++;
                else $disk->delete($preview);
            } catch (\Throwable $error) {
                $this->error($item->id.' · '.$error->getMessage());
                $errors++;
            } finally {
                foreach ([$source,$detail,$thumb] as $file) if (is_resource($file)) fclose($file);
            }
        }
        $this->info("Created {$created}, errors {$errors}");
        return $errors ? self::FAILURE : self::SUCCESS;
    }
}
