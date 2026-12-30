<script setup>
import Keterangan from './Keterangan.vue';
</script>

<template>
  <div class="view" id="v-pola">
    <div id="paWarn"></div>
    <div id="paBody">
<div class="card tg-8">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Pola di Grafik</div>
              <div class="h" id="paChartHd">&mdash;</div>
            </div>
          </div>
          <div class="rsk-cw h360"><canvas id="paChart"></canvas></div>
        </div>

<div class="card tg-4">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Rincian Pola<Keterangan nama="rincian pola"><p>Pola hanya diakui kalau tren sebelumnya cocok. Lanjutan searah trennya, pembalikan melawannya.</p><p>Tembus berarti dua hari berturut-turut ditutup di luar garis. Lonjakan yang besoknya langsung balik tidak dihitung.</p><p>Target adalah titik tembus ditambah tinggi pola. Untuk flag dan pennant dipakai tinggi tiangnya. Untuk pola turun dihitung dalam persen.</p><p>Batas gagal ada di sisi dalam pola: garis seberang, atau tengah pola untuk double, triple, rounding, dan head and shoulders.</p><p>Semua syarat hanya memakai harga sampai hari tembus, dan hasilnya dihitung dari penutupan sehari sesudahnya.</p></Keterangan></div>
              <div class="h">level, target, dan batas gagal</div>
            </div>
          </div>
          <div id="paDetail"></div>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Riwayat Pola Emiten Ini</div>
              <div class="h" id="paListHd">&mdash;</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="paList"></table></div>
          <div id="paListLagi"></div>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Pola Baru di Semua Emiten</div>
              <div class="h" id="paBaruHd">&mdash;</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="sny-saring"><div class="hr" id="paBaruPil" role="group" aria-label="Jenis pola"></div></div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="paBaru"></table></div>
          <div id="paBaruLagi"></div>
        </div>

<div class="card tg-12">
          <div class="chd">
            <div class="chd-left">
              <div class="t">Uji Pola di Semua Emiten<Keterangan nama="uji pola"><p>Tiap pola dibeli di penutupan sehari sesudah tembus, lalu dilihat mana yang lebih dulu tersentuh: target atau batas gagal. Kalau keduanya di hari yang sama, dihitung gagal.</p><p>Kalau acak: jarak target dan batas gagal yang sama persis, dipasang di 20 hari lain di emiten yang sama.</p><p>Penilaian baru menyebut lebih baik kalau selisihnya minimal tiga kali galat bakunya, dihitung per bulan. Tanda * artinya sama. Kolom vs pasar adalah return searah pola dikurangi rata-rata semua emiten di tanggal yang sama.</p></Keterangan></div>
              <div class="h">seberapa sering sampai ke target sebelum gagal, dalam 60 hari bursa</div>
            </div>
            <div class="chd-scroll-arrows">
              <button type="button" onclick="scrollTableLeft(this)" class="card-arrow-btn" title="Geser Kiri" aria-label="Geser Kiri">‹</button>
              <button type="button" onclick="scrollTableRight(this)" class="card-arrow-btn" title="Geser Kanan" aria-label="Geser Kanan">›</button>
            </div>
          </div>
          <div class="qt-scroll"><table class="rsk-stat qt-table" id="paStats"></table></div>
          <div id="paSummary"></div>
        </div>
    </div>
  </div>
</template>
