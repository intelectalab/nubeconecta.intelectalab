<?php

declare(strict_types=1);

namespace Tests\Feature\Vault;

use App\Modules\Monitoring\Services\AlertService;
use App\Modules\Vault\Jobs\RotateSecretsReminder;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Identity\IdentityTestCase;

/**
 * Bóveda (M-VLT): el recordatorio de rotación abre una alerta de seguridad por cada secreto
 * cuya fecha de rotación ya venció (idempotente por dedupe_key) y la resuelve sola al rotarlo.
 */
final class RotateSecretsReminderTest extends IdentityTestCase
{
    private const PASSWORD = 'Correcta-Clave-2026';

    public function test_raises_one_alert_per_overdue_secret_and_resolves_when_rotated(): void
    {
        $admin = $this->makeUser(['admin'], self::PASSWORD, mfa: true);
        $this->loginWithMfa($admin);
        $org = (string) $admin->organization_id;

        $overdue = $this->createSecret('Clave vencida');
        $future = $this->createSecret('Clave vigente');
        DB::table('secrets')->where('id', $overdue)->update(['rotates_at' => Carbon::today()->subDays(3)->toDateString()]);
        DB::table('secrets')->where('id', $future)->update(['rotates_at' => Carbon::today()->addDays(30)->toDateString()]);

        $dedupe = "vault-rotation:secret:{$overdue}";

        // Primera corrida: una alerta abierta para el vencido; ninguna para el vigente.
        $counts = $this->runJob();
        $this->assertSame(1, $counts['raised']);
        $open = DB::table('alerts')->where('organization_id', $org)->where('dedupe_key', $dedupe)->where('status', '!=', 'resolved')->first();
        $this->assertNotNull($open);
        $this->assertSame('security', $open->type);
        $this->assertSame(0, DB::table('alerts')->where('organization_id', $org)->where('dedupe_key', "vault-rotation:secret:{$future}")->count());

        // Segunda corrida: idempotente, no duplica (sigue una sola alerta con esa clave).
        $this->runJob();
        $this->assertSame(1, DB::table('alerts')->where('organization_id', $org)->where('dedupe_key', $dedupe)->count());

        // Se rota el secreto (la fecha se mueve al futuro) → la alerta se resuelve sola.
        DB::table('secrets')->where('id', $overdue)->update(['rotates_at' => Carbon::today()->addDays(90)->toDateString(), 'last_rotated_at' => now()]);
        $counts = $this->runJob();
        $this->assertSame(1, $counts['resolved']);
        $this->assertSame('resolved', DB::table('alerts')->where('organization_id', $org)->where('dedupe_key', $dedupe)->value('status'));
    }

    /** @return array{raised: int, resolved: int} */
    private function runJob(): array
    {
        return (new RotateSecretsReminder)->handle(app(CurrentOrganization::class), app(AlertService::class));
    }

    private function createSecret(string $name): string
    {
        return $this->postJson('/api/v1/admin/vault/secrets', [
            'kind' => 'cpanel', 'name' => $name, 'owner_type' => 'service', 'owner_id' => (string) Str::uuid(),
            'username' => 'cpuser', 'host' => 'host.test', 'port' => 2083, 'value' => 'S3cr3t!',
        ])->assertCreated()->json('data.id');
    }

    private function loginWithMfa(\App\Models\User $user): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->postJson('/api/v1/auth/mfa/verify', ['method' => 'totp', 'code' => \App\Modules\Identity\Services\Totp::code($user->mfa_secret)])->assertOk();
    }
}
