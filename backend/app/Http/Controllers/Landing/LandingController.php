<?php

declare(strict_types=1);

namespace App\Http\Controllers\Landing;

use Illuminate\Http\Request;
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

        return view('public.inicio');
    }

    public function pricing(): View
    {
        return $this->soon('Precios');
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
