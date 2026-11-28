<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Terminal;
use App\Models\User;
use App\Services\ErrorMonitoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class GoLiveReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function configureLiveSettings(): void
    {
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.url' => 'https://book.example.co.zw',
            'session.secure' => true,
            'payments.providers' => ['whatsapp' => ['whatsapp' => true]],
            'payments.whatsapp.default_number' => '+263771234567',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.mailserver.test',
            'mail.from.address' => 'tickets@mufambi.co.zw',
            'backup.disk' => 's3',
            'integrations.error_monitoring.alert_email' => 'alerts@mufambi.co.zw',
            'notification_channels.whatsapp.cloud.phone_number_id' => '1234567890',
            'notification_channels.whatsapp.cloud.access_token' => 'cloud-token',
        ]);
        Storage::fake('s3');
        User::factory()->create(['role' => 'super_administrator']);
        Terminal::create(['name' => 'Harare', 'city' => 'Harare', 'country' => 'ZW']);
        Company::create(['name' => 'Live Operator', 'slug' => 'live-operator', 'status' => 'active', 'settings' => []]);
    }

    public function test_readiness_check_passes_when_everything_is_configured(): void
    {
        $this->configureLiveSettings();

        $this->artisan('app:check-go-live-readiness')
            ->expectsOutputToContain('Ready for real bookings.')
            ->assertSuccessful();
    }

    public function test_readiness_check_fails_while_test_payments_are_on_or_backups_stay_on_the_server(): void
    {
        $this->configureLiveSettings();
        config(['payments.providers.demo' => ['demo' => true], 'backup.disk' => 'local']);

        $this->artisan('app:check-go-live-readiness')
            ->expectsOutputToContain('Set PAYMENTS_DEMO_ENABLED=false.')
            ->expectsOutputToContain('Set BACKUP_DISK=s3')
            ->assertFailed();
    }

    public function test_an_unexpected_error_is_emailed_once_per_throttle_window(): void
    {
        config(['mail.default' => 'array', 'integrations.error_monitoring.alert_email' => 'alerts@mufambi.co.zw']);
        $monitor = app(ErrorMonitoringService::class);
        $exception = new RuntimeException('Database went away');

        $monitor->report($exception);
        $monitor->report($exception);

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Database went away', $messages[0]->getOriginalMessage()->getSubject());
        $this->assertDatabaseHas('integration_logs', ['status' => 'skipped']);
    }
}
