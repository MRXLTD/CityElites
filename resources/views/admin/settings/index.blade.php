@extends('admin.layouts.admin')

@section('title', 'Settings')
@section('page_title', 'System Settings')

@section('content')

    <div class="alert alert-warning">
        <div class="d-flex">
            <div><i class="ti ti-alert-triangle me-2"></i></div>
            <div>
                <strong>This edits the live <code>.env</code> file directly.</strong>
                A wrong <code>DB_*</code>, <code>APP_KEY</code>, or mail value can break the site
                immediately, including this page. A backup of the current file is written
                automatically to <code>storage/app/env-backups/</code> before every save — if a
                change breaks the app, restore that backup over SSH.
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-body">
            <div class="input-icon">
                <input type="text" id="env-filter" class="form-control" placeholder="Filter keys&hellip;">
                <span class="input-icon-addon"><i class="ti ti-search"></i></span>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}"
          onsubmit="return confirm('Save changes to the live .env file? A backup will be written first, but a wrong value can break the site immediately.');">
        @csrf

        {{-- Each of EnvFileService::groupedPairs()'s own category groups (the
             .env file's OWN blank-line-separated sections, see that method's
             docblock) is now a collapsible accordion item instead of a flat
             stacked card — with 56+ keys across a dozen-plus groups, an
             all-expanded wall of fields made it hard to find any one
             category. All start collapsed; the filter box below force-
             expands (and un-hides) only the groups that actually contain a
             match, and restores this default collapsed state when cleared
             — see the script at the bottom of this file. --}}
        <div class="accordion mb-4" id="env-accordion">
            @foreach ($groups as $group)
                @php $groupId = 'env-group-'.$loop->index; @endphp
                <div class="accordion-item env-group">
                    <h2 class="accordion-header">
                        <button
                            class="accordion-button collapsed"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#{{ $groupId }}-collapse"
                            aria-expanded="false"
                            aria-controls="{{ $groupId }}-collapse"
                        >
                            {{ $group['title'] }}
                            <span class="badge bg-secondary-lt ms-2">{{ count($group['pairs']) }}</span>
                        </button>
                    </h2>
                    <div id="{{ $groupId }}-collapse" class="accordion-collapse collapse" data-bs-parent="#env-accordion">
                        <div class="accordion-body">
                            <div class="row">
                                @foreach ($group['pairs'] as $pair)
                                    <div class="col-md-6 mb-3 env-field" data-key="{{ strtolower($pair['key']) }}">
                                        <label class="form-label"><code>{{ $pair['key'] }}</code></label>
                                        <input
                                            type="text"
                                            name="env[{{ $pair['key'] }}]"
                                            class="form-control font-monospace"
                                            value="{{ old('env.'.$pair['key'], $pair['value']) }}"
                                            autocomplete="off"
                                        >
                                        @if (in_array($pair['key'], ['APP_KEY', 'SESSION_COOKIE', 'SESSION_DRIVER', 'SESSION_DOMAIN', 'SESSION_PATH', 'SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT'], true))
                                            <div class="form-hint text-warning">Changing this signs every member out, you included.</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mb-4 text-end">
            <button type="submit" class="btn btn-primary">Save Settings</button>
        </div>
    </form>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Backups</h3>
        </div>
        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
                        <th>Backup</th>
                        <th>Created</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($backups as $backup)
                        <tr>
                            <td><code>{{ $backup['name'] }}</code></td>
                            <td class="text-secondary">{{ $backup['created_at']->format('M j, Y g:ia') }}</td>
                            <td>
                                <form method="POST" action="{{ route('admin.settings.restore') }}"
                                      onsubmit="return confirm('Restore this backup over the current .env? The current file will itself be backed up first.');">
                                    @csrf
                                    <input type="hidden" name="backup" value="{{ $backup['name'] }}">
                                    <button type="submit" class="btn btn-sm btn-outline-warning">
                                        <i class="ti ti-history me-1"></i> Restore
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-secondary py-4">No backups yet — one is written the first time you save.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    (function () {
        var filterInput = document.getElementById('env-filter');
        if (!filterInput) { return; }

        // Groups are collapsed by default (see the accordion markup above)
        // — a collapsed .accordion-collapse has display:none from Bootstrap
        // itself, so a match hidden inside one would never actually be
        // visible without also force-expanding its accordion item. Setting
        // .show()/removing it directly (rather than going through the
        // Collapse JS API) keeps this independent of whichever global name
        // Tabler's bundled Bootstrap happens to expose.
        function setExpanded(button, collapseEl, expanded) {
            collapseEl.classList.toggle('show', expanded);
            button.classList.toggle('collapsed', !expanded);
            button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }

        filterInput.addEventListener('input', function () {
            var needle = filterInput.value.trim().toLowerCase();
            var filtering = needle !== '';

            document.querySelectorAll('.env-group').forEach(function (group) {
                var visibleCount = 0;

                group.querySelectorAll('.env-field').forEach(function (field) {
                    var matches = !filtering || field.dataset.key.indexOf(needle) !== -1;
                    field.style.display = matches ? '' : 'none';
                    if (matches) visibleCount++;
                });

                var button = group.querySelector('.accordion-button');
                var collapseEl = group.querySelector('.accordion-collapse');

                group.style.display = filtering && visibleCount === 0 ? 'none' : '';

                if (filtering) {
                    setExpanded(button, collapseEl, visibleCount > 0);
                } else {
                    // Filter cleared — back to the default collapsed state.
                    setExpanded(button, collapseEl, false);
                }
            });
        });
    })();
</script>
@endpush
