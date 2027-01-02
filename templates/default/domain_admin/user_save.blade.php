{{-- Domain Admin: save result --}}
@if(!empty($saveError))
    <div class="alert alert-danger">
        <i class="ti ti-alert-circle me-1"></i>{{ $saveError }}
    </div>
    <a href="javascript:history.back()" class="btn btn-outline-secondary me-2">
        <i class="ti ti-arrow-left me-1"></i>{{ $LANG['go_back'] ?? '' }}
    </a>
    <a href="index.php?module=domain_admin&view=users" class="btn btn-outline-primary">
        <i class="ti ti-users me-1"></i>{{ $LANG['all_accounts'] ?? '' }}
    </a>
@elseif($saved ?? false)
    {{-- Success redirects from user_save.php --}}
    <meta http-equiv="refresh" content="2;URL=index.php?module=domain_admin&amp;view=users" />
    <div class="alert alert-success">
        <i class="ti ti-check me-1"></i>{{ $LANG['account_saved'] ?? '' }}
    </div>
    <a href="index.php?module=domain_admin&view=users" class="btn btn-outline-primary">
        <i class="ti ti-users me-1"></i>{{ $LANG['login_accounts'] ?? '' }}
    </a>
@endif
