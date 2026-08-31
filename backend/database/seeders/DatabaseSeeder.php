<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        $ownerName = config('uat.owner_name');
        $ownerEmail = config('uat.owner_email');

        if (! is_string($ownerName) || ! is_string($ownerEmail) || trim($ownerName) === '' || trim($ownerEmail) === '') {
            return;
        }

        $owner = User::firstOrNew(['email' => $ownerEmail]);
        $owner->fill([
            'name' => $ownerName,
            'role_id' => Role::query()->where('key', 'OWNER')->valueOrFail('id'),
            'is_active' => true,
        ]);

        if (! $owner->exists) {
            $owner->password = Str::random(64);
        }

        $owner->save();
    }
}
