<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Contracts;

use App\Modules\Monitoring\Models\BackupToolAccount;

/**
 * Construye la pasarela de respaldos de una cuenta de herramienta con sus
 * credenciales (leídas de la Bóveda). Devuelve null cuando la cuenta no tiene la
 * API habilitada, no hay credenciales o el driver global es manual: en ese caso el
 * que llama cae a modo MANUAL / tarea asistida (regla 11 del kit). Nunca se usa una
 * credencial global del operador: siempre la de la cuenta de la organización.
 */
interface BackupToolGateways
{
    public function forAccount(BackupToolAccount $account): ?BackupToolGateway;
}
