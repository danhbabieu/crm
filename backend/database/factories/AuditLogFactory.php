<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'actor_id' => User::factory(),
            'action' => 'test.action',
            'entity_type' => 'test_entity',
            'entity_id' => (string) fake()->randomNumber(),
            'metadata' => ['source' => 'test'],
            'occurred_at' => now(),
        ];
    }
}
