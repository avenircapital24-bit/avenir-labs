<?php

namespace App\Console\Commands;

use App\Services\EmitenProfileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportEmitenProfilesCommand extends Command
{
    protected $signature = 'emiten:impor-profil {berkas : Berkas JSON profil emiten} {--kode=* : Hanya kode ini} {--simpan : Tulis ke basis data; tanpa ini hanya memeriksa}';

    protected $description = 'Impor massal profil emiten (pengurus, anak usaha, fakta umum) dari satu berkas JSON';

    public function handle(EmitenProfileService $profiles): int
    {
        $path = $this->argument('berkas');
        $data = is_file($path) ? json_decode(file_get_contents($path), true) : null;
        if (!is_array($data['emiten'] ?? null) || ($data['versi'] ?? null) !== 1) {
            $this->error('Berkas tidak terbaca atau bukan format profil emiten versi 1.');

            return self::FAILURE;
        }

        $issuers = $data['emiten'];
        if ($only = array_map('strtoupper', $this->option('kode'))) {
            $issuers = array_intersect_key($issuers, array_flip($only));
        }
        $known = DB::table('master_stocks')->whereIn('code', array_keys($issuers))->pluck('code')->flip();

        $saved = 0;
        $failed = 0;
        foreach ($issuers as $code => $profile) {
            $problems = $profiles->problems((string) $code, $profile);
            if (!isset($known[$code])) {
                $problems[] = 'tidak ada di master_stocks';
            }
            if ($problems) {
                $failed++;
                $this->warn("{$code} dilewati: ".implode('; ', $problems));
                continue;
            }
            if ($this->option('simpan')) {
                $profiles->save($code, $profile);
            }
            $saved++;
            $this->line(sprintf('%s: %d pengurus, %d entitas, %d fakta, %d kosong', $code,
                count($profile['orang'] ?? []), count($profile['entitas'] ?? []), count($profile['fakta'] ?? []), count($profile['kosong'] ?? [])));
        }

        $this->info($this->option('simpan')
            ? "Tersimpan {$saved} emiten, dilewati {$failed}."
            : "Lolos pemeriksaan {$saved} emiten, bermasalah {$failed}. Belum ada yang ditulis; pakai --simpan untuk menyimpan.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
