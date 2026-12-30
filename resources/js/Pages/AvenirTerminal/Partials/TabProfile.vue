<script setup>
import Keterangan from './Keterangan.vue';
</script>

<template>
  <div class="view" id="v-profile">
    <div class="profile-content" id="pfBody">
      <div id="pfIdent" class="profile-identity"></div>

      <section class="profile-summary" aria-labelledby="pf-summary-title">
        <div class="profile-section-header"><h2 id="pf-summary-title">Ringkasan</h2><p id="pfSummaryDate"></p></div>
        <dl id="pfSummary"></dl>
      </section>

      <section class="profile-company" aria-labelledby="pf-company-title">
        <div class="profile-judul"><h2 id="pf-company-title">Profil Perusahaan</h2><span id="pfKosongFakta" hidden><Keterangan nama="bagian kosong di profil perusahaan" isi="pfKosongFaktaIsi" /></span></div>
        <div id="pfCoDesc"></div>
        <div id="pfFacts" hidden></div>

        <div class="profile-owners" role="group" aria-labelledby="pf-ownership-title">
          <div class="profile-section-header">
            <div>
              <h2 id="pf-ownership-title">Struktur Pemegang Saham</h2>
              <p id="pfOwnAsof"></p>
            </div>
            <div class="own-toggle" id="pfOwnToggle" hidden>
              <button type="button" data-mode="1" class="on">&gt; 1%</button>
              <button type="button" data-mode="100">100%</button>
            </div>
          </div>
          <p id="pfOwnEmpty" role="status"></p>
          <div class="own-legend" id="pfOwnLegend"></div>
          <div class="profile-ownership-table" tabindex="0" role="region" aria-label="Tabel pemegang saham" id="pfOwnRegion" hidden>
            <table class="own-table" id="pfOwnTable"></table>
          </div>
          <div class="srcline" id="pfOwnSrc"></div>
        </div>
      </section>

      <section class="profile-management" aria-labelledby="pf-management-title">
        <div class="profile-judul"><h2 id="pf-management-title">Manajemen</h2><span id="pfKosongOrang" hidden><Keterangan nama="bagian kosong di manajemen" isi="pfKosongOrangIsi" /></span></div>
        <h3>Direksi</h3>
        <div id="pfDirectors"></div>
        <h3>Dewan Komisaris</h3>
        <div id="pfCommissioners"></div>
        <div id="pfAuditBox" hidden>
          <h3>Komite Audit</h3>
          <div id="pfAudit"></div>
        </div>
        <div id="pfSecretaryBox" hidden>
          <h3>Sekretaris Perusahaan</h3>
          <div id="pfSecretary"></div>
        </div>
      </section>

      <section id="pfUboCard" style="display:none" aria-labelledby="pf-ubo-title">
        <div class="profile-judul"><h2 id="pf-ubo-title">Pemilik Manfaat Akhir (UBO) &amp; Struktur Pengendali</h2><span id="pfUboKet" hidden><Keterangan nama="cara membaca pemilik manfaat akhir" isi="pfUboKetIsi" /></span></div>
        <p id="pfUboMeta"></p>
        <div id="pfUboContent"></div>
      </section>

      <section class="profile-group" aria-labelledby="pf-subsidiaries-title">
        <div class="profile-judul"><h2 id="pf-subsidiaries-title">Anak Usaha dan Perusahaan Asosiasi</h2><span id="pfKosongEntitas" hidden><Keterangan nama="bagian kosong di anak usaha" isi="pfKosongEntitasIsi" /></span></div>
        <p id="pfChecked"></p>
        <h3>Anak Usaha</h3>
        <div id="pfEntityBox" class="profile-entity-tools" hidden>
          <input id="pfEntitySearch" type="search" placeholder="Cari nama atau bidang usaha" aria-label="Cari anak usaha">
          <span id="pfEntityCount" role="status"></span>
        </div>
        <div id="pfSubsidiaries"></div>
        <h3>Perusahaan Asosiasi</h3>
        <div id="pfAssociates"></div>
        <div id="pfJointVentures" hidden>
          <h3>Ventura Bersama</h3>
          <div id="pfVenturesList"></div>
        </div>
        <div id="pfDivestedBox" hidden>
          <h3>Sudah dilepas</h3>
          <div id="pfDivested"></div>
        </div>
      </section>

      <section aria-labelledby="pf-peers-title">
        <div class="profile-section-header"><h2 id="pf-peers-title">Peer Sub-Industri</h2><p id="pfPeersInfo"></p></div>
        <div id="pfPeers"></div>
      </section>
    </div>
  </div>
</template>

<style>
#v-profile #pfBody.profile-content {
  display: grid !important;
  grid-template-columns: minmax(0, 1fr);
  grid-column: 1 / -1;
  min-width: 0;
  gap: 12px;
}
#v-profile .profile-identity {
  padding: 10px 16px;
  color: var(--text-dim);
  background: var(--panel-alt);
  border: 1px solid var(--border-soft);
  border-radius: 4px;
  font-size: 12px;
}
#v-profile .profile-content > section {
  min-width: 0;
  padding: 14px 16px;
  border-bottom: 1px solid var(--border-soft);
}
#v-profile h2 { margin: 0 0 8px; color: var(--text); font-size: 15px; font-weight: 600; }
#v-profile .profile-judul { display: flex; align-items: center; margin-bottom: 8px; }
#v-profile .profile-judul h2 { margin: 0; }
#v-profile .profile-judul > span { display: inline-flex; }
#v-profile h3 { margin: 12px 0 4px; color: var(--text-dim); font-size: 12px; font-weight: 600; }
#v-profile p { max-width: 78ch; margin: 0 0 8px; font-size: 13px; line-height: 1.6; }
#v-profile .profile-source,
#v-profile .profile-empty,
#v-profile #pfOwnAsof { color: var(--text-dim); font-size: 12px; }
#v-profile .profile-source { padding-top: 8px; border-top: 1px solid var(--border-soft); }
#v-profile a { color: inherit; text-decoration: underline; }
#v-profile .profile-list { margin: 0; padding: 0; list-style: none; }
#v-profile .profile-list li { padding-block: 7px; border-bottom: 1px solid var(--border-soft); overflow-wrap: anywhere; }
#v-profile .profile-list strong { display: block; font-size: 13px; font-weight: 600; }
#v-profile .profile-list span { display: block; color: var(--text-dim); font-size: 12px; }
#v-profile .profile-section-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
#v-profile #pfOwnEmpty:empty { display: none; }
#v-profile .profile-owners { margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--border-soft); }
#v-profile .profile-ownership-table { overflow-x: auto; }
#v-profile #pfSummary { display: grid; grid-template-columns: repeat(auto-fit, minmax(104px, 1fr)); gap: 1px; margin: 0; border: 1px solid var(--border-soft); border-radius: 4px; background: var(--border-soft); overflow: hidden; }
#v-profile #pfSummary > div { padding: 8px 10px; background: var(--panel); }
#v-profile #pfSummary dt, #v-profile #pfSummary small { display: block; color: var(--text-dim); font-size: 10.5px; font-weight: 400; }
#v-profile #pfSummary dd { margin: 1px 0; color: var(--text); font-size: 14px; font-weight: 600; font-variant-numeric: tabular-nums; }
#v-profile :is(#pfSummaryDate, #pfPeersInfo) { margin: 0; color: var(--text-dim); font-size: 12px; }
#v-profile .pf-peer { display: grid; grid-template-columns: minmax(0, 1fr) 84px 52px 52px; gap: 8px; align-items: center; width: 100%; min-height: 36px; padding: 0 6px; border: 0; border-top: 1px solid var(--border-soft); background: none; color: var(--text); font: 400 12.5px/1.3 var(--font-sans); text-align: right; font-variant-numeric: tabular-nums; cursor: pointer; }
#v-profile .pf-peer > :first-child { overflow: hidden; color: var(--text-dim); text-align: left; text-overflow: ellipsis; white-space: nowrap; }
#v-profile .pf-peer b { margin-right: 6px; color: var(--text); font-weight: 600; }
#v-profile .pf-peer.kepala { min-height: 26px; border: 0; color: var(--text-dim); font-size: 11px; cursor: default; }
#v-profile .pf-peer.ini { background: var(--panel-alt); cursor: default; }
#v-profile .pf-peer.ini b { color: var(--green); }
@media (hover: hover) { #v-profile button.pf-peer:hover { background: var(--panel-alt); } }
#v-profile :is(.pf-peer, .pf-peer-semua):focus-visible { outline: 2px solid var(--green); outline-offset: -2px; }
#v-profile .pf-peer-semua { width: 100%; min-height: 36px; border: 0; border-top: 1px solid var(--border-soft); background: none; color: var(--green); font: 600 12px var(--font-sans); cursor: pointer; }
#v-profile [hidden] { display: none !important; }
#v-profile .profile-facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 210px), 1fr)); gap: 10px 20px; margin: 12px 0; }
#v-profile .profile-facts dt { color: var(--text-dim); font-size: 11px; }
#v-profile .profile-facts dd { margin: 2px 0 0; font-size: 13px; overflow-wrap: anywhere; }
#v-profile .profile-facts .profile-missing { color: var(--text-dim); font-style: italic; }
#v-profile #pfChecked:empty, #v-profile #pfUboMeta:empty { display: none; }
#v-profile .ubo-deret { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 280px), 1fr)); gap: 10px; margin-top: 8px; }
#v-profile .ubo-jalur { min-width: 0; padding: 10px 12px; border: 1px solid var(--border-soft); border-radius: 4px; background: var(--panel); }
#v-profile .ubo-jalur ol { margin: 0; padding: 0; list-style: none; }
#v-profile .ubo-jalur ol > li { position: relative; padding: 0 0 10px 18px; overflow-wrap: anywhere; font-size: 13px; line-height: 1.45; color: var(--text); }
#v-profile .ubo-jalur ol > li:last-child { padding-bottom: 0; }
#v-profile .ubo-jalur ol > li::before { content: ''; position: absolute; left: 2px; top: 6px; width: 7px; height: 7px; border-radius: 50%; background: var(--text-dimmer); }
#v-profile .ubo-jalur ol > li:not(:last-child)::after { content: ''; position: absolute; left: 5px; top: 15px; bottom: -4px; width: 1px; background: var(--border); }
#v-profile .ubo-jalur ol > li.ujung::before { background: var(--green); }
#v-profile .ubo-jalur ol > li.ujung b { color: var(--green); }
#v-profile .ubo-jalur b { font-weight: 600; }
#v-profile .ubo-jalur small, #v-profile .ubo-jalur .ubo-catatan { display: block; color: var(--text-dim); font-size: 12px; font-weight: 400; line-height: 1.45; }
#v-profile .ubo-jalur .ubo-catatan { max-width: none; margin: 8px 0 0; padding-top: 8px; border-top: 1px solid var(--border-soft); }
#v-profile .ubo-jalur ul { margin: 6px 0 0; padding: 0; list-style: none; }
#v-profile .ubo-jalur ul li { padding: 5px 0; border-top: 1px solid var(--border-soft); font-size: 12.5px; }
#v-profile details.ubo-lain { margin-top: 12px; }
#v-profile details.ubo-lain > summary { padding: 8px 0; color: var(--green); font-size: 12.5px; font-weight: 600; cursor: pointer; }
#v-profile #pfChecked, #v-profile #pfEntityCount { color: var(--text-dim); font-size: 12px; }
#v-profile .profile-entity-tools { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin: 6px 0 8px; }
#v-profile #pfEntitySearch { flex: 0 1 280px; min-width: 0; height: 32px; padding: 0 10px; color: var(--text); background: var(--panel-alt); border: 1px solid var(--border-soft); border-radius: 4px; font-size: 13px; }
#v-profile .profile-entity-scroll { max-height: 460px; overflow: auto; border: 1px solid var(--border-soft); border-radius: 4px; }
#v-profile .profile-entities { width: 100%; border-collapse: collapse; font-size: 12.5px; }
#v-profile .profile-entities th { position: sticky; top: 0; z-index: 1; padding: 8px 12px; color: var(--text-dim); background: var(--panel-alt); font-size: 11px; font-weight: 600; text-align: left; }
#v-profile .profile-entities td { padding: 7px 12px; border: 0; border-top: 1px solid var(--border-soft); text-align: left; vertical-align: top; }
#v-profile .profile-entities .nm { color: var(--text); font-weight: 600; white-space: normal; }
#v-profile .profile-entities small { display: block; white-space: normal; color: var(--text-dim); font-size: 11px; font-weight: 400; }
#v-profile .profile-entities :is(td, th).num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
#v-profile .profile-entities th.num { white-space: normal; }
#v-profile .profile-group-row td { color: var(--text-dim); background: var(--panel-alt); font-size: 11.5px; font-weight: 600; }

@media (max-width: 640px) {
  #v-profile .profile-entities, #v-profile .profile-entities tbody { display: block; }
  #v-profile .profile-entities thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
  #v-profile .profile-entities tr { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 12px; padding: 8px 12px; border-top: 1px solid var(--border-soft); }
  #v-profile .profile-entities td { padding: 0; border: 0; background: none; }
  #v-profile .profile-entities .nm { grid-column: 1; }
  #v-profile .profile-entities .pc { grid-column: 2; grid-row: 1; }
  #v-profile .profile-entities .bd { grid-column: 1; color: var(--text-dim); }
  #v-profile .profile-entities td.kd { grid-column: 2; grid-row: 2; color: var(--text-dim); text-align: right; }
  #v-profile .profile-entities .th, #v-profile .profile-entities .as { display: none; }
  #v-profile .profile-entities .profile-group-row { display: block; background: var(--panel-alt); }
  #v-profile .profile-entities .profile-group-row td { display: block; }
}

@media (min-width: 1024px) {
  #v-profile #pfBody.profile-content { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); }
  #v-profile .profile-content > * { grid-column: 1 / -1; }
  #v-profile #pfSummary { grid-template-columns: repeat(6, minmax(0, 1fr)); }
  #v-profile .profile-content > .profile-company { grid-column: 1; grid-row: 2; }
  #v-profile .profile-content > .profile-management { grid-column: 2; grid-row: 2; }
  /* Tinggi kartu mengikuti isinya, supaya yang lebih pendek tidak menyisakan ruang kosong di dalamnya. */
  #v-profile .profile-content > :is(.profile-company, .profile-management) { align-self: start; }
  #v-profile .profile-content > section { background: var(--panel); border: 1px solid var(--border-soft); border-radius: 4px; }
  #v-profile .profile-group .profile-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 20px; }
}
</style>
