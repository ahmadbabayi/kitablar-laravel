<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\CreatesAdminFixtures;
use Tests\TestCase;

class AdminMessageTest extends TestCase
{
    use CreatesAdminFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_messages_are_private_to_administrators(): void
    {
        $admin = $this->adminUser();
        $member = $this->memberUser();
        $message = $this->message(['sender_name' => 'Private Sender', 'body' => 'Secret body']);

        $this->get('/admin/messages')->assertRedirect(route('login'));
        $this->actingAs($member)->get('/admin/messages')->assertForbidden();
        $this->actingAs($member)->get('/admin/messages/'.$message->id)->assertForbidden();

        $this->actingAs($admin)
            ->get('/admin/messages')
            ->assertOk()
            ->assertSee('Private Sender')
            ->assertDontSee('Secret body');

        $this->actingAs($admin)
            ->get('/admin/messages/'.$message->id)
            ->assertOk()
            ->assertSee('Secret body');
    }

    public function test_index_filters_by_status_and_search(): void
    {
        $admin = $this->adminUser();
        $unread = $this->message(['sender_name' => 'Alpha', 'status' => 'unread']);
        $read = $this->message(['sender_name' => 'Beta', 'status' => 'read']);
        $archived = $this->message(['sender_name' => 'Gamma', 'status' => 'archived']);

        $this->actingAs($admin)
            ->get('/admin/messages?status=unread')
            ->assertOk()
            ->assertSee('Alpha')
            ->assertDontSee('Beta');

        $this->actingAs($admin)
            ->get('/admin/messages?status=archived')
            ->assertOk()
            ->assertSee('Gamma')
            ->assertDontSee('Alpha');

        $this->actingAs($admin)
            ->get('/admin/messages?q=Beta')
            ->assertOk()
            ->assertSee('Beta')
            ->assertDontSee('Alpha');

        $this->assertDatabaseHas('contact_messages', ['id' => $unread->id]);
        $this->assertDatabaseHas('contact_messages', ['id' => $read->id]);
        $this->assertDatabaseHas('contact_messages', ['id' => $archived->id]);
    }

    public function test_viewing_a_message_does_not_mark_it_read(): void
    {
        $admin = $this->adminUser();
        $message = $this->message(['status' => 'unread']);

        $this->actingAs($admin)->get('/admin/messages/'.$message->id)->assertOk();

        $this->assertSame('unread', $message->fresh()->status);
        $this->assertNull($message->fresh()->read_at);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_mark_read_and_unread(): void
    {
        $admin = $this->adminUser();
        $message = $this->message(['status' => 'unread']);

        $this->actingAs($admin)
            ->post('/admin/messages/'.$message->id.'/read')
            ->assertRedirect();

        $message->refresh();
        $this->assertSame('read', $message->status);
        $this->assertNotNull($message->read_at);

        $this->actingAs($admin)
            ->post('/admin/messages/'.$message->id.'/unread')
            ->assertRedirect();

        $message->refresh();
        $this->assertSame('unread', $message->status);
        $this->assertNull($message->read_at);
    }

    public function test_internal_note_is_saved_and_private(): void
    {
        $admin = $this->adminUser();
        $message = $this->message();

        $this->actingAs($admin)
            ->post('/admin/messages/'.$message->id.'/note', [
                'internal_note' => 'Follow up next week.',
            ])
            ->assertRedirect();

        $this->assertSame('Follow up next week.', $message->fresh()->internal_note);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_archive_and_restore(): void
    {
        $admin = $this->adminUser();
        $message = $this->message(['status' => 'read']);

        $this->actingAs($admin)
            ->post('/admin/messages/'.$message->id.'/archive')
            ->assertRedirect();

        $this->assertSame('archived', $message->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'message.archived', 'auditable_id' => $message->id]);

        $this->actingAs($admin)
            ->post('/admin/messages/'.$message->id.'/restore')
            ->assertRedirect();

        $this->assertSame('unread', $message->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'message.restored', 'auditable_id' => $message->id]);
    }

    public function test_delete_is_permanent_and_audited_without_message_content(): void
    {
        $admin = $this->adminUser();
        $message = $this->message([
            'sender_name' => 'Delete Me',
            'body' => 'Very private message body',
            'internal_note' => 'Very private note',
        ]);

        $this->actingAs($admin)
            ->delete('/admin/messages/'.$message->id)
            ->assertRedirect(route('admin.messages.index'));

        $this->assertDatabaseMissing('contact_messages', ['id' => $message->id]);

        $log = AuditLog::query()->where('action', 'message.deleted')->firstOrFail();
        $this->assertSame($admin->id, $log->actor_user_id);
        $this->assertStringNotContainsString('Very private', (string) $log->details);
    }

    public function test_validation_rejects_oversized_note(): void
    {
        $admin = $this->adminUser();
        $message = $this->message();

        $this->actingAs($admin)
            ->post('/admin/messages/'.$message->id.'/note', [
                'internal_note' => str_repeat('a', 5001),
            ])
            ->assertSessionHasErrors('internal_note');
    }

    private function message(array $overrides = []): ContactMessage
    {
        return ContactMessage::query()->create(array_merge([
            'sender_name' => 'Sender',
            'email' => 'sender@example.test',
            'body' => 'Message body',
            'status' => 'unread',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }
}
