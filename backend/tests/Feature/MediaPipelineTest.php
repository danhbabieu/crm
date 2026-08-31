<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\Media;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MediaPipelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('private');
    }

    public function test_authenticated_inventory_user_can_upload_a_private_processed_media_pair(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $response = $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => UploadedFile::fake()->image('clock.jpg', 2400, 1200),
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.mime_type', 'image/jpeg')
            ->assertJsonPath('data.width', 1600)
            ->assertJsonPath('data.height', 800)
            ->assertJsonPath('data.thumbnail_width', 420)
            ->assertJsonPath('data.thumbnail_height', 210)
            ->assertJsonMissingPath('data.original_url');

        $mediaId = $response->json('data.id');
        Storage::disk('private')->assertExists("media/{$mediaId}/detail.jpg");
        Storage::disk('private')->assertExists("media/{$mediaId}/thumbnail.jpg");
        Storage::disk('private')->assertMissing("media/{$mediaId}/original.jpg");
        self::assertSame([], Storage::disk('private')->allFiles('media/.tmp'));
    }

    public function test_png_is_normalized_to_jpeg_without_exif_metadata(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $response = $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => UploadedFile::fake()->image('clock.png', 800, 600),
            ]);

        $response->assertCreated()->assertJsonPath('data.mime_type', 'image/jpeg');
        $mediaId = $response->json('data.id');
        $contents = Storage::disk('private')->get("media/{$mediaId}/detail.jpg");
        self::assertSame('image/jpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents));
        $tempPath = $this->writeTemp($contents);
        $exif = function_exists('exif_read_data') ? @exif_read_data($tempPath) : false;
        self::assertTrue($exif === false || ! isset($exif['GPS']));
        unlink($tempPath);
    }

    public function test_heic_is_normalized_when_the_private_decoder_is_available(): void
    {
        $converterCheck = new Process(['sh', '-lc', 'command -v '.escapeshellarg((string) config('media.heif_converter', 'heif-convert'))]);
        $converterCheck->run();
        if (! $converterCheck->isSuccessful()) {
            self::markTestSkipped('HEIF converter is not available in this environment.');
        }

        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
        $heic = UploadedFile::fake()->createWithContent('clock.heic', base64_decode($this->heicFixture()));

        $response = $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => $heic,
            ]);

        $response->assertCreated()->assertJsonPath('data.mime_type', 'image/jpeg');
    }

    public function test_invalid_mime_is_rejected_before_media_record_is_created(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => UploadedFile::fake()->create('payload.txt', 10, 'text/plain'),
            ])
            ->assertUnprocessable();

        self::assertDatabaseCount('media', 0);
    }

    public function test_image_pixel_limit_is_enforced_before_processing(): void
    {
        config(['media.max_pixels' => 1000]);
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => UploadedFile::fake()->image('large.jpg', 101, 101),
            ])
            ->assertUnprocessable();

        self::assertDatabaseCount('media', 0);
    }

    public function test_authorized_media_read_streams_private_jpeg_variant(): void
    {
        $user = $this->user(RoleKey::Seller);
        $device = ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
        $upload = $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => UploadedFile::fake()->image('clock.jpg', 100, 80),
            ])
            ->assertCreated();

        $mediaId = (string) $upload->json('data.id');
        $this->actingAs($user)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->get("/api/media/{$mediaId}?variant=thumbnail")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_media_read_requires_entity_permission_and_device_gate(): void
    {
        $owner = $this->user(RoleKey::Owner);
        $ownerDevice = ApprovedDevice::factory()->for($owner)->create(['status' => DeviceStatus::Active]);
        $this->actingAs($owner)
            ->withHeader('X-Device-Id', (string) $ownerDevice->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => $this->mediaEntityId(),
                'image' => UploadedFile::fake()->image('clock.jpg', 100, 100),
            ])
            ->assertCreated();

        $mediaId = (string) Media::query()->value('id');
        $blockedRole = Role::factory()->create(['key' => 'NO_MEDIA']);
        $blocked = User::factory()->create(['role_id' => $blockedRole->id]);
        $blockedDevice = ApprovedDevice::factory()->for($blocked)->create(['status' => DeviceStatus::Active]);

        $this->actingAs($blocked)
            ->withHeader('X-Device-Id', (string) $blockedDevice->id)
            ->getJson("/api/media/{$mediaId}")
            ->assertForbidden();

        $this->actingAs($owner)->getJson("/api/media/{$mediaId}")->assertForbidden();
    }

    private function user(RoleKey $role): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('key', $role->value)->valueOrFail('id'),
        ]);
    }

    private function mediaEntityId(): string
    {
        return (string) Product::factory()->create()->id;
    }

    private function writeTemp(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'crm-media-test-');
        file_put_contents($path, $contents);

        return $path;
    }

    private function heicFixture(): string
    {
        return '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bWV0YSB4bWxuczp4PSJhZG9iZTpuczptZXRhLyIgeDp4bXB0az0iWE1QIENvcmUgNC40LjAtRXhpdjIiPgogPHJkZjpSREYgeG1sbnM6cmRmPSJodHRwOi8vd3d3LnczLm9yZy8xOTk5LzAyLzIyLXJkZi1zeW50YXgtbnMjIj4KICA8cmRmOkRlc2NyaXB0aW9uIHJkZjphYm91dD0iIgogICAgeG1sbnM6eG1wTU09Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC9tbS8iCiAgICB4bWxuczpzdEV2dD0iaHR0cDovL25zLmFkb2JlLmNvbS94YXAvMS4wL3NUeXBlL1Jlc291cmNlRXZlbnQjIgogICAgeG1sbnM6ZGM9Imh0dHA6Ly9wdXJsLm9yZy9kYy9lbGVtZW50cy8xLjEvIgogICAgeG1sbnM6R0lNUD0iaHR0cDovL3d3dy5naW1wLm9yZy94bXAvIgogICAgeG1sbnM6dGlmZj0iaHR0cDovL25zLmFkb2JlLmNvbS90aWZmLzEuMC8iCiAgICB4bWxuczp4bXA9Imh0dHA6Ly9ucy5hZG9iZS5jb20veGFwLzEuMC8iCiAgIHhtcE1NOkRvY3VtZW50SUQ9ImdpbXA6ZG9jaWQ6Z2ltcDpjMzU4NGJjZi1kNDkzLTRmZjMtOTgzZS04YTM0NjJmM2JjOTkiCiAgIHhtcE1NOkluc3RhbmNlSUQ9InhtcC5paWQ6ODY1NjMwODUtOTMyOC00NGVjLWE4ZWEtYjQ2MmVmNTE5MzgwIgogICB4bXBNTTpPcmlnaW5hbERvY3VtZW50SUQ9InhtcC5kaWQ6NWQ2NGVkZTQtNTQ5Yi00OTE0LWI2YzQtZWM3NjIwNGIwODlkIgogICBkYzpGb3JtYXQ9ImltYWdlL3BuZyIKICAgR0lNUDpBUEk9IjIuMCIKICAgR0lNUDpQbGF0Zm9ybT0iTGludXgiCiAgIEdJTVA6VGltZVN0YW1wPSIxNzMyNTMxNTg1MzU5MDQxIgogICBHSU1QOlZlcnNpb249IjIuMTAuMzAiCiAgIHRpZmY6T3JpZW50YXRpb249IjEiCiAgIHhtcDpDcmVhdG9yVG9vbD0iR0lNUCAyLjEwIj4KICAgPHhtcE1NOkhpc3Rvcnk+CiAgICA8cmRmOlNlcT4KICAgICA8cmRmOmxpCiAgICAgIHN0RXZ0OmFjdGlvbj0ic2F2ZWQiCiAgICAgIHN0RXZ0OmNoYW5nZWQ9Ii8iCiAgICAgIHN0RXZ0Omluc3RhbmNlSUQ9InhtcC5paWQ6YWZjNjA4ZTQtZjA0Yy00ODZlLWJmNTMtZWJkMmFjOTFlZmY5IgogICAgICBzdEV2dDpzb2Z0d2FyZUFnZW50PSJHaW1wIDIuMTAgKExpbnV4KSIKICAgICAgc3RFdnQ6d2hlbj0iKzAyOjAwIi8+CiAgICAgPHJkZjpsaQogICAgICBzdEV2dDphY3Rpb249InNhdmVkIgogICAgICBzdEV2dDpjaGFuZ2VkPSIvIgogICAgICBzdEV2dDppbnN0YW5jZUlEPSJ4bXAuaWlkOjE2MGI1NjIwLTlkNzAtNGUyNi1iMDQzLWUyOGM1ZTYzZDI0NSIKICAgICAgc3RFdnQ6c29mdHdhcmVBZ2VudD0iR2ltcCAyLjEwIChMaW51eCkiCiAgICAgIHN0RXZ0OndoZW49IjIwMjQtMTEtMjVUMTE6NDY6MjUrMDE6MDAiLz4KICAgIDwvcmRmOlNlcT4KICAgPC94bXBNTTpIaXN0b3J5PgogIDwvcmRmOkRlc2NyaXB0aW9uPgogPC9yZGY6UkRGPgo8L3g6eG1wbWV0YT4KICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAKICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgIAogICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgICAgCiAgICAgICAgICAgICAgICAgICAgICAgICAgIAo8P3hwYWNrZXQgZW5kPSJ3Ij8+';
    }
}
