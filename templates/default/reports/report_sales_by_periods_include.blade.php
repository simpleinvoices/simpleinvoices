@php
	$chartId    = $chartId    ?? ('chart-periods-' . uniqid());
	$chartColor = $chartColor ?? 'primary';
	$years      = $years ?? [];
	$chart_js_years = $chart_js_years ?? $years;
	$rg         = $report_chart_guard ?? ['enabled' => true];
	$hasData    = !empty($this_data['months']) && !empty($years);
	$showChart  = $hasData && !empty($rg['enabled']) && !empty($chart_js_years);
	$summary_currency_sign = $summary_currency_sign ?? '';
	$summary_currency_code = $summary_currency_code ?? '';

	// Build JS-ready month labels and per-year series
	// months: [ '01' => [ year => amount ], ... ]
	$months_data = $this_data['months'] ?? [];
	$month_keys  = array_keys($months_data);          // ['01','02',...]
@endphp

@if($showChart)
{{-- Line chart: months on x, one line per year --}}
<div id="{{ $chartId }}" class="mb-3"></div>
@endif

<div class="table-responsive">
<table class="table table-sm table-vcenter table-hover si_report_table mb-0">
	<thead>
		<tr>
			<th></th>
		@foreach(($years ?? []) as $year)
			<th class="text-end fw-bold">{{ $year ?? '' }}</th>
@if($show_rates ?? false)
			<th class="rate text-end text-secondary small">%</th>
@endif
		@endforeach
		</tr>
	</thead>

	<tfoot>
		<tr class="fw-bold table-active">
			<th>{{ $LANG['total'] ?? '' }}</th>
		@foreach(($years ?? []) as $year)
			<td class="text-end">{!! CurrencySignHelper::format($this_data['total'][$year] ?? 0, $summary_currency_sign, '', $summary_currency_code ?? '') !!}</td>
@if($show_rates ?? false)
			@php $rate = $this_data['total_rate'][$year] ?? 0; @endphp
			<td class="rate text-end small">
				@if($rate)
				<span class="badge {{ $rate < 0 ? 'bg-red-lt text-red' : 'bg-green-lt text-green' }}">
					{{ $rate > 0 ? '+' : '' }}{{ siLocal::number($rate) }}%
				</span>
				@endif
			</td>
@endif
		@endforeach
		</tr>
	</tfoot>

	<tbody>
	@foreach(($this_data['months'] ?? []) as $month => $amount)
		<tr>
			<th class="text-secondary">{{ ucfirst(siLocal::date('2000-' . $month . '-01', 'month')) }}</th>
		@foreach(($years ?? []) as $year)
			<td class="text-end">{!! CurrencySignHelper::format($amount[$year] ?? 0, $summary_currency_sign, '', $summary_currency_code ?? '') !!}</td>
@if($show_rates ?? false)
			@php $mrate = $this_data['months_rate'][$month][$year] ?? 0; @endphp
			<td class="rate text-end small">
				@if($mrate)
				<span class="badge {{ $mrate < 0 ? 'bg-red-lt text-red' : 'bg-green-lt text-green' }}">
					{{ $mrate > 0 ? '+' : '' }}{{ siLocal::number($mrate) }}%
				</span>
				@endif
			</td>
@endif
		@endforeach
		</tr>
	@endforeach
	</tbody>
</table>
</div>

@if($showChart)
@include('templates.default.partials.chart_scripts')
<script>
(function () {
	var months = @json($month_keys);
	var data   = @json($months_data);
	siChart(@json($chartId), {
		type: 'area',
		height: 240,
		labels: months.map(function (month) {
			return new Date(2000, parseInt(month, 10) - 1, 1).toLocaleString(undefined, { month: 'short' });
		}),
		series: @json(array_values($chart_js_years)).map(function (year, i) {
			return {
				name: String(year),
				color: i === 0 ? @json($chartColor) : undefined,
				data: months.map(function (month) { return parseFloat((data[month] || {})[year]) || 0; })
			};
		})
	});
})();
</script>
@endif
