<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Notifications\Models\UserNotification;
use Database\Seeders\DatabaseSeeder;
use Tests\Feature\Identity\IdentityTestCase;

/** Portal: bandeja de avisos in-app del cliente (solo lo suyo). */
final class PortalNotificationsTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private User $admin;

    private User $customer;

    private string $customerId;

    private string $contactId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser(['admin'], mfa: true);
        $this->actingAs($this->admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad Avisos SAC', 'tax_id' => '20000000001'])->assertCreated()->json('data.id');
        $brand = $this->postJson('/api/v1/admin/brands', ['code' => 'marca-av', 'name' => 'Marca Avisos', 'portal_domain' => 'portal.av.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
        $this->customerId = $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => 'Cliente Avisos SAC', 'tax_id_type' => 'ruc', 'tax_id' => '20100070970',
            'country' => 'PE', 'currency' => 'PEN', 'origin_brand_id' => $brand,
        ])->assertCreated()->json('data.id');
        $this->contactId = $this->postJson("/api/v1/admin/customers/{$this->customerId}/contacts", [
            'name' => 'Contacto', 'email' => 'c@av.test', 'roles' => ['administrative'], 'portal_role' => 'customer_admin', 'is_primary' => true,
        ])->assertCreated()->json('data.id');
        $this->customer = User::query()->findOrFail(Contact::query()->findOrFail($this->contactId)->user_id);
    }

    private function asCustomer(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->customer);
    }

    private function notif(string $userId, string $title, bool $read = false): UserNotification
    {
        return UserNotification::query()->forceCreate([
            'organization_id' => $this->admin->organization_id, 'user_id' => $userId, 'type' => 'ticket.replied',
            'title' => $title, 'body' => 'x', 'link' => '#soporte', 'read_at' => $read ? now() : null, 'created_at' => now(),
        ]);
    }

    public function test_customer_sees_only_own_notifications_with_unread_count(): void
    {
        $this->notif($this->customer->id, 'Mia 1');
        $this->notif($this->customer->id, 'Mia 2', read: true);
        $this->notif($this->admin->id, 'Ajena');
        $this->asCustomer();
        $r = $this->getJson('/api/v1/portal/notifications')->assertOk();
        $this->assertEqualsCanonicalizing(['Mia 1', 'Mia 2'], array_column($r->json('data'), 'title'));
        $this->assertSame(1, $r->json('meta.unread_count'));
    }

    public function test_mark_one_read_and_foreign_is_404(): void
    {
        $mine = $this->notif($this->customer->id, 'Mia');
        $foreign = $this->notif($this->admin->id, 'Ajena');
        $this->asCustomer();
        $this->postJson("/api/v1/portal/notifications/{$mine->id}/read")->assertOk();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->postJson("/api/v1/portal/notifications/{$foreign->id}/read")->assertNotFound();
        $this->assertNull($foreign->fresh()->read_at);
    }

    public function test_read_all_marks_only_own(): void
    {
        $a = $this->notif($this->customer->id, 'A');
        $b = $this->notif($this->customer->id, 'B');
        $foreign = $this->notif($this->admin->id, 'Ajena');
        $this->asCustomer();
        $this->postJson('/api/v1/portal/notifications/read-all')->assertOk();
        $this->assertNotNull($a->fresh()->read_at);
        $this->assertNotNull($b->fresh()->read_at);
        $this->assertNull($foreign->fresh()->read_at);
        $this->getJson('/api/v1/portal/notifications')->assertOk()->assertJsonPath('meta.unread_count', 0);
    }

    public function test_staff_cannot_use_portal_feed(): void
    {
        $this->getJson('/api/v1/portal/notifications')->assertForbidden();
    }

    public function test_agent_reply_notifies_customer_user_but_internal_note_does_not(): void
    {
        $ticket = $this->postJson('/api/v1/admin/tickets', [
            'customer_id' => $this->customerId, 'contact_id' => $this->contactId, 'channel' => 'portal', 'subject' => 'Problema',
        ])->assertCreated()->json('data');
        $this->postJson("/api/v1/admin/tickets/{$ticket['id']}/messages", ['channel' => 'internal', 'is_internal' => true, 'body' => 'nota'])->assertCreated();
        $this->assertSame(0, UserNotification::query()->where('user_id', $this->customer->id)->count());
        $this->postJson("/api/v1/admin/tickets/{$ticket['id']}/messages", ['channel' => 'portal', 'body' => 'Hola, ya lo vimos'])->assertCreated();
        $n = UserNotification::query()->where('user_id', $this->customer->id)->get();
        $this->assertCount(1, $n);
        $this->assertSame('ticket.replied', $n[0]->type);
    }
}
