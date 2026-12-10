<?php

declare(strict_types=1);

namespace Tests\Feature\Billing;

use Illuminate\Support\Facades\DB;

/** CRUD de cupones (billing.coupon.*): validación por tipo, unicidad case-insensitive, versión y permisos. */
final class CouponsTest extends SalesFlowTestCase
{
    /** @param array<string, mixed> $payload */
    private function create(array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/admin/coupons', $payload);
    }

    public function test_create_percent_and_fixed_coupons_normalizes_fields(): void
    {
        $percent = $this->create([
            'code' => 'verano25', 'description' => 'Campaña de verano', 'discount_type' => 'percent',
            'discount_percent' => 25, 'discount_minor' => 999, 'currency' => 'USD', 'is_public' => true,
            'valid_from' => now()->toDateString(), 'valid_until' => now()->addMonth()->toDateString(), 'max_uses' => 100,
        ])->assertCreated()->json('data');
        // Código en mayúsculas; los campos ajenos al tipo quedan en null; uses_count arranca en 0.
        $this->assertSame(['VERANO25', 'percent', 25.0, null, null, 0, true, true], [
            $percent['code'], $percent['discount_type'], (float) $percent['discount_percent'], $percent['discount_minor'],
            $percent['currency'], $percent['uses_count'], $percent['is_active'], $percent['is_public'],
        ]);

        $fixed = $this->create([
            'code' => 'FIJO10', 'discount_type' => 'fixed', 'discount_minor' => 1000, 'currency' => 'PEN',
            'discount_percent' => 50, 'brand_id' => $this->brand, 'product_id' => $this->hostingProduct,
        ])->assertCreated()->json('data');
        $this->assertSame([1000, 'PEN', null, false], [$fixed['discount_minor'], $fixed['currency'], $fixed['discount_percent'], $fixed['is_public']]);
        $this->assertSame([$this->brand, $this->hostingProduct], [$fixed['brand_id'], $fixed['product_id']]);
    }

    public function test_validation_by_type_and_case_insensitive_unique_code(): void
    {
        $this->assertProblem($this->create(['code' => 'A', 'discount_type' => 'percent']), 422, 'validation_failed');
        $this->assertProblem($this->create(['code' => 'B', 'discount_type' => 'fixed', 'discount_minor' => 100]), 422, 'validation_failed');
        $this->assertProblem($this->create(['code' => 'C', 'discount_type' => 'percent', 'discount_percent' => 150]), 422, 'validation_failed');
        $this->assertProblem($this->create([
            'code' => 'D', 'discount_type' => 'percent', 'discount_percent' => 10,
            'valid_from' => now()->toDateString(), 'valid_until' => now()->subDay()->toDateString(),
        ]), 422, 'validation_failed');

        $this->create(['code' => 'Unico', 'discount_type' => 'percent', 'discount_percent' => 10])->assertCreated();
        // Mismo código en minúsculas → choca con el índice único sobre upper(code).
        $this->assertProblem($this->create(['code' => 'unico', 'discount_type' => 'percent', 'discount_percent' => 5]), 422, 'validation_failed');
    }

    public function test_update_with_version_guard_and_list_filters(): void
    {
        $coupon = $this->create(['code' => 'PromoX', 'discount_type' => 'percent', 'discount_percent' => 10, 'is_public' => true])->assertCreated()->json('data');
        $id = $coupon['id'];

        $this->assertProblem($this->patchJson("/api/v1/admin/coupons/{$id}", ['version' => 99, 'discount_percent' => 15]), 409, 'version_conflict');
        $updated = $this->patchJson("/api/v1/admin/coupons/{$id}", ['version' => $coupon['version'], 'discount_percent' => 15, 'is_active' => false])->assertOk()->json('data');
        $this->assertSame([15.0, false], [(float) $updated['discount_percent'], $updated['is_active']]);

        $this->create(['code' => 'PRIVADO', 'discount_type' => 'fixed', 'discount_minor' => 500, 'currency' => 'PEN'])->assertCreated();
        $this->assertCount(2, $this->getJson('/api/v1/admin/coupons')->assertOk()->json('data'));
        $publics = $this->getJson('/api/v1/admin/coupons?filter[is_public]=true')->assertOk()->json('data');
        $this->assertSame(['PROMOX'], array_column($publics, 'code'));
        $this->assertSame(['PRIVADO'], array_column($this->getJson('/api/v1/admin/coupons?q=privad')->assertOk()->json('data'), 'code'));

        $this->deleteJson("/api/v1/admin/coupons/{$id}")->assertNoContent();
        $this->assertSame(0, DB::table('coupons')->where('id', $id)->count());
    }

    public function test_permission_required(): void
    {
        $this->actAs($this->makeUser(['support'], mfa: true));
        $this->assertProblem($this->getJson('/api/v1/admin/coupons'), 403, 'forbidden');
        $this->assertProblem($this->create(['code' => 'NOPE', 'discount_type' => 'percent', 'discount_percent' => 10]), 403, 'forbidden');
    }
}
