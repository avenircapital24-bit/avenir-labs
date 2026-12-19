<template>
  <div class="view" id="v-profile">
    <div class="profile-content" id="pfBody">
      <div id="pfIdent" class="profile-identity"></div>

      <section class="profile-company" aria-labelledby="pf-company-title">
        <h2 id="pf-company-title">Profil Perusahaan</h2>
        <div id="pfCoDesc"></div>
      </section>

      <section class="profile-management" aria-labelledby="pf-management-title">
        <h2 id="pf-management-title">Manajemen</h2>
        <h3>Direksi</h3>
        <div id="pfDirectors"></div>
        <h3>Dewan Komisaris</h3>
        <div id="pfCommissioners"></div>
      </section>

      <section class="profile-group" aria-labelledby="pf-subsidiaries-title">
        <h2 id="pf-subsidiaries-title">Anak Usaha dan Perusahaan Asosiasi</h2>
        <h3>Anak Usaha</h3>
        <div id="pfSubsidiaries"></div>
        <h3>Perusahaan Asosiasi</h3>
        <div id="pfAssociates"></div>
        <div id="pfJointVentures" hidden>
          <h3>Ventura Bersama</h3>
          <div id="pfVenturesList"></div>
        </div>
      </section>

      <section id="pfUboCard" style="display:none" aria-labelledby="pf-ubo-title">
        <h2 id="pf-ubo-title">Pemilik Manfaat Akhir (UBO) &amp; Struktur Pengendali</h2>
        <p id="pfUboMeta"></p>
        <div id="pfUboContent"></div>
      </section>

      <section aria-labelledby="pf-ownership-title">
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
#v-profile .profile-ownership-table { overflow-x: auto; }
#v-profile [hidden] { display: none !important; }

@media (min-width: 1024px) {
  #v-profile #pfBody.profile-content { grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); }
  #v-profile .profile-content > * { grid-column: 1 / -1; }
  #v-profile .profile-content > .profile-company { grid-column: 1; grid-row: 2; }
  #v-profile .profile-content > .profile-management { grid-column: 2; grid-row: 2; }
  #v-profile .profile-content > section { background: var(--panel); border: 1px solid var(--border-soft); border-radius: 4px; }
  #v-profile .profile-group .profile-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 20px; }
}
</style>
