@php
	$data = $data ?? [];
	$chart_data = $report_chart_data ?? $data;
	$rg = $report_chart_guard ?? ['enabled' => true];
	$total_owed = $total_owed ?? 0;
	$invoice_count = $report_page['total'] ?? count($data);
	$chartHeight = max(200, min(480, count($chart_data) * 36 + 60));
	$showChart = count($chart_data) > 0 && !empty($rg['enabled']);
@endphp

<div class="card">

	{{-- Summary stats --}}
	<div class="card-body border-bottom">
		<div class="row g-3">
			<div class="col-sm-6">
				<div class="p-3 bg-red-lt rounded-2 text-center">
					<div class="text-secondary small mb-1">{{ $LANG['total_owed'] ?? '' }}</div>
					<div class="h2 fw-bold text-red mb-0">{{ siLocal::number($total_owed) ?: '-' }}</div>
				</div>
			</div>
			<div class="col-sm-6">
				<div class="p-3 bg-orange-lt rounded-2 text-center">
					<div class="text-secondary small mb-1">{{ $LANG['invoices'] ?? '' }}</div>
					<div class="h2 fw-bold text-orange mb-0">{{ $invoice_count }}</div>
				</div>
			</div>
		</div>
	</div>

	@if($showChart)
	@include('templates.default.reports.chart_truncation_notice')
	{{-- Chart: horizontal bar of top debtors --}}
	<div class="card-body border-bottom p-2">
		<div id="chart-debtors-amount" style="min-height:{{ $chartHeight }}px;"></div>
	</div>
	@endif

	<div class="table-responsive">
		<table class="table table-vcenter table-hover card-table">
			<thead>
				<tr>
					<th>{{ $LANG['invoice_id'] ?? '' }}</th>
					<th>{{ $LANG['invoice'] ?? '' }}</th>
					<th>{{ $LANG['biller'] ?? '' }}</th>
					<th>{{ $LANG['customer'] ?? '' }}</th>
					<th class="text-end">{{ $LANG['total'] ?? '' }}</th>
					<th class="text-end">{{ $LANG['paid'] ?? '' }}</th>
					<th class="text-end">{{ $LANG['owing'] ?? '' }}</th>
				</tr>
			</thead>
			<tbody>
			@foreach($data as $invoice)
				<tr>
					<td class="text-secondary">{{ $invoice['id'] ?? '' }}</td>
					<td class="fw-medium">{{ $invoice['index_name'] ?? '' }}</td>
					<td>{{ $invoice['biller'] ?? '' }}</td>
					<td>{{ $invoice['customer'] ?? '' }}</td>
					<td class="text-end">{!! CurrencySignHelper::format($invoice['inv_total'] ?? 0, $invoice['currency_sign'] ?? '', '', $invoice['denorm_currency_code'] ?? '') !!}</td>
					<td class="text-end text-secondary">{!! CurrencySignHelper::format($invoice['inv_paid'] ?? 0, $invoice['currency_sign'] ?? '', '', $invoice['denorm_currency_code'] ?? '') !!}</td>
					<td class="text-end fw-bold text-red">{!! CurrencySignHelper::format($invoice['inv_owing'] ?? 0, $invoice['currency_sign'] ?? '', '', $invoice['denorm_currency_code'] ?? '') !!}</td>
				</tr>
			@endforeach
			</tbody>
			<tfoot>
				<tr class="fw-bold">
					<td colspan="6" class="text-end text-secondary">{{ $LANG['total_owed'] ?? '' }}</td>
					<td class="text-end text-red">{{ siLocal::number($total_owed) ?: '-' }}</td>
				</tr>
			</tfoot>
		</table>
	</div>
	@include('templates.default.reports.pager', ['report_view' => 'report_debtors_by_amount'])
</div>

@if($showChart)
@include('templates.default.partials.chart_scripts')
<script>
siChart('chart-debtors-amount', {
	type: 'hbar',
	height: {{ $chartHeight }},
	labels: @json(array_map(fn ($r) => $r['index_name'] ?? $r['index_id'] ?? '', $chart_data)),
	series: [{ name: @json($LANG['owing'] ?? 'Owing'), color: 'danger', data: @json(array_map(fn ($r) => (float) ($r['inv_owing'] ?? 0), $chart_data)) }]
});
</script>
@endif
