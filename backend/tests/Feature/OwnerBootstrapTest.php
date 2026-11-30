<?php

namespace Tests\Feature;

use App\Enums\RoleKey;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

    public function test_first_owner_challenge_requires_an_unexpired_invite_and_never_logs_in_the_guest(): void
    {
        Config::set('uat.owner_name', 'UAT Owner');
        Config::set('uat.owner_email', 'owner@uat.example');
        Config::set('passkeys.user_handle_secret', 'test-only-secret');
        Config::set('passkeys.relying_party_id', 'localhost');
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'owner@uat.example')->firstOrFail();
        $url = '/passkeys/first-owner/options';
        $this->getJson($url)->assertForbidden();
        Cache::put('first-owner-invite', ['hash' => hash('sha256', 'test-token'), 'user_id' => $owner->id], now()->addMinute());
        $this->withHeader('X-Enrollment', 'incorrect')->getJson($url)->assertForbidden();
        $this->withHeader('X-Enrollment', 'test-token')->getJson($url)->assertOk()->assertJsonStructure(['options' => ['challenge', 'rp', 'user']]);
        $this->postJson('/passkeys/first-owner', [])->assertUnprocessable();
        $this->assertGuest();
        $this->assertDatabaseCount('passkeys', 0);
        $this->assertDatabaseCount('approved_devices', 0);
        $this->travel(2)->minutes();
        $this->getJson($url)->assertForbidden();
    }
}
