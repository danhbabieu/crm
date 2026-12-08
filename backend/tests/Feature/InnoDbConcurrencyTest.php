<?php

namespace Tests\Feature;

use App\Enums\DeviceStatus;
use App\Enums\ReservationStatus;
use App\Models\ApprovedDevice;
use App\Models\Product;
use App\Models\User;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Tests\Concerns\RebuildsTestSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class InnoDbConcurrencyTest extends TestCase
{
    use RebuildsTestSchema;

    protected function beforeRefreshingDatabase(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('Requires two independent InnoDB sessions.');
        }
    }

    public function test_only_one_seller_can_hold_a_product_and_released_reservations_are_retained(): void
    {
        $product = Product::factory()->create();
        $sellers = User::factory()->count(2)->create();
        $first = [
            'id' => (string) Str::uuid(),
            'product_id' => $product->id,
            'user_id' => $sellers[0]->id,
            'status' => ReservationStatus::Active->value,
            'is_active' => true,
            'reserved_at' => now(),
        ];
        $second = [...$first, 'id' => (string) Str::uuid(), 'user_id' => $sellers[1]->id];

        $this->assertContendingWrites(
            fn (Connection $connection) => $connection->table('reservations')->insert($first),
            fn (Connection $connection) => $connection->table('reservations')->insert($second),
        );

        $this->assertDatabaseMissing('reservations', ['id' => $first['id']]);
        $this->assertDatabaseHas('reservations', ['id' => $second['id'], 'is_active' => true]);
        $released = ['status' => ReservationStatus::Cancelled->value, 'is_active' => false, 'released_at' => now()];
        DB::table('reservations')->where('id', $second['id'])->update($released);
        DB::table('reservations')->insert([...$first, ...$released]);
        DB::table('reservations')->insert([...$first, 'id' => (string) Str::uuid()]);
        $this->assertSame(2, DB::table('reservations')->where('product_id', $product->id)->where('is_active', false)->count());

        DB::table('reservations')->insert([...$first, 'id' => (string) Str::uuid(), 'product_id' => Product::factory()->create()->id]);
        $this->assertSame(2, DB::table('reservations')->where('is_active', true)->count());
    }

    public function test_concurrent_device_approvals_preserve_one_active_device_and_keep_history(): void
    {
        $user = User::factory()->create();
        [$first, $second] = ApprovedDevice::factory()->for($user)->count(2)->create();
        $active = ['status' => DeviceStatus::Active->value];

        $this->assertContendingWrites(
            fn (Connection $connection) => $connection->table('approved_devices')->where('id', $first->id)->update($active),
            fn (Connection $connection) => $connection->table('approved_devices')->where('id', $second->id)->update($active),
        );

        $this->assertSame(DeviceStatus::Pending, $first->fresh()->status);
        $this->assertSame(DeviceStatus::Active, $second->fresh()->status);
        $second->update(['status' => DeviceStatus::Revoked]);
        $first->update($active);
        ApprovedDevice::factory()->for($user)->create(['status' => DeviceStatus::Revoked]);
        $this->assertSame(2, $user->approvedDevices()->where('status', DeviceStatus::Revoked)->count());

        ApprovedDevice::factory()->create($active);
        $this->assertSame(2, ApprovedDevice::query()->where('status', DeviceStatus::Active)->count());
    }

    public function test_duplicate_cash_receipt_cannot_commit_on_two_connections(): void
    {
        $actor = User::factory()->create();
        $row = ['actor_id'=>$actor->id,'request_key'=>(string) Str::uuid(),'kind'=>'INCOME','account'=>'CASH',
            'amount'=>150,'memo'=>'Test','booked_on'=>now()->toDateString(),'created_at'=>now()];
        $insert = fn (Connection $connection) => $connection->table('cash_journal')->insert($row);
        $this->assertContendingWrites($insert,$insert);
        self::assertSame(1,DB::table('cash_journal')->count());
    }

    private function assertContendingWrites(Closure $writeFirst, Closure $writeSecond): void
    {
        $first = DB::connection();
        $second = DB::build([...$first->getConfig(), 'name' => 'contending_writer']);
        $second->statement('SET SESSION innodb_lock_wait_timeout = 1');

        $first->beginTransaction();
        try {
            $writeFirst($first);
            $this->assertWriteFailsWith(1205, fn () => $writeSecond($second));
        } finally {
            $first->rollBack();
        }

        $writeSecond($second);
        $this->assertWriteFailsWith(1062, fn () => $writeFirst($first));
    }

    private function assertWriteFailsWith(int $mysqlError, Closure $write): void
    {
        try {
            $write();
            $this->fail("Expected database error {$mysqlError} from conflicting write.");
        } catch (QueryException $error) {
            $this->assertSame($mysqlError, $error->errorInfo[1], $error->getMessage());
        }
    }
}
