@extends('public.layout')

@section('title', 'Precios y planes — NubeConecta')

@section('content')
@php
    $apUrl = config('hub.commercial.alojamientoplus_url') ?: 'https://alojamientoplus.com';
    // Comparativa: cada fila = [etiqueta, Inicio, Crecimiento, Pro, Empresa]. 'Y' = incluido, '-' = no incluido, otro texto = valor.
    $comparison = [
        '1. Clientes y marcas' => [
            ['Clientes activos incluidos', '100', '500', '2,000', 'A medida'],
            ['Marcas comerciales con portal y dominio propio', '1', '3', 'Ilimitadas', 'Ilimitadas'],
            ['Usuarios de panel con permisos por rol', '2', '5', '15', 'Ilimitados'],
            ['Multi-empresa con 1 solo RUC', '-', 'Sí', 'Sí', 'Sí'],
        ],
        '2. Facturación y cobranza SUNAT' => [
            ['Factura, boleta, notas de crédito/débito electrónicas', 'Ilimitadas', 'Ilimitadas', 'Ilimitadas', 'Ilimitadas (OSE dedicado)'],
            ['Envíos y validación directa SUNAT en tiempo real', 'Y', 'Y', 'Y', 'Y'],
            ['Recordatorios automáticos pre-vencimiento por correo y WhatsApp', 'Y', 'Y', 'Y', 'Y'],
            ['Suspensión y reactivación automática en cPanel/WHM', '-', 'Y', 'Y', 'Y'],
            ['Cobro en Soles (S/) y Dólares (US$) simultáneo', 'Y', 'Y', 'Y', 'Y'],
            ['Pasarelas: Niubiz, Izipay, Culqi, Mercado Pago, PayPal y voucher', 'Y', 'Y', 'Y', 'Y'],
        ],
        '3. Portal del cliente White Label' => [
            ['Dominio personalizado (ej: clientes.tumarca.pe)', 'Y', 'Y', 'Y', 'Y'],
            ['Logo, tipografía y colores propios', 'Y', 'Y', 'Y', 'Y'],
            ['Autogestión de contraseñas, DNS y acceso cPanel directo', 'Y', 'Y', 'Y', 'Y'],
            ['Historial tributario y descarga de XML/PDF SUNAT', 'Y', 'Y', 'Y', 'Y'],
            ['Libro de Reclamaciones virtual integrado', 'Y', 'Y', 'Y', 'Y'],
        ],
        '4. Soporte y SLA' => [
            ['Canal de tickets centralizado', 'Y', 'Y', 'Y', 'Y'],
            ['Tiempos de respuesta (SLA) parametrizables', 'Estándar', '4 horas', '1 hora', '15 min por contrato'],
            ['Base de conocimientos para clientes', 'Y', 'Y', 'Y', 'Y'],
            ['Notas internas privadas y asignación de agentes', '-', 'Y', 'Y', 'Y'],
        ],
        '5. Web y WordPress' => [
            ['Plugin WordPress con bloques dinámicos', '-', '17 bloques', '17 bloques', '17 bloques + SDK'],
            ['Tablas de precios auto-sincronizadas en tiempo real', '-', 'Y', 'Y', 'Y'],
            ['Buscador de dominios .pe, .com y contratación en 1 clic', '-', 'Y', 'Y', 'Y'],
            ['Plantillas de sitio web listas para revender', '-', '3 plantillas', '8 plantillas', 'Plantillas a medida'],
        ],
        '6. Asistente con Inteligencia Artificial' => [
            ['Widget de chat IA con catálogo de la agencia', '-', '500 msgs/mes', '2,500 msgs/mes', 'Ilimitado'],
            ['Cotización instantánea y recomendación de planes', '-', 'Y', 'Y', 'Y'],
            ['Transferencia fluida a operador humano', '-', 'Y', 'Y', 'Y'],
        ],
        '7. Integraciones y API' => [
            ['Integración directa cPanel, WHM, Plesk y Virtualmin', 'Y', 'Y', 'Y', 'Y'],
            ['Conexión a registradores (Punto.pe, ResellerClub, Openprovider)', 'Y', 'Y', 'Y', 'Y'],
            ['API REST documentada y webhooks en vivo', '-', '-', 'Completa', 'Completa dedicada'],
        ],
        '8. Seguridad y Normativa' => [
            ['Bóveda cifrada AES-256 para contraseñas de servidor', 'Y', 'Y', 'Y', 'Y'],
            ['Cumplimiento Ley 29733 (Protección de Datos Personales)', 'Y', 'Y', 'Y', 'Y'],
            ['Doble factor de autenticación (2FA) administradores y clientes', 'Y', 'Y', 'Y', 'Y'],
            ['Respaldos diarios automáticos de base de datos', 'Y', 'Y', 'Y', 'Y'],
        ],
        '9. Acompañamiento y Migración' => [
            ['Soporte en español vía chat y tickets desde Lima', 'Y', 'Y', 'Y', 'Y'],
            ['Capacitación inicial de inducción', 'Video', '1 sesión 1-a-1', '3 sesiones', 'Programa integral'],
            ['Migración asistida desde WHMCS, BoxBilling o Excel', 'Opcional', 'Opcional', 'Hasta 500 clientes', 'Llave en mano total'],
            ['Gerente de cuenta técnico dedicado', '-', '-', '-', 'Y'],
        ],
    ];
    $addons = [
        ['domain_add', 'Marca White Label extra', 'Añade otro portal con su propio dominio, colores e identidad bajo el mismo RUC y control unificado.', 'Añadir a mi plan'],
        ['move_up', 'Migración asistida', 'Exportamos e importamos tus clientes, productos y saldos desde WHMCS o Excel sin interrumpir cobros.', 'Solicitar análisis'],
        ['school', 'Capacitación a equipo', 'Sesión intensiva de 2 horas para tus ejecutivos con mejores prácticas operativas y de facturación SUNAT.', 'Agendar sesión'],
        ['person_add', 'Paquete de usuarios', 'Operadores adicionales con control granular para áreas especializadas de cobranza, soporte o ventas.', 'Añadir cupos'],
    ];
    $faqs = [
        ['¿Qué cuenta exactamente como cliente activo?', 'Solo aquellos clientes que tienen al menos un servicio contratado vigente o en periodo de cobro. Clientes archivados, contactos preliminares o cuentas inactivas no consumen cupo en tu plan contratado.'],
        ['¿Puedo cambiar de plan o cancelar en cualquier momento?', 'Sí, puedes subir de plan de forma instantánea abonando la diferencia prorrateada, o bajar de plan al siguiente ciclo de facturación. No existen penalidades ni contratos forzosos.'],
        ['¿Emiten factura electrónica por el servicio de NubeConecta?', 'Absolutamente. Emitimos Factura Electrónica con RUC peruano válida para deducir crédito fiscal y costos ante SUNAT. Si operas desde otro país de Latinoamérica, emitimos factura comercial internacional exenta.'],
        ['¿Puedo pagar y cobrar en soles peruanos?', 'Sí. NubeConecta está adaptada al sistema financiero peruano. Puedes pagar tu suscripción en soles (S/) con tarjeta o transferencia, y tus propios clientes también te pagarán en moneda nacional o dólares.'],
        ['¿Hay algún plazo de permanencia obligatoria?', 'No. La suscripción se renueva mes a mes sin ningún tipo de atadura.'],
        ['¿Qué ocurre cuando concluye la prueba gratis de 14 días?', 'Tienes acceso completo sin ingresar datos de tarjeta bancaria. Al finalizar los 14 días, tú decides qué plan activar. Toda la configuración, clientes cargados y plantillas permanecen intactos.'],
        ['¿Y si también necesito hosting, VPS o dominios para mis clientes?', 'NubeConecta es el software con el que los vendes y administras. La infraestructura (hosting, VPS y dominios) la provee AlojamientoPlus; puedes conocer su oferta en su sitio.'],
    ];
    $planNames = ['Inicio', 'Crecimiento', 'Pro', 'Empresa'];
@endphp

{{-- 1. ENCABEZADO + PLANES --}}
<section class="w-full max-w-[1280px] mx-auto px-margin pt-12 pb-16">
    <div class="flex flex-col items-center text-center max-w-3xl mx-auto mb-12">
        <span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-wider mb-3">PRECIOS Y PLANES</span>
        <h1 class="font-display text-[clamp(32px,7vw,56px)] leading-[1.1] text-on-secondary-fixed tracking-tight font-extrabold mb-4">
            Elige el plan según tus clientes activos
        </h1>
        <p class="font-body-lg text-body-lg text-on-surface-variant max-w-2xl">
            Escala sin sorpresas técnicas ni costos ocultos. Todos los planes incluyen actualizaciones continuas y facturación electrónica SUNAT integrada.
        </p>
        <p class="font-body-sm text-body-sm text-outline mt-4">Precios referenciales. IGV no incluido.</p>
    </div>

    {{-- PRICING-WIRE-START: planes reales desde saas_plans; si no hay, cae al diseño estático --}}
    @if(!empty($plans) && $plans->isNotEmpty())
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 items-stretch max-w-[1240px] mx-auto">
        @foreach($plans as $plan)
        @php $featured = $loop->iteration === 2; @endphp
        <div class="relative flex flex-col justify-between p-8 bg-surface-container-lowest rounded-2xl {{ $featured ? 'shadow-xl ring-2 ring-primary-container' : 'shadow-sm hover:shadow-md' }} transition-all duration-200">
            @if($featured)<div class="absolute -top-3.5 left-1/2 -translate-x-1/2 px-4 py-1 rounded-full bg-[#F5A524] text-[#0B1A3A] font-eyebrow text-[11px] font-extrabold uppercase tracking-wider shadow-sm whitespace-nowrap">Más elegido</div>@endif
            <div>
                <div class="flex items-center justify-between mb-3 {{ $featured ? 'mt-1' : '' }}">
                    <span class="font-headline-sm text-headline-sm font-bold {{ $featured ? 'text-primary-container' : 'text-on-secondary-fixed' }}">{{ $plan->name }}</span>
                    @if($plan->max_customers)<span class="font-code-sm text-code-sm px-2.5 py-1 rounded {{ $featured ? 'bg-secondary-container text-on-secondary-fixed font-bold' : 'bg-surface-container text-secondary font-medium' }}">{{ number_format($plan->max_customers) }} clientes</span>@endif
                </div>
                <div class="mb-6 pb-6">
                    <div class="flex items-baseline gap-1.5">
                        <span class="font-headline-lg text-headline-lg font-bold tracking-tight {{ $featured ? 'text-primary-container' : 'text-on-secondary-fixed' }}">{{ $plan->currency === 'USD' ? 'US$' : 'S/' }} {{ number_format($plan->price_minor / 100, 0) }}</span>
                        <span class="font-body-sm text-body-sm text-on-surface-variant">/ mes</span>
                    </div>
                </div>
                <ul class="flex flex-col gap-3 font-body-sm text-body-sm text-on-surface mb-8">
                    @if($plan->max_customers)<li class="flex items-start gap-2.5"><span class="material-symbols-outlined text-[18px] text-tertiary-container shrink-0 mt-0.5">check_circle</span><span>Hasta {{ number_format($plan->max_customers) }} clientes activos</span></li>@endif
                    @if($plan->max_services)<li class="flex items-start gap-2.5"><span class="material-symbols-outlined text-[18px] text-tertiary-container shrink-0 mt-0.5">check_circle</span><span>Hasta {{ number_format($plan->max_services) }} servicios</span></li>@endif
                    @if($plan->max_staff_users)<li class="flex items-start gap-2.5"><span class="material-symbols-outlined text-[18px] text-tertiary-container shrink-0 mt-0.5">check_circle</span><span>{{ $plan->max_staff_users }} usuarios de equipo</span></li>@endif
                </ul>
            </div>
            <a href="{{ route('landing.registro', ['plan' => $plan->code]) }}" class="w-full py-3 px-4 rounded-xl {{ $featured ? 'bg-primary-container hover:bg-primary text-on-primary shadow-md' : 'bg-surface-container-high hover:bg-secondary-fixed text-on-secondary-fixed' }} font-body-md text-body-md font-semibold text-center transition-colors">Empezar prueba de 14 días</a>
        </div>
        @endforeach
    </div>
    @else
    @php
        $static = [
            ['Inicio', 'Para proveedores que están formalizando su cartera', 'S/ 109', '100 clientes', ['Hasta 100 clientes activos', '1 marca comercial independiente', '2 usuarios de equipo'], ['Facturación electrónica SUNAT ilimitada', 'Portal del cliente White Label', 'Tickets de soporte con SLA estándar', 'Pasarelas locales (Niubiz/Izipay) y PayPal'], null],
            ['Crecimiento', 'Para empresas de hosting y agencias en expansión', 'S/ 225', '500 clientes', ['Hasta 500 clientes activos', '3 marcas con 1 solo RUC', '5 usuarios de equipo'], ['Todo lo incluido en Inicio +', 'Plugin WordPress con 17 bloques', 'Asistente con IA para soporte 24/7', 'Mapa visual de dependencias por cliente', 'Reglas de corte y suspensión automática'], null],
            ['Pro', 'Para empresas consolidadas con alto volumen operativo', 'S/ 375', '2,000 clientes', ['Hasta 2,000 clientes activos', 'Marcas comerciales ilimitadas', '15 usuarios de equipo'], ['Todo lo de Crecimiento +', 'API REST completa y webhooks', 'Soporte prioritario (SLA 15 min)', 'Reportes contables avanzados', 'Bóveda de credenciales cifrada'], null],
            ['Empresa', 'Para mayoristas, telcos y grandes proveedores de nube', 'A medida', '+2,000 clientes', ['Más de 2,000 clientes', 'Marcas ilimitadas multi-RUC', 'Usuarios y roles ilimitados'], ['Servidores dedicados u On-Premise', 'SLA 99.95% garantizado por contrato', 'Migración asistida de base de datos', 'Integración con ERPs corporativos', 'Gerente de cuenta técnico en Lima'], 'Contrato anual flexible y SLA custom'],
        ];
    @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 items-stretch max-w-[1240px] mx-auto">
        @foreach($static as $i => [$name, $desc, $price, $chip, $limits, $feats, $note])
        @php $featured = $i === 1; @endphp
        <div class="relative flex flex-col justify-between p-8 bg-surface-container-lowest rounded-2xl {{ $featured ? 'shadow-xl ring-2 ring-primary-container' : 'shadow-sm hover:shadow-md' }} transition-all duration-200">
            @if($featured)<div class="absolute -top-3.5 left-1/2 -translate-x-1/2 px-4 py-1 rounded-full bg-[#F5A524] text-[#0B1A3A] font-eyebrow text-[11px] font-extrabold uppercase tracking-wider shadow-sm flex items-center gap-1.5 whitespace-nowrap"><span class="material-symbols-outlined text-[15px]" style="font-variation-settings: 'FILL' 1;">star</span><span>Más elegido</span></div>@endif
            <div>
                <div class="flex items-center justify-between mb-3 {{ $featured ? 'mt-1' : '' }}">
                    <span class="font-headline-sm text-headline-sm font-bold {{ $featured ? 'text-primary-container' : 'text-on-secondary-fixed' }}">{{ $name }}</span>
                    <span class="font-code-sm text-code-sm px-2.5 py-1 rounded {{ $featured ? 'bg-secondary-container text-on-secondary-fixed font-bold' : 'bg-surface-container text-secondary font-medium' }}">{{ $chip }}</span>
                </div>
                <p class="font-body-sm text-body-sm text-on-surface-variant min-h-[40px] mb-6">{{ $desc }}</p>
                <div class="mb-6 pb-6 {{ $featured ? 'bg-surface-container-low/50 p-4 rounded-xl' : '' }}">
                    <div class="flex items-baseline gap-1.5">
                        <span class="font-headline-lg text-headline-lg font-bold tracking-tight text-on-secondary-fixed">{{ $price }}</span>
                        @if(!$note)<span class="font-body-sm text-body-sm text-on-surface-variant">/ mes</span>@endif
                    </div>
                    @if($note)<p class="font-code-sm text-code-sm text-secondary mt-1 font-medium">{{ $note }}</p>@endif
                </div>
                <div class="p-3 rounded-xl {{ $featured ? 'bg-surface-container-high/60 text-on-secondary-fixed' : 'bg-surface-container-low text-on-surface-variant' }} mb-6 font-code-sm text-code-sm flex flex-col gap-1.5">
                    @foreach($limits as $k => $limit)
                    <div class="flex items-center gap-2"><span class="material-symbols-outlined text-[16px] text-primary-container">{{ ['groups', 'domain', 'badge'][$k] }}</span><span>{{ $limit }}</span></div>
                    @endforeach
                </div>
                <ul class="flex flex-col gap-3 font-body-sm text-body-sm text-on-surface mb-8">
                    @foreach($feats as $feat)
                    @php $plus = str_ends_with($feat, '+'); @endphp
                    <li class="flex items-start gap-2.5 {{ $plus ? 'font-medium text-primary' : '' }}"><span class="material-symbols-outlined text-[18px] {{ $plus ? 'text-primary-container' : 'text-tertiary-container' }} shrink-0 mt-0.5">{{ $plus ? 'add_circle' : 'check_circle' }}</span><span>{{ $feat }}</span></li>
                    @endforeach
                </ul>
            </div>
            @if($name === 'Empresa')
            <a href="{{ route('landing.registro') }}" class="w-full py-3 px-4 rounded-xl bg-inverse-surface hover:bg-on-secondary-fixed text-inverse-on-surface font-body-md text-body-md font-semibold text-center transition-colors">Hablar con ventas</a>
            @else
            <a href="{{ route('landing.registro') }}" class="w-full py-3 px-4 rounded-xl {{ $featured ? 'bg-primary-container hover:bg-primary text-on-primary shadow-md' : 'bg-surface-container-high hover:bg-secondary-fixed text-on-secondary-fixed' }} font-body-md text-body-md font-semibold text-center transition-colors">Empezar prueba de 14 días</a>
            @endif
        </div>
        @endforeach
    </div>
    @endif
    {{-- PRICING-WIRE-END --}}
</section>

{{-- 2. COMPARATIVA DETALLADA --}}
<section class="w-full max-w-[1280px] mx-auto px-margin py-16">
    <div class="flex flex-col items-center text-center max-w-3xl mx-auto mb-12">
        <span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-wider mb-2">COMPARATIVA DETALLADA</span>
        <h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed tracking-tight mb-3">Compara todas las características punto por punto</h2>
        <p class="font-body-md text-body-md text-on-surface-variant">Revisa a fondo qué incluye cada plan y encuentra la combinación exacta para tu operación.</p>
    </div>
    <div class="w-full overflow-x-auto rounded-2xl bg-surface-container-lowest shadow-sm">
        <table class="w-full text-left border-collapse min-w-[760px]">
            <thead>
                <tr class="bg-surface-container-low text-on-secondary-fixed">
                    <th class="py-5 px-6 font-headline-sm text-[16px] font-bold w-2/5">Capacidades y módulos</th>
                    @foreach($planNames as $n)
                    <th class="py-5 px-4 font-headline-sm text-[15px] font-bold text-center w-[15%] {{ $n === 'Crecimiento' ? 'bg-surface-container/60 text-primary-container' : '' }}">
                        <div>{{ $n }}</div>
                        <a class="inline-block mt-1 font-body-sm text-[12px] font-semibold {{ $n === 'Empresa' ? 'text-on-surface-variant' : 'text-primary-container' }} hover:underline" href="{{ route('landing.registro') }}">{{ $n === 'Empresa' ? 'Consultar' : 'Elegir' }}</a>
                    </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-surface-container font-body-sm text-body-sm text-on-surface">
                @foreach($comparison as $category => $rows)
                <tr class="bg-surface-container-high/40">
                    <td class="py-3 px-6 font-eyebrow text-eyebrow uppercase font-bold text-on-secondary-fixed tracking-wider" colspan="5">{{ $category }}</td>
                </tr>
                @foreach($rows as $row)
                <tr class="hover:bg-surface-bright transition-colors">
                    <td class="py-3.5 px-6 font-medium">{{ $row[0] }}</td>
                    @foreach(array_slice($row, 1) as $ci => $cell)
                    <td class="py-3.5 px-4 text-center {{ $ci === 1 ? 'bg-surface-container/30' : '' }}">
                        @if($cell === 'Y')
                            <span class="material-symbols-outlined text-[20px] text-tertiary-container">check</span>
                        @elseif($cell === '-')
                            <span class="text-outline">—</span>
                        @elseif($cell === 'Sí')
                            <span class="font-semibold text-tertiary-container">Sí</span>
                        @else
                            <span class="font-code-sm {{ $ci === 1 ? 'font-bold text-primary-container' : '' }}">{{ $cell }}</span>
                        @endif
                    </td>
                    @endforeach
                </tr>
                @endforeach
                @endforeach
            </tbody>
        </table>
    </div>
</section>

{{-- 3. COMPLEMENTOS --}}
<section class="w-full max-w-[1280px] mx-auto px-margin py-16">
    <div class="flex flex-col items-center text-center max-w-2xl mx-auto mb-12">
        <span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-wider mb-2">COMPLEMENTOS</span>
        <h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed tracking-tight mb-3">Personaliza tu plan a la medida exacta de tu negocio</h2>
        <p class="font-body-md text-body-md text-on-surface-variant">Añade módulos específicos en cualquier momento sin necesidad de cambiar de plan.</p>
    </div>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
        @foreach($addons as [$icon, $title, $text, $cta])
        <a href="{{ route('landing.registro') }}" class="p-6 bg-surface-container-lowest rounded-2xl shadow-sm flex flex-col justify-between hover:shadow-md transition-shadow">
            <div>
                <div class="w-10 h-10 rounded-xl bg-surface-container flex items-center justify-center text-primary-container mb-4"><span class="material-symbols-outlined text-[22px]">{{ $icon }}</span></div>
                <h3 class="font-headline-sm text-[18px] font-bold text-on-secondary-fixed mb-2">{{ $title }}</h3>
                <p class="font-body-sm text-body-sm text-on-surface-variant leading-relaxed">{{ $text }}</p>
            </div>
            <div class="mt-6 pt-4 flex items-center justify-between text-primary font-semibold font-body-sm">
                <span>{{ $cta }}</span>
                <span class="material-symbols-outlined text-[18px]">arrow_forward</span>
            </div>
        </a>
        @endforeach
    </div>
</section>

{{-- 4. PREGUNTAS FRECUENTES --}}
<section class="w-full max-w-[1000px] mx-auto px-margin py-16">
    <div class="flex flex-col items-center text-center max-w-2xl mx-auto mb-12">
        <span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-wider mb-2">RESOLVEMOS TUS DUDAS</span>
        <h2 class="font-headline-lg text-headline-lg font-bold text-on-secondary-fixed tracking-tight">Preguntas frecuentes sobre precios y contratación</h2>
    </div>
    <div class="flex flex-col gap-4">
        @foreach($faqs as [$q, $a])
        <details class="group bg-surface-container-lowest rounded-2xl p-6 shadow-sm open:shadow-md transition-all">
            <summary class="flex items-center justify-between gap-4 cursor-pointer list-none font-headline-sm text-[18px] font-bold text-on-secondary-fixed">
                <span>{{ $q }}</span>
                <span class="material-symbols-outlined text-[24px] text-primary-container shrink-0 transition-transform duration-200 group-open:rotate-180">expand_more</span>
            </summary>
            <p class="font-body-md text-body-md text-on-surface-variant mt-4 leading-relaxed">{{ $a }}@if($loop->last) <a class="text-primary font-semibold hover:underline" href="{{ $apUrl }}" target="_blank" rel="noopener noreferrer">Ir a AlojamientoPlus</a>.@endif</p>
        </details>
        @endforeach
    </div>
</section>

{{-- 5. CTA FINAL --}}
<section class="w-full max-w-[1280px] mx-auto px-margin py-16">
    <div class="w-full bg-on-secondary-fixed rounded-3xl p-8 sm:p-12 lg:p-20 text-center text-on-primary flex flex-col items-center shadow-xl relative overflow-hidden">
        <div class="absolute -top-24 -right-24 w-96 h-96 rounded-full bg-primary-container/20 blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-24 -left-24 w-96 h-96 rounded-full bg-tertiary-container/30 blur-3xl pointer-events-none"></div>
        <div class="relative z-10 max-w-2xl mx-auto flex flex-col items-center">
            <h2 class="font-headline-lg text-headline-lg font-bold tracking-tight mb-4 text-on-primary">Lanza tu marca de hosting esta semana</h2>
            <p class="font-body-lg text-body-lg text-surface-variant mb-8 max-w-xl">Prueba NubeConecta 14 días con tu propio catálogo y comprueba la diferencia. Sin tarjeta requerida.</p>
            <div class="flex flex-col sm:flex-row gap-3 mb-6">
                <a href="{{ route('landing.registro') }}" class="h-12 px-7 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold transition-all duration-150 shadow-md inline-flex items-center justify-center active:scale-[0.99]">Empezar gratis</a>
                <a href="{{ route('landing.registro') }}" class="h-12 px-6 rounded-xl bg-surface-container-lowest/10 hover:bg-surface-container-lowest/20 text-on-primary font-body-md font-semibold transition-colors inline-flex items-center justify-center gap-2"><span class="material-symbols-outlined text-[18px]">chat</span><span>Hablar con ventas</span></a>
            </div>
            <p class="font-code-sm text-code-sm text-surface-variant/80 mt-4 flex flex-wrap justify-center items-center gap-x-4 gap-y-1">
                <span>Activación inmediata</span><span>·</span><span>Sin compromisos</span><span>·</span><span>Asistencia en español desde Lima</span>
            </p>
        </div>
    </div>
</section>
@endsection
