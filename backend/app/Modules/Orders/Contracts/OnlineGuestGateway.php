<?php

declare(strict_types=1);

namespace App\Modules\Orders\Contracts;

/**
 * Puente para la compra en línea de INVITADO (sin sesión de portal). Lo implementa el módulo
 * que ya orquesta la venta en línea (WebConnector): crea o encuentra la ficha del comprador a
 * partir de sus datos (con la regla P2 documento↔correo) y le envía por correo el código de
 * verificación. Orders define el contrato para no importar servicios de otro módulo.
 */
interface OnlineGuestGateway
{
    /**
     * Encuentra o crea el cliente del comprador y devuelve su id. No crea usuario de portal:
     * el acceso y las credenciales nacen al pagar (listener de autoservicio). 422 si el
     * documento ya está registrado con otro correo (P2).
     *
     * @param  array<string, mixed>  $buyer  name, email, doc_type, doc_number
     */
    public function findOrCreateCustomer(array $buyer, string $brandId, string $currency): string;

    /** Envía al correo del comprador el código de verificación de la compra (6 dígitos). */
    public function sendEmailVerificationCode(string $customerId, string $brandId, string $email, string $code): void;
}
