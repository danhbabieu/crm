<?php

namespace Database\Factories;

use App\Enums\DeviceStatus;
use App\Models\ApprovedDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ApprovedDevice>
 */
class ApprovedDeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'iPhone '.fake()->word(),
            'platform' => 'ios',
            'status' => DeviceStatus::Pending,
            'fingerprint_hash' => hash('sha256', fake()->uuid()),
            'approved_at' => null,
            'approved_by' => null,
            'revoked_at' => null,
            'revoked_by' => null,
            'last_seen_at' => null,
        ];
    }
}
