<section class="dashboard-metrics" aria-label="Key figures">
    @foreach($counts as $label => $count)
        @php($href = $metricLinks[$label] ?? null)
        @php($tag = $href ? 'a' : 'div')
        <{{ $tag }} class="dashboard-metric" @if($href) href="{{ $href }}" @endif>
            <span class="metric-icon" aria-hidden="true">{{ ['▥', '✎', '▤', '▦', '▧', '♡', '◷', '◈'][$loop->index % 8] }}</span>
            <div><span>{{ $label }}</span>
                <strong @if($label !== 'Average session') data-counter="{{ $count }}" @endif>{{ $label === 'Average session' ? gmdate('H:i:s', $count) : number_format($count) }}</strong>
                @if(isset($previous[$label]) && $previous[$label] > 0 && ! in_array($label, ['Active visitors', 'Visits today', 'Average session'], true))
                    <small>{{ sprintf('%+.0f%%', ($count - $previous[$label]) * 100 / $previous[$label]) }} vs previous period</small>
                @endif
            </div>
        </{{ $tag }}>
    @endforeach
</section>
