@if($saved === true || $saved === false)
@include('shared.save_alert', [
	'success' => ($saved === true),
	'title' => ($saved === true) ? ($LANG['saved'] ?? '') : ($LANG['not_saved'] ?? ''),
	'message' => outhtml($display_block ?? '')
])
@endif
{!! $refresh_total ?? '' !!}
