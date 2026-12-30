<?php

declare(strict_types=1);

namespace App\Modules\WebConnector\Services;

use App\Modules\Customers\Models\Customer;
use App\Modules\Notifications\Services\NotificationService;
use App\Modules\Orders\Contracts\OnlineGuestGateway;
use Illuminate\Support\Facades\Log;

/**
 * Implementación del puente de compra de invitado ({@see OnlineGuestGateway}) desde el módulo que
 * ya orquesta la venta en línea. Reutiliza {@see CheckoutService::findOrCreateCustomer()} (misma
 * regla P2 documento↔correo que el configurador) y {@see NotificationService} para el código.
 */
final class OnlineGuestGatewayAdapter implements OnlineGuestGateway
{
    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly NotificationService $notifications,
    ) {}

    public function findOrCreateCustomer(array $buyer, string $brandId, string $currency): string
    {
        $customer = $this->checkout->findOrCreateCustomer([
            'name' => $buyer['name'] ?? null,
            'email' => $buyer['email'] ?? null,
            'doc_type' => $buyer['doc_type'] ?? null,
            'doc_number' => $buyer['doc_number'] ?? null,
        ], $currency, $brandId);

        return (string) $customer->id;
    }

    public function sendEmailVerificationCode(string $customerId, string $brandId, string $email, string $code): void
    {
        $customer = Customer::query()->find($customerId);
        $locale = $customer->locale ?? 'es';

        try {
            $this->notifications->send([
                'template_code' => 'checkout.email_verification',
                'event' => 'checkout.email_verification',
                'recipient_address' => $email,
                'customer_id' => $customerId,
                'brand_id' => $brandId,
                'locale' => $locale,
                'entity_type' => 'customer',
                'entity_id' => $customerId,
                'variables' => [
                    'cliente' => $customer !== null ? (string) $customer->legal_name : '',
                    'codigo' => $code,
                ],
            ]);
        } catch (\Throwable $exception) {
            // Un fallo de notificación no debe tumbar la confirmación: el comprador puede reenviar.
            Log::warning('No se pudo enviar el código de verificación de la compra', [
                'customer_id' => $customerId,
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
