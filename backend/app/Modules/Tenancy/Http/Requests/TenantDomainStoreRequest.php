<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Alta de un dominio propio del inquilino (RN-TEN-014). El hostname sigue el mismo
 * patrón que el CHECK de `tenant_domains.hostname`; el tipo es `custom_portal` o
 * `custom_panel` (el subdominio de plataforma lo crea el alta del inquilino).
 */
final class TenantDomainStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'hostname' => ['required', 'string', 'max:253', 'regex:/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/'],
            'kind' => ['required', 'string', 'in:custom_portal,custom_panel'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('hostname')) {
            $this->merge(['hostname' => strtolower(trim((string) $this->input('hostname')))]);
        }
    }
}
