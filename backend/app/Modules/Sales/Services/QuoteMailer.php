<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Customers\Contracts\CustomerRecipient;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Sales\Models\Quote;
use Barryvdh\DomPDF\Facade\Pdf;

/** Envía por correo la cotización o propuesta con su PDF adjunto, al contacto del cliente o al prospecto. */
final class QuoteMailer
{
    public function __construct(private readonly NotificationService $notifications, private readonly CustomerRecipient $recipients) {}

    /**
     * @param  array<string, mixed>  $view  variables de la representación impresa (con `doc`)
     * @return array{status: 'queued'|'no_recipient', to: ?string}
     */
    public function deliver(Quote $quote, string $template, array $view, string $filename, string $label): array
    {
        $quote->loadMissing(['lead', 'brand:id,name']);
        $to = $this->recipients->resolve($quote->customer_id, null, 'administrative');
        $email = $to['email'] ?? trim((string) $quote->lead?->email);
        if ($email === '') {
            return ['status' => 'no_recipient', 'to' => null];
        }
        $doc = $view['doc'];
        $this->notifications->send([
            'event' => 'quote.sent', 'template_code' => 'quote.sent', 'recipient_address' => $email,
            'customer_id' => $quote->customer_id, 'recipient_contact_id' => $to['contact_id'] ?? null, 'brand_id' => $quote->brand_id,
            'entity_type' => 'quote', 'entity_id' => $quote->id, 'dedupe_key' => "quote_sent:{$quote->id}:".($doc['version_number'] ?? 1),
            'variables' => [
                'cliente' => $to['name'] ?? (string) $quote->lead?->name, 'documento' => $label, 'documento_minuscula' => mb_strtolower($label), 'numero' => $quote->number,
                'total' => ($doc['currency'] === 'USD' ? 'US$ ' : 'S/ ').number_format($doc['total_minor'] / 100, 2),
                'valida_hasta' => ! empty($doc['valid_until']) ? date('d/m/Y', (int) strtotime((string) $doc['valid_until'])) : 'sin fecha límite', 'marca' => (string) $quote->brand?->name,
            ],
            'attachments' => [['name' => $filename, 'mime' => 'application/pdf', 'content' => Pdf::loadView($template, $view)->setPaper('a4')->output()]],
        ]);

        return ['status' => 'queued', 'to' => $email];
    }
}
