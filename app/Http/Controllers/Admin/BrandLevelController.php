<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Collaboration\BrandLevel;
use App\Domain\Collaboration\Reputation;
use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Brands' membership levels: rename them, change what they ask for, add or remove one. */
class BrandLevelController extends Controller implements HasMiddleware
{
    /** @return list<Closure> gone while brand statuses are off */
    public static function middleware(): array
    {
        return [function (Request $request, Closure $next) {
            abort_unless(BrandLevel::shown(), 404);

            return $next($request);
        }];
    }

    public function index(): View
    {
        $counts = BrandProfile::query()->whereHas('user')->get()
            ->countBy(fn (BrandProfile $b) => Reputation::forBrand($b)['status']);

        return view('admin.brand-levels.index', ['levels' => BrandLevel::ladder(), 'counts' => $counts]);
    }

    public function update(Request $request): RedirectResponse
    {
        $levels = BrandLevel::ladder();
        $data = $request->validate([
            'levels' => ['required', 'array'],
            'levels.*.name' => ['required', 'string', 'max:24', 'distinct:ignore_case'],
            ...$this->rules('levels.*.'),
        ], attributes: ['levels.*.name' => 'name']);

        DB::transaction(function () use ($levels, $data) {
            foreach ($levels as $level) {
                $row = $data['levels'][$level->id] ?? null;
                if ($row === null) {
                    continue;
                }
                // Every brand starts on the first level, so it asks for nothing.
                $level->update($level->is($levels->first()) ? ['name' => $row['name']] : $row);
            }
        });

        return back()->with('admin_success', 'Brand levels saved. They apply to every brand from now on.');
    }

    /** A new level goes on top; the requirements decide who reaches it. */
    public function store(Request $request): RedirectResponse
    {
        $levels = BrandLevel::ladder();
        abort_if($levels->count() >= BrandLevel::MAX, 422);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:24', Rule::notIn($levels->pluck('name')->all())],
            ...$this->rules(),
        ]);
        $base = Str::limit(Str::slug($data['name'], '_'), 30, '') ?: 'level';
        for ($key = $base, $n = 2; $levels->contains('key', $key); $n++) {
            $key = $base.'_'.$n;
        }
        BrandLevel::query()->create([...$data, 'key' => $key, 'position' => $levels->max('position') + 1]);

        return back()->with('admin_success', $data['name'].' added as the highest level.');
    }

    public function destroy(BrandLevel $brandLevel): RedirectResponse
    {
        if ($brandLevel->is(BrandLevel::ladder()->first())) {
            return back()->with('admin_error', 'The first level is where every brand starts, so it stays.');
        }
        // Brands an admin had fixed on it go back to what the requirements give.
        BrandProfile::query()->where('status_override', $brandLevel->key)
            ->update(['status_override' => null, 'status_override_at' => null, 'status_override_by' => null]);
        $brandLevel->delete();

        return back()->with('admin_success', $brandLevel->name.' removed. Its brands are on the level below.');
    }

    /** @return array<string, list<mixed>> */
    private function rules(string $prefix = ''): array
    {
        return [
            $prefix.'min_rated' => ['required', 'integer', 'min:0', 'max:1000'],
            $prefix.'min_score' => ['required', 'integer', 'min:0', 'max:100'],
            $prefix.'min_partners' => ['required', 'integer', 'min:0', 'max:1000'],
            $prefix.'no_cancel_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            $prefix.'active_months' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];
    }
}
