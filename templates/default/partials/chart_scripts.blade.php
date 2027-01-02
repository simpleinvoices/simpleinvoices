@once('si-charts')
<script>window.SI_CHART_OTHER = @json($LANG['other'] ?? 'Other');</script>
<script src="{{ $siUrl ?? '.' }}/templates/default/vendor/chart.js/chart.umd.min.js"></script>
<script src="{{ $siUrl ?? '.' }}/include/js/si-chart.js"></script>
@endonce
