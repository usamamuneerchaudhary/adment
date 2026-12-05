@php($withScripts = $withScripts ?? true)
@if ($ads->isNotEmpty())
    <div @foreach ($attributes as $attribute => $value) {{ $attribute }}="{{ $value }}" @endforeach>
    @foreach ($ads as $ad)
        @if ($ad->isAdsense())
            @if ($ad->google_adsense_slot_id && $adsenseClientId)
                @include('adment::partials.adsense-slot', [
                    'ad' => $ad,
                    'clientId' => $adsenseClientId,
                    'slotId' => $ad->google_adsense_slot_id,
                    'withScripts' => $withScripts,
                ])
            @endif
        @elseif ($ad->hasCreative())
            <div
                @if ($ad->impression_url)
                    data-adment-impression="{{ $ad->impression_url }}"
                    data-adment-key="{{ $ad->key }}"
                @endif
            >
                @include('adment::partials.custom-ad', ['ad' => $ad])
            </div>
        @endif
    @endforeach
    </div>
    @if ($withScripts)
        @once('adment-scripts')
            @include('adment::partials.scripts')
        @endonce
    @endif
@endif
