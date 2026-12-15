@extends('public.layout')

@section('title', $pageTitle . ' — NubeConecta')

@section('content')
    <section class="w-full py-[96px]">
        <div class="max-w-[680px] mx-auto px-margin text-center flex flex-col items-center gap-space-md">
            <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-surface-container text-primary font-eyebrow text-eyebrow font-semibold">
                <span class="w-2 h-2 rounded-full bg-primary-container animate-pulse-dot"></span>
                En construcción
            </div>
            <h1 class="font-display text-headline-lg text-on-secondary-fixed font-extrabold tracking-tight">{{ $pageTitle }}</h1>
            <p class="font-body-lg text-body-lg text-secondary leading-relaxed">
                Esta sección se está migrando fuera de WordPress a la nueva web de NubeConecta. Vuelve pronto.
            </p>
            <a class="h-12 px-7 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-colors mt-2" href="{{ route('landing.home') }}">Volver al inicio</a>
        </div>
    </section>
@endsection
