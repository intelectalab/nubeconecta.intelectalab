<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landing;

use App\Modules\Tenancy\Models\SaasPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Web comercial de NubeConecta renderizada en el servidor (Blade).
 * F0: portada (hero) + layout/nav/footer. Las demás pantallas llegan por fases
 * (ver .claude/plan-landing-blade-2026-12-11.md). Datos dinámicos (precios desde
 * saas_plans, KB, Libro) se cablean en F1/F2.
 */
final class LandingController
{
    /** El host del panel no muestra la landing: va al SPA de administración. */
    public function home(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        if (str_starts_with($request->getHost(), 'panel.')) {
            return redirect('/admin/');
        }

        return view('public.inicio', ['plans' => $this->activePlans()]);
    }

    public function pricing(): View
    {
        return view('public.precios', ['plans' => $this->activePlans()]);
    }

    /** Planes SaaS activos para la sección de precios; vacío → la vista usa el diseño estático. */
    private function activePlans(): Collection
    {
        return SaasPlan::query()
            ->where('status', 'active')
            ->orderBy('price_minor')
            ->get();
    }

    public function videos(): View
    {
        return $this->soon('Videos');
    }

    public function blog(): View
    {
        return $this->soon('Blog');
    }

    public function ayuda(): View
    {
        return $this->soon('Centro de ayuda');
    }

    public function registro(): View
    {
        return $this->soon('Crear cuenta');
    }

    public function libro(): View
    {
        return $this->soon('Libro de Reclamaciones');
    }

    private function soon(string $title): View
    {
        return view('public.placeholder', ['pageTitle' => $title]);
    }
}
