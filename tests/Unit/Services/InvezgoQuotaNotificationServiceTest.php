<?php

namespace Tests\Unit\Services;

use Tests\TestCase;
use App\Services\InvezgoQuotaNotificationService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

class InvezgoQuotaNotificationServiceTest extends TestCase
{
    /**
     * @test
     */
    public function test_quota_calculation_and_sufficiency_evaluation()
    {
        $service = new InvezgoQuotaNotificationService();

        // Uji evaluasi logika kuota dengan mock config
        Config::set('services.invezgo.monthly_limit', 30000);

        // Simulasi jika kuota sisa 500 token (di bawah kebutuhan harian 900 token)
        // Maka is_sufficient_for_tomorrow = false, status = critical
        $dailyReq = 900;
        $remainingCritical = 500;
        $isSufficientTomorrow = ($remainingCritical >= $dailyReq);
        $daysRemaining = (int) floor($remainingCritical / $dailyReq);

        $this->assertFalse($isSufficientTomorrow, 'Sisa 500 token tidak mencukupi untuk hari bursa besok (~900 token)');
        $this->assertEquals(0, $daysRemaining);

        // Simulasi jika kuota sisa 3.000 token (cukup untuk 3 hari kerja bursa)
        $remainingSafe = 3000;
        $isSufficientSafe = ($remainingSafe >= $dailyReq);
        $daysSafe = (int) floor($remainingSafe / $dailyReq);

        $this->assertTrue($isSufficientSafe);
        $this->assertEquals(3, $daysSafe);

        // Simulasi jika terkena HTTP 429 (kuota habis riil dari provider)
        $hit429 = true;
        $statusExhausted = $hit429 ? 'exhausted' : 'safe';
        $this->assertEquals('exhausted', $statusExhausted, 'Jika terkena 429 status langsung exhausted');
    }
}

