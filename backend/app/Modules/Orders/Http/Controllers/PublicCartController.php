<?php

declare(strict_types=1);

namespace App\Modules\Orders\Http\Controllers;

use App\Modules\Orders\Http\Resources\PublicCartResource;
use App\Modules\Orders\Services\CartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * API pública del carrito de la compra en línea (M-ORD, historias 346/347). Sin sesión:
 * el token del carrito (en la ruta) es la credencial. La organización y la marca salen del
 * contexto (host del inquilino). **El precio lo fija el servidor**: el cuerpo nunca trae precios.
 */
final class PublicCartController
{
    public function __construct(private readonly CartService $carts) {}

    /** POST /public/carts — crea un carrito anónimo y devuelve su token una sola vez. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'brand' => ['required', 'string', 'max:64'],
            'currency' => ['required', 'string', 'in:PEN,USD'],
            'attribution' => ['sometimes', 'array'],
        ]);
        ['cart' => $cart, 'token' => $token] = $this->carts->create($data['brand'], $data['currency'], $data['attribution'] ?? []);

        return (new PublicCartResource($cart))->additional(['token' => $token])->response()->setStatusCode(201);
    }

    /** GET /public/carts/{token} — recalcula precios, cupón e IGV y devuelve el carrito. */
    public function show(string $token): JsonResource
    {
        return new PublicCartResource($this->carts->findByToken($token));
    }

    /** POST /public/carts/{token}/items — agrega un plan (hosting). */
    public function addItem(Request $request, string $token): JsonResponse
    {
        $cart = $this->carts->findByToken($token);
        $in = $this->validateItem($request);

        return (new PublicCartResource($this->carts->addItem($cart, $in)))->response()->setStatusCode(201);
    }

    /** PATCH /public/carts/{token}/items/{itemId} — cambia plan, ciclo o cantidad. */
    public function updateItem(Request $request, string $token, string $itemId): JsonResource
    {
        $cart = $this->carts->findByToken($token);
        $in = $this->validateItem($request, create: false);

        return new PublicCartResource($this->carts->updateItem($cart, $itemId, $in));
    }

    /** DELETE /public/carts/{token}/items/{itemId} — quita una línea. */
    public function removeItem(string $token, string $itemId): JsonResource
    {
        $cart = $this->carts->findByToken($token);

        return new PublicCartResource($this->carts->removeItem($cart, $itemId));
    }

    /** POST /public/carts/{token}/coupon — aplica un cupón vigente de la marca. */
    public function applyCoupon(Request $request, string $token): JsonResource
    {
        $cart = $this->carts->findByToken($token);
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);

        return new PublicCartResource($this->carts->applyCoupon($cart, $data['code']));
    }

    /** DELETE /public/carts/{token}/coupon — quita el cupón. */
    public function removeCoupon(string $token): JsonResource
    {
        $cart = $this->carts->findByToken($token);

        return new PublicCartResource($this->carts->removeCoupon($cart));
    }

    /** @return array<string, mixed> */
    private function validateItem(Request $request, bool $create = true): array
    {
        return $request->validate([
            // Para un plan, product_id es obligatorio al crear; para un dominio basta domain_name + domain_action.
            'product_id' => [$create ? 'required_without:domain_action' : 'sometimes', 'string', 'uuid'],
            'plan_id' => ['sometimes', 'string', 'uuid'],
            'quantity' => ['sometimes', 'numeric', 'min:1'],
            'config' => ['sometimes', 'array'],
            // Dominio dentro del carrito (Tramo 2): registrar, trasladar o usar el propio.
            'domain_name' => ['sometimes', 'string', 'max:253'],
            'domain_action' => ['sometimes', 'string', 'in:register,transfer,existing'],
            'parent_item_id' => ['sometimes', 'string', 'uuid'],   // plan (hosting) al que se liga el dominio
            'years' => ['sometimes', 'integer', 'min:1', 'max:10'], // periodo de registro
        ]);
    }
}
