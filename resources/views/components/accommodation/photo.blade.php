@props(['photo', 'ratio' => 'landscape', 'showCredit' => true])
@if($photo && $photo['image'])
    <figure @class(['ac-photograph', 'ac-photograph-wide' => $ratio === 'wide', 'ac-photograph-square' => $ratio === 'square'])>
        <img src="{{ $photo['image'] }}" alt="{{ $photo['alt'] ?? '' }}" loading="lazy" decoding="async" width="720" height="480">
        @if($showCredit && filled($photo['credit'] ?? null))
            <figcaption><a href="{{ $photo['credit'] }}" target="_blank" rel="noopener noreferrer">Illustrative photo</a></figcaption>
        @endif
    </figure>
@endif
