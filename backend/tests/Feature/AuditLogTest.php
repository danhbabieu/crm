<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_record_contains_actor_time_action_and_entity(): void
    {
        $actor = User::factory()->create();
        $audit = app(AuditLogger::class)->record($actor, 'device.approved', 'approved_device', 42, ['source' => 'test']);

        self::assertSame($actor->id, $audit->actor_id);
        self::assertSame('device.approved', $audit->action);
        self::assertSame('approved_device', $audit->entity_type);
        self::assertSame('42', $audit->entity_id);
        self::assertNotNull($audit->occurred_at);
        self::assertSame(['source' => 'test'], $audit->metadata);
    }

    public function test_audit_records_are_append_only(): void
    {
        $audit = AuditLog::factory()->create();

        try {
            $audit->update(['action' => 'tampered']);
            self::fail('Updating an audit log must throw.');
        } catch (LogicException $exception) {
            self::assertSame('Audit logs are append-only.', $exception->getMessage());
        }

        try {
            $audit->delete();
            self::fail('Deleting an audit log must throw.');
        } catch (LogicException $exception) {
            self::assertSame('Audit logs are append-only.', $exception->getMessage());
        }
    }
}
