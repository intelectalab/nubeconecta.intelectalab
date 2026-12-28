@extends('public.layout')

@php
    $seoTitle = $post->meta_title ?: $post->title;
    $seoDescription = $post->meta_description ?: ($post->excerpt ?: \Illuminate\Support\Str::limit(trim(strip_tags($body)), 160));
    $canonical = route('landing.blog.articulo', $post->slug);
@endphp

@section('title', $seoTitle.' — Blog NubeConecta')
@section('meta_description', $seoDescription)

@push('head')
<link rel="canonical" href="{{ $canonical }}">
<meta property="og:url" content="{{ $canonical }}">
@if($post->cover_image_url)<meta property="og:image" content="{{ $post->cover_image_url }}">@endif
@endpush

@section('content')
<article class="w-full max-w-[760px] mx-auto px-margin-mobile md:px-margin pt-12 pb-16">
    <nav class="font-body-sm text-body-sm text-on-surface-variant mb-6" aria-label="Ruta">
        <a class="text-primary font-semibold hover:underline" href="{{ route('landing.blog') }}">Blog</a>
    </nav>
    <h1 class="font-display text-[clamp(28px,5vw,40px)] leading-[1.15] text-on-secondary-fixed tracking-tight font-extrabold mb-4">{{ $post->title }}</h1>
    <p class="font-body-sm text-body-sm text-on-surface-variant mb-6">
        Por {{ $post->author_name }} · <time datetime="{{ $post->published_at?->toIso8601String() }}">{{ $post->published_at?->locale('es')->translatedFormat('j \d\e F \d\e Y') }}</time>
    </p>
    @if($post->cover_image_url)
    <img src="{{ $post->cover_image_url }}" alt="" class="w-full rounded-2xl mb-8 object-cover max-h-[420px]">
    @endif
    <div class="font-body-lg text-body-lg text-on-surface leading-relaxed break-words [&_img]:max-w-full [&_img]:h-auto [&_pre]:max-w-full [&_pre]:overflow-x-auto [&_table]:block [&_table]:overflow-x-auto [&_p]:mb-4 [&_ul]:list-disc [&_ul]:pl-6 [&_ul]:mb-4 [&_ol]:list-decimal [&_ol]:pl-6 [&_ol]:mb-4 [&_li]:mb-1 [&_h2]:font-headline-sm [&_h2]:text-headline-sm [&_h2]:font-bold [&_h2]:mt-8 [&_h2]:mb-3 [&_h3]:font-bold [&_h3]:mt-6 [&_h3]:mb-2 [&_blockquote]:border-l-4 [&_blockquote]:border-primary-container [&_blockquote]:pl-4 [&_blockquote]:italic [&_a]:text-primary [&_a]:font-semibold [&_a]:underline [&_strong]:font-semibold">
        {!! $body !!}
    </div>

    @if($related->isNotEmpty())
    <div class="mt-12 pt-6 border-t border-outline-variant">
        <h2 class="font-headline-sm text-[18px] font-bold text-on-secondary-fixed mb-3">Sigue leyendo</h2>
        <ul class="flex flex-col gap-2">
            @foreach($related as $r)
            <li><a class="text-primary font-semibold hover:underline" href="{{ route('landing.blog.articulo', $r->slug) }}">{{ $r->title }}</a></li>
            @endforeach
        </ul>
    </div>
    @endif

    <div class="mt-10">
        <a class="inline-flex items-center gap-1 text-primary font-semibold hover:underline" href="{{ route('landing.blog') }}"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Volver al blog</a>
    </div>
</article>
@endsection
