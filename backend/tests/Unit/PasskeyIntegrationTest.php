<?php

namespace Tests\Unit;

use App\Models\User;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Tests\TestCase;

class PasskeyIntegrationTest extends TestCase
{
    public function test_user_implements_laravel_passkey_contract(): void
    {
        $user = User::factory()->make();

        self::assertInstanceOf(PasskeyUser::class, $user);
        self::assertNotSame('', $user->getPasskeyUserHandle());
    }
}
