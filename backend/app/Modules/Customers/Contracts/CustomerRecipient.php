<?php

declare(strict_types=1);

namespace App\Modules\Customers\Contracts;

use App\Modules\Customers\Models\Contact;
use App\Modules\Customers\Models\Customer;

/**
 * A qué correo se escribe a un cliente: el contacto indicado, si no el que tiene el rol pedido, si no
 * el principal, si no cualquiera con correo y, por último, el correo de la ficha del cliente.
 */
final class CustomerRecipient
{
    /** @return array{email: string, name: string, contact_id: ?string}|null */
    public function resolve(?string $customerId, ?string $contactId = null, ?string $role = null): ?array
    {
        if ($customerId === null) {
            return null;
        }
        $contacts = Contact::query()->where('customer_id', $customerId)->whereNotNull('email')->where('email', '<>', '')->orderByDesc('is_primary')->orderBy('created_at')->get();
        $contact = ($contactId !== null ? $contacts->firstWhere('id', $contactId) : null)
            ?? ($role !== null ? $contacts->first(fn (Contact $c): bool => in_array($role, (array) $c->roles, true)) : null)
            ?? $contacts->first();
        if ($contact !== null) {
            return ['email' => (string) $contact->email, 'name' => (string) $contact->name, 'contact_id' => (string) $contact->id];
        }
        $customer = Customer::query()->find($customerId, ['id', 'email', 'legal_name', 'trade_name']);
        if ($customer === null || trim((string) $customer->email) === '') {
            return null;
        }

        return ['email' => (string) $customer->email, 'name' => (string) ($customer->trade_name ?: $customer->legal_name), 'contact_id' => null];
    }
}
