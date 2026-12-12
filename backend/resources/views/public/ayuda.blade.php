@extends('public.layout')

@section('title', 'Centro de ayuda — NubeConecta')
@section('meta_description', 'Guías y respuestas para sacarle el máximo provecho a NubeConecta.')

@section('content')
<section class="w-full max-w-[1000px] mx-auto px-margin-mobile md:px-margin pt-12 pb-8">
    <div class="flex flex-col items-center text-center max-w-2xl mx-auto mb-8">
        <span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-wider mb-3">CENTRO DE AYUDA</span>
        <h1 class="font-display text-[clamp(30px,6vw,48px)] leading-[1.1] text-on-secondary-fixed tracking-tight font-extrabold mb-4">¿En qué podemos ayudarte?</h1>
        <p class="font-body-lg text-body-lg text-on-surface-variant">Encuentra guías paso a paso y respuestas a las dudas más comunes.</p>
    </div>
    <form method="GET" action="{{ route('landing.ayuda') }}" role="search" class="max-w-2xl mx-auto flex items-stretch gap-2">
        <div class="relative flex-1">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[22px] pointer-events-none">search</span>
            <input class="w-full h-12 pl-11 pr-3 rounded-xl bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md shadow-sm" type="search" name="q" maxlength="100" value="{{ $q }}" placeholder="Busca por tema, por ejemplo: facturas, dominios, soporte" aria-label="Buscar en el centro de ayuda">
        </div>
        <button class="h-12 px-6 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold transition-colors" type="submit">Buscar</button>
    </form>
</section>

<section class="w-full max-w-[1000px] mx-auto px-margin-mobile md:px-margin pb-16">
    @if($q !== '')
    <p class="font-body-md text-body-md text-on-surface-variant mb-6">
        {{ $total }} {{ $total === 1 ? 'resultado' : 'resultados' }} para «<strong class="text-on-surface">{{ $q }}</strong>».
        <a class="text-primary font-semibold hover:underline" href="{{ route('landing.ayuda') }}">Ver todo</a>
    </p>
    @endif

    @forelse($groups as $group)
    <div class="mb-10">
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed mb-4">{{ $group['category']->name }}</h2>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @foreach($group['articles'] as $article)
            <a href="{{ route('landing.ayuda.articulo', $article->slug) }}" class="p-5 bg-surface-container-lowest rounded-2xl shadow-sm hover:shadow-md transition-shadow flex items-start gap-3">
                <span class="material-symbols-outlined text-primary-container text-[22px] shrink-0 mt-0.5">article</span>
                <div>
                    <span class="block font-code-sm text-code-sm text-secondary mb-1">{{ $group['category']->name }}</span>
                    <span class="block font-body-md text-body-md font-semibold text-on-secondary-fixed">{{ $article->title }}</span>
                </div>
            </a>
            @endforeach
        </div>
    </div>
    @empty
    <div class="text-center py-12 flex flex-col items-center gap-3">
        <div class="w-14 h-14 rounded-full bg-surface-container flex items-center justify-center text-primary-container"><span class="material-symbols-outlined text-[28px]">menu_book</span></div>
        @if($q !== '')
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">No encontramos resultados</h2>
        <p class="font-body-md text-body-md text-on-surface-variant max-w-md">Prueba con otras palabras o revisa todos los temas.</p>
        <a class="text-primary font-semibold hover:underline" href="{{ route('landing.ayuda') }}">Ver todos los temas</a>
        @else
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">Estamos preparando las guías</h2>
        <p class="font-body-md text-body-md text-on-surface-variant max-w-md">Muy pronto encontrarás aquí artículos de ayuda. Mientras tanto, puedes crear tu cuenta y probar NubeConecta.</p>
        <a class="h-11 px-6 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold inline-flex items-center transition-colors" href="{{ route('landing.registro') }}">Probar 14 días gratis</a>
        @endif
    </div>
    @endforelse
</section>
@endsection
