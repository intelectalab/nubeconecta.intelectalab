@extends('public.layout')

@section('title', 'Solicitud de datos personales — NubeConecta')
@section('meta_description', 'Presenta en línea tu solicitud de acceso, rectificación, cancelación u oposición sobre tus datos personales (Ley N.° 29733). Recibirás una constancia con tu código de seguimiento.')

@php
    $input = 'w-full h-11 px-3 rounded-lg bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md transition-all shadow-sm';
    $area = 'w-full px-3 py-2.5 rounded-lg bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md transition-all shadow-sm';
    $label = 'block font-body-sm text-body-sm font-semibold text-on-surface mb-1';
    $errLine = fn ($f) => $errors->first($f) ? '<p class="mt-1 text-error font-body-sm text-body-sm">'.e($errors->first($f)).'</p>' : '';
    $docTypes = ['dni' => 'DNI', 'ce' => 'Carné de extranjería', 'passport' => 'Pasaporte', 'ruc' => 'RUC'];
    $types = [
        'access' => ['Acceso', 'Quiero saber qué datos suyos tienen y cómo los usan'],
        'rectification' => ['Rectificación', 'Quiero corregir datos inexactos o incompletos'],
        'cancellation' => ['Cancelación', 'Quiero que supriman mis datos'],
        'opposition' => ['Oposición', 'No quiero que usen mis datos para un fin determinado'],
    ];
@endphp

@section('content')
<section class="w-full max-w-[860px] mx-auto px-margin-mobile md:px-margin py-12">
    <div class="flex items-center gap-3 mb-2">
        <span class="material-symbols-outlined text-[32px] text-primary-container">shield_person</span>
        <h1 class="font-headline-lg text-headline-lg text-on-secondary-fixed font-extrabold tracking-tight">Solicitud de datos personales</h1>
    </div>
    <p class="font-body-md text-body-md text-on-surface-variant leading-relaxed mb-4">
        Ejerce tus derechos de acceso, rectificación, cancelación y oposición (ARCO) conforme a la Ley N.° 29733.
        @if($provider['legal_name'])
            Responsable del tratamiento: <strong class="text-on-surface">{{ $provider['legal_name'] }}</strong>@if($provider['tax_id']), RUC {{ $provider['tax_id'] }}@endif, marca {{ $provider['brand_name'] }}.
        @else
            Responsable del tratamiento: marca {{ $provider['brand_name'] }}.
        @endif
        Verificaremos tu identidad y te responderemos dentro de los {{ $responseDays }} días hábiles de ley. También puedes escribirnos a {{ $contactEmail }}.
    </p>

    @if($errors->any())
    <div class="mb-6 p-4 rounded-xl bg-error-container text-error font-body-sm text-body-sm" role="alert">
        Revisa los datos marcados: hay algo que corregir antes de enviar.
    </div>
    @endif

    <form method="POST" action="{{ route('landing.datos.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        {{-- Campo trampa anti-bots: oculto para personas. --}}
        <div class="hidden" aria-hidden="true">
            <label>No llenar<input type="text" name="website" tabindex="-1" autocomplete="off" value="{{ old('website') }}"></label>
        </div>

        <fieldset>
            <legend class="{{ $label }}">¿Qué deseas solicitar?</legend>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($types as $value => $t)
                <label class="flex items-start gap-3 p-3 rounded-xl bg-surface-container-low cursor-pointer has-[:checked]:ring-2 has-[:checked]:ring-primary-container">
                    <input class="mt-1 w-4 h-4 accent-primary-container" type="radio" name="request_type" value="{{ $value }}" @checked(old('request_type', 'access') === $value)>
                    <span><span class="block font-body-md text-body-md font-semibold text-on-surface">{{ $t[0] }}</span><span class="block font-body-sm text-body-sm text-on-surface-variant">{{ $t[1] }}</span></span>
                </label>
                @endforeach
            </div>
            {!! $errLine('request_type') !!}
        </fieldset>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $label }}" for="requester_name">Nombre completo</label>
                <input class="{{ $input }}" id="requester_name" name="requester_name" type="text" required minlength="2" maxlength="255" autocomplete="name" value="{{ old('requester_name') }}">
                {!! $errLine('requester_name') !!}
            </div>
            <div>
                <label class="{{ $label }}" for="requester_email">Correo electrónico</label>
                <input class="{{ $input }}" id="requester_email" name="requester_email" type="email" required maxlength="255" autocomplete="email" value="{{ old('requester_email') }}">
                {!! $errLine('requester_email') !!}
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $label }}" for="requester_document_type">Tipo de documento</label>
                <select class="{{ $input }} cursor-pointer" id="requester_document_type" name="requester_document_type" required>
                    @foreach($docTypes as $value => $text)
                    <option value="{{ $value }}" @selected(old('requester_document_type', 'dni') === $value)>{{ $text }}</option>
                    @endforeach
                </select>
                {!! $errLine('requester_document_type') !!}
            </div>
            <div>
                <label class="{{ $label }}" for="requester_document_number">Número de documento</label>
                <input class="{{ $input }}" id="requester_document_number" name="requester_document_number" type="text" required maxlength="40" value="{{ old('requester_document_number') }}">
                {!! $errLine('requester_document_number') !!}
            </div>
        </div>

        <div>
            <label class="{{ $label }}" for="detail">Detalle de tu solicitud</label>
            <textarea class="{{ $area }}" id="detail" name="detail" rows="5" required maxlength="5000" placeholder="Cuéntanos qué datos te interesan y qué pides que hagamos.">{{ old('detail') }}</textarea>
            {!! $errLine('detail') !!}
        </div>

        <p class="font-body-sm text-body-sm text-on-surface-variant">
            Usaremos estos datos solo para verificar tu identidad y atender tu solicitud, conforme a la Ley N.° 29733.
        </p>

        <button class="w-full sm:w-auto h-12 px-7 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-headline-sm text-[16px] font-semibold inline-flex items-center justify-center gap-2 shadow-lg transition-all active:scale-[0.995]" type="submit">
            <span>Enviar y recibir constancia</span>
            <span class="material-symbols-outlined text-[20px]">send</span>
        </button>
    </form>
</section>
@endsection
