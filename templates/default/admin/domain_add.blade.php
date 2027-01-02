{{-- Admin: add domain --}}
@if(form_submitted(null) && !empty(post('name')))
    @include('templates.default.admin.domain_save')
@else

<form method="post" action="index.php?module=admin&view=domain_add" class="needs-validation" novalidate>
<div class="card">
    <div class="card-body">
        <div class="mb-3">
            <label class="form-label">{{ $LANG['domain_name'] ?? '' }}
                <i class="ti ti-asterisk text-danger" style="font-size:.7rem;"></i>
            </label>
            <input type="text" name="name" value="{{ post('name') }}" class="form-control"
                   placeholder="{{ $LANG['eg'] ?? '' }} acme-corp" required autocomplete="off"
                   pattern="[a-zA-Z0-9_\-]+"
                   oninput="this.value=this.value.replace(/[^a-zA-Z0-9_\-]/g,'')" />
            <div class="invalid-feedback">{{ $LANG['domain_name_rule'] ?? '' }}</div>
            <div class="form-hint">
                {{ $LANG['domain_name_rule'] ?? '' }}<br>
                {{ $LANG['domain_name_hint'] ?? '' }}
            </div>
        </div>
        <hr class="my-4" />
        <h6 class="text-muted mb-3">{{ $LANG['domain_administrator'] ?? '' }}</h6>
        <p class="form-hint mb-3">{{ $LANG['domain_administrator_hint'] ?? '' }}</p>
        <div class="mb-3">
            <label class="form-label">{{ $LANG['administrator_email'] ?? '' }}
                <i class="ti ti-asterisk text-danger" style="font-size:.7rem;"></i>
            </label>
            <input type="email" name="admin_email" value="{{ post('admin_email') }}" class="form-control"
                   placeholder="admin@example.com" required autocomplete="off" />
            <div class="invalid-feedback">{{ $LANG['valid_email_required'] ?? '' }}</div>
            <div class="form-hint">{{ $LANG['administrator_email_hint'] ?? '' }}</div>
        </div>
        <div class="mb-3">
            <label class="form-label">{{ $LANG['administrator_name'] ?? '' }}</label>
            <input type="text" name="admin_name" value="{{ post('admin_name') }}" class="form-control"
                   placeholder="{{ $LANG['optional'] ?? '' }}" autocomplete="name" />
        </div>
        <div class="mb-3">
            <label class="form-label">{{ $LANG['language'] ?? 'Language' }}
                <i class="ti ti-asterisk text-danger" style="font-size:.7rem;"></i>
            </label>
            <select name="registration_language" class="form-select" required>
                @php
                    $regLangDefault = post('registration_language') ?: ($registrationLanguageDefault ?? 'en_US');
                @endphp
                @foreach(($registrationLanguageList ?? []) as $lng)
                <option value="{{ $lng->shortname }}" @if($regLangDefault === (string) $lng->shortname) selected @endif>{{ $lng->name }} ({{ $lng->shortname }})</option>
                @endforeach
            </select>
            <div class="form-hint">{{ $LANG['domain_language_hint'] ?? '' }}</div>
        </div>
        <div class="mb-3">
            <label class="form-label">{{ $LANG['administrator_password'] ?? '' }}
                <i class="ti ti-asterisk text-danger" style="font-size:.7rem;"></i>
            </label>
            <input type="password" name="admin_password" value="" class="form-control"
                   placeholder="{{ $LANG['choose_strong_password'] ?? '' }}" required autocomplete="new-password" minlength="4" />
            <div class="invalid-feedback">{{ $LANG['password_required_min'] ?? '' }}</div>
        </div>
    </div>
    <div class="card-footer">
        <div class="d-flex">
            <a href="index.php?module=admin&view=domains" class="btn btn-link">{{ $LANG['cancel'] ?? '' }}</a>
            <button type="submit" class="btn btn-primary ms-auto">
                <i class="ti ti-check me-1"></i>{{ $LANG['create_domain'] ?? '' }}
            </button>
        </div>
    </div>
</div>
<input type="hidden" name="op" value="insert_domain" />
<input type="hidden" name="csrfprotectionbysr" value="{{ $domainSaveCsrfToken ?? '' }}" />
</form>

@endif
