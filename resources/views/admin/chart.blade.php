<div class="dashboard-chart" data-dashboard-chart>
    <script type="application/json">{!! Illuminate\Support\Js::encode(['labels' => $labels, 'series' => $datasets, 'type' => $type ?? 'line']) !!}</script>
    <canvas role="img" aria-label="{{ $accessibleLabel }}"></canvas>
    <details class="chart-data"><summary>Chart data</summary><div class="table-scroll"><table>
        <thead><tr><th>Date</th>@foreach($datasets as $name => $values)<th>{{ $name }}</th>@endforeach</tr></thead>
        <tbody>@foreach($labels as $index => $day)<tr><td>{{ $day }}</td>@foreach($datasets as $values)<td>{{ $values[$index] ?? 0 }}</td>@endforeach</tr>@endforeach</tbody>
    </table></div></details>
</div>
