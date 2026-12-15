@extends('public.layout')

@section('title', ($ok ? 'Cuenta confirmada' : 'No pudimos confirmar tu correo').' — NubeConecta')

@section('content')
<section class="w-full py-[72px]">
    <div class="max-w-[640px] mx-auto px-margin-mobile md:px-margin text-center flex flex-col items-center gap-4">
        @if($ok)
        <div class="w-16 h-16 rounded-full bg-tertiary-fixed text-tertiary-container flex items-center justify-center"><span class="material-symbols-outlined text-[32px]">check_circle</span></div>
        <h1 class="font-headline-lg text-headline-lg text-on-secondary-fixed font-bold tracking-tight">¡Cuenta confirmada!</h1>
        <p class="font-body-lg text-body-lg text-secondary leading-relaxed">
            Estamos preparando tu espacio{{ !empty($subdomain) ? ' ('.$subdomain.'.nubeconecta.com)' : '' }}. En unos minutos recibirás un correo para crear tu contraseña y entrar a tu panel.
        </p>
        <a class="h-12 px-7 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-colors mt-2" href="{{ $panelUrl }}">Entrar al panel</a>
        @else
        <div class="w-16 h-16 rounded-full bg-error-container text-error flex items-center justify-center"><span class="material-symbols-outlined text-[32px]">error</span></div>
        <h1 class="font-headline-lg text-headline-lg text-on-secondary-fixed font-bold tracking-tight">No pudimos confirmar tu correo</h1>
        <p class="font-body-lg text-body-lg text-secondary leading-relaxed">{{ $message }} Si el enlace venció, vuelve a crear tu cuenta y te enviaremos uno nuevo.</p>
        <a class="h-12 px-7 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-colors mt-2" href="{{ route('landing.registro') }}">Crear mi cuenta</a>
        @endif
    </div>
</section>
@endsection
