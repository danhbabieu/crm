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

    public function test_seller_cannot_confirm_maintenance_payment(): void
    {
        $seller=$this->user(RoleKey::Seller);
        $product=Product::factory()->create();
        $this->actingAs($seller)->withDevice($this->activeDevice($seller))
            ->patchJson("/api/products/{$product->id}",['maintenance_paid'=>true,'expected_movement_id'=>null])->assertForbidden();
    }

    public function test_editor_records_case_and_technician_without_a_photo(): void
    {
        $actor = $this->user(RoleKey::Accountant);
        $person = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();
        $this->actingAs($actor)->withDevice($this->activeDevice($actor));
        $this->getJson('/api/inventory/technicians')->assertOk()->assertJsonFragment(['id' => $person->id, 'name' => $person->name]);
        $url = "/api/products/{$product->id}";
        $this->patchJson($url, ['case_done' => true, 'technician_id' => $person->id])->assertOk()
            ->assertJsonPath('data.body_status', 'DA_SPA')->assertJsonPath('data.maintenance_person.id', $person->id);
        $event = MaintenanceEvent::where('type', 'MOVEMENT')->firstOrFail();
        self::assertEquals($actor->id, $event->actor_id);
        $this->patchJson($url, ['maintenance_paid' => true, 'expected_movement_id' => null])->assertConflict();
        $this->patchJson($url, ['maintenance_paid' => true, 'expected_movement_id' => $event->id])->assertUnprocessable();
        $this->postJson('/api/cash-book',['kind'=>'OPENING','amount'=>1000,'account'=>'CASH','booked_on'=>today()->toDateString(),'memo'=>'Kiểm thử','request_key'=>(string)\Illuminate\Support\Str::uuid()])->assertNoContent();
        $pay=['lines'=>[['event_id'=>$event->id,'amount'=>100]],'account'=>'CASH','request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $this->postJson('/api/inventory/maintenance-payouts',$pay)->assertNoContent();
        $this->postJson('/api/inventory/maintenance-payouts',$pay)->assertConflict();
        $this->assertDatabaseHas('maintenance_payout_lines',['event_id'=>$event->id,'amount'=>100]);
        $count = $product->comments()->count();
        $this->patchJson($url, ['maintenance_paid'=>true,'expected_movement_id'=>$event->id])->assertOk();
        self::assertSame($count,$product->comments()->count());
        $this->getJson($url)->assertJsonPath('data.maintenance_updated_at', $event->occurred_at->toISOString());
        $this->patchJson($url, ['case_done' => false])->assertOk()->assertJsonPath('data.body_status', 'CHUA_SPA')
            ->assertJsonPath('data.maintenance_person.id', $person->id);
    }

    public function test_body_spa_requires_a_new_image_attached_to_the_event_and_keeps_assignee(): void
    {
        $actor = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($actor);
        $assignee = $this->user(RoleKey::Seller);
        $product = Product::factory()->create();

        $response = $this->actingAs($actor)
            ->withDevice($device)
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
        $this->getJson("/api/products/{$product->id}")->assertOk()->assertJsonPath('data.spa_media_id', $event->media_id);
        self::assertSame('maintenance_event', $event->media->entity_type);
        self::assertSame((string) $event->id, $event->media->entity_id);
    }

    public function test_body_spa_without_new_image_is_rejected_even_if_old_product_media_exists(): void
    {
        $actor = $this->user(RoleKey::Accountant);
        $device = $this->activeDevice($actor);
        $product = Product::factory()->create();

        $this->actingAs($actor)
            ->withDevice($device)
            ->post('/api/media', [
                'entity_type' => 'product',
                'entity_id' => (string) $product->id,
                'image' => UploadedFile::fake()->image('before-spa.jpg', 640, 480),
            ])
            ->assertCreated();

        $this->actingAs($actor)
            ->withDevice($device)
            ->postJson("/api/products/{$product->id}/maintenance/body", ['media_id' => 1])
            ->assertUnprocessable();

        $this->getJson("/api/products/{$product->id}")->assertOk()->assertJsonPath('data.spa_media_id', null);
        self::assertDatabaseCount('maintenance_events', 0);
        self::assertSame('CHUA_SPA', $product->fresh()->body_status);
    }

    public function test_movement_maintenance_is_independent_from_sales_and_body_state(): void
    {
        $actor = $this->user(RoleKey::Seller);
        $device = $this->activeDevice($actor);
        $product = Product::factory()->create();

        $this->actingAs($actor)->withDevice($device)->postJson("/api/products/{$product->id}/maintenance/movement")->assertForbidden();
        $product->update(['seller_id'=>$actor->id]);
        $this->actingAs($actor)
            ->withDevice($device)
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
