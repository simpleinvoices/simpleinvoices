@php($p = $report_page ?? ['page' => 1, 'pages' => 1])
@if($p['pages'] > 1)
@php($link = fn ($n) => 'index.php?' . http_build_query(['module' => 'reports', 'view' => $report_view, 'page' => $n]))
<div class="card-footer d-flex align-items-center">
	<span class="text-secondary">{{ $LANG['page'] ?? 'Page' }} {{ $p['page'] }} {{ $LANG['of'] ?? 'of' }} {{ $p['pages'] }}</span>
	<ul class="pagination m-0 ms-auto">
		@foreach([['chevrons-left', 1], ['chevron-left', $p['page'] - 1], ['chevron-right', $p['page'] + 1], ['chevrons-right', $p['pages']]] as [$icon, $n])
		<li class="page-item @if($n < 1 || $n > $p['pages'] || $n === $p['page']) disabled @endif">
			<a class="page-link" href="{{ $link(max(1, min($p['pages'], $n))) }}" aria-label="{{ $LANG['page'] ?? 'Page' }} {{ max(1, min($p['pages'], $n)) }}"><i class="ti ti-{{ $icon }}"></i></a>
		</li>
		@endforeach
	</ul>
</div>
@endif
