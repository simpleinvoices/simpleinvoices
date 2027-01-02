{{-- database_sqlpatches.blade.php - Tabler.io styled DB patch wizard --}}

@php $mode = $page['mode'] ?? 'list'; @endphp

{{-- ═══════════════════════════════════════════════════════════════════════
     MODE: done - all patches already applied, redirect to dashboard
     ═══════════════════════════════════════════════════════════════════════ --}}
@if($mode === 'done')

<div class="container-tight py-6">
    <div class="text-center mb-5">
        <span class="avatar avatar-xl bg-success-lt mb-3" style="width:5rem;height:5rem;font-size:2.5rem;">
            <i class="ti ti-circle-check text-success"></i>
        </span>
        <h1 class="mt-3 mb-1">{{ $LANG['database_up_to_date'] ?? '' }}</h1>
        <p class="text-secondary">{{ $LANG['database_up_to_date_text'] ?? '' }}</p>
    </div>

    <div class="card">
        <div class="card-body text-center py-5">
            <div class="mb-4">
                <div class="progress mb-2" style="height:6px;">
                    <div class="progress-bar bg-success progress-bar-animated" role="progressbar"
                         style="width:100%" id="redirect-bar"></div>
                </div>
                <p class="text-secondary small mb-0" id="redirect-msg">
                    {!! strtr(e($LANG['patch_redirecting'] ?? ''), ['{seconds}' => '<strong id="redirect-count">' . (int) ($page['refresh'] ?? 3) . '</strong>']) !!}
                </p>
            </div>
            <a href="index.php" class="btn btn-success">
                <i class="ti ti-home me-1"></i>{{ $LANG['go_to_dashboard_now'] ?? '' }}
            </a>
        </div>
    </div>
</div>

@if(!empty($page['refresh']))
<meta http-equiv="refresh" content="{{ $page['refresh'] }};url=index.php">
@endif

<script>
(function () {
    var n = {{ (int)($page['refresh'] ?? 3) }};
    var el = document.getElementById('redirect-count');
    var bar = document.getElementById('redirect-bar');
    var total = n;
    var t = setInterval(function () {
        n--;
        if (el) el.textContent = n;
        if (bar) bar.style.width = Math.round((total - n) / total * 100) + '%';
        if (n <= 0) clearInterval(t);
    }, 1000);
}());
</script>

{{-- ═══════════════════════════════════════════════════════════════════════
     MODE: list - show pending patches, prompt user to apply
     ═══════════════════════════════════════════════════════════════════════ --}}
@elseif($mode === 'list')

@php $count = (int)($page['pending_count'] ?? 0); @endphp

<div class="container-tight py-4">

    {{-- Step indicator --}}
    <div class="text-center mb-5">
        <span class="avatar avatar-xl bg-warning-lt mb-3" style="width:5rem;height:5rem;font-size:2.5rem;">
            <i class="ti ti-database-import text-warning"></i>
        </span>
        <h1 class="mt-3 mb-1">{{ $LANG['database_upgrade_required'] ?? '' }}</h1>
        <p class="text-secondary">
            @if($count === 1)
                {{ $LANG['patches_needed_one'] ?? '' }}
            @else
                {{ strtr($LANG['patches_needed'] ?? '', ['{count}' => $count]) }}
            @endif
        </p>
    </div>

    {{-- Step pills --}}
    <ul class="steps steps-counter mb-5">
        <li class="step-item active">{{ $LANG['review_patches'] ?? '' }}</li>
        <li class="step-item">{{ $LANG['backup_database'] ?? '' }}</li>
        <li class="step-item">{{ $LANG['apply_updates'] ?? '' }}</li>
    </ul>

    {{-- Patches table --}}
    <div class="card mb-4">
        <div class="card-header">
            <h3 class="card-title">
                <i class="ti ti-list-check me-2"></i>{{ $LANG['pending_patches'] ?? '' }}
            </h3>
            <div class="card-options">
                <span class="badge bg-warning-lt text-warning border border-warning">
                    {{ strtr($LANG['patches_pending_count'] ?? '', ['{count}' => $count]) }}
                </span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table table-hover">
                <thead>
                    <tr>
                        <th style="width:80px">#</th>
                        <th>{{ $LANG['description'] ?? '' }}</th>
                        <th style="width:120px" class="text-end">{{ $LANG['release'] ?? '' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($page['rows'] ?? []) as $row)
                    <tr>
                        <td>
                            <span class="badge bg-secondary-lt text-secondary">{{ $row['id'] }}</span>
                        </td>
                        <td>{{ $row['name'] }}</td>
                        <td class="text-end text-secondary small">{{ $row['date'] }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="3" class="text-center text-secondary py-4">{{ $LANG['no_pending_patches'] ?? '' }}</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-content-end">
            <a href="index.php?case=backup" class="btn btn-primary">
                {{ $LANG['patch_next_backup'] ?? '' }} <i class="ti ti-arrow-right ms-1"></i>
            </a>
        </div>
    </div>

</div>

{{-- ═══════════════════════════════════════════════════════════════════════
     MODE: backup - step 2, download backup then continue to apply
     ═══════════════════════════════════════════════════════════════════════ --}}
@elseif($mode === 'backup')

@php $count = (int)($page['pending_count'] ?? 0); @endphp

<div class="container-tight py-4">

    <div class="text-center mb-5">
        <span class="avatar avatar-xl bg-warning-lt mb-3" style="width:5rem;height:5rem;font-size:2.5rem;">
            <i class="ti ti-database-export text-warning"></i>
        </span>
        <h1 class="mt-3 mb-1">{{ $LANG['backup_your_database'] ?? '' }}</h1>
        <p class="text-secondary">{{ $LANG['patch_backup_hint'] ?? '' }}</p>
    </div>

    {{-- Step pills --}}
    <ul class="steps steps-counter mb-5">
        <li class="step-item">{{ $LANG['review_patches'] ?? '' }}</li>
        <li class="step-item active">{{ $LANG['backup_database'] ?? '' }}</li>
        <li class="step-item">{{ $LANG['apply_updates'] ?? '' }}</li>
    </ul>

    {{-- Format explainer --}}
    <div class="alert alert-info mb-4">
        <div class="d-flex gap-2">
            <i class="ti ti-info-circle flex-shrink-0 mt-1"></i>
            <div class="small">
                <strong>SQL</strong> - {{ $LANG['backup_sql_explained'] ?? '' }}<br>
                <strong>JSON</strong> - {{ $LANG['backup_json_explained'] ?? '' }}
            </div>
        </div>
    </div>

    {{-- SQL download --}}
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="avatar avatar-md bg-primary-lt rounded-3">
                    <i class="ti ti-database-export text-primary"></i>
                </span>
                <div class="flex-fill">
                    <div class="fw-semibold">{{ $LANG['sql_backup'] ?? '' }} <span class="badge bg-primary-lt text-primary ms-1">{{ $LANG['recommended'] ?? '' }}</span></div>
                    <div class="text-secondary small">{{ $LANG['sql_backup_hint'] ?? '' }}</div>
                </div>
                <button type="button" class="btn btn-primary" id="si_patch_sql_btn" onclick="siPatchDownload('sql', this)">
                    <i class="ti ti-download me-1"></i>{{ $LANG['download_sql'] ?? '' }}
                </button>
            </div>
        </div>
    </div>

    {{-- JSON download --}}
    <div class="card mb-4">
        <div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="avatar avatar-md bg-teal-lt rounded-3">
                    <i class="ti ti-json text-teal"></i>
                </span>
                <div class="flex-fill">
                    <div class="fw-semibold">{{ $LANG['json_export'] ?? '' }}</div>
                    <div class="text-secondary small">{{ $LANG['json_export_hint'] ?? '' }}</div>
                </div>
                <button type="button" class="btn btn-outline-teal" id="si_patch_json_btn" onclick="siPatchDownload('json', this)">
                    <i class="ti ti-download me-1"></i>{{ $LANG['download_json'] ?? '' }}
                </button>
            </div>
        </div>
    </div>

    {{-- Download confirmation --}}
    <div id="si_patch_backup_status" class="alert alert-success d-flex gap-2 mb-4 d-none">
        <i class="ti ti-circle-check flex-shrink-0 mt-1"></i>
        <div>{{ $LANG['patch_backup_done'] ?? '' }}</div>
    </div>

    {{-- Nav --}}
    <div class="d-flex justify-content-between">
        <a href="index.php" class="btn btn-ghost-secondary">
            <i class="ti ti-arrow-left me-1"></i>{{ $LANG['back'] ?? '' }}
        </a>
        <a href="index.php?case=run" class="btn btn-primary">
            <i class="ti ti-player-play me-1"></i>{{ strtr($LANG[$count === 1 ? 'patch_apply_one' : 'patch_apply'] ?? '', ['{count}' => $count]) }}
        </a>
    </div>

</div>

<script>
function siPatchDownload(type, btn) {
    var originalHTML = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span>' + @json($LANG['preparing'] ?? '');

    var op  = type === 'sql' ? 'view_sql' : 'view_json';
    var url = 'index.php?module=options&view=backup_database_ajax&op=' + op;

    fetch(url)
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (!data.ok) {
                btn.disabled = false;
                btn.innerHTML = originalHTML;
                alert(data.error || @json($LANG['download_failed'] ?? ''));
                return;
            }

            var today = new Date();
            var stamp = today.getFullYear()
                + ('0'+(today.getMonth()+1)).slice(-2)
                + ('0'+today.getDate()).slice(-2);

            var raw, filename, mime;
            if (type === 'sql') {
                raw      = data.raw;
                filename = 'simple_invoices_backup_' + stamp + '.sql';
                mime     = 'application/octet-stream';
            } else {
                raw      = JSON.stringify(data.data, null, 2);
                filename = 'simple_invoices_data_' + stamp + '.json';
                mime     = 'application/json';
            }

            var blob = new Blob([raw], { type: mime });
            var a    = document.createElement('a');
            a.href     = URL.createObjectURL(blob);
            a.download = filename;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(a.href);

            btn.disabled = false;
            btn.innerHTML = '<i class="ti ti-check me-1"></i>' + @json($LANG['downloaded'] ?? '');
            btn.classList.add(type === 'sql' ? 'btn-success' : 'btn-outline-success');
            if (type === 'sql') btn.classList.remove('btn-primary');

            document.getElementById('si_patch_backup_status').classList.remove('d-none');
        })
        .catch(function(e) {
            btn.disabled = false;
            btn.innerHTML = originalHTML;
            alert(@json($LANG['download_failed'] ?? '') + ': ' + e.message);
        });
}
</script>

{{-- ═══════════════════════════════════════════════════════════════════════
     MODE: run - patches applied, show results and redirect
     ═══════════════════════════════════════════════════════════════════════ --}}
@elseif($mode === 'failed')

<div class="container-tight py-4">
    <div class="text-center mb-4">
        <span class="avatar avatar-xl bg-danger-lt mb-3" style="width:5rem;height:5rem;font-size:2.5rem;">
            <i class="ti ti-alert-triangle text-danger"></i>
        </span>
        <h1 class="mt-3 mb-1">{{ $LANG['patch_failed_title'] ?? '' }}</h1>
        <p class="text-secondary">
            {{ strtr($LANG['patch_failed_text'] ?? '', ['{id}' => $page['failed']['id'], '{count}' => (int) $page['applied_count']]) }}
        </p>
    </div>
    <div class="card">
        <div class="card-body">
            <p>{!! $page['failed']['name'] !!}</p>
            <p class="text-secondary mb-0">{{ $LANG['patch_failed_hint'] ?? '' }}</p>
        </div>
        <div class="card-footer text-end"><a href="index.php" class="btn btn-primary">{{ $LANG['back_to_upgrade'] ?? '' }}</a></div>
    </div>
</div>

@elseif($mode === 'run')

@php $applied = (int)($page['applied_count'] ?? count($page['rows'] ?? [])); @endphp

<div class="container-tight py-4">

    {{-- Step indicator --}}
    <div class="text-center mb-5">
        <span class="avatar avatar-xl bg-success-lt mb-3" style="width:5rem;height:5rem;font-size:2.5rem;">
            <i class="ti ti-circle-check text-success"></i>
        </span>
        <h1 class="mt-3 mb-1">{{ $LANG['patches_done_title'] ?? '' }}</h1>
        <p class="text-secondary">
            @if($applied === 1)
                {{ $LANG['patches_done_one'] ?? '' }}
            @elseif($applied > 0)
                {{ strtr($LANG['patches_done'] ?? '', ['{count}' => $applied]) }}
            @else
                {{ $LANG['patches_up_to_date'] ?? '' }}
            @endif
        </p>
    </div>

    {{-- Step pills --}}
    <ul class="steps steps-counter mb-5">
        <li class="step-item">{{ $LANG['review_patches'] ?? '' }}</li>
        <li class="step-item">{{ $LANG['backup_database'] ?? '' }}</li>
        <li class="step-item active">{{ $LANG['apply_updates'] ?? '' }}</li>
    </ul>

    {{-- Applied patches --}}
    @if(!empty($page['rows']))
    <div class="card mb-4">
        <div class="card-header">
            <h3 class="card-title">
                <i class="ti ti-checks me-2"></i>{{ $LANG['applied_patches'] ?? '' }}
            </h3>
            <div class="card-options">
                <span class="badge bg-success-lt text-success border border-success">
                    {{ strtr($LANG['patches_applied_count'] ?? '', ['{count}' => $applied]) }}
                </span>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th style="width:60px"></th>
                        <th style="width:80px">#</th>
                        <th>{{ $LANG['description'] ?? '' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach(($page['rows'] ?? []) as $row)
                    <tr>
                        <td>
                            <span class="avatar avatar-sm bg-success-lt rounded-circle">
                                <i class="ti ti-check text-success" style="font-size:0.85rem;"></i>
                            </span>
                        </td>
                        <td class="text-secondary small">
                            <span class="badge bg-secondary-lt text-secondary">{{ $row['id'] ?? '' }}</span>
                        </td>
                        <td>{{ $row['name'] ?? '' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    {{-- Redirect card --}}
    <div class="card">
        <div class="card-body text-center py-5">
            <p class="text-secondary mb-3">
                {!! strtr(e($LANG['patch_redirecting'] ?? ''), ['{seconds}' => '<strong id="redirect-count">' . (int) ($page['refresh'] ?? 5) . '</strong>']) !!}
            </p>
            <div class="progress mb-4" style="height:6px;max-width:300px;margin:0 auto;">
                <div class="progress-bar bg-success progress-bar-animated" role="progressbar"
                     style="width:0%" id="redirect-bar"></div>
            </div>
            <a href="index.php" class="btn btn-success">
                <i class="ti ti-home me-1"></i>{{ $LANG['go_to_dashboard_now'] ?? '' }}
            </a>
        </div>
    </div>

</div>

@if(!empty($page['refresh']))
<meta http-equiv="refresh" content="{{ $page['refresh'] }};url=index.php">
@endif

<script>
(function () {
    var n = {{ (int)($page['refresh'] ?? 5) }};
    var el = document.getElementById('redirect-count');
    var bar = document.getElementById('redirect-bar');
    var total = n;
    var t = setInterval(function () {
        n--;
        if (el) el.textContent = n;
        if (bar) bar.style.width = Math.round((total - n) / total * 100) + '%';
        if (n <= 0) clearInterval(t);
    }, 1000);
}());
</script>

{{-- ═══════════════════════════════════════════════════════════════════════
     MODE: init - first-time patch table initialisation
     ═══════════════════════════════════════════════════════════════════════ --}}
@elseif($mode === 'init')

<div class="container-tight py-4">
    <div class="text-center mb-5">
        <span class="avatar avatar-xl bg-blue-lt mb-3" style="width:5rem;height:5rem;font-size:2.5rem;">
            <i class="ti ti-database-plus text-blue"></i>
        </span>
        <h1 class="mt-3 mb-1">{{ $LANG['patch_init_title'] ?? '' }}</h1>
        <p class="text-secondary">{{ $LANG['patch_init_text'] ?? '' }}</p>
    </div>

    <div class="card mb-4">
        <div class="card-header">
            <h3 class="card-title"><i class="ti ti-terminal me-2"></i>{{ $LANG['setup_log'] ?? '' }}</h3>
        </div>
        <div class="card-body">
            <div class="text-secondary small font-monospace">{!! $page['init_log'] ?? '' !!}</div>
        </div>
        <div class="card-footer d-flex justify-content-end">
            <a href="index.php?module=options&view=database_sqlpatches" class="btn btn-primary">
                <i class="ti ti-arrow-right me-1"></i>{{ $LANG['patch_init_continue'] ?? '' }}
            </a>
        </div>
    </div>
</div>

@else

{{-- Fallback for legacy/unknown mode --}}
<div class="card">
    <div class="card-body">
        @if(!empty($page['message']))
        <div class="alert alert-info mb-3">{{ $page['message'] }}</div>
        @endif
        @if(!empty($page['html']))
        {!! $page['html'] !!}
        @endif
        @if(!empty($page['rows']))
        <ul class="list-group list-group-flush mt-3">
            @foreach(($page['rows']) as $row)
            <li class="list-group-item">{!! $row['text'] ?? '' !!}</li>
            @endforeach
        </ul>
        @endif
    </div>
</div>
@if(!empty($page['refresh']))
<meta http-equiv="refresh" content="{{ $page['refresh'] }};url=index.php">
@endif

@endif
