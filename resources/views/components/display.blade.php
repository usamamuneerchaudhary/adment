@if ($lazyUrl)
    <div data-adment-lazy="{{ $lazyUrl }}" wire:ignore @foreach ($placeholderAttributes as $attribute => $value) {{ $attribute }}="{{ $value }}" @endforeach></div>
    @once('adment-scripts')
        @include('adment::partials.scripts')
    @endonce
@else
    {!! $html !!}
@endif
