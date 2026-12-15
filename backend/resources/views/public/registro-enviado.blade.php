@extends('public.layout')

@section('title', 'Revisa tu correo — NubeConecta')

@section('content')
<section class="w-full py-[72px]">
    <div class="max-w-[640px] mx-auto px-margin-mobile md:px-margin text-center flex flex-col items-center gap-4">
        <div class="w-16 h-16 rounded-full bg-tertiary-fixed text-tertiary-container flex items-center justify-center"><span class="material-symbols-outlined text-[32px]">mark_email_read</span></div>
        <h1 class="font-headline-lg text-headline-lg text-on-secondary-fixed font-bold tracking-tight">Revisa tu correo para confirmar tu cuenta</h1>
        <p class="font-body-lg text-body-lg text-secondary leading-relaxed">
            Te enviamos un enlace a <strong class="text-on-surface">{{ $email }}</strong>. Ábrelo para confirmar tu cuenta y empezar tu prueba de 14 días. Si no lo ves, revisa la carpeta de correo no deseado.
        </p>
        <a class="h-12 px-7 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-colors mt-2" href="{{ route('landing.home') }}">Volver al inicio</a>
    </div>
</section>
@endsection
