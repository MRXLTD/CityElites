<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Site\Maintenance;
use App\Http\Controllers\Controller;
use App\Services\EnvFileService;
use App\Support\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * System Settings — lets an admin edit the app's own .env directly. This is
 * a deliberately high-blast-radius tool (a bad database or APP_KEY value
 * can take the whole site down, and the file holds raw secrets), built
 * exactly as requested and gated behind the existing admin-only
 * middleware; the only safety net is EnvFileService::write()'s automatic
 * pre-write backup.
 */
class SettingsController extends Controller
{
    public function __construct(
        private readonly EnvFileService $envFileService
    ) {
    }

    public function index(): View
    {
        return view('admin.settings.index', [
            'rules' => AppSettings::RULES,
            'closedSince' => Maintenance::since(),
            'values' => $this->envFileService->values(),
            // What has a tab of its own stands there; everything else as the file groups it.
            'groups' => collect($this->envFileService->groupedPairs())
                ->map(fn (array $g) => ['pairs' => array_values(array_filter($g['pairs'], fn ($p) => ! AppSettings::isNamed($p['key']) && ! in_array($p['key'], AppSettings::UNUSED, true)))] + $g)
                ->filter(fn (array $g) => $g['pairs'] !== [])->values()->all(),
            'backups' => array_slice($backups = $this->envFileService->backups(), 0, 20),
            'backupCount' => count($backups),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'env' => ['required', 'array'],
            // One line per key: a line break would write another setting.
            'env.*' => ['nullable', 'string', 'not_regex:/[\r\n]/'],
        ], ['env.*.not_regex' => 'A setting is a single line.']);

        $current = $this->envFileService->values();
        $updates = [];
        $problems = [];

        foreach ($validated['env'] as $key => $value) {
            abort_unless((bool) preg_match('/^[A-Z][A-Z0-9_]*$/', $key), 422, "Invalid key: {$key}");
            $value ??= '';
            $rule = AppSettings::RULES[$key] ?? null;

            if ($key === 'APP_NAME' && $value === '') {
                $problems['env.APP_NAME'] = 'The app needs a name.';
            }

            if (! array_key_exists($key, $current) && $value === ($rule['default'] ?? '')) {
                continue; // Still the default: no line needed.
            }
            if ($rule && $rule['type'] === 'int' && (! ctype_digit($value) || (int) $value < ($rule['min'] ?? 1))) {
                $problems["env.$key"] = $rule['label'].' is a whole number of at least '.($rule['min'] ?? 1).'.';
            }
            if ($rule && $rule['type'] === 'bool' && ! in_array(strtolower($value), ['true', 'false', '1', '0'], true)) {
                $problems["env.$key"] = $rule['label'].' is on or off.';
            }
            if ($rule && $rule['type'] === 'url' && $value !== '' && ! (str_starts_with($value, 'https://') && filter_var($value, FILTER_VALIDATE_URL))) {
                $problems["env.$key"] = $rule['label'].' is a full address that starts with https://.';
            }
            $updates[$key] = $value;
        }
        $length = fn (string $key) => (int) ($updates[$key] ?? $current[$key] ?? AppSettings::RULES[$key]['default']);
        if ($length('DESCRIPTION_MIN_LENGTH') > $length('DESCRIPTION_MAX_LENGTH')) {
            $problems['env.DESCRIPTION_MIN_LENGTH'] = 'The shortest description cannot be longer than the longest.';
        }
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }

        try {
            $backup = $this->envFileService->write($updates);
        } catch (\RuntimeException $e) {
            return redirect()->route('admin.settings.index')->with('admin_error', $e->getMessage());
        }

        return redirect()->route('admin.settings.index')->with('admin_success', $backup === '' ? 'Nothing changed.' : 'Settings saved. A backup of the previous .env was written first.');
    }

    /** "We'll be right back" for everybody but admins, or open again. */
    public function closed(Request $request): RedirectResponse
    {
        $on = $request->boolean('closed');
        Maintenance::set($on);

        return redirect()->route('admin.settings.index')->with('admin_success', $on ? 'The club is closed. Members and visitors see “We’ll be right back”.' : 'The club is open again.');
    }

    public function restore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup' => ['required', 'string'],
        ]);

        try {
            $this->envFileService->restore($validated['backup']);
        } catch (\RuntimeException $e) {
            return redirect()->route('admin.settings.index')->with('admin_error', $e->getMessage());
        }

        return redirect()->route('admin.settings.index')->with('admin_success', 'Backup restored.');
    }
}
