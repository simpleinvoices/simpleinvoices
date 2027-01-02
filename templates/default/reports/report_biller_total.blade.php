@php
	$data = $data ?? [];
	$chartData = $report_chart_data ?? $data;
	$rg = $report_chart_guard ?? ['enabled' => true];
	$total_sales = $total_sales ?? 0;
	$biller_count = count($data);
	$chart_bar_n = count($chartData);
	$chartHeight = max(200, min(520, $chart_bar_n * 36 + 60));
	$showChart = $chart_bar_n > 0 && !empty($rg['enabled']);
@endphp

<div class="card">

	{{-- Summary stats --}}
	<div class="card-body border-bottom">
		<div class="row g-3">
			<div class="col-sm-6">
				<div class="p-3 bg-indigo-lt rounded-2 text-center">
					<div class="text-secondary small mb-1">{{ $LANG['total_sales'] ?? '' }}</div>
					<div class="h2 fw-bold text-indigo mb-0">{{ siLocal::number($total_sales) ?: '-' }}</div>
				</div>
			</div>
			<div class="col-sm-6">
				<div class="p-3 bg-blue-lt rounded-2 text-center">
					<div class="text-secondary small mb-1">{{ $LANG['billers'] ?? 'Billers' }}</div>
					<div class="h2 fw-bold text-blue mb-0">{{ $biller_count }}</div>
				</div>
			</div>
		</div>
	</div>

	@if($showChart)
	@include('templates.default.reports.chart_truncation_notice')
	{{-- Chart: horizontal bar - sales by biller --}}
	<div class="card-body border-bottom p-2">
		<div id="chart-biller-total" style="min-height:{{ $chartHeight }}px;"></div>
	</div>
	@endif

	<div class="table-responsive">
		<table class="table table-vcenter table-hover card-table">
			<thead>
				<tr>
					<th>#</th>
					<th>{{ $LANG['biller'] ?? '' }}</th>
					<th class="text-end">{{ $LANG['total_sales'] ?? '' }}</th>
					<th class="w-25 d-none d-md-table-cell"></th>
				</tr>
			</thead>
			<tbody>
			@foreach($data as $i => $biller)
				@php $pct = $total_sales > 0 ? round(($biller['sum_total'] / $total_sales) * 100) : 0; @endphp
				<tr>
					<td class="text-secondary">{{ $i + 1 }}</td>
					<td class="fw-medium">{{ $biller['name'] ?? '' }}</td>
					<td class="text-end fw-semibold">{!! CurrencySignHelper::format($biller['sum_total'] ?? 0, $biller['currency_sign'] ?? '', '', $biller['currency_code'] ?? '') !!}@if(!empty($biller['currency_code'])) <span class="badge bg-secondary-lt text-muted ms-1" style="font-size:.7rem">{{ $biller['currency_code'] }}</span>@endif</td>
					<td class="d-none d-md-table-cell">
						<div class="d-flex align-items-center gap-2">
							<div class="progress flex-grow-1" style="height:6px;">
								<div class="progress-bar bg-indigo" style="width:{{ $pct }}%"></div>
							</div>
							<span class="text-secondary small" style="min-width:35px;">{{ $pct }}%</span>
						</div>
					</td>
				</tr>
			@endforeach
			</tbody>
			<tfoot>
				<tr class="fw-bold">
					<td></td>
					<td class="text-secondary">{{ $LANG['total_sales'] ?? '' }}</td>
					<td class="text-end text-indigo">{{ siLocal::number($total_sales) ?: '-' }}</td>
					<td class="d-none d-md-table-cell"></td>
				</tr>
			</tfoot>
		</table>
	</div>
</div>

@if($showChart)
@include('templates.default.partials.chart_scripts')
<script>
siChart('chart-biller-total', {
	type: 'hbar',
	height: {{ $chartHeight }},
	labels: @json(array_column($chartData, 'name')),
	series: [{ name: @json($LANG['total_sales'] ?? 'Total Sales'), color: 'primary', data: @json(array_map(fn ($r) => (float) ($r['sum_total'] ?? 0), $chartData)) }]
});
</script>
@endif
