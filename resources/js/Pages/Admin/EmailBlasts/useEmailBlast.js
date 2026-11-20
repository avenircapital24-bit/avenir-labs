import { ref, computed, watch } from 'vue';
import { 
  BarChart3, 
  Newspaper, 
  BookOpen, 
  TrendingUp, 
  Gift, 
  Calendar, 
  Info 
} from '@lucide/vue';
import { 
  EMAIL_PRESET_TEMPLATES, 
  evaluateSpamScore, 
  generatePublicationEmailHtml, 
  wrapRichTextInEmailShell 
} from '@/Utils/emailTemplates';
import Swal from 'sweetalert2';

export const EMAIL_CATEGORIES = [
  {
    id: 'research',
    title: 'Laporan Riset Emiten & Valuasi Saham',
    badge: 'Riset Terkini',
    badgeColor: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
    icon: TrendingUp,
    iconBg: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/20',
    description: 'Format komprehensif analisis emiten per saham dengan target harga, poin katalis, dan tautan platform riset.',
    recommendedTemplateId: 'research_report',
    defaultTitlePrefix: '[Riset Emiten]',
    defaultSenderEmail: 'newsletter@avenirresearch.web.id',
    defaultSenderName: 'Avenir Newsletter',
  },
  {
    id: 'news',
    title: 'Berita Pasar Saham & Breaking News',
    badge: 'Kilas Pasar',
    badgeColor: 'bg-sky-500/10 text-sky-400 border-sky-500/30',
    icon: Newspaper,
    iconBg: 'bg-sky-500/10 text-sky-400 border-sky-500/20',
    description: 'Format kilas cepat kabar bursa, sentimen ekonomi global, aksi korporasi emiten, dan update regulasi pasar modal.',
    recommendedTemplateId: 'news_update',
    defaultTitlePrefix: '[Berita Pasar]',
    defaultSenderEmail: 'newsletter@avenirresearch.web.id',
    defaultSenderName: 'Avenir Newsletter',
  },
  {
    id: 'article',
    title: 'Artikel Edukasi & Strategi Investasi',
    badge: 'Edukasi Member',
    badgeColor: 'bg-blue-500/10 text-blue-400 border-blue-500/30',
    icon: BookOpen,
    iconBg: 'bg-blue-500/10 text-blue-400 border-blue-500/20',
    description: 'Format artikel edukatif berorientasi nilai jangka panjang mengenai metodologi analisa fundamental dan manajemen risiko.',
    recommendedTemplateId: 'education_article',
    defaultTitlePrefix: '[Edukasi Saham]',
    defaultSenderEmail: 'newsletter@avenirresearch.web.id',
    defaultSenderName: 'Avenir Newsletter',
  },
  {
    id: 'promo',
    title: 'Penawaran Khusus Membership Pro & Fitur Baru',
    badge: 'Penawaran',
    badgeColor: 'bg-amber-500/10 text-amber-400 border-amber-500/30',
    icon: Gift,
    iconBg: 'bg-amber-500/10 text-amber-400 border-amber-500/20',
    description: 'Format penawaran akses eksklusif ke fitur terminal riset tingkat lanjut dan keanggotaan institusi/retail.',
    recommendedTemplateId: 'special_offer',
    defaultTitlePrefix: '[Penawaran Khusus]',
    defaultSenderEmail: 'marketing@avenirresearch.web.id',
    defaultSenderName: 'Tim Avenir Research',
  },
  {
    id: 'webinar',
    title: 'Undangan Webinar Riset & Sesi Diskusi Analis',
    badge: 'Undangan Sesi',
    badgeColor: 'bg-teal-500/10 text-teal-400 border-teal-500/30',
    icon: Calendar,
    iconBg: 'bg-teal-500/10 text-teal-400 border-teal-500/20',
    description: 'Format undangan acara diskusi langsung dengan tim analis seputar proyeksi pasar dan strategi investasi.',
    recommendedTemplateId: 'webinar_invitation',
    defaultTitlePrefix: '[Undangan Webinar]',
    defaultSenderEmail: 'events@avenirresearch.web.id',
    defaultSenderName: 'Avenir Events',
  },
  {
    id: 'announcement',
    title: 'Pengumuman Resmi & Notifikasi Sistem',
    badge: 'Pengumuman',
    badgeColor: 'bg-rose-500/10 text-rose-400 border-rose-500/30',
    icon: Info,
    iconBg: 'bg-rose-500/10 text-rose-400 border-rose-500/20',
    description: 'Format surat resmi korporat untuk pembaharuan fitur, pemeliharaan sistem, atau perubahan regulasi platform.',
    recommendedTemplateId: 'formal_letter',
    defaultTitlePrefix: '[Pengumuman Resmi]',
    defaultSenderEmail: 'info@avenirresearch.web.id',
    defaultSenderName: 'Avenir Info',
  },
];

export function useEmailBlast({ props, form, isEdit = false }) {
  const currentStep = ref(1);
  const selectedCategory = ref(props.emailBlast?.category || 'research');
  const selectedTemplateId = ref('research_report');
  const isPreviewModalOpen = ref(false);
  const isPromptModalOpen = ref(false);

  // Determine current category meta
  const currentCategoryObject = computed(() => {
    return EMAIL_CATEGORIES.find(c => c.id === selectedCategory.value) || EMAIL_CATEGORIES[0];
  });

  // Determine current active template
  const currentCategoryTemplate = computed(() => {
    return EMAIL_PRESET_TEMPLATES.find(t => t.id === selectedTemplateId.value)
      || EMAIL_PRESET_TEMPLATES.find(t => t.category === selectedCategory.value) 
      || EMAIL_PRESET_TEMPLATES[0];
  });

  // Templates list belonging to selected category
  const templatesForSelectedCategory = computed(() => {
    return EMAIL_PRESET_TEMPLATES.filter(t => t.category === selectedCategory.value);
  });

  // Filter published items for Step 1 & Drawer in Step 2
  const categoryPublishedItems = computed(() => {
    const cat = selectedCategory.value;
    if (cat === 'research') {
      return (props.publishedResearch || []).map(r => ({ ...r, typeBadge: 'RISET', icon: TrendingUp }));
    }
    if (cat === 'news') {
      return (props.publishedNews || []).map(n => ({ ...n, typeBadge: 'NEWS', icon: Newspaper }));
    }
    if (cat === 'article') {
      return (props.publishedArticles || []).map(a => ({ ...a, typeBadge: 'ARTIKEL', icon: BookOpen }));
    }
    return [];
  });

  // Live Spam Deliverability Score
  const liveSpamScore = computed(() => {
    return evaluateSpamScore(
      form.subject || '',
      form.body_content || '',
      form.sender_email || ''
    );
  });

  // Audience Count Estimation
  const estimatedAudienceCount = computed(() => {
    if (form.target_type === 'all_users') {
      return (props.userList || []).length;
    }
    if (form.target_type === 'subscription_status') {
      const selected = form.target_criteria?.statuses || [];
      return (props.userList || []).filter(u => selected.includes(u.subscription_status)).length;
    }
    if (form.target_type === 'role') {
      const selected = form.target_criteria?.roles || [];
      if (selected.length === 0) return 0;
      return (props.userList || []).filter(u => {
        if (Array.isArray(u.roles)) {
          return u.roles.some(r => selected.includes(r));
        }
        return selected.includes(u.role);
      }).length;
    }
    if (form.target_type === 'manual_list') {
      const selected = form.target_criteria?.selected_emails || [];
      const raw = form.target_criteria?.raw_emails || '';
      const rawList = typeof raw === 'string'
        ? raw.split(/[\r\n,;\s]+/).map(e => e.trim().toLowerCase()).filter(Boolean)
        : (Array.isArray(raw) ? raw : []);
      const combined = Array.from(new Set([...selected, ...rawList]));
      return combined.length;
    }
    return 0;
  });

  // Full HTML Simulation for Iframe
  const renderedPreviewHtml = computed(() => {
    let body = form.body_content || '<p style="color: #64748b; font-size: 14px; text-align: center; padding: 40px 0;">Konten email belum ditulis.</p>';
    
    if (!body.includes('<html') && !body.includes('<!DOCTYPE') && !body.includes('<table role="presentation"')) {
      body = wrapRichTextInEmailShell(body, form.subject || 'Siaran Baru - Avenir Research', currentCategoryObject.value.title);
    }

    return body
      .replace(/\{\{\s*name\s*\}\}/g, 'Budi Santoso')
      .replace(/\{\{\s*email\s*\}\}/g, 'investor@example.com');
  });

  // Category selection handler
  const selectCategory = (cat) => {
    selectedCategory.value = cat.id;
    selectedTemplateId.value = cat.recommendedTemplateId;

    // Utamakan nilai dari .env (via props backend), fallback ke default kategori
    const catSenderEmail = props.defaultSenderEmail || cat.defaultSenderEmail;
    const catSenderName = props.defaultSenderName || cat.defaultSenderName;

    if (catSenderEmail) {
      form.sender_email = catSenderEmail;
    }
    if (!isEdit && catSenderName) {
      form.sender_name = catSenderName;
    }
    if (!isEdit || !form.title || form.title.startsWith('[')) {
      form.title = `${cat.defaultTitlePrefix} ${new Date().toLocaleDateString('id-ID', { month: 'short', year: 'numeric' })}`;
    }

    const tpl = EMAIL_PRESET_TEMPLATES.find(t => t.id === cat.recommendedTemplateId) 
      || EMAIL_PRESET_TEMPLATES.find(t => t.category === cat.id) 
      || EMAIL_PRESET_TEMPLATES[0];

    if (tpl) {
      if (!isEdit || !form.subject || form.subject.startsWith('[')) {
        form.subject = tpl.defaultSubject;
      }
      if (!isEdit || !form.body_content || form.body_content.includes('<!DOCTYPE') || form.body_content.includes('<table role="presentation"')) {
        form.body_content = tpl.htmlContent;
      }
    }
  };

  // Specific Template selection handler (from Step 1 variation grid or Step 2 gallery)
  const selectTemplate = (tpl) => {
    selectedTemplateId.value = tpl.id;
    selectedCategory.value = tpl.category;
    
    const cat = EMAIL_CATEGORIES.find(c => c.id === tpl.category);
    if (cat) {
      const catSenderEmail = props.defaultSenderEmail || cat.defaultSenderEmail;
      const catSenderName = props.defaultSenderName || cat.defaultSenderName;
      if (catSenderEmail) form.sender_email = catSenderEmail;
      if (!isEdit && catSenderName) form.sender_name = catSenderName;
      if (!isEdit || !form.title || form.title.startsWith('[')) {
        form.title = `${cat.defaultTitlePrefix} ${new Date().toLocaleDateString('id-ID', { month: 'short', year: 'numeric' })}`;
      }
    }

    form.subject = tpl.defaultSubject;
    form.body_content = tpl.htmlContent;

    Swal.fire({
      toast: true,
      position: 'top-end',
      icon: 'success',
      title: `Template "${tpl.name}" Dipilih!`,
      text: `Style: ${tpl.styleBadge || tpl.styleTheme.toUpperCase()}`,
      showConfirmButton: false,
      timer: 2000,
      background: '#121815',
      color: '#ffffff'
    });
  };

  // Publication Selection handler (from Step 1 or Step 2 drawer)
  const selectPublication = (item) => {
    const generated = generatePublicationEmailHtml(item);
    form.body_content = generated;
    form.subject = `[${item.typeBadge || 'Riset'}] ${item.title}`;
    form.title = `[Publikasi] ${item.title}`;

    Swal.fire({
      toast: true,
      position: 'top-end',
      icon: 'success',
      title: 'Data Berhasil Dimuat!',
      text: `Konten publikasi "${item.title}" siap digunakan di editor.`,
      showConfirmButton: false,
      timer: 3000,
      background: '#121815',
      color: '#ffffff'
    });
  };

  // Reload Default Template
  const reloadCategoryTemplate = () => {
    const tpl = currentCategoryTemplate.value;
    form.body_content = tpl.htmlContent;
    form.subject = tpl.defaultSubject;
    Swal.fire({
      toast: true,
      position: 'top-end',
      icon: 'success',
      title: 'Template Baku Dimuat',
      text: `Template "${tpl.name}" berhasil dimuat ke editor.`,
      showConfirmButton: false,
      timer: 2500,
      background: '#121815',
      color: '#ffffff'
    });
  };

  // Initialize defaults on create
  if (!isEdit) {
    if (!form.sender_email) {
      form.sender_email = props.defaultSenderEmail || 'newsletter@avenirresearch.web.id';
    }
    if (!form.sender_name) {
      form.sender_name = props.defaultSenderName || 'Avenir Newsletter';
    }
    if (!form.body_content) {
      const defaultTemplate = EMAIL_PRESET_TEMPLATES.find(t => t.id === 'research_report') || EMAIL_PRESET_TEMPLATES[0];
      selectedTemplateId.value = defaultTemplate.id;
      form.body_content = defaultTemplate.htmlContent;
      form.subject = defaultTemplate.defaultSubject;
      form.title = '[Riset Emiten] ' + new Date().toLocaleDateString('id-ID', { month: 'short', year: 'numeric' });
    }
  }

  return {
    currentStep,
    selectedCategory,
    selectedTemplateId,
    currentCategoryObject,
    currentCategoryTemplate,
    templatesForSelectedCategory,
    categoryPublishedItems,
    liveSpamScore,
    estimatedAudienceCount,
    renderedPreviewHtml,
    isPreviewModalOpen,
    isPromptModalOpen,
    selectCategory,
    selectTemplate,
    selectPublication,
    reloadCategoryTemplate,
  };
}
