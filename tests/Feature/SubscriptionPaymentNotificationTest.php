<?php

namespace Tests\Feature;

use App\Mail\AdminSubscriptionNotification;
use App\Mail\UserPaymentRejectedNotification;
use App\Mail\UserSubscriptionActiveNotification;
use App\Models\PaymentSubmission;
use App\Models\SubscriptionPackage;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SubscriptionPackageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubscriptionPaymentNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SubscriptionPackageSeeder::class);
    }

    public function test_admin_verifying_payment_triggers_user_active_notification_email(): void
    {
        Mail::fake();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create([
            'name' => 'Ahmad Test',
            'email' => 'ahmad@example.com',
        ]);

        DB::table('user_profiles')->insert([
            'user_id' => $user->id,
            'is_subscriber' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $payment = PaymentSubmission::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'paket' => 'pro_tahun',
            'durasi_hari' => 365,
            'nominal' => 999000,
            'status' => 'pending',
            'user_email' => $user->email,
            'user_nama' => $user->name,
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.payments.verify', $payment->id));

        $response->assertRedirect();
        $this->assertDatabaseHas('payment_submissions', [
            'id' => $payment->id,
            'status' => 'verified',
        ]);

        // User profile and role assertions
        $this->assertTrue($user->fresh()->hasRole('subscriber'));
        $profile = DB::table('user_profiles')->where('user_id', $user->id)->first();
        $this->assertEquals(1, $profile->is_subscriber);
        $this->assertEquals('pro_tahun', $profile->subscription_package_id);
        $this->assertNotNull($profile->subscription_ends_at);

        // Assert UserSubscriptionActiveNotification email was sent to user
        Mail::assertSent(UserSubscriptionActiveNotification::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email) &&
                   $mail->userNama === 'Ahmad Test' &&
                   $mail->nominalFormatted === 'Rp 999.000';
        });
    }

    public function test_admin_rejecting_payment_triggers_user_rejection_notification_email(): void
    {
        Mail::fake();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $user = User::factory()->create([
            'name' => 'Budi Rejection Test',
            'email' => 'budi@example.com',
        ]);

        $payment = PaymentSubmission::create([
            'id' => Str::uuid()->toString(),
            'user_id' => $user->id,
            'paket' => 'pro_bulan',
            'durasi_hari' => 30,
            'nominal' => 99000,
            'status' => 'pending',
            'user_email' => $user->email,
            'user_nama' => $user->name,
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($admin)
            ->post(route('admin.payments.reject', $payment->id));

        $response->assertRedirect();
        $this->assertDatabaseHas('payment_submissions', [
            'id' => $payment->id,
            'status' => 'rejected',
        ]);

        // Assert UserPaymentRejectedNotification email was sent to user
        Mail::assertSent(UserPaymentRejectedNotification::class, function ($mail) use ($user) {
            return $mail->hasTo($user->email) &&
                   $mail->userNama === 'Budi Rejection Test' &&
                   $mail->nominalFormatted === 'Rp 99.000';
        });
    }

    public function test_subscription_submission_does_not_attach_cc_when_not_configured(): void
    {
        Mail::fake();
        Storage::fake('public');

        $user = User::factory()->create([
            'name' => 'Charlie Sender',
            'email' => 'charlie@example.com',
        ]);

        $package = SubscriptionPackage::find('pro_bulan');

        $response = $this->actingAs($user)
            ->post(route('langganan.kirim'), [
                'paket' => $package->id,
                'bukti_transfer' => UploadedFile::fake()->image('bukti.jpg'),
            ]);

        $response->assertRedirect(route('langganan'));

        Mail::assertSent(AdminSubscriptionNotification::class, function ($mail) {
            // Assert that CC is empty/not attached when ADMIN_CC_EMAIL is null/empty
            return empty($mail->cc);
        });
    }
}
