<?php

namespace App\Traits;

use App\Models\Research;
use App\Services\Cms\JadwalTerbit;
use App\Services\Cms\Tulisan;
use App\Services\Honor\HonorMitra;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Setelah nilainya disetujui, versi tulisan mitra terkunci: penulisnya tidak bisa lagi mengganti atau menghapusnya sendiri, dan editor tetap bisa.
 * Tulisan mitra yang belum pernah tayang tidak bisa terbit sebelum nilainya disetujui, lewat form mana pun, karena dijaga di modelnya.
 * Begitu statusnya berubah, tanggal tayang di catatan honornya ikut dicocokkan.
 */
trait TerkunciSetelahDinilai
{
    protected static function bootTerkunciSetelahDinilai(): void
    {
        $jaga = function ($row) {
            $u = auth()->user();
            $penulis = $row instanceof Research ? $row->author_id : $row->user_id;
            if ($u && $u->id === $penulis && $row->nilaiHonor() && ! $u->hasAnyRole(['admin', 'tim_internal'])) {
                throw ValidationException::withMessages(['title' => 'Tulisan ini sudah dinilai dan versinya terkunci. Kalau ada yang perlu dibetulkan, kabari editor.']);
            }
        };
        static::creating(function ($row) {
            if (auth()->check() && in_array($row->status, ['published', 'approved', JadwalTerbit::STATUS])) {
                self::jagaTerbit($row, null, null);
            }
        });
        static::updating(function ($row) use ($jaga) {
            // Yang sudah terjadwal lolos di sini, karena nilainya dicek waktu dijadwalkan
            if ($row->isDirty('status') && in_array($row->status, ['published', 'approved', JadwalTerbit::STATUS]) && $row->getOriginal('status') !== JadwalTerbit::STATUS) {
                self::jagaTerbit($row, $row->getOriginal('status'), $row->getOriginal('first_published_at'));
            }
            if ($row->isDirty(['title', 'content', 'pdf_path', 'subtitle', 'excerpt', 'status'])) {
                $jaga($row);
            }
        });
        static::deleting($jaga);

        // Tanggal pertama kali dikirim, supaya draf lama yang baru dikirim memakai aturan yang berlaku sekarang
        static::saved(function ($row) {
            $jalan = ['published', 'approved', JadwalTerbit::STATUS, ...Tulisan::MENUNGGU];
            if (in_array($row->status, $jalan) && ($row->wasRecentlyCreated || $row->wasChanged('status')) && ! $row->first_published_at && HonorMitra::mitra($row instanceof Research ? $row->author_id : $row->user_id)) {
                HonorMitra::catatKirim($row instanceof Research ? 'r' : 'a', $row->getKey(), $row->created_at && ($row->wasRecentlyCreated || ! in_array($row->getOriginal('status'), [null, 'draft'])) ? min($row->created_at, now()) : now());
            }
        });

        static::updated(function ($row) {
            if (! $row->wasChanged(['status', 'pdf_path']) || ! ($n = $row->nilaiHonor())) {
                return;
            }
            $honor = app(HonorMitra::class);
            if ($row->wasChanged('pdf_path')) {
                $honor->catat('nilai', $n->id, 'pdf.diganti', null, null, ['versi_sha' => $n->versi_sha], auth()->user());
            }
            $honor->selaraskan($n->jenis, $n->tulisan_id, $row->wasChanged('status'));
        });
    }

    private static function jagaTerbit($row, ?string $asal, $pernahTayang): void
    {
        $riset = $row instanceof Research;
        $lama = (object) ['id' => $row->getKey(), 'status' => $asal, 'first_published_at' => $pernahTayang, 'created_at' => $row->created_at, 'published_at' => null, 'author_id' => $row->author_id, 'user_id' => $row->user_id];
        if (! app(HonorMitra::class)->bolehTerbit($riset ? 'r' : 'a', $lama)) {
            throw ValidationException::withMessages(['status' => 'Tulisan mitra harus disetujui nilainya dulu di dashboard sebelum terbit.']);
        }
    }

    public function nilaiHonor(): ?object
    {
        return HonorMitra::aktif() ? DB::table('honor_nilai')->where('jenis', $this instanceof Research ? 'r' : 'a')->where('tulisan_id', $this->getKey())->where('status', 'disetujui')->first() : null;
    }
}
