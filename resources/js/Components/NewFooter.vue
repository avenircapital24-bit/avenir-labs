<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
  <footer class="new-site-footer">
    <div class="new-footer-shell new-footer-grid">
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
      <p class="new-copyright">© 2026 Avenir Research</p>
    </div>
  </footer>
</template>

<style scoped>
.new-site-footer { --emerald:#008f5a; --ink:#111713; --paper:#fff; padding:34px 0; border-top:1px solid var(--ink); background:var(--paper); color:var(--ink); font-family:'Roboto',Arial,sans-serif; }
.new-footer-shell { width:min(100% - 48px,1440px); margin-inline:auto; }
.new-footer-grid { display:grid; grid-template-columns:1fr auto auto; align-items:end; gap:48px; }
.new-footer-wordmark { font-size:20px; font-weight:900; letter-spacing:-.03em; }
.new-site-footer p { margin:6px 0 0; font-size:12px; }
.new-site-footer nav { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:10px 24px; }
.new-site-footer nav a { color:var(--ink); font-size:12px; font-weight:700; text-decoration:none; }
.new-site-footer nav a:hover { color:var(--emerald); text-decoration:underline; text-underline-offset:4px; }
.new-site-footer a:focus-visible { outline:3px solid var(--emerald); outline-offset:3px; }
.new-copyright { white-space:nowrap; }
@media (max-width:1100px) { .new-footer-grid { grid-template-columns:1fr auto; } .new-copyright { grid-column:1 / -1; } }
@media (max-width:560px) { .new-footer-shell { width:min(100% - 24px,1440px); } .new-footer-grid { grid-template-columns:1fr; align-items:start; gap:26px; } .new-site-footer nav { display:grid; justify-content:start; } .new-copyright { grid-column:auto; } }
:global(html[data-theme='dark']) .new-site-footer { --ink:#e8eee9; --paper:#111613; --emerald:#25a873; }
</style>
