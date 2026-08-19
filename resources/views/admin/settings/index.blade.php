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

        @foreach ($groups as $group)
            <div class="card mb-4 env-group">
                <div class="card-header">
                    <h3 class="card-title">{{ $group['title'] }}</h3>
                </div>
                <div class="card-body">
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
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @endforeach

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
        if (filterInput) {
            filterInput.addEventListener('input', function () {
                var needle = filterInput.value.trim().toLowerCase();

                document.querySelectorAll('.env-group').forEach(function (group) {
                    var visibleCount = 0;

                    group.querySelectorAll('.env-field').forEach(function (field) {
                        var matches = field.dataset.key.indexOf(needle) !== -1;
                        field.style.display = matches ? '' : 'none';
                        if (matches) visibleCount++;
                    });

                    group.style.display = visibleCount > 0 ? '' : 'none';
                });
            });
        }
    })();
</script>
@endpush
