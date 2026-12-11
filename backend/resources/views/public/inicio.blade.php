@extends('public.layout')

@section('title', 'NubeConecta — Vende hosting, dominios y cloud con tu marca')

@section('content')
    {{-- 1. HERO --}}
    <section class="w-full bg-gradient-to-b from-surface-container-lowest via-surface-container-lowest to-surface-container-low py-[96px] relative overflow-hidden">
        <div class="max-w-[1200px] mx-auto px-margin">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-space-xl items-center">
                <div class="lg:col-span-6 flex flex-col items-start gap-space-md">
                    <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-surface-container text-primary font-eyebrow text-eyebrow font-semibold">
                        <span class="w-2 h-2 rounded-full bg-primary-container animate-pulse-dot"></span>
                        Plataforma white label para proveedores de hosting
                    </div>
                    <h1 class="font-display text-[52px] xl:text-[64px] leading-[1.08] font-extrabold tracking-[-0.02em] text-on-secondary-fixed">
                        Vende hosting, dominios y cloud con tu propia marca.
                    </h1>
                    <p class="font-body-lg text-body-lg text-secondary leading-relaxed max-w-[540px]">
                        NubeConecta reúne tu catálogo, la facturación electrónica SUNAT, la cobranza automática, el portal de tus clientes y el soporte en un solo sistema. Tú pones la marca; nosotros, el software.
                    </p>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-on-secondary-fixed font-body-md text-body-md font-medium pt-2">
                        @foreach (['Factura y boleta SUNAT', 'Precios en soles y dólares', 'Lista en un día'] as $feat)
                            <div class="flex items-center gap-2">
                                <span class="material-symbols-outlined text-[20px] text-tertiary-container" style="font-variation-settings: 'FILL' 1;">check_circle</span>
                                <span>{{ $feat }}</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex flex-wrap items-center gap-4 pt-4">
                        <a class="h-12 px-7 rounded-[10px] bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-all duration-150 shadow-[0_4px_14px_rgba(36,80,240,0.28)] active:scale-[0.99]" href="{{ route('landing.registro') }}">
                            Empieza gratis
                        </a>
                        <a class="h-12 px-6 rounded-[10px] bg-surface-container-lowest hover:bg-surface-container-low text-on-secondary-fixed font-body-md text-body-md font-semibold inline-flex items-center justify-center gap-2 transition-all duration-150 shadow-sm active:scale-[0.99]" href="#demo-video">
                            <span class="material-symbols-outlined text-primary-container text-[20px]" style="font-variation-settings: 'FILL' 1;">play_circle</span>
                            <span>Ver demo en video</span>
                        </a>
                    </div>
                    <p class="font-body-sm text-body-sm text-on-surface-variant flex items-center gap-2 pt-1">
                        <span class="material-symbols-outlined text-[16px] text-secondary">verified_user</span>
                        <span>14 días de prueba · Sin tarjeta · Soporte en español desde Lima</span>
                    </p>
                </div>

                {{-- Columna derecha: mockup del panel (simplificado en F0; mockup completo en F1) --}}
                <div class="lg:col-span-6 relative">
                    <div class="rounded-xl bg-surface-container-lowest border border-outline-variant shadow-[0_20px_35px_-8px_rgba(11,26,58,0.12)] overflow-hidden">
                        <div class="h-11 bg-surface-container-low border-b border-outline-variant flex items-center gap-2 px-4">
                            <span class="w-2.5 h-2.5 rounded-full bg-[#FF5F56]"></span>
                            <span class="w-2.5 h-2.5 rounded-full bg-[#FFBD2E]"></span>
                            <span class="w-2.5 h-2.5 rounded-full bg-[#27C93F]"></span>
                            <span class="ml-4 font-code-sm text-code-sm text-on-surface-variant">https://clientes.tuagencia.pe</span>
                        </div>
                        <div class="p-6 grid grid-cols-2 gap-4">
                            <div class="rounded-lg bg-surface-container-low p-4">
                                <div class="font-eyebrow text-eyebrow uppercase text-on-surface-variant">Ingresos del mes</div>
                                <div class="font-display text-[28px] font-bold text-on-secondary-fixed mt-1">S/ 42,180</div>
                                <div class="inline-flex items-center gap-1 mt-2 px-2 py-0.5 rounded bg-tertiary-container/15 text-tertiary-container font-code-sm text-code-sm">+12.4%</div>
                            </div>
                            <div class="rounded-lg bg-surface-container-low p-4">
                                <div class="font-eyebrow text-eyebrow uppercase text-on-surface-variant">Uptime red</div>
                                <div class="font-display text-[28px] font-bold text-on-secondary-fixed mt-1">99.98%</div>
                                <div class="inline-flex items-center gap-1 mt-2 font-code-sm text-code-sm text-tertiary-container"><span class="w-1.5 h-1.5 rounded-full bg-tertiary-container animate-pulse-dot"></span>Operativo</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- F1: pendientes de portar — tira de audiencia, demo, qué vender, 6 features,
         personalización de marca, números, cumplimiento, comparación, testimonios,
         precios (saas_plans), FAQ, blog, CTA final. --}}
@endsection
