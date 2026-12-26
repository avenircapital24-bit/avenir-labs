/* Penyusun blok dan template email, dipakai bersama halaman lama supaya HTML yang dihasilkan sama persis.
   Dimuat terpisah waktu editor email dibuka, karena template-nya besar. */
import {
  BLOCK_TYPES, EMAIL_PRESET_TEMPLATES, blocksToEmailHtml, createDefaultBlock, evaluateSpamScore, generateLlmPromptInstruction, getBlocksForPresetTemplate, getBlocksForPublication, getPlainBlocks,
} from '../Utils/emailTemplates';

window.AVENIR_EMAIL = {
  jenis: BLOCK_TYPES.map(b => b.type),
  template: EMAIL_PRESET_TEMPLATES.map(t => ({ id: t.id, nama: t.name, kat: t.category, gaya: t.styleTheme, subjek: t.defaultSubject })),
  blokBaru: createDefaultBlock, blokTemplate: getBlocksForPresetTemplate, blokPublikasi: getBlocksForPublication, blokLangganan: getPlainBlocks,
  html: blocksToEmailHtml, skor: evaluateSpamScore, prompt: generateLlmPromptInstruction,
};
dispatchEvent(new Event('avenir-email'));
