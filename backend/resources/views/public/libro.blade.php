@extends('public.layout')

@section('title', 'Libro de Reclamaciones — NubeConecta')
@section('meta_description', 'Registra tu reclamo o queja en el Libro de Reclamaciones virtual de NubeConecta. Recibirás una constancia con tu número de registro y te responderemos dentro del plazo legal.')

@php
    $input = 'w-full h-11 px-3 rounded-lg bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md transition-all shadow-sm';
    $area = 'w-full px-3 py-2.5 rounded-lg bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md transition-all shadow-sm';
    $label = 'block font-body-sm text-body-sm font-semibold text-on-surface mb-1';
    $err = fn ($f) => $errors->first($f);
    $errLine = fn ($f) => $errors->first($f) ? '<p class="mt-1 text-error font-body-sm text-body-sm">'.e($errors->first($f)).'</p>' : '';
    $docTypes = ['dni' => 'DNI', 'ce' => 'Carné de extranjería', 'passport' => 'Pasaporte', 'ruc' => 'RUC'];
@endphp

@section('content')
<section class="w-full max-w-[860px] mx-auto px-margin-mobile md:px-margin py-12">
    <div class="flex items-center gap-3 mb-2">
        <span class="material-symbols-outlined text-[32px] text-primary-container">menu_book</span>
        <h1 class="font-headline-lg text-headline-lg text-on-secondary-fixed font-extrabold tracking-tight">Libro de Reclamaciones</h1>
    </div>
    <p class="font-body-md text-body-md text-on-surface-variant leading-relaxed mb-4">
        Conforme al Código de Protección y Defensa del Consumidor (Ley N.° 29571).
        @if($provider['legal_name'])
            Proveedor: <strong class="text-on-surface">{{ $provider['legal_name'] }}</strong>@if($provider['tax_id']), RUC {{ $provider['tax_id'] }}@endif, marca {{ $provider['brand_name'] }}.
        @else
            Proveedor: marca {{ $provider['brand_name'] }}.
        @endif
        Tu reclamo o queja recibe una constancia con número de registro y te responderemos dentro de los {{ $responseDays }} días hábiles de ley.
    </p>

    <dl class="mb-8 p-4 rounded-xl bg-surface-container-low font-body-sm text-body-sm text-on-surface-variant flex flex-col gap-1">
        <div><dt class="inline font-semibold text-on-surface">Reclamo:</dt> <dd class="inline">disconformidad relacionada con los productos o servicios.</dd></div>
        <div><dt class="inline font-semibold text-on-surface">Queja:</dt> <dd class="inline">disconformidad no relacionada con los productos o servicios, o malestar respecto a la atención.</dd></div>
    </dl>

    @if($errors->any())
    <div class="mb-6 p-4 rounded-xl bg-error-container text-error font-body-sm text-body-sm" role="alert">
        Revisa los datos marcados: hay algo que corregir antes de enviar.
    </div>
    @endif

    <form method="POST" action="{{ route('landing.libro.store') }}" class="flex flex-col gap-5" novalidate>
        @csrf
        {{-- Campo trampa anti-bots: oculto para personas. --}}
        <div class="hidden" aria-hidden="true">
            <label>No llenar<input type="text" name="website" tabindex="-1" autocomplete="off" value="{{ old('website') }}"></label>
        </div>

        {{-- Tipo --}}
        <fieldset>
            <legend class="{{ $label }}">¿Qué deseas registrar?</legend>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach(['claim' => ['Reclamo', 'Sobre un producto o servicio'], 'grievance' => ['Queja', 'Sobre la atención recibida']] as $value => $t)
                <label class="flex items-start gap-3 p-3 rounded-xl bg-surface-container-low cursor-pointer has-[:checked]:ring-2 has-[:checked]:ring-primary-container">
                    <input class="mt-1 w-4 h-4 accent-primary-container" type="radio" name="complaint_type" value="{{ $value }}" @checked(old('complaint_type', 'claim') === $value)>
                    <span><span class="block font-body-md text-body-md font-semibold text-on-surface">{{ $t[0] }}</span><span class="block font-body-sm text-body-sm text-on-surface-variant">{{ $t[1] }}</span></span>
                </label>
                @endforeach
            </div>
            {!! $errLine('complaint_type') !!}
        </fieldset>

        {{-- Consumidor --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $label }}" for="consumer_name">Nombre completo</label>
                <input class="{{ $input }}" id="consumer_name" name="consumer_name" type="text" required minlength="2" maxlength="255" autocomplete="name" value="{{ old('consumer_name') }}">
                {!! $errLine('consumer_name') !!}
            </div>
            <div>
                <label class="{{ $label }}" for="consumer_email">Correo electrónico</label>
                <input class="{{ $input }}" id="consumer_email" name="consumer_email" type="email" required maxlength="255" autocomplete="email" value="{{ old('consumer_email') }}">
                {!! $errLine('consumer_email') !!}
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label class="{{ $label }}" for="consumer_document_type">Tipo de documento</label>
                <select class="{{ $input }} cursor-pointer" id="consumer_document_type" name="consumer_document_type" required>
                    @foreach($docTypes as $value => $text)
                    <option value="{{ $value }}" @selected(old('consumer_document_type', 'dni') === $value)>{{ $text }}</option>
                    @endforeach
                </select>
                {!! $errLine('consumer_document_type') !!}
            </div>
            <div>
                <label class="{{ $label }}" for="consumer_document_number">Número de documento</label>
                <input class="{{ $input }}" id="consumer_document_number" name="consumer_document_number" type="text" required maxlength="40" value="{{ old('consumer_document_number') }}">
                {!! $errLine('consumer_document_number') !!}
            </div>
            <div>
                <label class="{{ $label }}" for="consumer_phone">Teléfono <span class="font-normal text-outline">(opcional)</span></label>
                <input class="{{ $input }}" id="consumer_phone" name="consumer_phone" type="tel" inputmode="tel" maxlength="50" autocomplete="tel" value="{{ old('consumer_phone') }}">
                {!! $errLine('consumer_phone') !!}
            </div>
        </div>

        <div>
            <label class="{{ $label }}" for="consumer_address">Dirección</label>
            <input class="{{ $input }}" id="consumer_address" name="consumer_address" type="text" required maxlength="1000" autocomplete="street-address" value="{{ old('consumer_address') }}">
            {!! $errLine('consumer_address') !!}
        </div>

        {{-- Menor de edad --}}
        <div class="p-4 rounded-xl bg-surface-container-low flex flex-col gap-3">
            <label class="flex items-center gap-3 cursor-pointer">
                <input class="w-4 h-4 rounded accent-primary-container" id="is_minor" name="is_minor" type="checkbox" value="1" @checked(old('is_minor')) data-toggle="guardian_wrap">
                <span class="font-body-sm text-body-sm text-on-surface">El consumidor es menor de edad</span>
            </label>
            <div id="guardian_wrap" class="{{ old('is_minor') ? '' : 'hidden' }}">
                <label class="{{ $label }}" for="guardian_name">Nombre del padre, madre o apoderado</label>
                <input class="{{ $input }}" id="guardian_name" name="guardian_name" type="text" maxlength="255" value="{{ old('guardian_name') }}">
                {!! $errLine('guardian_name') !!}
            </div>
        </div>

        {{-- Servicio y monto --}}
        <div>
            <label class="{{ $label }}" for="service_description">Servicio o producto contratado</label>
            <input class="{{ $input }}" id="service_description" name="service_description" type="text" required maxlength="1000" placeholder="Ej. Plan de hosting, dominio, suscripción…" value="{{ old('service_description') }}">
            {!! $errLine('service_description') !!}
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
                <label class="{{ $label }}" for="amount">Monto reclamado <span class="font-normal text-outline">(opcional)</span></label>
                <input class="{{ $input }}" id="amount" name="amount" type="number" step="0.01" min="0" inputmode="decimal" placeholder="0.00" value="{{ old('amount') }}">
                {!! $errLine('amount') !!}
            </div>
            <div>
                <label class="{{ $label }}" for="currency">Moneda</label>
                <select class="{{ $input }} cursor-pointer" id="currency" name="currency">
                    <option value="" @selected(old('currency', '') === '')>—</option>
                    <option value="PEN" @selected(old('currency') === 'PEN')>Soles (S/)</option>
                    <option value="USD" @selected(old('currency') === 'USD')>Dólares (US$)</option>
                </select>
                {!! $errLine('currency') !!}
            </div>
        </div>

        {{-- Detalle y pedido --}}
        <div>
            <label class="{{ $label }}" for="detail">Detalle del {{ old('complaint_type') === 'grievance' ? 'reclamo o queja' : 'reclamo o queja' }}</label>
            <textarea class="{{ $area }}" id="detail" name="detail" rows="5" required maxlength="5000" placeholder="Cuéntanos qué pasó, con fechas y datos relevantes.">{{ old('detail') }}</textarea>
            {!! $errLine('detail') !!}
        </div>
        <div>
            <label class="{{ $label }}" for="consumer_request">¿Qué pides como solución?</label>
            <textarea class="{{ $area }}" id="consumer_request" name="consumer_request" rows="3" required maxlength="5000" placeholder="Describe el pedido concreto que esperas de nosotros.">{{ old('consumer_request') }}</textarea>
            {!! $errLine('consumer_request') !!}
        </div>

        <p class="font-body-sm text-body-sm text-on-surface-variant">
            Al enviar, tratamos tus datos personales solo para atender tu solicitud, conforme a la Ley N.° 29733. El reclamo o queja no impide acudir a otras vías de solución de controversias.
        </p>

        <button class="w-full sm:w-auto h-12 px-7 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-headline-sm text-[16px] font-semibold inline-flex items-center justify-center gap-2 shadow-lg transition-all active:scale-[0.995]" type="submit">
            <span>Enviar y recibir constancia</span>
            <span class="material-symbols-outlined text-[20px]">send</span>
        </button>
    </form>
</section>

<script>
    (function () {
        var chk = document.getElementById('is_minor');
        var wrap = document.getElementById('guardian_wrap');
        if (chk && wrap) chk.addEventListener('change', function () { wrap.classList.toggle('hidden', !chk.checked); });
    })();
</script>
@endsection
