<?php

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('crm:owner-recovery {email}', function (): int {
    $link = DB::transaction(function (): ?string {
        $owner = User::where('email', $this->argument('email'))->lockForUpdate()->first();
        if (! $owner?->isOwner() || ! $owner->is_active) {
            return null;
        }

        $locator = bin2hex(random_bytes(16));
        $secret = bin2hex(random_bytes(32));
        DB::table('owner_recovery_tickets')->updateOrInsert(
            ['user_id' => $owner->id],
            ['locator' => $locator, 'secret_hash' => hash('sha256', $secret), 'expires_at' => now()->addMinutes(15)],
        );
        app(AuditLogger::class)->record(null, 'owner.recovery_issued', 'user', $owner->id);

        return url('/restore-owner/'.$locator).'#restore-owner='.$secret;
    });
    if (! $link) {
        $this->error('Không tìm thấy tài khoản Chủ đang hoạt động.');

        return 1;
    }
    $this->line($link);

    return 0;
})->purpose('Cấp liên kết khôi phục Chủ dùng một lần, có hiệu lực 15 phút');
