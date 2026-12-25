<?php

namespace App\Traits;

use App\Models\Research;
use App\Services\Honor\HonorMitra;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Setelah nilainya disetujui, versi tulisan mitra terkunci: penulisnya tidak bisa lagi mengganti atau menghapusnya sendiri, dan editor tetap bisa.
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
        static::updating(function ($row) use ($jaga) {
            if ($row->isDirty(['title', 'content', 'pdf_path', 'subtitle', 'excerpt', 'status'])) {
                $jaga($row);
            }
        });
        static::deleting($jaga);

        static::updated(function ($row) {
            if (! $row->wasChanged(['status', 'pdf_path']) || ! ($n = $row->nilaiHonor())) {
                return;
            }
            $honor = app(HonorMitra::class);
            if ($row->wasChanged('pdf_path')) {
                $honor->catat('nilai', $n->id, 'pdf.diganti', null, null, ['versi_sha' => $n->versi_sha], auth()->user());
            }
            $honor->selaraskan($n->jenis, $n->tulisan_id);
        });
    }

    public function nilaiHonor(): ?object
    {
        return HonorMitra::aktif() ? DB::table('honor_nilai')->where('jenis', $this instanceof Research ? 'r' : 'a')->where('tulisan_id', $this->getKey())->where('status', 'disetujui')->first() : null;
    }
}
