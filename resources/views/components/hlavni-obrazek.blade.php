{{-- Hlavní (největší) obrázek nahoře na stránce – podle něj Google měří LCP.
     Přednostně, s rozměry (bez skákání stránky, CLS) a nikdy loading="lazy".
     Použití: <x-hlavni-obrazek :src="asset('images/uvod.webp')" alt="" width="1200" height="600" />
     a v hlavičce stránky Seo::stranka(…)->hlavniObrazek(asset('images/uvod.webp')). --}}
@props(['src', 'alt' => '', 'width' => null, 'height' => null])
<img src="{{ $src }}" alt="{{ $alt }}" @if ($width) width="{{ $width }}" @endif @if ($height) height="{{ $height }}" @endif fetchpriority="high" decoding="async" {{ $attributes }}>
