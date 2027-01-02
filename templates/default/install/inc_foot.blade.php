			@if(!($install_new_domain_bootstrap ?? false))
			@php
				$appWebsite = $config->app?->website ?? 'https://simpleinvoices.org';
			@endphp
			<div class="text-center mt-4 text-secondary small">
				{!! strtr(e($LANG['install_need_help'] ?? ''), ['{website}' => '<a href="' . e($appWebsite) . '" target="_blank" rel="noopener">' . e($appWebsite) . '</a>']) !!}
			</div>
			@endif
		</div>
	</div>
</div>
