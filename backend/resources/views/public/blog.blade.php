@extends('public.layout')

@section('title', 'Blog — NubeConecta')
@section('meta_description', 'Novedades, guías y consejos para vender hosting, dominios y cloud con tu propia marca.')

@push('head')
<link rel="canonical" href="{{ route('landing.blog') }}">
@endpush

@section('content')
<section class="w-full max-w-[1100px] mx-auto px-margin-mobile md:px-margin pt-12 pb-8">
    <div class="flex flex-col items-center text-center max-w-2xl mx-auto mb-8">
        <span class="font-eyebrow text-eyebrow uppercase text-primary-container font-semibold tracking-wider mb-3">BLOG</span>
        <h1 class="font-display text-[clamp(30px,6vw,48px)] leading-[1.1] text-on-secondary-fixed tracking-tight font-extrabold mb-4">Ideas para hacer crecer tu negocio</h1>
        <p class="font-body-lg text-body-lg text-on-surface-variant">Novedades del producto, guías y consejos para vender servicios en la nube con tu propia marca.</p>
    </div>
    <form method="GET" action="{{ route('landing.blog') }}" role="search" class="max-w-2xl mx-auto flex items-stretch gap-2">
        <div class="relative flex-1">
            <span class="material-symbols-outlined absolute left-3 top-1/2 -translate-y-1/2 text-outline text-[22px] pointer-events-none">search</span>
            <input class="w-full h-12 pl-11 pr-3 rounded-xl bg-surface-container-low text-on-surface placeholder:text-outline focus:bg-surface-container-lowest focus:outline-none focus:ring-2 focus:ring-primary-container font-body-md text-body-md shadow-sm" type="search" name="q" maxlength="100" value="{{ $q }}" placeholder="Busca un tema" aria-label="Buscar en el blog">
        </div>
        <button class="h-12 px-6 rounded-xl bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold transition-colors" type="submit">Buscar</button>
    </form>
</section>

<section class="w-full max-w-[1100px] mx-auto px-margin-mobile md:px-margin pb-16">
    @if($q !== '')
    <p class="font-body-md text-body-md text-on-surface-variant mb-6">
        {{ $posts->total() }} {{ $posts->total() === 1 ? 'resultado' : 'resultados' }} para «<strong class="text-on-surface">{{ $q }}</strong>».
        <a class="text-primary font-semibold hover:underline" href="{{ route('landing.blog') }}">Ver todo</a>
    </p>
    @endif

    @if($posts->count() > 0)
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach($posts as $post)
        <a href="{{ route('landing.blog.articulo', $post->slug) }}" class="bg-surface-container-lowest rounded-2xl shadow-sm hover:shadow-md transition-shadow overflow-hidden flex flex-col">
            @if($post->cover_image_url)
            <img src="{{ $post->cover_image_url }}" alt="" loading="lazy" class="w-full h-44 object-cover">
            @else
            <div class="w-full h-44 bg-surface-container flex items-center justify-center text-primary-container"><span class="material-symbols-outlined text-[44px]">article</span></div>
            @endif
            <div class="p-5 flex flex-col gap-2 flex-1">
                <span class="font-code-sm text-code-sm text-secondary">{{ $post->published_at?->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</span>
                <h2 class="font-headline-sm text-[18px] leading-snug font-bold text-on-secondary-fixed">{{ $post->title }}</h2>
                @if($post->excerpt)<p class="font-body-md text-body-md text-on-surface-variant">{{ $post->excerpt }}</p>@endif
                <span class="mt-auto pt-2 text-primary font-semibold inline-flex items-center gap-1">Leer más <span class="material-symbols-outlined text-[18px]">arrow_forward</span></span>
            </div>
        </a>
        @endforeach
    </div>

    @if($posts->hasPages())
    <nav class="mt-10 flex items-center justify-between" aria-label="Paginación">
        @if($posts->onFirstPage())<span></span>@else
        <a class="inline-flex items-center gap-1 text-primary font-semibold hover:underline" href="{{ $posts->previousPageUrl() }}"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Más recientes</a>
        @endif
        @if($posts->hasMorePages())
        <a class="inline-flex items-center gap-1 text-primary font-semibold hover:underline" href="{{ $posts->nextPageUrl() }}">Más antiguas <span class="material-symbols-outlined text-[18px]">arrow_forward</span></a>
        @endif
    </nav>
    @endif
    @else
    <div class="text-center py-12 flex flex-col items-center gap-3">
        <div class="w-14 h-14 rounded-full bg-surface-container flex items-center justify-center text-primary-container"><span class="material-symbols-outlined text-[28px]">edit_note</span></div>
        @if($q !== '')
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">No encontramos resultados</h2>
        <p class="font-body-md text-body-md text-on-surface-variant max-w-md">Prueba con otras palabras o revisa todas las entradas.</p>
        <a class="text-primary font-semibold hover:underline" href="{{ route('landing.blog') }}">Ver todas las entradas</a>
        @else
        <h2 class="font-headline-sm text-headline-sm font-bold text-on-secondary-fixed">Pronto habrá novedades</h2>
        <p class="font-body-md text-body-md text-on-surface-variant max-w-md">Estamos preparando las primeras entradas. Mientras tanto, puedes crear tu cuenta y probar NubeConecta.</p>
        <a class="h-11 px-6 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md font-semibold inline-flex items-center transition-colors" href="{{ route('landing.registro') }}">Probar 14 días gratis</a>
        @endif
    </div>
    @endif
</section>
@endsection
