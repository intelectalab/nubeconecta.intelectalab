<?php

declare(strict_types=1);

namespace App\Modules\Contracts\Services;

use App\Modules\Contracts\Models\Contract;
use App\Modules\Customers\Contracts\CustomerRecipient;
use App\Modules\Notifications\Services\NotificationService;
use Barryvdh\DomPDF\Facade\Pdf;

/** Envía por correo el contrato aprobado, con su texto completo en PDF y el enlace al portal para firmarlo. */
final class ContractMailer
{
    public function __construct(private readonly NotificationService $notifications, private readonly CustomerRecipient $recipients) {}

    /** @return array{status: 'queued'|'no_recipient', to: ?string} */
    public function deliver(Contract $contract): array
    {
        $to = $this->recipients->resolve($contract->customer_id, null, 'administrative');
        if ($to === null) {
            return ['status' => 'no_recipient', 'to' => null];
        }
        // Consulta propia: la relación ya cargada del panel no trae el RUC del cliente.
        $contract = Contract::query()->with(['brand:id,name', 'customer:id,legal_name,trade_name,tax_id', 'currentVersion'])->findOrFail($contract->id);
        $this->notifications->send([
            'event' => 'contract.sent', 'template_code' => 'contract.sent', 'recipient_address' => $to['email'],
            'customer_id' => $contract->customer_id, 'recipient_contact_id' => $to['contact_id'], 'brand_id' => $contract->brand_id,
            'entity_type' => 'contract', 'entity_id' => $contract->id, 'dedupe_key' => "contract_sent:{$contract->id}:{$contract->current_version}",
            'variables' => [
                'cliente' => $to['name'], 'numero' => $contract->number, 'marca' => (string) $contract->brand?->name,
                'enlace' => rtrim((string) config('hub.portal.url'), '/'),
            ],
            'attachments' => [['name' => 'contrato-'.$contract->number.'.pdf', 'mime' => 'application/pdf', 'content' => Pdf::loadView('contracts::contract', ['c' => $contract])->setPaper('a4')->output()]],
        ]);

        return ['status' => 'queued', 'to' => $to['email']];
    }
}
