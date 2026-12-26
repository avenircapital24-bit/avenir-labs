<?php

namespace Tests\Feature\Admin\Cms;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Kolom is_editor_pick datang dari PR lain. Kedua keadaan dites, supaya urutan gabungnya bebas. */
class PilihanEditorTest extends CmsTestCase
{
    private function kolom(bool $ada): void
    {
        if (Schema::hasColumn('articles', 'is_editor_pick') !== $ada) {
            Schema::table('articles', fn (Blueprint $t) => $ada ? $t->boolean('is_editor_pick')->default(false) : $t->dropColumn('is_editor_pick'));
        }
    }

    private function diDasbor(int $id): array
    {
        $data = $this->actingAs($this->admin)->getJson('/admin/cms/data')->assertOk()->json();

        return ['terpisah' => $data['pilihTerpisah']] + collect([...$data['contents'], ...$data['queue']])->firstWhere('id', "a$id");
    }

    private function simpan(int $id, array $isi): void
    {
        $this->actingAs($this->admin)->postJson('/admin/cms/tulisan/artikel', $isi + ['id' => $id, 'title' => 'Judul uji', 'content' => '<p>Isi</p>', 'status' => 'published', 'seo_manual' => '[]'])->assertOk();
    }

    public function test_tanpa_kolomnya_pilihan_editor_tetap_lewat_badge(): void
    {
        $this->kolom(false);
        $id = $this->artikel(['badge' => 'Insight']);
        $this->bolakBalik('article.pick', ['id' => "a$id", 'pilihan' => true], 'articles', ['id' => $id], ['badge' => 'Pilihan Editor']);
        $this->lakukan('article.pick', ['id' => "a$id", 'pilihan' => true])->assertOk();
        $x = $this->diDasbor($id);
        $this->assertSame([false, true, 'Pilihan Editor'], [$x['terpisah'], $x['pilih'], $x['badge']]);
        $this->simpan($id, ['badge' => 'Pilihan Editor']);
        $this->assertDatabaseHas('articles', ['id' => $id, 'badge' => 'Pilihan Editor']);
        $this->lakukan('article.pick', ['id' => "a$id", 'pilihan' => false])->assertOk();
        $this->assertDatabaseHas('articles', ['id' => $id, 'badge' => null]);
    }

    public function test_dengan_kolomnya_label_artikel_tidak_ikut_berubah(): void
    {
        $this->kolom(true);
        $id = $this->artikel(['badge' => 'Insight']);
        $this->bolakBalik('article.pick', ['id' => "a$id", 'pilihan' => true], 'articles', ['id' => $id], ['is_editor_pick' => 1, 'badge' => 'Insight']);
        $this->lakukan('article.pick', ['id' => "a$id", 'pilihan' => true])->assertOk();
        $x = $this->diDasbor($id);
        $this->assertSame([true, true, 'Insight'], [$x['terpisah'], $x['pilih'], $x['badge']]);
        $this->bolakBalik('article.pick', ['id' => "a$id", 'pilihan' => false], 'articles', ['id' => $id], ['is_editor_pick' => 0, 'badge' => 'Insight']);
    }

    public function test_dengan_kolomnya_edit_cepat_dan_editor_tidak_menghapus_pilihan(): void
    {
        $this->kolom(true);
        $id = $this->artikel(['badge' => 'Insight', 'is_editor_pick' => true]);
        $this->bolakBalik('article.quick', ['id' => "a$id", 'cat' => 'Edukasi', 'lencana' => 'Deep Dive'], 'articles', ['id' => $id], ['badge' => 'Deep Dive', 'is_editor_pick' => 1]);
        $this->assertArrayNotHasKey('is_editor_pick', $this->actingAs($this->admin)->getJson("/admin/cms/tulisan/artikel/$id")->assertOk()->json('baris'));
        $this->simpan($id, ['badge' => 'Hot']);
        $this->assertDatabaseHas('articles', ['id' => $id, 'badge' => 'Hot', 'is_editor_pick' => true]);
        $this->simpan($id, ['badge' => '']);
        $this->assertDatabaseHas('articles', ['id' => $id, 'badge' => null, 'is_editor_pick' => true]);
    }

    public function test_dengan_kolomnya_label_pilihan_editor_dari_draft_lama_jadi_tanda_pilihan(): void
    {
        $this->kolom(true);
        $id = $this->artikel(['badge' => null]);
        $this->bolakBalik('article.quick', ['id' => "a$id", 'cat' => 'Edukasi', 'lencana' => 'Pilihan Editor'], 'articles', ['id' => $id], ['badge' => null, 'is_editor_pick' => 1]);
        $this->simpan($id, ['badge' => ' pilihan editor ']);
        $this->assertDatabaseHas('articles', ['id' => $id, 'badge' => null, 'is_editor_pick' => true]);
        $this->assertSame(1, DB::table('articles')->where('is_editor_pick', true)->count());
    }
}
