@extends('public.layout')

@section('title', 'Constancia de tu registro — Libro de Reclamaciones')

@php $isClaim = $complaint->complaint_type === 'claim'; @endphp

@section('content')
<section class="w-full py-[72px]">
    <div class="max-w-[640px] mx-auto px-margin-mobile md:px-margin flex flex-col items-center gap-4 text-center">
        <div class="w-16 h-16 rounded-full bg-tertiary-fixed text-tertiary-container flex items-center justify-center"><span class="material-symbols-outlined text-[32px]">task_alt</span></div>
        <h1 class="font-headline-lg text-headline-lg text-on-secondary-fixed font-bold tracking-tight">Recibimos tu {{ $isClaim ? 'reclamo' : 'queja' }}</h1>
        <p class="font-body-lg text-body-lg text-secondary leading-relaxed">
            Guarda tu número de constancia. Te responderemos al correo que registraste dentro del plazo legal.
        </p>

        <div class="w-full p-5 rounded-2xl bg-surface-container-low shadow-sm text-left flex flex-col gap-3">
            <div class="flex items-center justify-between gap-4">
                <span class="font-body-sm text-body-sm text-on-surface-variant">Número de constancia</span>
                <span class="font-code-md text-code-md font-bold text-on-surface">{{ $complaint->code }}</span>
            </div>
            <div class="flex items-center justify-between gap-4">
                <span class="font-body-sm text-body-sm text-on-surface-variant">Fecha de registro</span>
                <span class="font-body-md text-body-md text-on-surface">{{ optional($complaint->received_at)->format('d/m/Y H:i') }}</span>
            </div>
            <div class="flex items-center justify-between gap-4">
                <span class="font-body-sm text-body-sm text-on-surface-variant">Plazo de respuesta</span>
                <span class="font-body-md text-body-md text-on-surface">{{ optional($complaint->due_at)->format('d/m/Y') }}</span>
            </div>
            @if($provider['legal_name'])
            <div class="flex items-center justify-between gap-4 pt-2 border-t border-outline-variant">
                <span class="font-body-sm text-body-sm text-on-surface-variant">Proveedor</span>
                <span class="font-body-md text-body-md text-on-surface text-right">{{ $provider['legal_name'] }}@if($provider['tax_id']) · RUC {{ $provider['tax_id'] }}@endif</span>
            </div>
            @endif
        </div>

        <p class="font-body-sm text-body-sm text-on-surface-variant">
            Enviamos una copia de esta constancia a tu correo. Si no la ves, revisa la carpeta de correo no deseado.
        </p>

        <div class="flex flex-wrap items-center justify-center gap-3 mt-2">
            <button onclick="window.print()" class="h-12 px-6 rounded-lg bg-surface-container-high hover:bg-surface-container-highest text-on-surface font-body-md text-body-md font-semibold inline-flex items-center gap-2 transition-colors">
                <span class="material-symbols-outlined text-[20px]">print</span> Imprimir constancia
            </button>
            <a class="h-12 px-7 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-colors" href="{{ route('landing.home') }}">Volver al inicio</a>
        </div>
    </div>
</section>
@endsection
