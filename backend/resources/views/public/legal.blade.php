@extends('public.layout')

@section('title', $pageTitle . ' — NubeConecta')

@section('content')
    <section class="w-full py-[72px]">
        <div class="max-w-[760px] mx-auto px-margin flex flex-col gap-space-md">
            <h1 class="font-display text-headline-lg text-on-secondary-fixed font-extrabold tracking-tight">{{ $pageTitle }}</h1>
            <p class="font-body-lg text-body-lg text-secondary leading-relaxed">{{ $lead }}</p>

            @foreach($blocks as $block)
                <div class="flex flex-col gap-space-sm">
                    @if(!empty($block['heading']))
                        <h2 class="font-headline-sm text-headline-sm text-on-secondary-fixed font-bold">{{ $block['heading'] }}</h2>
                    @endif
                    @foreach($block['paragraphs'] ?? [] as $p)
                        <p class="font-body-md text-body-md text-on-surface-variant leading-relaxed">{{ $p }}</p>
                    @endforeach
                    @if(!empty($block['items']))
                        <ul class="flex flex-col gap-1.5 pl-5 list-disc font-body-md text-body-md text-on-surface-variant leading-relaxed marker:text-primary-container">
                            @foreach($block['items'] as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @foreach($block['links'] ?? [] as $link)
                        <p class="font-body-md text-body-md text-on-surface-variant leading-relaxed">Si prefieres, <a class="text-primary font-semibold underline" href="{{ $link['url'] }}">{{ lcfirst($link['label']) }}</a> sin necesidad de crear una cuenta.</p>
                    @endforeach
                    @if(!empty($block['definitions']))
                        <dl class="flex flex-col gap-2 font-body-md text-body-md text-on-surface-variant">
                            @foreach($block['definitions'] as $term => $def)
                                <div><dt class="inline font-semibold text-on-surface">{{ $term }}:</dt> <dd class="inline">{{ $def }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            @endforeach

            <div>
                <a class="h-12 px-7 rounded-lg bg-primary-container hover:bg-primary text-on-primary font-body-md text-body-md font-semibold inline-flex items-center justify-center transition-colors mt-2" href="{{ route('landing.home') }}">Volver al inicio</a>
            </div>
        </div>
    </section>
@endsection
