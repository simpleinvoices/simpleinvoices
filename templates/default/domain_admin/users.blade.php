{{-- Domain Admin: list customer and biller login accounts --}}
@php
    $filter = get('filter') ?? '';
    $filtered = array_values(array_filter($domainUsers ?? [], function($u) use ($filter) {
        return !$filter || $u['role_name'] === $filter;
    }));
@endphp

@if(!empty($domainUserSavedOp))
    <div class="alert alert-success mb-3">
        <i class="ti ti-check me-1"></i>
        @if($domainUserSavedOp === 'insert_domain_user')
            {{ $LANG['login_account_created'] ?? '' }}
        @else
            {{ $LANG['login_account_updated'] ?? '' }}
        @endif
    </div>
@endif

<div class="card">
    {{-- Filter tabs --}}
    <div class="card-header">
        <ul class="nav nav-tabs card-header-tabs">
            <li class="nav-item">
                <a class="nav-link @if(!$filter) active @endif"
                   href="index.php?module=domain_admin&view=users">{{ $LANG['all'] ?? '' }}</a>
            </li>
            <li class="nav-item">
                <a class="nav-link @if($filter === 'customer') active @endif"
                   href="index.php?module=domain_admin&view=users&filter=customer">
                    <i class="ti ti-address-book me-1"></i>{{ $LANG['customers'] ?? '' }}
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link @if($filter === 'biller') active @endif"
                   href="index.php?module=domain_admin&view=users&filter=biller">
                    <i class="ti ti-building-store me-1"></i>{{ $LANG['billers'] ?? '' }}
                </a>
            </li>
        </ul>
    </div>

    @if(empty($filtered))
        <div class="card-body">
            <div class="empty">
                <div class="empty-icon"><i class="ti ti-users-group" style="font-size:3rem;"></i></div>
                <p class="empty-title">{{ $LANG['no_login_accounts'] ?? '' }}</p>
                <p class="empty-subtitle text-secondary">
                    {{ $LANG['no_login_accounts_hint'] ?? '' }}
                </p>
                <div class="empty-action">
                    <a href="index.php?module=domain_admin&view=user_add" class="btn btn-primary">
                        <i class="ti ti-plus me-1"></i>{{ $LANG['add_login_account'] ?? '' }}
                    </a>
                </div>
            </div>
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead>
                    <tr>
                        <th>{{ $LANG['name'] ?? '' }}</th>
                        <th>{{ $LANG['email'] ?? '' }}</th>
                        <th>{{ $LANG['role'] ?? '' }}</th>
                        <th>{{ $LANG['linked_to'] ?? '' }}</th>
                        <th>{{ $LANG['status'] ?? '' }}</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($filtered as $u)
                    @php
                        $linkedName = $u['role_name'] === 'customer'
                            ? (isset($u['customer_name']) ? e($u['customer_name']) : '<span class="text-danger">unlinked</span>')
                            : (isset($u['biller_name']) ? e($u['biller_name']) : '<span class="text-danger">unlinked</span>');
                        $roleIcon = $u['role_name'] === 'customer' ? 'ti-address-book' : 'ti-building-store';
                        $roleBadge = $u['role_name'] === 'customer' ? 'bg-blue-lt' : 'bg-orange-lt';
                    @endphp
                    <tr>
                        <td class="fw-medium">{{ $u['name'] ?: '-' }}</td>
                        <td class="text-secondary">{{ $u['email'] }}</td>
                        <td>
                            <span class="badge {{ $roleBadge }}">
                                <i class="ti {{ $roleIcon }} me-1"></i>{{ $LANG['role_' . $u['role_name']] ?? ucfirst($u['role_name']) }}
                            </span>
                        </td>
                        <td>{!! $linkedName !!}</td>
                        <td>
                            @if($u['enabled'])
                                <span class="badge bg-success-lt">{{ $LANG['enabled'] ?? '' }}</span>
                            @else
                                <span class="badge bg-danger-lt">{{ $LANG['disabled'] ?? '' }}</span>
                            @endif
                        </td>
                        <td>
                            <a href="index.php?module=domain_admin&view=user_edit&id={{ urlencode($u['id']) }}"
                               class="btn btn-sm btn-outline-secondary">
                                <i class="ti ti-edit me-1"></i>{{ $LANG['edit'] ?? '' }}
                            </a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
