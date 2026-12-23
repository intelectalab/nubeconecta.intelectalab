<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Customers\Models\Contact;
use App\Modules\Support\Models\PrivacyRequest;
use App\Modules\Support\Models\Ticket;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

final class PortalPrivacyRequestTest extends IdentityTestCase
{
    protected string $seeder = DatabaseSeeder::class;

    private string $brand;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = $this->makeUser(['admin'], mfa: true);
        $this->actAs($admin);
        $entity = $this->postJson('/api/v1/admin/legal-entities', ['legal_name' => 'Entidad ARCO SAC', 'tax_id' => '20000000091'])->assertCreated()->json('data.id');
        $this->brand = $this->postJson('/api/v1/admin/brands', ['code' => 'portal-arco-test', 'name' => 'Portal ARCO Test', 'portal_domain' => 'arco.test', 'default_legal_entity_id' => $entity])->assertCreated()->json('data.id');
    }

    public function test_customer_creates_arco_request_from_account_and_cannot_inject_server_fields(): void
    {
        $customer = $this->createCustomer('Cliente ARCO A SAC', '20100070970', 'arco-a@cliente.test');
        $contact = $this->createPortalContact($customer['id'], 'Contacto ARCO A', 'contact-arco-a@cliente.test');

        $this->actAs($contact['user']);
        $response = $this->postJson('/api/v1/portal/privacy-requests', [
            'request_type' => 'access',
            'detail' => 'Solicito copia de mis datos personales.',
            // Campos de servidor que no deben aceptarse:
            'customer_id' => (string) Str::uuid(), 'brand_id' => (string) Str::uuid(), 'status' => 'answered',
            'code' => 'FALSO-1', 'requester_name' => 'Impostor', 'requester_email' => 'impostor@mal.test', 'ticket_id' => (string) Str::uuid(),
        ])->assertCreated()->assertJsonPath('data.status', 'received')->assertJsonPath('data.request_type', 'access');

        $record = PrivacyRequest::query()->findOrFail($response->json('data.id'));
        $this->assertSame($customer['id'], $record->customer_id);
        $this->assertSame('Cliente ARCO A SAC', $record->requester_name);
        $this->assertSame('arco-a@cliente.test', $record->requester_email);
        $this->assertSame('ruc', $record->requester_document_type);
        $this->assertSame('20100070970', $record->requester_document_number);
        $this->assertSame($this->brand, $record->brand_id);
        $this->assertNotSame('FALSO-1', $record->code);
        $this->assertNull($record->identity_verified_at);
        $this->assertGreaterThan($record->received_at->getTimestamp(), $record->due_at->getTimestamp());
        // Abre el ticket interno con el plazo legal.
        $ticket = Ticket::query()->findOrFail($record->ticket_id);
        $this->assertSame($customer['id'], $ticket->customer_id);
        $this->assertSame('request', $ticket->type);
        // El recurso del portal no filtra datos internos.
        foreach (['ticket_id', 'identity_verified_at', 'identity_verified_by', 'response_file_id', 'version'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $response->json('data'));
        }
    }

    public function test_list_and_show_are_scoped_to_the_customer(): void
    {
        $customerA = $this->createCustomer('Cliente ARCO C SAC', '20100070988', 'arco-c@cliente.test');
        $contactA = $this->createPortalContact($customerA['id'], 'Contacto ARCO C', 'contact-arco-c@cliente.test');
        $customerB = $this->createCustomer('Cliente ARCO D SAC', '20000000028', 'arco-d@cliente.test');
        $contactB = $this->createPortalContact($customerB['id'], 'Contacto ARCO D', 'contact-arco-d@cliente.test');

        $this->actAs($contactA['user']);
        $own = $this->postJson('/api/v1/portal/privacy-requests', $this->input())->assertCreated()->json('data.id');
        $this->actAs($contactB['user']);
        $foreign = $this->postJson('/api/v1/portal/privacy-requests', $this->input())->assertCreated()->json('data.id');
        $this->actAs($contactA['user']);

        $list = $this->getJson('/api/v1/portal/privacy-requests?customer_id='.$customerB['id'])->assertOk();
        $this->assertSame([$own], array_column($list->json('data'), 'id'));
        $this->assertSame(404, $this->getJson('/api/v1/portal/privacy-requests/'.$foreign)->getStatusCode());
    }

    public function test_requires_portal_privacy_request_permission(): void
    {
        $customer = $this->createCustomer('Cliente ARCO E SAC', '20000000036', 'arco-e@cliente.test');
        // customer_user no tiene portal.privacy_request.* (como los reclamos).
        $contact = $this->createPortalContact($customer['id'], 'Contacto ARCO E', 'contact-arco-e@cliente.test', 'customer_user');
        $this->actAs($contact['user']);
        $this->assertSame(403, $this->postJson('/api/v1/portal/privacy-requests', $this->input())->getStatusCode());
        $this->assertSame(403, $this->getJson('/api/v1/portal/privacy-requests')->getStatusCode());
    }

    /** @return array<string, mixed> */
    private function createCustomer(string $name, string $taxId, string $email): array
    {
        return $this->postJson('/api/v1/admin/customers', [
            'type' => 'company', 'legal_name' => $name, 'tax_id_type' => 'ruc', 'tax_id' => $taxId,
            'country' => 'PE', 'currency' => 'PEN', 'address' => 'Av. Principal 123', 'email' => $email, 'phone' => '+5115550101', 'origin_brand_id' => $this->brand,
        ])->assertCreated()->json('data');
    }

    /** @return array{id: string, user: User} */
    private function createPortalContact(string $customerId, string $name, string $email, string $role = 'customer_admin'): array
    {
        $id = $this->postJson("/api/v1/admin/customers/{$customerId}/contacts", [
            'name' => $name, 'email' => $email, 'roles' => ['administrative'], 'portal_role' => $role,
        ])->assertCreated()->json('data.id');

        return ['id' => $id, 'user' => User::query()->findOrFail(Contact::query()->findOrFail($id)->user_id)];
    }

    /** @return array<string, mixed> */
    private function input(): array
    {
        return ['request_type' => 'access', 'detail' => 'Solicito acceso a mis datos personales.'];
    }

    private function actAs(User $user): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($user);
    }
}
