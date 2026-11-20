@php
    $alt = $ad->alt_text ?: $ad->name;
    $sizeAttributes = $ad->width && $ad->height
        ? 'width="'.(int) $ad->width.'" height="'.(int) $ad->height.'"'
        : '';
    $videoType = static fn (?string $path): string => str_ends_with(strtolower((string) $path), '.webm') ? 'video/webm' : 'video/mp4';
@endphp
@if ($ad->click_url)
    <a href="{{ $ad->click_url }}" @if ($ad->open_in_new_tab) target="_blank" @endif rel="nofollow noopener sponsored" aria-label="{{ $alt }}">
@endif
    @if ($ad->media_type === \Usamamuneerchaudhary\Adment\Enums\AdMediaType::Video)
        <video
            autoplay
            muted
            loop
            playsinline
            {!! $sizeAttributes !!}
            aria-label="{{ $alt }}"
            style="max-width: 100%; height: auto; display: block;"
        >
            @if ($ad->mobile_image)
                <source src="{{ $ad->mobile_image_url }}" type="{{ $videoType($ad->mobile_image) }}" media="(max-width: 767px)">
            @endif
            @if ($ad->tablet_image)
                <source src="{{ $ad->tablet_image_url }}" type="{{ $videoType($ad->tablet_image) }}" media="(max-width: 1199px)">
            @endif
            <source src="{{ $ad->image_url }}" type="{{ $videoType($ad->image) }}">
        </video>
    @elseif ($ad->media_type === \Usamamuneerchaudhary\Adment\Enums\AdMediaType::Gif)
        <img
            src="{{ $ad->image_url }}"
            srcset="{{ collect([
                $ad->mobile_image_url ? $ad->mobile_image_url.' 767w' : null,
                $ad->tablet_image_url ? $ad->tablet_image_url.' 1199w' : null,
                $ad->image_url ? $ad->image_url.' 1200w' : null,
            ])->filter()->implode(', ') }}"
            sizes="(max-width: 767px) 100vw, (max-width: 1199px) 100vw, 1200px"
            alt="{{ $alt }}"
            {!! $sizeAttributes !!}
            loading="lazy"
            decoding="async"
            style="max-width: 100%; height: auto; display: block;"
        >
    @else
        <picture>
            <source media="(min-width: 1200px)" srcset="{{ $ad->image_url }}">
            <source media="(min-width: 768px)" srcset="{{ $ad->tablet_image_url }}">
            <source media="(max-width: 767px)" srcset="{{ $ad->mobile_image_url }}">
            <img src="{{ $ad->image_url }}" alt="{{ $alt }}" {!! $sizeAttributes !!} loading="lazy" decoding="async" style="max-width: 100%; height: auto;">
        </picture>
    @endif
@if ($ad->click_url)
    </a>
@endif
