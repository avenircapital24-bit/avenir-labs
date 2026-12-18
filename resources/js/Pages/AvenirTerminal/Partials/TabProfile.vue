<template>
  <div class="view" id="v-profile">
    <div class="profile-content" id="pfBody">
      <div id="pfIdent" class="profile-identity"></div>

      <section aria-labelledby="pf-company-title">
        <h2 id="pf-company-title">Profil Perusahaan</h2>
        <div id="pfCoDesc"></div>
      </section>

      <section aria-labelledby="pf-subsidiaries-title">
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

      <section aria-labelledby="pf-management-title">
        <h2 id="pf-management-title">Manajemen</h2>
        <h3>Direksi</h3>
        <div id="pfDirectors"></div>
        <h3>Dewan Komisaris</h3>
        <div id="pfCommissioners"></div>
      </section>

      <section id="pfUboCard" style="display:none" aria-labelledby="pf-ubo-title">
        <h2 id="pf-ubo-title">Pemilik Manfaat Akhir (UBO) &amp; Struktur Pengendali</h2>
        <p id="pfUboMeta"></p>
        <div id="pfUboContent"></div>
      </section>

      <section aria-labelledby="pf-ownership-title">
        <h2 id="pf-ownership-title">Struktur Pemegang Saham</h2>
        <p id="pfOwnAsof"></p>
        <div class="own-toggle" id="pfOwnToggle" hidden>
          <button type="button" data-mode="1" class="on">&gt; 1%</button>
          <button type="button" data-mode="100">100%</button>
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
  display: block !important;
  grid-column: 1 / -1;
  min-width: 0;
  padding-inline: clamp(12px, 2vw, 24px);
}
#v-profile .profile-identity,
#v-profile section {
  padding-block: 16px;
  border-bottom: 1px solid var(--border-soft);
}
#v-profile h2 { margin: 0 0 10px; font-size: 1.15rem; }
#v-profile h3 { margin: 14px 0 6px; font-size: 1rem; }
#v-profile p { max-width: 78ch; margin: 0 0 8px; line-height: 1.6; }
#v-profile ul { margin: 0; padding-inline-start: 1.25rem; }
#v-profile li + li { margin-top: 6px; }
#v-profile a { text-decoration: underline; }
#v-profile .profile-ownership-table { overflow-x: auto; }
#v-profile [hidden] { display: none !important; }
</style>
