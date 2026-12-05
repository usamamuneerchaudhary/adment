@php
    $ad = $ad ?? null;
    $withScripts = $withScripts ?? true;
    $format = $ad?->adsense_format ?? \Usamamuneerchaudhary\Adment\Enums\AdsenseFormat::Responsive;

    // Fixed-size units need both dimensions; otherwise fall back to responsive.
    if ($format === \Usamamuneerchaudhary\Adment\Enums\AdsenseFormat::Fixed && ! ($ad?->width && $ad?->height)) {
        $format = \Usamamuneerchaudhary\Adment\Enums\AdsenseFormat::Responsive;
    }

    $adsenseAttributes = $format->attributes($ad?->adsense_layout_key, $ad?->width, $ad?->height);
@endphp
<ins class="adsbygoogle"
     data-ad-client="{{ $clientId }}"
     data-ad-slot="{{ $slotId }}"
     @foreach ($adsenseAttributes as $name => $value) {{ $name }}="{{ $value }}" @endforeach></ins>
@if ($withScripts)
<script>(adsbygoogle = window.adsbygoogle || []).push({});</script>
@endif
