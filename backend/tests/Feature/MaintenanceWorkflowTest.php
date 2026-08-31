<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\RoleKey;
use App\Models\ApprovedDevice;
use App\Models\MaintenanceEvent;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaintenanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Storage::fake('private');
    }

    public function test_body_spa_requires_a_new_image_attached_to_the_event_and_keeps_assignee(): void
    {
        $actor = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($actor);
        $assignee = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();

        $response = $this->actingAs($actor)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post("/api/products/{$product->id}/maintenance/body", [
                'assignee_id' => $assignee->id,
                'image' => UploadedFile::fake()->image('after-spa.jpg', 640, 480),
            ]);

        $response->assertOk()
            ->assertJsonPath('data.product.body_status', 'DA_SPA')
            ->assertJsonPath('data.event.actor_id', $actor->id)
            ->assertJsonPath('data.event.assignee_id', $assignee->id);

        $event = MaintenanceEvent::query()->firstOrFail();
        self::assertNotNull($event->media_id);
        self::assertSame('maintenance_event', $event->media->entity_type);
        self::assertSame((string) $event->id, $event->media->entity_id);
    }

    public function test_body_spa_without_new_image_is_rejected_even_if_old_product_media_exists(): void
    {
        $actor = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($actor);
        $product = Product::factory()->create();

        $this->actingAs($actor)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => (string) $product->id,
                'image' => UploadedFile::fake()->image('before-spa.jpg', 640, 480),
            ])
            ->assertCreated();

        $this->actingAs($actor)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson("/api/products/{$product->id}/maintenance/body", ['media_id' => 1])
            ->assertUnprocessable();

        self::assertDatabaseCount('maintenance_events', 0);
        self::assertSame('CHUA_SPA', $product->fresh()->body_status);
    }

    public function test_movement_maintenance_is_independent_from_sales_and_body_state(): void
    {
        $actor = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($actor);
        $product = Product::factory()->create();

        $this->actingAs($actor)
            ->withHeader('X-Device-Id', (string) $device->id)
            ->postJson("/api/products/{$product->id}/maintenance/movement", [
                'notes' => 'Đã vệ sinh máy',
            ])
            ->assertOk()
            ->assertJsonPath('data.product.movement_status', 'DA_BAO_DUONG');

        self::assertSame('AVAILABLE', $product->fresh()->status->value);
        self::assertSame('CHUA_SPA', $product->fresh()->body_status);
    }

    private function user(RoleKey $role): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->where('key', $role->value)->valueOrFail('id'),
        ]);
    }

    private function activeDevice(User $user): ApprovedDevice
    {
        return ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Active]);
    }
}
