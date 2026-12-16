<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
  <footer class="new-site-footer">
    <div class="new-footer-shell">
      <div class="new-footer-grid">
        <div>
          <div class="new-footer-wordmark">AVENIR RESEARCH</div>
          <p>Riset dan intelijen pasar modal Indonesia.</p>
        </div>
        <nav aria-label="Navigasi footer">
          <Link href="/tentang">Tentang Kami</Link>
          <Link href="/mitra">Contributor</Link>
          <Link href="/privacy-policy">Kebijakan Privasi</Link>
          <Link href="/syarat-penggunaan">Syarat Penggunaan</Link>
        </nav>
      </div>
      <div class="new-footer-bottom">
        <div class="new-footer-legal">
          <p class="new-copyright">© 2026 Avenir Research</p>

        </div>
        <div class="new-social-links" aria-label="Media sosial Avenir Research">
          <span>Ikuti kami</span>
          <a href="https://www.instagram.com/avenir_research/" target="_blank" rel="noopener noreferrer" aria-label="Instagram Avenir Research">
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" class="social-dot"/></svg>
            <span class="sr-only">Instagram</span>
          </a>
          <a href="https://www.linkedin.com/company/avenir-fortuna-corporindo/" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn Avenir Fortuna Corporindo">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6.5 8.5v9M6.5 5.7v.1M10.5 17.5v-5.2c0-2.1 1.2-3.8 3.5-3.8s3.5 1.7 3.5 3.8v5.2M10.5 12.1c0-2.2 1.2-3.6 3.5-3.6"/></svg>
            <span class="sr-only">LinkedIn</span>
          </a>
        </div>
      </div>
    </div>
  </footer>
</template>

<style scoped>
.new-site-footer { --emerald:var(--brand-accent, #1C3327); --ink:var(--brand-ink, #111713); --paper:var(--brand-paper, #F5F8F6); padding:34px 0; border-top:1px solid var(--brand-border, var(--ink)); background:var(--brand-surface, var(--paper)); color:var(--ink); font-family:system-ui; }
.new-footer-shell { width:min(100% - 48px,1440px); margin-inline:auto; }
.new-footer-grid { display:grid; grid-template-columns:1fr auto; align-items:end; gap:48px; }
.new-footer-wordmark { font-size:20px; font-weight:900; letter-spacing:-.03em; }
.new-site-footer p { margin:6px 0 0; font-size:12px; }
.new-footer-legal { display:flex; flex-wrap:wrap; align-items:center; gap:6px 16px; }
.new-footer-company { color:color-mix(in srgb, var(--ink) 68%, transparent); }
.new-site-footer nav { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:10px 24px; }
.new-site-footer nav a { color:var(--ink); font-size:12px; font-weight:700; text-decoration:none; }
.new-site-footer nav a:hover { color:var(--emerald); text-decoration:underline; text-underline-offset:4px; }
.new-site-footer a:focus-visible { outline:3px solid var(--emerald); outline-offset:3px; }
.new-footer-bottom { display:flex; align-items:center; justify-content:space-between; gap:24px; margin-top:28px; padding-top:18px; border-top:1px solid color-mix(in srgb, var(--ink) 18%, transparent); }
.new-copyright, .new-footer-company { margin:0 !important; white-space:nowrap; }
.new-social-links { display:flex; align-items:center; gap:12px; }
.new-social-links > span { font-size:11px; font-weight:800; letter-spacing:.08em; text-transform:uppercase; }
.new-social-links a { display:grid; width:28px; height:28px; place-items:center; border:1px solid color-mix(in srgb, var(--ink) 32%, transparent); color:var(--ink); transition:color .18s ease, border-color .18s ease, background-color .18s ease; }
.new-social-links a:hover { border-color:var(--emerald); background:var(--emerald); color:var(--paper); }
.new-social-links svg { width:15px; height:15px; fill:none; stroke:currentColor; stroke-width:1.8; }
.new-social-links .social-dot { fill:currentColor; stroke:none; }
.sr-only { position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
@media (max-width:560px) { .new-footer-shell { width:min(100% - 24px,1440px); } .new-footer-grid { grid-template-columns:1fr; align-items:start; gap:26px; } .new-site-footer nav { display:grid; justify-content:start; } .new-footer-bottom { align-items:flex-start; flex-direction:column-reverse; gap:18px; } .new-footer-legal { align-items:flex-start; flex-direction:column; gap:5px; } }
:global(html[data-theme='dark']) .new-site-footer { --ink:#EBF3EE; --paper:#08110D; --emerald:#5CD69C; }
</style>
