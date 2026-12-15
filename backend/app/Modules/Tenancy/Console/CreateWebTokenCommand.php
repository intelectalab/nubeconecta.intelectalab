<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Console;

use App\Models\User;
use App\Modules\Identity\Models\Organization;
use App\Modules\Tenancy\Http\Middleware\AuthenticateSaasService;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Console\Command;

/**
 * Emite el token de servicio de la web comercial (M-TEN) con la habilidad
 * `saas:signup`, sobre un usuario del personal de la organización operadora. El
 * valor en claro se imprime UNA sola vez: se guarda en la web comercial, nunca aquí.
 *
 *   php artisan tenancy:create-web-token --email=admin@operadora.pe --name="web nubeconecta.com"
 */
final class CreateWebTokenCommand extends Command
{
    protected $signature = 'tenancy:create-web-token {--email= : Correo del usuario del personal operador dueño del token} {--name=web-comercial : Nombre del token}';

    protected $description = 'Emite el token de servicio de la web comercial (habilidad saas:signup)';

    public function handle(CurrentOrganization $current): int
    {
        $operator = Organization::query()->operators()->orderBy('created_at')->first();
        if ($operator === null) {
            $this->error('No existe una organización operadora (organizations.kind = operator).');

            return self::FAILURE;
        }
        $current->set($operator->id);

        $email = (string) $this->option('email');
        $user = $email !== ''
            ? User::query()->where('organization_id', $operator->id)->where('type', 'staff')->where('email', $email)->first()
            : User::query()->where('organization_id', $operator->id)->where('type', 'staff')->orderBy('created_at')->first();

        if ($user === null) {
            $this->error('No se encontró un usuario del personal operador'.($email !== '' ? " con el correo {$email}." : '.'));

            return self::FAILURE;
        }

        $name = (string) ($this->option('name') ?: 'web-comercial');
        $token = $user->createToken($name, [AuthenticateSaasService::ABILITY]);

        $this->info('Token de servicio emitido para la web comercial. Guárdalo ahora (no se vuelve a mostrar):');
        $this->line($token->plainTextToken);

        return self::SUCCESS;
    }
}
