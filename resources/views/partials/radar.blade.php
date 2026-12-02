@php
    $centerX = 180;
    $centerY = 128;
    $radius = 84;
    $point = function ($index, $scale) use ($centerX, $centerY, $radius) {
        $angle = $index * M_PI / 3 - M_PI / 2;
        return [round($centerX + cos($angle) * $radius * $scale, 2), round($centerY + sin($angle) * $radius * $scale, 2)];
    };
    $polygon = fn ($scales) => collect($scales)->map(fn ($scale, $i) => implode(',', $point($i, $scale)))->implode(' ');
    $axes = collect(\App\Services\Evaluation::CRITERIA)->map(function ($label, $key) use ($criteria) {
        $score = $criteria[$key] ?? ['sum' => 0, 'count' => 0];
        return ['label' => $label, 'value' => $score['count'] ? round($score['sum'] / $score['count'], 2) : null];
    })->values();
@endphp
@if($axes->every(fn ($axis) => $axis['value'] !== null))
    <figure class="radar-figure">
        <svg data-radar="six-criteria" viewBox="0 0 360 260" role="img" aria-label="شكل سداسي لمتوسطات المعايير الستة من 5">
            @foreach([.2, .4, .6, .8, 1] as $ring)
                <polygon class="radar-grid" points="{{ $polygon(array_fill(0, 6, $ring)) }}"/>
            @endforeach
            @foreach($axes as $index => $axis)
                @php([$x, $y] = $point($index, 1))
                <line class="radar-grid" x1="{{ $centerX }}" y1="{{ $centerY }}" x2="{{ $x }}" y2="{{ $y }}"/>
            @endforeach
            <polygon class="radar-value" points="{{ $polygon($axes->map(fn ($axis) => $axis['value'] / 5)->all()) }}"/>
            @foreach($axes as $index => $axis)
                @php([$dx, $dy] = $point($index, $axis['value'] / 5))
                @php([$x, $y] = $point($index, 1.39))
                <circle class="radar-marker" cx="{{ $dx }}" cy="{{ $dy }}" r="3.5"/>
                <text class="radar-label" x="{{ $x }}" y="{{ $y }}" text-anchor="middle" dominant-baseline="central">{{ $axis['label'] }}</text>
            @endforeach
        </svg>
        <figcaption>متوسط العلامات لكل معيار من ٥</figcaption>
    </figure>
@endif

