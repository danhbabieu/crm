<?php

use App\Models\User;
use App\Services\AuditLogger;
use App\Services\ReservationService;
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

Artisan::command('crm:expire-holds', function () {
    app(ReservationService::class)->expireDue();
    DB::table('workflow_job_runs')->updateOrInsert(['job'=>'expire_holds'],['completed_at'=>now()]);
});

Artisan::command('crm:match-source-lots {csv} {--apply}', function (): int {
    $csv = new SplFileObject($this->argument('csv'));
    $csv->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY);
    $csv->setCsvControl(',', '"', '');
    $header = $csv->fgetcsv();
    $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
    $columns = array_flip($header);
    foreach (['Mã SP','Tên sp','LÔ HÀNG'] as $field) {
        if (!isset($columns[$field])) throw new RuntimeException('Sai tiêu đề CSV.');
    }
    $rows = [];
    while (!$csv->eof()) {
        $values = $csv->fgetcsv();
        if (!$values || $values === [null]) continue;
        $code = trim($values[$columns['Mã SP']]);
        if ($code === '' || isset($rows[$code])) throw new RuntimeException('Mã nguồn trùng hoặc trống.');
        $rows[$code] = [trim($values[$columns['Tên sp']]) ?: 'Mã '.$code, trim($values[$columns['LÔ HÀNG']])];
    }
    $apply = $this->option('apply');
    $stats = DB::transaction(function () use ($rows,$apply) {
        $stats = ['matched'=>0,'unknown'=>0,'mismatch'=>0,'already_assigned'=>0];
        foreach ($rows as $code => [$name,$label]) {
            if ($label === '') { $stats['unknown']++; continue; }
            $p = DB::table('products')->where('code',(string)$code)->lockForUpdate()->first(['id','code','name','lot_id']);
            if (!$p || $p->code !== (string)$code || $p->name !== $name) { $stats['mismatch']++; continue; }
            if ($p->lot_id !== null) { $stats['already_assigned']++; continue; }
            $stats['matched']++;
            if (!$apply) continue;
            $lot = \App\Models\Lot::firstOrCreate(['internal_code'=>'AIR-'.substr(hash('sha256',$label),0,24)],['display_name'=>$label]);
            DB::table('products')->where('id',$p->id)->whereNull('lot_id')->update(['lot_id'=>$lot->id,'updated_at'=>now()]);
        }
        return $stats;
    },3);
    $this->line(json_encode($stats));
    return 0;
})->purpose('Đối chiếu lô từ CSV theo mã và tên chính xác');
