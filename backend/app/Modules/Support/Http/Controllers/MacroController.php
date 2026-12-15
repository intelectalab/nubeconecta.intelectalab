<?php

declare(strict_types=1);

namespace App\Modules\Support\Http\Controllers;

use App\Modules\Support\Models\SupportMacro;
use App\Shared\Http\Controllers\ResourceController;
use App\Shared\Organization\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** /api/v1/admin/macros (helpdesk.macro.*): respuestas enlatadas que el agente inserta al responder un ticket. */
final class MacroController extends ResourceController
{
    protected function model(): string
    {
        return SupportMacro::class;
    }

    protected function entity(): string
    {
        return 'support_macro';
    }

    protected function rules(Request $request, ?Model $model): array
    {
        $required = $model === null ? 'required' : 'sometimes';
        $unique = Rule::unique('support_macros', 'title')
            ->where('organization_id', app(CurrentOrganization::class)->id())
            ->whereNull('deleted_at')
            ->ignore($model?->getKey());

        return [
            'title' => [$required, 'string', 'max:150', $unique],
            'body' => [$required, 'string', 'max:20000'],
            'category' => ['sometimes', 'nullable', 'string', 'max:80'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    protected function sortable(): array
    {
        return ['title', 'sort_order', 'created_at'];
    }

    protected function defaultSort(): string
    {
        return 'sort_order';
    }

    /** @return array<string, string> */
    protected function filters(): array
    {
        return ['is_active' => 'is_active', 'category' => 'category'];
    }
}
