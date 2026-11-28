<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PlatformResource;
use App\Services\BackupRetentionService;
use App\Services\DatabaseBackupService;
use App\Services\FileBackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin visibility into and manual control over the backup schedule (see routes/console.php for
 * the actual daily automation). Deliberately doesn't expose a restore endpoint over HTTP — see
 * the system:restore-database command for why that's a CLI-only, --force-gated operation.
 */
class BackupController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json((new PlatformResource)->useModule('backup_runs')->newQuery()->latest()->paginate(25));
    }

    public function store(Request $request, DatabaseBackupService $databaseBackups, FileBackupService $fileBackups): JsonResponse
    {
        $this->authorizePlatform($request);
        $validated = $request->validate(['type' => ['required', Rule::in(['database', 'files'])]]);
        $result = $validated['type'] === 'database' ? $databaseBackups->run() : $fileBackups->run();

        return response()->json($result, 201);
    }

    public function verify(Request $request, int $id, DatabaseBackupService $backups): JsonResponse
    {
        $this->authorizePlatform($request);
        $run = (new PlatformResource)->useModule('backup_runs')->newQuery()->findOrFail($id);
        abort_unless(data_get($run->data, 'type') === 'database', 422, 'Only database backups can be verified.');
        $ok = $backups->verify(data_get($run->data, 'path'), data_get($run->data, 'disk'));
        $run->update(['data' => [...$run->data, 'verified_at' => now()->toIso8601String(), 'verified_ok' => $ok]]);

        return response()->json(['verified' => $ok]);
    }

    public function prune(Request $request, BackupRetentionService $retention): JsonResponse
    {
        $this->authorizePlatform($request);

        return response()->json($retention->prune());
    }

    /** Backup infrastructure is shared, not a company's own data — super admin only, same as QueueController. */
    private function authorizePlatform(Request $request): void
    {
        abort_unless(in_array($request->user()->role, config('platform.platform_roles'), true) && $request->user()->can('platform.manage'), 403);
    }
}
