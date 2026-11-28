<?php

namespace Tests\Feature;

use App\Jobs\DeliverPlatformNotification;
use App\Models\NotificationRecord;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\WhatsAppCloudMessenger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhatsAppNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function configureWhatsAppCloud(): void
    {
        config([
            'notification_channels.whatsapp.cloud.phone_number_id' => '1234567890',
            'notification_channels.whatsapp.cloud.access_token' => 'cloud-token',
            'notification_channels.whatsapp.cloud.template' => 'mufambi_update',
            'notification_channels.whatsapp.cloud.language' => 'en',
            'notification_channels.whatsapp.cloud.api_version' => 'v23.0',
        ]);
    }

    public function test_a_queued_whatsapp_notification_is_sent_as_the_approved_template_to_the_international_number(): void
    {
        $this->configureWhatsAppCloud();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $user = User::factory()->create(['phone' => '0771 234 567']);

        [$record] = app(NotificationService::class)->send($user, 'payment_confirmation', 'Payment received', "Booking BK1 is paid.\nSafe travels!", channels: ['whatsapp']);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://graph.facebook.com/v23.0/1234567890/messages'
            && $request->hasHeader('Authorization', 'Bearer cloud-token')
            && $request['to'] === '263771234567'
            && $request['template']['name'] === 'mufambi_update'
            && $request['template']['components'][0]['parameters'][0]['text'] === 'Payment received: Booking BK1 is paid. | Safe travels!');
        $this->assertSame('sent', $record->fresh()->status);
    }

    public function test_an_unusable_number_fails_the_notification_without_calling_whatsapp(): void
    {
        $this->configureWhatsAppCloud();
        Http::fake();
        $user = User::factory()->create(['phone' => '12345']);

        [$record] = app(NotificationService::class)->send($user, 'payment_confirmation', 'Payment received', 'Paid.', channels: ['whatsapp']);

        Http::assertNothingSent();
        $this->assertSame('failed', $record->fresh()->status);
    }

    public function test_channels_without_a_provider_are_not_queued(): void
    {
        Queue::fake([DeliverPlatformNotification::class]);
        $user = User::factory()->create(['phone' => '+263771234567']);

        app(NotificationService::class)->send($user, 'payment_confirmation', 'Payment received', 'Paid.', channels: ['email', 'sms', 'whatsapp', 'push', 'in_app']);

        $this->assertEqualsCanonicalizing(['email', 'in_app'], NotificationRecord::where('user_id', $user->id)->pluck('channel')->all());
        Queue::assertPushed(DeliverPlatformNotification::class, 1);
    }

    public function test_whatsapp_is_a_default_channel_once_configured(): void
    {
        $this->configureWhatsAppCloud();
        Queue::fake([DeliverPlatformNotification::class]);
        $user = User::factory()->create(['phone' => '+263771234567']);

        app(NotificationService::class)->send($user, 'payment_confirmation', 'Payment received', 'Paid.');

        $this->assertEqualsCanonicalizing(['email', 'whatsapp', 'in_app'], NotificationRecord::where('user_id', $user->id)->pluck('channel')->all());
    }

    public function test_local_and_international_numbers_are_normalised(): void
    {
        $messenger = app(WhatsAppCloudMessenger::class);

        $this->assertSame('263771234567', $messenger->internationalNumber('0771234567'));
        $this->assertSame('263771234567', $messenger->internationalNumber('+263 77 123 4567'));
        $this->assertSame('263771234567', $messenger->internationalNumber('00263771234567'));
        $this->assertSame('27821234567', $messenger->internationalNumber('+27 82 123 4567'));
    }
}
