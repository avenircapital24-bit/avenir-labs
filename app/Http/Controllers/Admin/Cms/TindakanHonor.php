<?php

namespace App\Http\Controllers\Admin\Cms;

use App\Http\Controllers\Admin;
use App\Models\Article;
use App\Services\Cms\Tulisan;
use App\Services\Honor\AturanHonor;
use App\Services\Honor\HonorMitra;
use Illuminate\Http\Request;

/**
 * Tindakan nilai dan honor mitra dari dashboard. Aturannya ada di App\Services\Honor, di sini cuma memeriksa isian dan memanggilnya.
 * Tidak ada yang bisa dibatalkan lewat Urungkan: perubahannya selalu lewat koreksi yang tercatat alasannya.
 */
trait TindakanHonor
{
    /** nama tindakan => [metode, boleh dibuka tim internal, bisa dibatalkan] */
    private const AKSI_HONOR = [
        'nilai.simpan' => ['nilaiSimpan', true, false],
        'nilai.setuju' => ['nilaiSetuju', true, false],
        'nilai.revisi' => ['nilaiRevisi', true, false],
        'nilai.tolak' => ['nilaiTolak', true, false],
        'nilai.khusus' => ['nilaiKhusus', true, false],
        'nilai.penugasan' => ['nilaiPenugasan', true, false],
        'nilai.ikutkan' => ['nilaiIkutkan', false, false],
        'nilai.koreksi' => ['nilaiKoreksi', false, false],
        'nilai.buka' => ['nilaiBuka', false, false],
        'honor.tutup' => ['honorTutup', false, false],
        'honor.bayar' => ['honorBayar', false, false],
        'honor.batalbayar' => ['honorBatalBayar', false, false],
        'honor.aturan' => ['honorAturan', false, false],
        'honor.mulai' => ['honorMulai', false, false],
    ];

    private function honor(): HonorMitra
    {
        if (! HonorMitra::aktif()) {
            throw new Tolak('Honor menurut pedoman sedang dimatikan.');
        }

        return app(HonorMitra::class);
    }

    private function isiNilai(Request $r): object
    {
        $aturan = ['id' => 'required|string|max:20', 'rev' => 'nullable|string|max:20', 'gate' => 'nullable|array', 'kekuatan' => 'nullable|string|max:3000', 'perbaikan' => 'nullable|string|max:3000', 'catatan' => 'nullable|string|max:3000', 'alasan' => 'nullable|string|max:1000', 'perbaikan_final' => 'nullable|boolean'];
        $nama = ['kekuatan' => 'Kekuatan', 'perbaikan' => 'Perbaikan'];
        foreach (['akurasi' => 'Skor akurasi', 'analisis' => 'Skor analisis', 'originalitas' => 'Skor originalitas', 'penyajian' => 'Skor penyajian'] as $k => $l) {
            $aturan[$k] = 'nullable|integer|min:0|max:100';
            $nama[$k] = $l;
        }
        $v = $this->cek($r, $aturan, $nama);
        $this->sasaran[] = $v['id'];

        return $this->honor()->simpan($r->user(), $v['id'], $v);
    }

    private function nilaiSimpan(Request $r): void
    {
        $this->isiNilai($r);
    }

    private function nilaiSetuju(Request $r): void
    {
        $this->honor()->setujui($r->user(), $this->isiNilai($r));
    }

    /** Penulis mendapat email catatan revisi lewat alur yang sudah ada */
    private function kembalikanKePenulis(string $id, string $catatan): void
    {
        $row = $this->tulisan($id);
        if (in_array($row->status, Tulisan::MENUNGGU)) {
            $this->lama($row instanceof Article ? Admin\ArticleController::class : Admin\ResearchController::class, 'reject', ['rejection_reason' => $catatan], [$row instanceof Article ? 'article' : 'katalog_riset' => $row]);
        }
    }

    private function nilaiRevisi(Request $r): void
    {
        $n = $this->isiNilai($r);
        if (! in_array($this->tulisan((string) $r->input('id'))->status, Tulisan::MENUNGGU)) {
            throw new Tolak('Revisi cuma bisa diminta waktu tulisannya sedang menunggu persetujuan.');
        }
        $n = $this->honor()->mintaRevisi($r->user(), $n);
        $this->kembalikanKePenulis((string) $r->input('id'), "Revisi putaran {$n->putaran} dari ".AturanHonor::MAKS_REVISI.".\n\nYang sudah kuat: {$n->kekuatan}\n\nYang perlu diperbaiki: {$n->perbaikan}");
    }

    private function nilaiTolak(Request $r): void
    {
        $alasan = $this->cek($r, ['alasan_tolak' => 'required|string|max:2000'], ['alasan_tolak' => 'Alasan penolakan'])['alasan_tolak'];
        $this->honor()->tolak($r->user(), $this->isiNilai($r), $alasan);
        $this->kembalikanKePenulis((string) $r->input('id'), "Tulisan ini ditolak dan nggak bisa dibayarkan.\n\nAlasannya: $alasan");
    }

    private function nilaiKhusus(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|string|max:20', 'pasang' => 'required|boolean', 'tanggal' => 'nullable|date_format:Y-m-d', 'catatan' => 'required|string|max:400'], ['catatan' => 'Catatan kesepakatan']);
        $this->sasaran[] = $v['id'];
        $this->honor()->khusus($r->user(), $v['id'], (bool) $v['pasang'], $v['tanggal'] ?? null, $v['catatan']);
    }

    private function nilaiPenugasan(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|string|max:20', 'lama' => 'required|boolean', 'alasan' => 'required|string|max:400'], ['alasan' => 'Alasan']);
        $this->sasaran[] = $v['id'];
        $this->honor()->penugasanLama($r->user(), $v['id'], (bool) $v['lama'], $v['alasan']);
    }

    private function nilaiIkutkan(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|string|max:20', 'alasan' => 'required|string|max:400'], ['alasan' => 'Alasan']);
        $this->sasaran[] = $v['id'];
        $this->honor()->ikutkan($r->user(), $v['id'], $v['alasan']);
    }

    private function nilaiKoreksi(Request $r): void
    {
        $s = 'nullable|integer|min:0|max:100';
        $v = $this->cek($r, ['id' => 'required|integer', 'akurasi' => $s, 'analisis' => $s, 'originalitas' => $s, 'penyajian' => $s, 'terbit' => 'nullable|date_format:Y-m-d', 'pembaca' => 'nullable|integer|min:0|max:1000000', 'pembaca_sistem' => 'nullable|boolean', 'alasan' => 'required|string|max:1000'], ['alasan' => 'Alasan koreksi']);
        $this->sasaran[] = 'nilai #'.$v['id'];
        $this->honor()->koreksi($r->user(), (int) $v['id'], $v);
    }

    private function nilaiBuka(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|integer', 'alasan' => 'required|string|max:1000'], ['alasan' => 'Alasan']);
        $this->sasaran[] = 'nilai #'.$v['id'];
        $this->honor()->bukaLagi($r->user(), (int) $v['id'], $v['alasan']);
    }

    private function honorTutup(Request $r): void
    {
        $this->balasan['batch'] = $this->honor()->tutup($r->user());
    }

    private function honorBayar(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|integer', 'tanggal' => 'required|date_format:Y-m-d', 'ref' => 'nullable|string|max:200', 'bukti' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120'], ['tanggal' => 'Tanggal transfer', 'bukti' => 'Bukti transfer', 'ref' => 'Nomor referensi']);
        $this->sasaran[] = 'batch #'.$v['id'];
        $h = $this->honor();
        $h->bayar($r->user(), (int) $v['id'], $v['tanggal'], $v['ref'] ?? null, $r->hasFile('bukti') ? $r->file('bukti')->store('honor/bukti', 'local') : null);
    }

    private function honorBatalBayar(Request $r): void
    {
        $v = $this->cek($r, ['id' => 'required|integer', 'alasan' => 'required|string|max:1000'], ['alasan' => 'Alasan']);
        $this->sasaran[] = 'batch #'.$v['id'];
        $this->honor()->batalBayar($r->user(), (int) $v['id'], $v['alasan']);
    }

    private function honorAturan(Request $r): void
    {
        $v = $this->cek($r, ['jenis' => 'required|in:r,a', 'ambang' => 'required|integer|min:1|max:100', 'tarif' => 'required|array|size:'.($r->input('jenis') === 'a' ? 5 : 4), 'tarif.*' => 'required|integer|min:0|max:10000000', 'khusus' => 'required_if:jenis,r|nullable|integer|min:0|max:10000000', 'khusus_dihitung' => 'nullable|boolean', 'pembaca_maks' => 'required|integer|min:0|max:10000000', 'minimal' => 'required|integer|min:0|max:10000000', 'skor_peringkat' => 'required|array|size:6', 'skor_peringkat.*' => 'required|integer|min:0|max:100', 'mesin_tulisan' => 'nullable|integer|min:3|max:500', 'mesin_menit' => 'nullable|integer|min:1|max:1440', 'mulai' => 'nullable|date_format:Y-m-d', 'alasan' => 'required|string|max:500'], ['mesin_tulisan' => 'Jumlah tulisan', 'mesin_menit' => 'Menit', 'ambang' => 'Ambang', 'tarif.*' => 'Honor', 'khusus' => 'Tarif khusus', 'pembaca_maks' => 'Honor pembaca', 'skor_peringkat.*' => 'Skor peringkat', 'minimal' => 'Honor minimal', 'alasan' => 'Alasan']);
        $this->sasaran[] = 'aturan '.AturanHonor::JENIS[$v['jenis']];
        $this->honor()->ubahAturan($r->user(), $v);
    }

    /** Tanggal kosong berarti ditunda lagi */
    private function honorMulai(Request $r): void
    {
        $v = $this->cek($r, ['tanggal' => 'nullable|date_format:Y-m-d'], ['tanggal' => 'Tanggal mulai']);
        $this->sasaran[] = 'aturan honor';
        $this->honor()->mulaiAturan($r->user(), $v['tanggal'] ?? null);
    }
}
