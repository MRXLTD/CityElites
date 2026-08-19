<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\EnvFileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'groups' => $this->envFileService->groupedPairs(),
            'backups' => $this->envFileService->backups(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'env' => ['required', 'array'],
            'env.*' => ['nullable', 'string'],
        ]);

        $updates = [];

        foreach ($validated['env'] as $key => $value) {
            abort_unless((bool) preg_match('/^[A-Z][A-Z0-9_]*$/', $key), 422, "Invalid key: {$key}");

            $updates[$key] = $value ?? '';
        }

        $this->envFileService->write($updates);

        return redirect()->route('admin.settings.index')->with('admin_success', 'Settings saved. A backup of the previous .env was written first.');
    }

    public function restore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'backup' => ['required', 'string'],
        ]);

        $this->envFileService->restore($validated['backup']);

        return redirect()->route('admin.settings.index')->with('admin_success', 'Backup restored.');
    }
}
