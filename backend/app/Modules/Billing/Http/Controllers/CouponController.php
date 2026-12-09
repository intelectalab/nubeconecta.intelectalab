<?php

declare(strict_types=1);

namespace App\Modules\Billing\Http\Controllers;

use App\Modules\Billing\Http\Resources\CouponResource;
use App\Modules\Billing\Models\Coupon;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\VersionGuard;
use App\Shared\Http\Problem\ProblemException;
use App\Shared\Organization\CurrentOrganization;
use App\Shared\Pagination\CursorPagination;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** CRUD de cupones/promociones (billing.coupon.*). El canje (uses_count) vive fuera de aquí. */
final class CouponController
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'filter.brand_id' => ['sometimes', 'uuid'], 'filter.product_id' => ['sometimes', 'uuid'],
            'filter.is_active' => ['sometimes', Rule::in(['true', 'false', '1', '0'])],
            'filter.is_public' => ['sometimes', Rule::in(['true', 'false', '1', '0'])],
        ]);
        $query = Coupon::query()->with(['brand:id,name', 'product:id,name']);
        foreach (['brand_id', 'product_id'] as $column) {
            $value = $request->input("filter.{$column}");
            if (is_string($value) && $value !== '') {
                $query->where($column, $value);
            }
        }
        foreach (['is_active', 'is_public'] as $flag) {
            $value = $request->input("filter.{$flag}");
            if ($value !== null && $value !== '') {
                $query->where($flag, filter_var($value, FILTER_VALIDATE_BOOLEAN));
            }
        }
        if (($q = trim((string) $request->query('q'))) !== '') {
            $query->whereRaw('(code ILIKE ? OR description ILIKE ?)', ["%{$q}%", "%{$q}%"]);
        }

        return CursorPagination::respond($query, $request, ['code', 'valid_until', 'created_at', 'updated_at'], CouponResource::class, '-created_at');
    }

    public function show(string $id): CouponResource
    {
        return new CouponResource(Coupon::query()->with(['brand:id,name', 'product:id,name'])->findOrFail($id));
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->normalize($request->validate($this->rules(null)));
        try {
            $coupon = DB::transaction(function () use ($data): Coupon {
                $coupon = Coupon::query()->create($data);
                $this->audit->record('coupon.created', 'coupon', $coupon->id, null, $coupon->refresh()->attributesToArray());

                return $coupon;
            });
        } catch (QueryException $exception) {
            $this->translate($exception);
            throw $exception;
        }

        return (new CouponResource($coupon->load(['brand:id,name', 'product:id,name'])))->response()->setStatusCode(201);
    }

    public function update(Request $request, string $id): CouponResource
    {
        $coupon = Coupon::query()->findOrFail($id);
        $data = $this->normalize($request->validate(['version' => ['required', 'integer', 'min:1']] + $this->rules($coupon)), $coupon);
        try {
            DB::transaction(function () use ($coupon, $data): void {
                VersionGuard::check($coupon, $data['version']);
                $before = $coupon->attributesToArray();
                $coupon->fill(array_intersect_key($data, array_flip($coupon->getFillable())))->save();
                $this->audit->record('coupon.updated', 'coupon', $coupon->id, $before, $coupon->refresh()->attributesToArray());
            });
        } catch (QueryException $exception) {
            $this->translate($exception);
            throw $exception;
        }

        return new CouponResource($coupon->load(['brand:id,name', 'product:id,name']));
    }

    public function destroy(string $id): Response
    {
        $coupon = Coupon::query()->findOrFail($id);
        try {
            DB::transaction(function () use ($coupon): void {
                $before = $coupon->attributesToArray();
                $coupon->delete();
                $this->audit->record('coupon.deleted', 'coupon', $coupon->id, $before, null);
            });
        } catch (QueryException $exception) {
            if ($this->isForeignKeyViolation($exception)) {
                throw new ProblemException(409, 'coupon_in_use', 'No se puede eliminar: el cupón ya se usó en un carrito o pedido; desactívelo.');
            }
            throw $exception;
        }

        return response()->noContent();
    }

    /** Deja coherentes los campos de descuento con el tipo (satisface los CHECK de la tabla). */
    private function normalize(array $data, ?Coupon $coupon = null): array
    {
        $type = $data['discount_type'] ?? $coupon?->discount_type;
        if (array_key_exists('code', $data)) {
            $data['code'] = mb_strtoupper(trim((string) $data['code']));
        }
        if ($type === 'percent') {
            $data['discount_minor'] = null;
            $data['currency'] = null;
        } elseif ($type === 'fixed') {
            $data['discount_percent'] = null;
        }

        return $data;
    }

    private function rules(?Coupon $model): array
    {
        $org = app(CurrentOrganization::class)->id();
        $required = $model === null ? 'required' : 'sometimes';

        return [
            'code' => [$required, 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'discount_type' => [$required, Rule::in(['percent', 'fixed'])],
            'discount_percent' => ['nullable', 'required_if:discount_type,percent', 'numeric', 'gt:0', 'max:100'],
            'discount_minor' => ['nullable', 'required_if:discount_type,fixed', 'integer', 'gt:0'],
            'currency' => ['nullable', 'required_if:discount_type,fixed', Rule::in(['PEN', 'USD'])],
            'brand_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('brands', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'product_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('products', 'id')->where('organization_id', $org)->whereNull('deleted_at')],
            'valid_from' => ['sometimes', 'nullable', 'date'],
            'valid_until' => ['sometimes', 'nullable', 'date', 'after_or_equal:valid_from'],
            'max_uses' => ['sometimes', 'nullable', 'integer', 'gt:0'],
            'is_active' => ['sometimes', 'boolean'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    private function translate(QueryException $exception): void
    {
        if ($this->isUniqueViolation($exception)) {
            throw ProblemException::validation(['code' => ['Ya existe un cupón con este código.']]);
        }
        if ($this->isForeignKeyViolation($exception)) {
            throw ProblemException::validation(['brand_id' => ['La marca o el producto indicado no es válido para esta organización.']]);
        }
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        return in_array((string) ($exception->errorInfo[0] ?? $exception->getCode()), ['23000', '23505'], true);
    }

    private function isForeignKeyViolation(QueryException $exception): bool
    {
        return (string) ($exception->errorInfo[0] ?? $exception->getCode()) === '23503';
    }
}
