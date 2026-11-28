<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Terminal;
use App\Models\User;
use App\Services\NotificationChannelRegistry;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

#[Signature('app:check-go-live-readiness {--skip-backup-upload : Do not write a test file to the backup disk}')]
#[Description('Check that configuration and setup are ready for taking real bookings')]
class CheckGoLiveReadiness extends Command
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    private bool $blocked = false;

    public function handle(NotificationChannelRegistry $channels): int
    {
        $this->required('Production mode', config('app.env') === 'production' && ! config('app.debug'), 'Set APP_ENV=production and APP_DEBUG=false.');
        $this->required('HTTPS address', str_starts_with((string) config('app.url'), 'https://') && config('session.secure'), 'Set APP_SCHEME=https and SESSION_SECURE_COOKIE=true.');
        $this->required('Test payments off', ! array_key_exists('demo', (array) config('payments.providers')), 'Set PAYMENTS_DEMO_ENABLED=false.');
        $this->required('Outgoing email', $this->mailIsConfigured(), 'Set MAIL_MAILER=smtp, MAIL_HOST, MAIL_USERNAME, MAIL_PASSWORD and a real MAIL_FROM_ADDRESS.');
        $this->checkBackupDisk();
        $this->required('Error alerts', filled(config('integrations.error_monitoring.alert_email')) || filled(config('integrations.error_monitoring.url')), 'Set ERROR_ALERT_EMAIL.');
        $this->recommended('WhatsApp notifications', $channels->whatsAppCloudIsConfigured(), 'Set WHATSAPP_CLOUD_PHONE_NUMBER_ID and WHATSAPP_CLOUD_ACCESS_TOKEN, and get the message template approved.');
        if ($this->databaseIsReachable()) {
            $this->required('Platform administrator', User::query()->where('role', 'super_administrator')->exists(), 'Run php artisan app:create-platform-administrator you@example.com.');
            $this->required('Stations', Terminal::query()->exists(), 'Run php artisan db:seed --force.');
            $this->recommended('Approved operators', Company::query()->where('status', 'active')->exists(), 'Approve at least one operator under Admin → Operator approvals.');
            $this->recommended('WhatsApp ordering number', filled(config('payments.whatsapp.default_number')) || $this->anOperatorTakesWhatsAppOrders(), 'Operators set their number on the Finance page, or set WHATSAPP_ORDER_NUMBER.');
        }

        $this->table(['Check', 'Result', 'What to do'], $this->rows);

        if ($this->blocked) {
            $this->error('Not ready: fix every FAIL above before taking real bookings.');

            return self::FAILURE;
        }
        $this->info('Ready for real bookings.');

        return self::SUCCESS;
    }

    private function mailIsConfigured(): bool
    {
        $mailer = (string) config('mail.default');
        $from = (string) config('mail.from.address');

        return ! in_array($mailer, ['log', 'array'], true)
            && ($mailer !== 'smtp' || filled(config('mail.mailers.smtp.host')))
            && filled($from)
            && ! Str::endsWith($from, ['@example.com', '@localhost']);
    }

    /** Backups must leave the server and the disk must actually accept a write. */
    private function checkBackupDisk(): void
    {
        $disk = config('backup.disk') ?: config('filesystems.default');
        if (config("filesystems.disks.$disk.driver") !== 's3') {
            $this->required('Off-site backups', false, "Backups go to the '{$disk}' disk on this server. Set BACKUP_DISK=s3 and the AWS_* bucket settings.");

            return;
        }
        if ($this->option('skip-backup-upload')) {
            $this->required('Off-site backups', true, 'Upload not tested (--skip-backup-upload).');

            return;
        }

        try {
            $path = 'go-live-check/'.Str::random(16).'.txt';
            Storage::disk($disk)->put($path, 'ok');
            $readable = Storage::disk($disk)->get($path) === 'ok';
            Storage::disk($disk)->delete($path);
            $this->required('Off-site backups', $readable, 'The bucket accepted the file but returned different contents.');
        } catch (Throwable $exception) {
            $this->required('Off-site backups', false, 'Could not write to the bucket: '.Str::limit($exception->getMessage(), 120));
        }
    }

    private function databaseIsReachable(): bool
    {
        try {
            DB::connection()->getPdo();
            $this->required('Database', true, '');

            return true;
        } catch (Throwable $exception) {
            $this->required('Database', false, 'Cannot connect: '.Str::limit($exception->getMessage(), 120));

            return false;
        }
    }

    private function anOperatorTakesWhatsAppOrders(): bool
    {
        return Company::query()->where('status', 'active')->get(['id', 'support_information'])
            ->contains(fn (Company $company): bool => filled(data_get($company->support_information, 'whatsapp_number')));
    }

    private function required(string $check, bool $passed, string $fix): void
    {
        $this->blocked = $this->blocked || ! $passed;
        $this->rows[] = [$check, $passed ? 'OK' : 'FAIL', $passed ? '' : $fix];
    }

    private function recommended(string $check, bool $passed, string $fix): void
    {
        $this->rows[] = [$check, $passed ? 'OK' : 'WARN', $passed ? '' : $fix];
    }
}
