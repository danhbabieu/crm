<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class IdleSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_background_requests_do_not_extend_session_and_expired_activity_is_rejected(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/session/status')->assertOk();
        $this->travel(299)->seconds();
        $this->getJson('/api/session/status')->assertOk();
        $this->travel(1)->seconds();
        $this->postJson('/api/session/activity')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_user_activity_extends_session_and_business_write_after_expiry_is_denied(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create());
        $this->travel(295)->seconds();
        $this->postJson('/api/session/activity')->assertOk();
        $this->travel(299)->seconds();
        $this->getJson('/api/session/status')->assertOk();
        $this->travel(1)->seconds();
        $this->postJson('/api/devices', ['name' => 'Expired'])->assertUnauthorized();
        $this->assertDatabaseMissing('approved_devices', ['name' => 'Expired']);
    }

    public function test_remember_cookie_alone_cannot_open_a_new_session(): void
    {
        $user = User::factory()->create();
        $user->setRememberToken('old-login');
        $user->save();
        $cookie = implode('|', [$user->id, $user->getRememberToken(), $user->getAuthPassword()]);

        $this->withCredentials()->withCookie(Auth::guard()->getRecallerName(), $cookie)
            ->getJson('/api/session/status')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_delayed_activity_uses_the_time_of_the_interaction(): void
    {
        $this->freezeTime();
        $this->actingAs(User::factory()->create());
        $this->travel(120)->seconds();
        $this->postJson('/api/session/activity', ['age_ms' => 3000])
            ->assertOk()->assertJsonPath('remaining_ms', 297000);
    }

    public function test_authenticated_legacy_session_requires_fresh_login(): void
    {
        Auth::guard()->setUser(User::factory()->create());
        $this->getJson('/api/session/status')->assertUnauthorized();
    }
}
