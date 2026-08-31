<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class OwnerBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeder_bootstraps_configured_active_owner_without_test_account(): void
    {
        Config::set('uat.owner_name', 'UAT Owner');
        Config::set('uat.owner_email', 'owner@uat.example');

        $this->seed(DatabaseSeeder::class);

        $owner = User::query()->where('email', 'owner@uat.example')->firstOrFail();

        self::assertSame('UAT Owner', $owner->name);
        self::assertSame(RoleKey::Owner->value, Role::query()->findOrFail($owner->role_id)->key);
        self::assertTrue($owner->is_active);
        self::assertDatabaseMissing('users', ['email' => 'test@example.com']);
    }
}
