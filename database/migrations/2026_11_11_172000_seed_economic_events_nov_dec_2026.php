<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $events = [
            // November 2026
            ['date' => '2026-11-02', 'event' => 'Indonesia S&P Global Manufacturing PMI Oct', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 1],
            ['date' => '2026-11-02', 'event' => 'Indonesia Inflation Oct (BPS)', 'impact' => 'High', 'region' => 'ID', 'is_past' => 1],
            ['date' => '2026-11-05', 'event' => 'Indonesia GDP Q3 2026 (BPS)', 'impact' => 'High', 'region' => 'ID', 'is_past' => 1],
            ['date' => '2026-11-06', 'event' => 'US Non-Farm Payrolls Oct', 'impact' => 'High', 'region' => 'US', 'is_past' => 1],
            ['date' => '2026-11-06', 'event' => 'US Unemployment Rate Oct', 'impact' => 'High', 'region' => 'US', 'is_past' => 1],
            ['date' => '2026-11-07', 'event' => 'Cadangan Devisa RI Oct (BI)', 'impact' => 'Low', 'region' => 'ID', 'is_past' => 1],
            ['date' => '2026-11-10', 'event' => 'Indonesia Consumer Confidence Oct', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 1],
            ['date' => '2026-11-12', 'event' => 'US CPI Inflation Oct', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
            ['date' => '2026-11-16', 'event' => 'Neraca Perdagangan RI Oct (BPS)', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-11-19', 'event' => 'BI Board of Governors (RDG) Rate Decision', 'impact' => 'High', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-11-25', 'event' => 'Pertumbuhan Uang Beredar (M2) RI Oct (BI)', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-11-26', 'event' => 'US FOMC Meeting Minutes', 'impact' => 'Medium', 'region' => 'US', 'is_past' => 0],
            ['date' => '2026-11-30', 'event' => 'China Official Manufacturing PMI Nov', 'impact' => 'Medium', 'region' => 'CN', 'is_past' => 0],

            // Desember 2026
            ['date' => '2026-12-01', 'event' => 'Indonesia S&P Global Manufacturing PMI Nov', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-12-01', 'event' => 'Indonesia Inflation Nov (BPS)', 'impact' => 'High', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-12-04', 'event' => 'US Non-Farm Payrolls Nov', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
            ['date' => '2026-12-07', 'event' => 'Cadangan Devisa RI Nov (BI)', 'impact' => 'Low', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-12-08', 'event' => 'Indonesia Consumer Confidence Nov', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-12-10', 'event' => 'US CPI Inflation Nov', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
            ['date' => '2026-12-15', 'event' => 'Neraca Perdagangan RI Nov (BPS)', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-12-16', 'event' => 'US FOMC Rate Decision & Economic Projections', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
            ['date' => '2026-12-17', 'event' => 'BI Board of Governors (RDG) Rate Decision', 'impact' => 'High', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2026-12-24', 'event' => 'Pertumbuhan Uang Beredar (M2) RI Nov (BI)', 'impact' => 'Medium', 'region' => 'ID', 'is_past' => 0],

            // Januari 2027
            ['date' => '2027-01-04', 'event' => 'Indonesia Inflation Dec (BPS)', 'impact' => 'High', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2027-01-08', 'event' => 'US Non-Farm Payrolls Dec', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
            ['date' => '2027-01-13', 'event' => 'US CPI Inflation Dec', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
            ['date' => '2027-01-20', 'event' => 'BI Board of Governors (RDG) Rate Decision', 'impact' => 'High', 'region' => 'ID', 'is_past' => 0],
            ['date' => '2027-01-27', 'event' => 'US FOMC Rate Decision', 'impact' => 'High', 'region' => 'US', 'is_past' => 0],
        ];

        foreach ($events as $ev) {
            DB::table('economic_events')->updateOrInsert(
                [
                    'date' => $ev['date'],
                    'event' => $ev['event'],
                ],
                [
                    'impact' => $ev['impact'],
                    'region' => $ev['region'],
                    'is_past' => $ev['is_past'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('economic_events')
            ->where('date', '>=', '2026-11-01')
            ->delete();
    }
};
