<?php

namespace Tests;

use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Event;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Cache di server menolak objek (cache.serializable_classes), jadi objek yang disimpan kembali rusak di bacaan kedua.
        // Cache tes menyimpannya utuh, makanya diperiksa di sini.
        Event::listen(KeyWritten::class, function (KeyWritten $e) {
            $isi = [$e->value];
            $objek = false;
            array_walk_recursive($isi, function ($x) use (&$objek) {
                $objek = $objek || is_object($x);
            });
            $this->assertFalse($objek, "Cache {$e->key} berisi objek. Simpan sebagai array.");
        });
    }
}
