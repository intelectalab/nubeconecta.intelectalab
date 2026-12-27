<?php

declare(strict_types=1);

namespace App\Modules\Monitoring\Contracts;

/**
 * Pasarela hacia la herramienta de respaldos de un nodo (cPanel/JetBackup/otra).
 * Todas las operaciones devuelven {ok: bool, error?: string} y NUNCA lanzan por
 * fallos de red o de la API: el llamador decide qué hacer con `ok=false` (por
 * ejemplo, caer a una tarea asistida). Es de solo lectura salvo `triggerBackup`,
 * que solo se ofrece si la herramienta declara la capacidad `trigger`.
 */
interface BackupToolGateway
{
    /**
     * Capacidades reales de la herramienta en este nodo.
     *
     * @return list<string>  subconjunto de ['list','trigger','restore']
     */
    public function capabilities(): array;

    /**
     * Respaldos (puntos de restauración) existentes de un objetivo (un usuario
     * cPanel o el nodo completo). Solo lectura.
     *
     * @return array{ok: bool, backups?: list<array{external_id: string, status: string, started_at: string, finished_at?: ?string, size_bytes?: ?int, location?: ?string, error?: ?string}>, error?: string}
     */
    public function listBackups(string $target): array;

    /**
     * Dispara un respaldo bajo demanda del objetivo. Operación de escritura (crea
     * un respaldo en el nodo); solo se invoca si `capabilities()` incluye 'trigger'.
     *
     * @return array{ok: bool, external_id?: string, started_at?: string, error?: string}
     */
    public function triggerBackup(string $target): array;
}
