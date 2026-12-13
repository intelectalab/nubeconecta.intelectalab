@extends('public.layout')

@section('title', 'Crea tu cuenta — NubeConecta')
@section('meta_description', 'Prueba NubeConecta 14 días gratis, sin tarjeta. Crea tu cuenta y configura tu plataforma en minutos.')

@php
    $input = 'w-full h-11 px-3 rounded-lg bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md transition-all shadow-sm';
    $label = 'block font-body-sm text-body-sm font-semibold text-on-surface mb-1';
    $ranges = [
        'lt_100' => 'Menos de 100 clientes',
        'from_100_to_500' => 'De 100 a 500 clientes',
        'from_500_to_2000' => 'De 500 a 2,000 clientes',
        'gt_2000' => 'Más de 2,000 clientes',
    ];
    $countries = ['PE' => 'Perú', 'CO' => 'Colombia', 'CL' => 'Chile', 'MX' => 'México', 'EC' => 'Ecuador', 'AR' => 'Argentina', 'BO' => 'Bolivia', 'ES' => 'España', 'US' => 'Estados Unidos'];
    $currentPlan = old('saas_plan_id', $selectedPlan);
    $err = fn ($f) => $errors->first($f);
@endphp

@section('content')
<section class="w-full max-w-[1280px] mx-auto px-margin-mobile md:px-margin py-12">
    <div class="grid grid-cols-1 lg:grid-cols-12 rounded-3xl overflow-hidden shadow-2xl bg-surface-container-lowest">

        {{-- Formulario --}}
        <div class="lg:col-span-7 p-6 sm:p-8 lg:p-10">
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-secondary-container text-on-secondary-fixed font-code-sm text-code-sm mb-6">
                <span class="inline-block w-2 h-2 rounded-full bg-tertiary-container animate-pulse-dot"></span>
                <span>Prueba de 14 días · Sin tarjeta de crédito</span>
            </div>
            <h1 class="font-headline-lg text-headline-lg text-on-surface mb-2 tracking-tight">Crea tu cuenta de NubeConecta</h1>
            <p class="font-body-md text-body-md text-on-surface-variant max-w-xl mb-8">
                Cuéntanos de tu negocio y te preparamos tu propio espacio para vender y administrar hosting, dominios y servicios con tu marca.
            </p>

            @if($errors->any())
            <div class="mb-6 p-4 rounded-xl bg-error-container text-error font-body-sm text-body-sm" role="alert">
                Revisa los datos marcados: hay algo que corregir antes de continuar.
            </div>
            @endif

            <form method="POST" action="{{ route('landing.registro.store') }}" class="flex flex-col gap-4" novalidate>
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="contact_name">Tu nombre y apellidos</label>
                        <input class="{{ $input }}" id="contact_name" name="contact_name" type="text" required maxlength="160" autocomplete="name" autofocus placeholder="Ej. Alejandro Morales" value="{{ old('contact_name') }}" @if($err('contact_name')) aria-invalid="true" aria-describedby="contact_name-err" @endif>
                        @if($err('contact_name'))<p id="contact_name-err" class="mt-1 text-error font-body-sm text-body-sm">{{ $err('contact_name') }}</p>@endif
                    </div>
                    <div>
                        <label class="{{ $label }}" for="contact_email">Correo de trabajo</label>
                        <input class="{{ $input }}" id="contact_email" name="contact_email" type="email" required maxlength="190" autocomplete="email" placeholder="tu@tuempresa.com" value="{{ old('contact_email', request('contact_email')) }}">
                        @if($err('contact_email'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('contact_email') }}</p>@endif
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="contact_phone">Celular o WhatsApp</label>
                        <input class="{{ $input }}" id="contact_phone" name="contact_phone" type="tel" inputmode="tel" required maxlength="40" autocomplete="tel" placeholder="+51 987 654 321" value="{{ old('contact_phone') }}" @if($err('contact_phone')) aria-invalid="true" aria-describedby="contact_phone-err" @endif>
                        @if($err('contact_phone'))<p id="contact_phone-err" class="mt-1 text-error font-body-sm text-body-sm">{{ $err('contact_phone') }}</p>@endif
                    </div>
                    <div>
                        <label class="{{ $label }}" for="company_name">Nombre de tu empresa o agencia</label>
                        <input class="{{ $input }}" id="company_name" name="company_name" type="text" required maxlength="160" autocomplete="organization" placeholder="Ej. Andes Cloud" value="{{ old('company_name') }}">
                        @if($err('company_name'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('company_name') }}</p>@endif
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="customer_count_range">¿Cuántos clientes tienes hoy?</label>
                        <select class="{{ $input }} cursor-pointer" id="customer_count_range" name="customer_count_range" required>
                            @foreach($ranges as $value => $text)
                            <option value="{{ $value }}" @selected(old('customer_count_range', 'lt_100') === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                        @if($err('customer_count_range'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('customer_count_range') }}</p>@endif
                    </div>
                    <div>
                        <label class="{{ $label }}" for="country">País</label>
                        <select class="{{ $input }} cursor-pointer" id="country" name="country" required>
                            @foreach($countries as $code => $text)
                            <option value="{{ $code }}" @selected(old('country', 'PE') === $code)>{{ $text }}</option>
                            @endforeach
                        </select>
                        @if($err('country'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('country') }}</p>@endif
                    </div>
                </div>

                <div>
                    <label class="{{ $label }}" for="tax_id">RUC o documento fiscal <span class="font-normal text-outline">(opcional)</span></label>
                    <input class="{{ $input }}" id="tax_id" name="tax_id" type="text" maxlength="20" placeholder="Ej. 20123456789" value="{{ old('tax_id') }}">
                    @if($err('tax_id'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('tax_id') }}</p>@endif
                </div>

                {{-- Subdominio --}}
                <div class="p-4 rounded-xl bg-surface-container-low">
                    <div class="flex items-center justify-between mb-1 gap-2">
                        <label class="font-body-sm text-body-sm font-bold text-on-surface" for="subdomain">Dirección de tu espacio</label>
                        <span id="subdomain-status" class="inline-flex items-center gap-1 font-code-sm text-code-sm" aria-live="polite"></span>
                    </div>
                    <p class="font-body-sm text-body-sm text-on-surface-variant mb-2">Elige el nombre con el que entrarás a tu panel. Podrás usar tu propio dominio más adelante.</p>
                    <div class="flex items-stretch rounded-lg bg-surface-container-lowest shadow-sm overflow-hidden focus-within:ring-2 focus-within:ring-primary-container">
                        <input class="w-full h-11 px-3 text-on-surface font-code-md text-code-md lowercase focus:outline-none" id="subdomain" name="subdomain" type="text" required minlength="3" maxlength="30" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="tuempresa" value="{{ old('subdomain') }}">
                        <span class="px-3 flex items-center bg-surface-container-high text-on-surface-variant font-code-sm text-code-sm font-semibold select-none">.nubeconecta.com</span>
                    </div>
                    @if($err('subdomain'))<p class="mt-2 text-error font-body-sm text-body-sm">{{ $err('subdomain') }}</p>@endif
                </div>

                {{-- Plan y ciclo --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="saas_plan_id">Plan</label>
                        <select class="{{ $input }} cursor-pointer" id="saas_plan_id" name="saas_plan_id">
                            <option value="">Lo elijo después</option>
                            @foreach($plans as $plan)
                            <option value="{{ $plan->id }}" @selected($currentPlan === $plan->id)>{{ $plan->name }} — {{ $plan->currency === 'USD' ? 'US$' : 'S/' }} {{ number_format($plan->price_minor / 100, 0) }} al mes</option>
                            @endforeach
                        </select>
                        @if($err('saas_plan_id'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('saas_plan_id') }}</p>@endif
                    </div>
                    <div>
                        <label class="{{ $label }}" for="billing_cycle">¿Cómo prefieres pagar?</label>
                        <select class="{{ $input }} cursor-pointer" id="billing_cycle" name="billing_cycle" required>
                            <option value="monthly" @selected(old('billing_cycle', 'monthly') === 'monthly')>Mes a mes</option>
                            <option value="annual" @selected(old('billing_cycle') === 'annual')>Una vez al año</option>
                        </select>
                        @if($err('billing_cycle'))<p class="mt-1 text-error font-body-sm text-body-sm">{{ $err('billing_cycle') }}</p>@endif
                    </div>
                </div>
                <p class="font-body-sm text-body-sm text-on-surface-variant -mt-2">No te cobramos nada ahora: tienes 14 días de prueba y al terminar tú decides qué plan activar.</p>

                <div class="flex items-start gap-3">
                    <input class="mt-1 w-4 h-4 rounded accent-primary-container cursor-pointer" id="accept_terms" name="accept_terms" type="checkbox" value="1" @checked(old('accept_terms'))>
                    <label class="font-body-sm text-body-sm text-on-surface-variant leading-relaxed" for="accept_terms">Acepto los términos del servicio y la política de privacidad de NubeConecta.</label>
                </div>
                @if($err('accept_terms'))<p class="-mt-2 text-error font-body-sm text-body-sm">{{ $err('accept_terms') }}</p>@endif

                <button class="w-full h-12 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-headline-sm text-[16px] font-semibold flex items-center justify-center gap-2 shadow-lg transition-all active:scale-[0.995]" type="submit">
                    <span>Empezar mi prueba gratis de 14 días</span>
                    <span class="material-symbols-outlined text-[20px]">arrow_forward</span>
                </button>
                <p class="text-center text-on-surface-variant font-body-sm text-body-sm">
                    Te enviaremos un correo para confirmar tu cuenta. ¿Ya tienes una? <a class="font-semibold text-primary-container hover:underline" href="/admin/">Entra a tu panel</a>.
                </p>
            </form>
        </div>

        {{-- Panel de valor --}}
        <div class="lg:col-span-5 p-6 sm:p-8 lg:p-10 bg-on-secondary-fixed text-on-primary relative overflow-hidden flex flex-col gap-6">
            <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-primary-container/20 blur-3xl pointer-events-none"></div>
            <div class="absolute bottom-10 left-10 w-80 h-80 rounded-full bg-tertiary-container/20 blur-3xl pointer-events-none"></div>
            <div class="relative z-10">
                <span class="font-eyebrow text-eyebrow text-tertiary-fixed uppercase tracking-wider block mb-1">Todo en un solo lugar</span>
                <h2 class="font-headline-md text-headline-md text-on-primary font-bold tracking-tight leading-snug">Tu plataforma lista para vender y cobrar en soles</h2>
            </div>
            <div class="relative z-10 flex flex-col gap-3">
                @foreach([
                    ['branding_watermark', 'Portal con tu marca', 'Tus clientes ven tu logo, tus colores y tu propio dominio.'],
                    ['receipt_long', 'Facturación y cobranza', 'Facturas electrónicas, recordatorios de pago y cobro con Mercado Pago.'],
                    ['support_agent', 'Soporte a tus clientes', 'Tickets, centro de ayuda y avisos automáticos en un solo panel.'],
                    ['speed', 'Listo en minutos', 'Confirmas tu correo y tu espacio se prepara solo.'],
                ] as [$icon, $title, $text])
                <div class="p-3.5 rounded-xl bg-inverse-surface/60 flex items-start gap-3">
                    <div class="w-9 h-9 rounded-lg bg-primary-container/30 flex items-center justify-center shrink-0 text-primary-fixed"><span class="material-symbols-outlined text-[20px]">{{ $icon }}</span></div>
                    <div>
                        <h3 class="font-body-md text-body-md font-bold text-on-primary leading-snug">{{ $title }}</h3>
                        <p class="font-body-sm text-body-sm text-surface-container-highest mt-0.5">{{ $text }}</p>
                    </div>
                </div>
                @endforeach
            </div>
            <p class="relative z-10 font-body-sm text-body-sm text-surface-container-highest flex items-center gap-2"><span class="material-symbols-outlined text-[18px] text-tertiary-fixed">lock</span> Tus datos viajan cifrados. Sin cobros sorpresa.</p>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function () {
    var input = document.getElementById('subdomain');
    var status = document.getElementById('subdomain-status');
    if (!input || !status) return;
    var form = input.form;
    var timer = null;
    var available = null; // null = sin verificar, true/false = resultado
    var messages = {
        invalid_format: 'Usa de 3 a 30 letras, números o guiones',
        reserved: 'Ese nombre no está disponible',
        taken: 'Ya está en uso'
    };
    function show(ok, text) {
        status.className = 'inline-flex items-center gap-1 font-code-sm text-code-sm font-semibold ' + (ok ? 'text-tertiary-container' : 'text-error');
        status.textContent = text;
        input.setAttribute('aria-invalid', ok ? 'false' : 'true');
    }
    input.addEventListener('input', function () {
        input.value = input.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
        status.textContent = '';
        available = null;
        clearTimeout(timer);
        if (input.value.length < 3) return;
        timer = setTimeout(function () {
            fetch(@json(route('landing.registro.subdominio')) + '?valor=' + encodeURIComponent(input.value), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    available = d.available;
                    show(d.available, d.available ? 'Disponible' : (messages[d.reason] || 'No disponible'));
                })
                .catch(function () {});
        }, 350);
    });
    // No dejar enviar si ya sabemos que el subdominio no está disponible.
    if (form) {
        form.addEventListener('submit', function (e) {
            if (available === false) {
                e.preventDefault();
                show(false, 'Elige otra dirección disponible');
                input.focus();
            }
        });
    }
})();
</script>
@endpush
