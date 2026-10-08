const LOWERCASE_TITLE_WORDS = new Set([
  'antara',
  'atas',
  'bagi',
  'dalam',
  'dan',
  'dari',
  'dengan',
  'di',
  'hingga',
  'karena',
  'ke',
  'kepada',
  'melalui',
  'oleh',
  'pada',
  'sampai',
  'sebagai',
  'serta',
  'tanpa',
  'tentang',
  'terhadap',
  'untuk',
  'atau',
  'yang',
]);

const PRESERVED_TITLE_TERMS = new Map([
  ['ihsg', 'IHSG'],
  ['lq45', 'LQ45'],
  ['amrt', 'AMRT'],
  ['ammn', 'AMMN'],
  ['adro', 'ADRO'],
  ['antm', 'ANTM'],
  ['asii', 'ASII'],
  ['bbca', 'BBCA'],
  ['bbri', 'BBRI'],
  ['bbni', 'BBNI'],
  ['bmri', 'BMRI'],
  ['brpt', 'BRPT'],
  ['bren', 'BREN'],
  ['bris', 'BRIS'],
  ['cpin', 'CPIN'],
  ['dssa', 'DSSA'],
  ['emtk', 'EMTK'],
  ['eraa', 'ERAA'],
  ['excl', 'EXCL'],
  ['goto', 'GOTO'],
  ['hrum', 'HRUM'],
  ['icbp', 'ICBP'],
  ['indf', 'INDF'],
  ['isat', 'ISAT'],
  ['itmg', 'ITMG'],
  ['jsmr', 'JSMR'],
  ['klbf', 'KLBF'],
  ['mapi', 'MAPI'],
  ['mdka', 'MDKA'],
  ['medc', 'MEDC'],
  ['pgas', 'PGAS'],
  ['ptba', 'PTBA'],
  ['tlkm', 'TLKM'],
  ['tpia', 'TPIA'],
  ['untr', 'UNTR'],
  ['usd', 'USD'],
  ['idr', 'IDR'],
  ['p/e', 'P/E'],
  ['p/b', 'P/B'],
  ['p/s', 'P/S'],
  ['ev/ebitda', 'EV/EBITDA'],
  ['ev/ebit', 'EV/EBIT'],
  ['dcf', 'DCF'],
  ['yoy', 'YoY'],
  ['qoq', 'QoQ'],
  ['mom', 'MoM'],
  ['ytd', 'YTD'],
  ['wacc', 'WACC'],
  ['ebitda', 'EBITDA'],
  ['ebit', 'EBIT'],
  ['eps', 'EPS'],
  ['per', 'PER'],
  ['pbv', 'PBV'],
  ['roe', 'ROE'],
  ['roa', 'ROA'],
  ['der', 'DER'],
  ['nim', 'NIM'],
  ['npl', 'NPL'],
  ['car', 'CAR'],
  ['ldr', 'LDR'],
  ['bi', 'BI'],
  ['ojk', 'OJK'],
  ['bei', 'BEI'],
  ['idx', 'IDX'],
  ['ipo', 'IPO'],
  ['rups', 'RUPS'],
  ['cagr', 'CAGR'],
  ['fcf', 'FCF'],
  ['nav', 'NAV'],
  ['aum', 'AUM'],
  ['mtm', 'MTM'],
  ['npv', 'NPV'],
  ['irr', 'IRR'],
  ['ddm', 'DDM'],
  ['capm', 'CAPM'],
  ['msci', 'MSCI'],
  ['gdp', 'GDP'],
  ['ksei', 'KSEI'],
  ['kpei', 'KPEI'],
  ['sro', 'SRO'],
]);

const TITLE_WORD_PATTERN = /\p{L}[\p{L}\p{M}\p{N}'’]*(?:[/.][\p{L}\p{M}\p{N}'’]+)*/gu;

export function formatEditorialTitle(value) {
  const title = String(value ?? '');
  let wordIndex = 0;

  return title.replace(TITLE_WORD_PATTERN, (word) => {
    const normalizedWord = word.toLocaleLowerCase('id-ID');
    const isFirstWord = wordIndex === 0;
    wordIndex += 1;

    if (!isFirstWord && LOWERCASE_TITLE_WORDS.has(normalizedWord)) {
      return normalizedWord;
    }

    const preservedTerm = PRESERVED_TITLE_TERMS.get(normalizedWord);
    if (preservedTerm) {
      return preservedTerm;
    }

    if (/[A-Z]/u.test(word.slice(1)) && /[a-z]/u.test(word)) {
      return word;
    }

    return word.charAt(0).toLocaleUpperCase('id-ID') + word.slice(1).toLocaleLowerCase('id-ID');
  });
}
