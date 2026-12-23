@extends('admin.layouts.admin')

@section('title', 'Brand levels')
@section('page_title', 'Brand levels')

@section('content')

    <p class="text-secondary">Names and requirements can change at any time: a brand's level is worked out whenever it is shown, so nothing has to be updated and no brand is signed out or notified. A level asks for everything in its row <em>and</em> in the rows above it. Only collaborations both sides have rated count.</p>

    @php
        $fields = [
            'min_rated' => ['Rated collaborations', 'At least this many'],
            'min_score' => ['Rated well (%)', 'By its creators'],
            'min_partners' => ['Different creators', 'At least this many'],
            'no_cancel_months' => ['No cancelled booking (months)', 'Empty: not asked for'],
            'active_months' => ['Active within (months)', 'Empty: not asked for'],
        ];
    @endphp

    @if ($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <form method="POST" action="{{ route('admin.brand-levels.update') }}" class="card mb-4" id="levels-form">
        @csrf
        <div class="table-responsive">
            <table class="table table-vcenter card-table">
                <thead><tr><th class="text-wrap">Name</th>@foreach ($fields as [$label, $hint])<th class="text-wrap" title="{{ $hint }}">{{ $label }}</th>@endforeach<th class="text-wrap">Brands now</th><th class="text-wrap"></th></tr></thead>
                <tbody>
                @foreach ($levels as $level)
                    <tr>
                        <td><input type="text" name="levels[{{ $level->id }}][name]" value="{{ old('levels.'.$level->id.'.name', $level->name) }}" maxlength="24" required class="form-control" aria-label="Name" style="min-width: 140px;"></td>
                        @foreach ($fields as $field => [$label, $hint])
                            <td>
                                @if ($loop->parent->first)
                                    <span class="text-secondary">—</span>
                                    <input type="hidden" name="levels[{{ $level->id }}][{{ $field }}]" value="{{ in_array($field, ['no_cancel_months', 'active_months'], true) ? '' : 0 }}">
                                @else
                                    <input type="number" min="0" name="levels[{{ $level->id }}][{{ $field }}]" value="{{ old('levels.'.$level->id.'.'.$field, $level->$field) }}" class="form-control" aria-label="{{ $level->name }}: {{ $label }}" style="width: 100px;">
                                @endif
                            </td>
                        @endforeach
                        <td>{{ $counts[$level->key] ?? 0 }}</td>
                        <td class="text-end">
                            @unless ($loop->first)
                                <button type="submit" form="remove-{{ $level->id }}" class="btn btn-ghost-danger btn-sm" onclick="return confirm(@js('Remove '.$level->name.'? Its brands move to the level below.'))">Remove</button>
                            @endunless
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card-footer"><button type="submit" class="btn btn-primary">Save levels</button></div>
    </form>

    @foreach ($levels->skip(1) as $level)
        <form method="POST" action="{{ route('admin.brand-levels.destroy', $level) }}" id="remove-{{ $level->id }}">@csrf @method('DELETE')</form>
    @endforeach

    @if ($levels->count() < \App\Domain\Collaboration\BrandLevel::MAX)
        <form method="POST" action="{{ route('admin.brand-levels.store') }}" class="card">
            @csrf
            <div class="card-header"><h3 class="card-title">Add a level on top</h3></div>
            <div class="card-body row g-3">
                <div class="col-md-4"><label class="form-label" for="new-name">Name</label><input id="new-name" type="text" name="name" maxlength="24" required class="form-control"></div>
                @foreach ($fields as $field => [$label, $hint])
                    <div class="col-md-4"><label class="form-label" for="new-{{ $field }}">{{ $label }}</label><input id="new-{{ $field }}" type="number" min="0" name="{{ $field }}" class="form-control" {{ in_array($field, ['no_cancel_months', 'active_months'], true) ? '' : 'required' }}><small class="form-hint">{{ $hint }}</small></div>
                @endforeach
            </div>
            <div class="card-footer"><button type="submit" class="btn btn-outline-primary">Add level</button></div>
        </form>
    @endif

@endsection
