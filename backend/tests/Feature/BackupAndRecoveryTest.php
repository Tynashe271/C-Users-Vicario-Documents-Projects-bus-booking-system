<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\PlatformResource;
use App\Models\User;
use App\Services\BackupRetentionService;
use App\Services\DatabaseBackupService;
use App\Services\FileBackupService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BackupAndRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_database_backup_is_encrypted_at_rest_and_verifies_successfully(): void
    {
        Storage::fake('local');
        Company::create(['name' => 'Road Star', 'slug' => 'road-star-backup']);

        $result = app(DatabaseBackupService::class)->run();

        $this->assertDatabaseHas('backup_runs', ['status' => 'completed']);
        Storage::disk('local')->assertExists($result['path']);
        $raw = Storage::disk('local')->get($result['path']);
        $this->assertStringNotContainsString('Road Star', $raw); // never stored in plaintext
        $this->assertTrue(app(DatabaseBackupService::class)->verify($result['path'], $result['disk']));
    }

    public function test_verify_fails_for_a_missing_or_corrupt_backup(): void
    {
        Storage::fake('local');

        $this->assertFalse(app(DatabaseBackupService::class)->verify('backups/database/does-not-exist.enc', 'local'));

        Storage::disk('local')->put('backups/database/corrupt.enc', 'not a valid encrypted payload');
        $this->assertFalse(app(DatabaseBackupService::class)->verify('backups/database/corrupt.enc', 'local'));
    }

    public function test_a_database_backup_can_be_restored_to_recover_deleted_data_across_foreign_key_linked_tables(): void
    {
        Storage::fake('local');
        $company = Company::create(['name' => 'Road Star', 'slug' => 'road-star-restore']);
        $user = User::factory()->create(['company_id' => $company->id]); // FK-dependent on companies
        $backup = app(DatabaseBackupService::class)->run();

        $user->delete();
        $company->delete();
        $this->assertDatabaseMissing('companies', ['id' => $company->id]);
        $this->assertDatabaseMissing('users', ['id' => $user->id]);

        $result = app(DatabaseBackupService::class)->restore($backup['path'], $backup['disk']);

        $this->assertGreaterThan(0, $result['tables_restored']);
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'name' => 'Road Star']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'company_id' => $company->id]);
    }

    public function test_file_backup_copies_files_from_both_local_and_public_disks(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('companies/1/documents/permit.pdf', 'permit contents');
        Storage::disk('public')->put('profile-photos/avatar.jpg', 'avatar bytes');

        $result = app(FileBackupService::class)->run();

        $this->assertSame(2, $result['file_count']);
        Storage::disk($result['disk'])->assertExists("{$result['path']}/local/companies/1/documents/permit.pdf");
        Storage::disk($result['disk'])->assertExists("{$result['path']}/public/profile-photos/avatar.jpg");
        $this->assertDatabaseHas('backup_runs', ['status' => 'completed']);
    }

    public function test_a_second_file_backup_never_backs_up_its_own_previous_backup(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->put('companies/1/documents/permit.pdf', 'permit contents');

        app(FileBackupService::class)->run();
        $second = app(FileBackupService::class)->run();

        $this->assertSame(1, $second['file_count']);
    }

    public function test_retention_prunes_old_backups_but_never_below_the_configured_minimum(): void
    {
        config(['backup.retention_days' => 30, 'backup.keep_minimum' => 2]);
        Storage::fake('local');
        // 5 old completed database backups, oldest first, all past the retention window.
        for ($i = 5; $i >= 1; $i--) {
            $path = "backups/database/old-{$i}.enc";
            Storage::disk('local')->put($path, 'x');
            $run = (new PlatformResource)->useModule('backup_runs');
            $run->fill(['code' => "old-{$i}", 'name' => 'Database backup', 'status' => 'completed', 'data' => ['type' => 'database', 'path' => $path, 'disk' => 'local']])->save();
            $run->forceFill(['created_at' => now()->subDays(40 + $i)])->save();
        }

        $pruned = app(BackupRetentionService::class)->prune();

        $module = (new PlatformResource)->useModule('backup_runs')->newQuery();
        $this->assertSame(3, $pruned['database']); // keeps the 2 most recent regardless of age
        $this->assertSame(2, (clone $module)->where('status', 'completed')->count());
        $this->assertSame(3, (clone $module)->where('status', 'pruned')->count());
    }

    public function test_verify_backup_command_checks_and_records_the_result_on_the_latest_run(): void
    {
        Storage::fake('local');
        app(DatabaseBackupService::class)->run();

        Artisan::call('system:verify-backup');

        $log = (new PlatformResource)->useModule('backup_runs')->newQuery()->latest()->first();
        $this->assertTrue((bool) data_get($log->data, 'verified_ok'));
    }

    public function test_restore_command_refuses_to_run_without_the_force_flag(): void
    {
        Storage::fake('local');
        $backup = app(DatabaseBackupService::class)->run();
        $company = Company::create(['name' => 'Untouched', 'slug' => 'untouched-restore']);

        $exitCode = Artisan::call('system:restore-database', ['path' => $backup['path']]);

        $this->assertSame(1, $exitCode);
        $this->assertDatabaseHas('companies', ['id' => $company->id]); // nothing was touched
    }

    public function test_only_a_super_administrator_can_manage_backups_via_the_admin_api(): void
    {
        Storage::fake('local');
        $this->seed(RolesAndPermissionsSeeder::class);
        $company = Company::create(['name' => 'Road Star', 'slug' => 'road-star-backup-authz']);
        $owner = User::factory()->create(['company_id' => $company->id, 'role' => 'company_owner']);
        $owner->assignRole('company_owner');
        $superAdmin = User::factory()->create(['role' => 'super_administrator']);
        $superAdmin->assignRole('super_administrator');

        Sanctum::actingAs($owner);
        $this->getJson('/api/v1/admin/backups')->assertForbidden();
        $this->postJson('/api/v1/admin/backups', ['type' => 'database'])->assertForbidden();

        Sanctum::actingAs($superAdmin);
        $this->postJson('/api/v1/admin/backups', ['type' => 'database'])->assertCreated();
        $this->getJson('/api/v1/admin/backups')->assertOk()->assertJsonPath('data.0.status', 'completed');
        $runId = (new PlatformResource)->useModule('backup_runs')->newQuery()->latest()->value('id');
        $this->postJson("/api/v1/admin/backups/{$runId}/verification")->assertOk()->assertJsonPath('verified', true);
        $this->postJson('/api/v1/admin/backups/pruning')->assertOk();
    }

    public function test_the_health_endpoint_reports_ok_when_every_dependency_is_reachable(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk()->json();

        $this->assertSame('ok', $response['status']);
        $this->assertTrue($response['checks']['database']);
        $this->assertTrue($response['checks']['cache']);
        $this->assertTrue($response['checks']['queue']);
        $this->assertTrue($response['checks']['storage']);
    }
}
