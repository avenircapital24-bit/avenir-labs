/**
 * Generate a comprehensive LLM prompt instruction for Claude / ChatGPT
 * to generate high-converting, 100% deliverability-compliant HTML emails for Avenir.
 */
export function generateLlmPromptInstruction({
  category = 'Riset Emiten & Pasar Modal',
  topic = '',
  targetAudience = 'Investor Saham & Member Pro Avenir',
  keyHighlights = '',
  ctaGoal = 'Membaca analisis lengkap di platform Avenir Research'
} = {}) {
  return `Bertindaklah sebagai Senior Email Marketing Specialist & HTML Email Developer untuk "Avenir Research" (PT Avenir Fortuna Corporindo, platform riset dan analisis fundamental saham independen di Indonesia).

Tolong buatkan template email marketing/edukasi lengkap dalam format SINGLE FILE STANDALONE HTML yang siap dikirim via API (Brevo) dengan spesifikasi teknis dan visual ketat berikut:

========================================
1. ATURAN PENTING & GAYA BAHASA (ZERO EMOJI)
========================================
- DILARANG KERAS menggunakan emoji apa pun pada Subjek Email, Preheader, Judul, Isi Paragraf, maupun Tombol CTA. Gunakan gaya bahasa korporat, elegan, analitis, dan profesional.
- Subjek Email: 30 - 60 karakter, sentence case, hindari huruf kapital berlebihan (Caps Lock) dan tanda baca berulang (!! atau ??).
- Personalisasi: Wajib gunakan tag {{name}} pada salam pembuka atau subjek dan {{email}} pada footer.

========================================
2. SPESIFIKASI KONTEN EMAIL
========================================
- Kategori Email: ${category}
- Topik / Judul: ${topic || '[Isi Topik / Judul Utama di sini]'}
- Target Audiens: ${targetAudience}
- Poin Sorotan Utama: ${keyHighlights || '- Poin Analisis 1\n- Poin Analisis 2\n- Poin Analisis 3'}
- Tujuan Utama / CTA: ${ctaGoal}

========================================
3. SPESIFIKASI TEKNIS HTML EMAIL
========================================
- Menggunakan struktur Table Layout (bukan div flexbox/grid) dengan inline CSS agar kompatibel 100% di Gmail, Apple Mail, dan Outlook.
- Max-width kontainer utama: 600px, background body: #0b0f0d, background kontainer kartu: #121815, border kontainer: 1px solid #1f2e26.
- Typography font stack: system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif (sesuai standar desain portal Avenir).
- Warna Aksen: Hijau Emerald (#10b981), Teks Judul (#ffffff), Teks Body (#cbd5e1 atau #e2e8f0), Teks Muted (#94a3b8), Garis Pembatas (#1f2e26).

========================================
4. STRUKTUR BLOK EMAIL WAJIB
========================================
1. Preheader tersembunyi (1px height/hidden text untuk preview inbox).
2. Header: Logo/Nama "Avenir Research" (bold 18px white) + sub-label "RESEARCH INTELLIGENCE" (11px emerald uppercase) + link ke https://researchavenir.com.
3. Kategori Tag (11px emerald uppercase) + Judul Hero h1 (28px - 30px bold white) + Excerpt ringkasan (15px muted #94a3b8).
4. Salam pembuka: "Halo {{name}}," dilanjutkan 1-2 paragraf pengantar.
5. Kotak Poin Benefit / Key Highlights: Background #0e1411, border 1px solid #1f2e26, padding 24px, dengan nomor 01, 02, 03 warna #10b981 tebal.
6. Insight Quote / Callout Box: Garis kiri 3px solid #10b981, teks warna #94a3b8 ukuran 14px.
7. Tombol CTA Utama: Background #10b981, teks #06120d (bold), padding 14px 28px, disertai Fallback Text URL di bawah tombol jika tombol gagal dibuka.
8. Garis Pembatas tipis (border-top 1px solid #1f2e26).
9. Catatan Disclaimer: Informasi riset bukan rekomendasi ajakan beli/jual (ukuran 11px warna #64748b).
10. Footer Kepatuhan Anti-Spam: Identitas legal "Avenir Research - PT Avenir Fortuna Corporindo &bull; Jakarta, Indonesia", informasi email {{email}}, tautan "Kelola Preferensi Email", "Kebijakan Privasi", "Disclaimer", dan Copyright 2026.

Tolong berikan output berupa:
1. Rekomendasi Subjek Email (3 variasi tanpa emoji)
2. Rekomendasi Preheader (1 kalimat tanpa emoji)
3. Kode Lengkap Standalone HTML Email`;
}
