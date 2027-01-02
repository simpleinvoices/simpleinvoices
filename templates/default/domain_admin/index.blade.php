{{-- Domain Admin dashboard --}}
<div class="alert alert-info mb-3" role="status">
    <div class="fw-medium mb-1">{{ $LANG['customer_portal'] ?? '' }}</div>
    <p class="small text-secondary mb-2">{{ $LANG['customer_portal_hint'] ?? '' }}</p>
    <code class="d-block small user-select-all text-break">{{ $customerPortalUrl ?? '' }}</code>
</div>

<div class="row row-cards mb-3">
    <div class="col-sm-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="subheader">{{ $LANG['customer_accounts'] ?? '' }}</div>
                <div class="h1 mb-3">{{ $customerUserCount }}</div>
                <a href="index.php?module=domain_admin&view=users&filter=customer" class="btn btn-sm btn-outline-primary">
                    <i class="ti ti-users me-1"></i>{{ $LANG['view'] ?? '' }}
                </a>
                <a href="index.php?module=domain_admin&view=user_add&role=customer" class="btn btn-sm btn-primary ms-1">
                    <i class="ti ti-plus me-1"></i>{{ $LANG['add'] ?? '' }}
                </a>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="subheader">{{ $LANG['biller_accounts'] ?? '' }}</div>
                <div class="h1 mb-3">{{ $billerUserCount }}</div>
                <a href="index.php?module=domain_admin&view=users&filter=biller" class="btn btn-sm btn-outline-primary">
                    <i class="ti ti-users me-1"></i>{{ $LANG['view'] ?? '' }}
                </a>
                <a href="index.php?module=domain_admin&view=user_add&role=biller" class="btn btn-sm btn-primary ms-1">
                    <i class="ti ti-plus me-1"></i>{{ $LANG['add'] ?? '' }}
                </a>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="subheader">{{ $LANG['customers_without_login'] ?? '' }}</div>
                <div class="h1 mb-3 @if($unlinkedCustomers > 0) text-warning @endif">{{ $unlinkedCustomers }}</div>
                @if($unlinkedCustomers > 0)
                <a href="index.php?module=domain_admin&view=user_add&role=customer" class="btn btn-sm btn-warning">
                    <i class="ti ti-plus me-1"></i>{{ $LANG['create_logins'] ?? '' }}
                </a>
                @endif
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-lg-3">
        <div class="card">
            <div class="card-body">
                <div class="subheader">{{ $LANG['billers_without_login'] ?? '' }}</div>
                <div class="h1 mb-3 @if($unlinkedBillers > 0) text-warning @endif">{{ $unlinkedBillers }}</div>
                @if($unlinkedBillers > 0)
                <a href="index.php?module=domain_admin&view=user_add&role=biller" class="btn btn-sm btn-warning">
                    <i class="ti ti-plus me-1"></i>{{ $LANG['create_logins'] ?? '' }}
                </a>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">{{ $LANG['domain_admin_actions'] ?? '' }}</h3>
    </div>
    <div class="list-group list-group-flush">
        <a href="index.php?module=domain_admin&view=users" class="list-group-item list-group-item-action">
            <div class="row align-items-center">
                <div class="col-auto"><span class="avatar bg-blue-lt"><i class="ti ti-users"></i></span></div>
                <div class="col">
                    <div class="fw-medium">{{ $LANG['manage_login_accounts'] ?? '' }}</div>
                    <div class="text-secondary small">{{ $LANG['manage_login_accounts_hint'] ?? '' }}</div>
                </div>
                <div class="col-auto text-secondary"><i class="ti ti-chevron-right"></i></div>
            </div>
        </a>
        <a href="index.php?module=domain_admin&view=user_add" class="list-group-item list-group-item-action">
            <div class="row align-items-center">
                <div class="col-auto"><span class="avatar bg-green-lt"><i class="ti ti-user-plus"></i></span></div>
                <div class="col">
                    <div class="fw-medium">{{ $LANG['add_login_account'] ?? '' }}</div>
                    <div class="text-secondary small">{{ $LANG['add_login_account_hint'] ?? '' }}</div>
                </div>
                <div class="col-auto text-secondary"><i class="ti ti-chevron-right"></i></div>
            </div>
        </a>
        <a href="index.php?module=customers&view=manage" class="list-group-item list-group-item-action">
            <div class="row align-items-center">
                <div class="col-auto"><span class="avatar bg-purple-lt"><i class="ti ti-address-book"></i></span></div>
                <div class="col">
                    <div class="fw-medium">{{ $LANG['manage_customers'] ?? '' }}</div>
                    <div class="text-secondary small">{{ $LANG['manage_customers_hint'] ?? '' }}</div>
                </div>
                <div class="col-auto text-secondary"><i class="ti ti-chevron-right"></i></div>
            </div>
        </a>
        <a href="index.php?module=billers&view=manage" class="list-group-item list-group-item-action">
            <div class="row align-items-center">
                <div class="col-auto"><span class="avatar bg-orange-lt"><i class="ti ti-building-store"></i></span></div>
                <div class="col">
                    <div class="fw-medium">{{ $LANG['manage_billers'] ?? '' }}</div>
                    <div class="text-secondary small">{{ $LANG['manage_billers_hint'] ?? '' }}</div>
                </div>
                <div class="col-auto text-secondary"><i class="ti ti-chevron-right"></i></div>
            </div>
        </a>
    </div>
</div>
