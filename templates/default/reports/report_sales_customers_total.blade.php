@php
	$data = $data ?? [];
	$rg = $report_chart_guard ?? ['enabled' => true];
	$omitCap = !empty($rg['chart_omitted_invoice_cap']);
	$chartData = $omitCap ? [] : ($report_chart_data ?? $data);
	$total_sales = $total_sales ?? 0;
	$customer_count = count($data);
	$showChart = !$omitCap && count($chartData) > 0 && !empty($rg['enabled']);
@endphp

<div class="card">

	{{-- Summary stats --}}
	<div class="card-body border-bottom">
		<div class="row g-3">
			<div class="col-sm-6">
				<div class="p-3 bg-green-lt rounded-2 text-center">
					<div class="text-secondary small mb-1">{{ $LANG['total_sales'] ?? '' }}</div>
					<div class="h2 fw-bold text-green mb-0">{{ siLocal::number($total_sales) ?: '-' }}</div>
				</div>
			</div>
			<div class="col-sm-6">
				<div class="p-3 bg-blue-lt rounded-2 text-center">
					<div class="text-secondary small mb-1">{{ $LANG['customers'] ?? 'Customers' }}</div>
					<div class="h2 fw-bold text-blue mb-0">{{ $customer_count }}</div>
				</div>
			</div>
		</div>
	</div>

	@if($omitCap && $customer_count > 0)
	@include('templates.default.reports.chart_omitted_invoice_cap')
	@elseif($showChart)
	@include('templates.default.reports.chart_truncation_notice')
	{{-- Chart: donut of sales share by customer --}}
	<div class="card-body border-bottom p-2">
		<div id="chart-sales-customers"></div>
	</div>
	@endif

	<div class="table-responsive">
		<table class="table table-vcenter table-hover card-table">
			<thead>
				<tr>
					<th>#</th>
					<th>{{ $LANG['customer'] ?? '' }}</th>
					<th class="text-end">{{ $LANG['total_sales'] ?? '' }}</th>
					<th class="w-25 d-none d-md-table-cell"></th>
				</tr>
			</thead>
			<tbody>
			@foreach($data as $i => $customer)
				@php $pct = $total_sales > 0 ? round(($customer['sum_total'] / $total_sales) * 100) : 0; @endphp
				<tr>
					<td class="text-secondary">{{ $i + 1 }}</td>
					<td class="fw-medium">{{ $customer['name'] ?? '' }}</td>
					<td class="text-end fw-semibold">{!! CurrencySignHelper::format($customer['sum_total'] ?? 0, $customer['currency_sign'] ?? '', '', $customer['currency_code'] ?? '') !!}@if(!empty($customer['currency_code'])) <span class="badge bg-secondary-lt text-muted ms-1" style="font-size:.7rem">{{ $customer['currency_code'] }}</span>@endif</td>
					<td class="d-none d-md-table-cell">
						<div class="d-flex align-items-center gap-2">
							<div class="progress flex-grow-1" style="height:6px;">
								<div class="progress-bar bg-green" style="width:{{ $pct }}%"></div>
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
					<td class="text-end text-green">{{ siLocal::number($total_sales) ?: '-' }}</td>
					<td class="d-none d-md-table-cell"></td>
				</tr>
			</tfoot>
		</table>
	</div>
</div>

@if($showChart)
@include('templates.default.partials.chart_scripts')
<script>
siChart('chart-sales-customers', {
	type: 'donut',
	height: 280,
	total: @json($LANG['total_sales'] ?? 'Total Sales'),
	labels: @json(array_column($chartData, 'name')),
	series: [{ name: @json($LANG['total_sales'] ?? 'Total Sales'), data: @json(array_map(fn ($r) => (float) ($r['sum_total'] ?? 0), $chartData)) }]
});
</script>
@endif
