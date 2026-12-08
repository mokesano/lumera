/**
 * @file public/assets/js/Lumera_Article.js
 * 
 * Copyright (c) 2017-2026 Sangia Code Lumera 
 * Copyright (c) 2024-2026 Rochmady and Development Team
 * Distributed under the GNU GPL v3.
 * 
 * @brief Pengaturan artikel.
 *        - Menampilkan Highlights saat halaman dimuat
 *        - Mengatur ulang panel referensi
 *        - Mengatur tombol "Show more" referensi
 */

/**
 * Show More/Less Affiliation
 * Mengatur tampilan "Show More/Less" pada elemen afiliasi author
 * 
 * @author Rochmady, Khayra and Rakha
 * @version 1.0.0
 */
document.addEventListener("DOMContentLoaded", function () {
    const showMoreBtn = document.getElementById("show-more-btn");
    const wrapper = document.querySelector(".wrapper");

    // 1. Buat array dengan elemen standar dulu
    const elementsToToggle = [
        document.getElementById("affiliation-group"),
        document.querySelector(".crossmark-button")
    ];

    // 2. Cek apakah wrapper ada. Jika ada, tambahkan elemen <p> ke dalam array tadi
    if (wrapper) {
        elementsToToggle.push(wrapper.querySelector("p"));
    }

    /**
     * Mengatur arah panah
     * @param {boolean} isExpanded - Menentukan apakah panah diperluas atau tidak.
     */
    const toggleArrowDirection = (isExpanded) => {
        const svgIcon = showMoreBtn.querySelector("svg");
        if (svgIcon) {
            svgIcon.style.transform = isExpanded ? "rotate(180deg)" : "rotate(0deg)";
        }
    }

    // Perbaikan: Cek apakah tombol showMoreBtn ada sebelum diproses
    if (showMoreBtn) {
        showMoreBtn.addEventListener("click", function () {
            const isExpanded = showMoreBtn.getAttribute("aria-expanded") === "true";
    
            if (isExpanded) {
                elementsToToggle.forEach(element => {
                    if (element) {
                        element.hidden = true;
                    }
                });
                
                // Cek wrapper untuk keamanan ekstra
                if (typeof wrapper !== 'undefined' && wrapper) {
                    wrapper.classList.add("truncated");
                }
                
                showMoreBtn.setAttribute("aria-expanded", "false");
                showMoreBtn.setAttribute("data-aa-button", "icon-collapse");
                showMoreBtn.querySelector(".anchor-text").textContent = "Show more";
                toggleArrowDirection(false);
            } else {
                elementsToToggle.forEach(element => {
                    if (element) {
                        element.hidden = false;
                    }
                });
                
                // Cek wrapper untuk keamanan ekstra
                if (typeof wrapper !== 'undefined' && wrapper) {
                    wrapper.classList.remove("truncated");
                }
                
                showMoreBtn.setAttribute("aria-expanded", "true");
                showMoreBtn.setAttribute("data-aa-button", "icon-expand");
                showMoreBtn.querySelector(".anchor-text").textContent = "Show less";
                toggleArrowDirection(true);
            }
        });
    }

    // Perbaikan: Cek dulu apakah showMoreBtn ada
    if (showMoreBtn) {
        const initialState = showMoreBtn.getAttribute("aria-expanded") === "true";
        
        if (!initialState) {
            // Pastikan wrapper ada sebelum mengubah class-nya
            if (typeof wrapper !== 'undefined' && wrapper) {
                wrapper.classList.add("truncated");
            }
            
            elementsToToggle.forEach(element => {
                if (element) {
                    element.hidden = true;
                }
            });
        }

        // PERBAIKAN UTAMA: Baris ini harus ada di dalam blok IF agar bisa membaca 'initialState'
        toggleArrowDirection(initialState);
    }
});

/**
 * Lokasi asal Afiliasi penulis
 */
 
/**
 * Highlights
 * Article Highlight Generator (Mendukung Bahasa Indonesia dan Inggris)
 * Menghasilkan 4 poin penting dari judul dan abstrak artikel 
 * @author Rochmady and Wizdam Team
 * @version 1.0.0
 */

// [LUMERA] Tag inline yang boleh tampil di highlight. Semua tag lain
// dibuang (teksnya tetap), atribut selalu dibuang.
const HIGHLIGHT_ALLOWED_TAGS = ['i', 'em', 'b', 'strong', 'u', 'sup', 'sub'];
// [LUMERA] Tag yang dibuang BESERTA isinya.
const HIGHLIGHT_DROP_TAGS = ['script', 'style', 'noscript', 'template', 'iframe', 'object'];
// [LUMERA] Singkatan ilmiah/umum yang titiknya BUKAN akhir kalimat.
const HIGHLIGHT_ABBREVIATIONS = /\b(spp|sp|subsp|ssp|var|cf|aff|al|dkk|vs|Fig|fig|Tab|tab|No|no|approx|ca)\.(?=\s)/g;

// [LUMERA] Buang semua tag -> teks polos (untuk deteksi bahasa & skor).
// Ditulis sebagai pemindai karakter, BUKAN regex replace: semua yang
// berada di antara '<' dan '>' dibuang, dan '<' / '>' sendiri TIDAK
// PERNAH ikut ke hasil. Input bersarang seperti "<scr<script>ipt>"
// tidak bisa menyisakan "<script" (masalah incomplete multi-character
// sanitization pada replace(/<[^>]*>/g, '') sekali jalan). Input dari
// normalizeHighlightHtml() sudah meng-escape '<' teks asli menjadi &lt;,
// jadi isi teks tidak ikut terbuang.
function stripHighlightTags(html) {
  const s = String(html || '');
  let out = '';
  let inTag = false;
  for (let i = 0; i < s.length; i++) {
    const c = s[i];
    if (c === '<') { inTag = true; continue; }
    if (c === '>') { inTag = false; continue; }
    if (!inTag) out += c;
  }
  return out;
}

// [LUMERA] Sederhanakan HTML abstrak/judul SEBELUM diolah:
// <br> jadi spasi, tag yang diizinkan jadi bentuk polos tanpa atribut
// (mis. <i class="x"> -> <i>) supaya tidak terpecah saat kalimat dipotong
// per spasi, <span style="font-style:italic"> jadi <i>, tag lain dibuang
// (teksnya tetap), dan teks di-escape.
function normalizeHighlightHtml(html) {
  if (!html) return '';
  if (typeof document === 'undefined') return stripHighlightTags(html);

  const tpl = document.createElement('template');
  tpl.innerHTML = String(html).replace(/<br\s*\/?>/gi, ' ');

  const escapeText = t => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
  let out = '';
  (function walk(node) {
    node.childNodes.forEach(child => {
      if (child.nodeType === 3) {
        out += escapeText(child.nodeValue);
      } else if (child.nodeType === 1) {
        let tag = child.tagName.toLowerCase();
        if (HIGHLIGHT_DROP_TAGS.includes(tag)) return;
        if (tag === 'span') {
          const style = child.getAttribute('style') || '';
          if (/font-style\s*:\s*italic/i.test(style)) tag = 'i';
          else if (/font-weight\s*:\s*(bold|[6-9]00)/i.test(style)) tag = 'b';
        }
        const keep = HIGHLIGHT_ALLOWED_TAGS.includes(tag);
        if (keep) out += '<' + tag + '>';
        walk(child);
        if (keep) out += '</' + tag + '>';
      }
    });
  })(tpl.content);

  return out.replace(/\s+/g, ' ').trim();
}

// [LUMERA] Tulis highlight ke elemen sebagai HTML yang AMAN:
// - buang tag/entitas yang terpotong di ujung (akibat pemendekan teks),
// - parser HTML browser menutup tag yang belum tertutup,
// - lalu DIBANGUN ULANG hanya dari tag yang diizinkan, tanpa atribut,
//   sehingga tidak ada markup lain (script, event handler) yang lolos.
function renderHighlightHtml(target, html) {
  const cleaned = String(html || '')
    .replace(/<[^>]*$/, '')
    .replace(/&[a-z0-9#]*$/i, '');

  const tpl = document.createElement('template');
  tpl.innerHTML = cleaned;

  (function copy(from, to) {
    from.childNodes.forEach(child => {
      if (child.nodeType === 3) {
        to.appendChild(document.createTextNode(child.nodeValue));
      } else if (child.nodeType === 1) {
        const tag = child.tagName.toLowerCase();
        if (HIGHLIGHT_DROP_TAGS.includes(tag)) return;
        if (HIGHLIGHT_ALLOWED_TAGS.includes(tag)) {
          const el = document.createElement(tag);
          copy(child, el);
          if (el.childNodes.length) to.appendChild(el);
        } else {
          copy(child, to);
        }
      }
    });
  })(tpl.content, target);
}

// Fungsi utama untuk menghasilkan highlight dari abstrak artikel
function generateArticleHighlights(title, abstract) {
  // Sederhanakan markup dulu (lihat normalizeHighlightHtml)
  title = normalizeHighlightHtml(title);
  abstract = normalizeHighlightHtml(abstract);

  // Deteksi bahasa dari abstrak (teks polos, tanpa tag)
  const language = detectLanguage(stripHighlightTags(abstract));
  
  // Variabel untuk menyimpan highlight yang akan dihasilkan
  const highlights = [];
  
  // Jika bukan bahasa yang didukung, kembalikan array kosong
  if (language !== 'id' && language !== 'en') {
    console.log('Bahasa tidak didukung:', language);
    return highlights;
  }
  
  // 1. Bersihkan dan potong abstrak menjadi kalimat-kalimat
  const sentences = splitIntoSentences(abstract, language);
  if (sentences.length === 0) return highlights;
  
  // 2. Ekstrak konsep utama dari judul
  const titleConcepts = extractMainConcepts(stripHighlightTags(title), language);
  
  // 3. Beri skor pada setiap kalimat
  const scoredSentences = sentences.map((sentence, index) => {
    return {
      text: sentence,
      score: scoreSentence(stripHighlightTags(sentence), titleConcepts, index, sentences.length, language),
      index: index
    };
  });
  
  // 4. Urutkan kalimat berdasarkan skor (tertinggi ke terendah)
  scoredSentences.sort((a, b) => b.score - a.score);
  
  // 5. Pilih kalimat terbaik, maksimal 4 kalimat
  // [LUMERA] Highlight adalah SARIPATI ABSTRAK. Judul HANYA dipakai
  // sebagai acuan skor (titleConcepts) dan TIDAK PERNAH ditampilkan sebagai
  // pointer. Cabang lama "gunakan judul sebagai highlight pertama" dihapus:
  // cabang itu dulu tidak pernah aktif karena judul salah terambil dari
  // <h1> logo (teks kosong), dan baru muncul setelah selektor judul
  // diperbaiki.
  const selected = []; // { index, text }
  const selectedIndexes = new Set();
  const maxHighlights = Math.min(4, sentences.length);
  
  // Iterasi melalui kalimat, pilih yang berskor tertinggi
  for (const scored of scoredSentences) {
    if (selected.length >= maxHighlights) break;
    
    // Hindari kalimat yang terlalu dekat indeksnya (kalimat berurutan)
    let tooClose = false;
    for (const idx of selectedIndexes) {
      if (Math.abs(scored.index - idx) <= 1) {
        tooClose = true;
        break;
      }
    }
    if (tooClose) continue;
    
    const highlight = createHighlight(scored.text, titleConcepts, language);
    if (highlight && stripHighlightTags(highlight).length >= 5) {
      selected.push({ index: scored.index, text: highlight });
      selectedIndexes.add(scored.index);
    }
  }
  
  // 6. Jika kurang dari 4, lengkapi dari kalimat abstrak yang belum
  // terpilih (BUKAN dari judul) -- tetap menurut SKOR tertinggi, kali ini
  // tanpa aturan "tidak berurutan", supaya kalimat penting (hasil/
  // kesimpulan) didahulukan daripada kalimat latar belakang di awal.
  for (const scored of scoredSentences) {
    if (selected.length >= maxHighlights) break;
    if (selectedIndexes.has(scored.index)) continue;
    const highlight = createHighlight(scored.text, titleConcepts, language);
    if (highlight && stripHighlightTags(highlight).length >= 5 &&
        !selected.some(item => item.text === highlight)) {
      selected.push({ index: scored.index, text: highlight });
      selectedIndexes.add(scored.index);
    }
  }
  
  // 7. [LUMERA] Urutkan sesuai posisi di abstrak (latar/tujuan ->
  // metode -> hasil -> kesimpulan) agar pointer terbaca runtut, bukan
  // acak menurut skor.
  selected.sort((a, b) => a.index - b.index);
  
  // Pastikan setiap highlight tidak terlalu panjang (max 200 karakter)
  return selected
    .map(item => shortenHighlight(item.text, language))
    .filter(h => stripHighlightTags(h).length > 0);
}

// Deteksi bahasa dari teks
function detectLanguage(text) {
  if (!text || text.trim().length === 0) return 'unknown';
  
  // Hitung kata-kata khas bahasa Indonesia vs bahasa Inggris
  const idWords = ['yang', 'dan', 'di', 'dengan', 'untuk', 'pada', 'adalah', 'ini', 'dari', 'dalam',
                   'tidak', 'akan', 'mereka', 'ke', 'telah', 'tersebut', 'oleh', 'atau', 'sebagai',
                   'dapat', 'bisa', 'menjadi', 'tentang', 'bahwa', 'secara', 'juga'];
                   
  const enWords = ['the', 'and', 'of', 'to', 'in', 'is', 'that', 'for', 'it', 'as',
                   'with', 'was', 'on', 'are', 'by', 'this', 'be', 'from', 'an', 'not',
                   'have', 'were', 'they', 'has', 'their', 'which'];
  
  // Persiapkan teks untuk analisis
  const lowercased = text.toLowerCase();
  const words = lowercased.split(/\s+/);
  
  // Hitung kemunculan kata-kata khas
  let idCount = 0;
  let enCount = 0;
  
  for (const word of words) {
    if (idWords.includes(word)) idCount++;
    if (enWords.includes(word)) enCount++;
  }
  
  // Tentukan bahasa berdasarkan perbandingan jumlah kata khas
  // Normalisasi berdasarkan jumlah kata khas dalam daftar
  const idRatio = idCount / idWords.length;
  const enRatio = enCount / enWords.length;
  
  // Gunakan rasio untuk menentukan bahasa
  if (idRatio > enRatio && idCount >= 3) {
    return 'id';
  } else if (enRatio > idRatio && enCount >= 3) {
    return 'en';
  }
  
  // Jika masih belum yakin, periksa pola gramatikal
  // Pola yang khas bahasa Indonesia
  const idPatterns = [
    /\b(yang|untuk|dengan)\s+di/i,
    /\b(telah|sudah|akan)\s+(di|me)/i,
    /\bdi\s+[a-z]+kan\b/i
  ];
  
  // Pola yang khas bahasa Inggris
  const enPatterns = [
    /\b(has|have|had)\s+been\b/i,
    /\b(is|are|was|were)\s+(the|a|an)\b/i,
    /\b(in|on|at)\s+the\b/i
  ];
  
  for (const pattern of idPatterns) {
    if (pattern.test(lowercased)) {
      return 'id';
    }
  }
  
  for (const pattern of enPatterns) {
    if (pattern.test(lowercased)) {
      return 'en';
    }
  }
  
  // Default jika tidak dapat menentukan dengan pasti
  return (idCount >= enCount) ? 'id' : 'en';
}

// Memecah teks menjadi kalimat-kalimat (mendukung bahasa Indonesia)
function splitIntoSentences(text, language) {
  if (!text) return [];
  
  // Regex yang berbeda untuk bahasa Indonesia dan Inggris
  let sentences = [];
  
  // Pra-proses: tangani singkatan umum dan pola khusus
  // [LUMERA] Lindungi singkatan seperti "sp.", "spp.", "et al.", "dkk." agar kalimat tidak terpotong.
  text = text.replace(HIGHLIGHT_ABBREVIATIONS, '$1@DOT@');
  let preprocessed = text;
  
  if (language === 'en') {
    // Pra-proses untuk bahasa Inggris
    preprocessed = text
      .replace(/(\b[A-Z][a-z]*\.)(\s*[A-Z][a-z]*\.)+/g, match => match.replace(/\./g, '@DOT@')) // Singkatan seperti U.S.A.
      // [LUMERA] Titik DIGANTI penanda (sebelumnya penanda DITAMBAHKAN
      // setelah titik, sehingga "L. vannamei" menjadi "L.. vannamei").
      .replace(/([A-Za-z])\.(\d)/g, '$1@DOT@$2') // Pola seperti "Fig.2" atau "p.34"
      .replace(/(\b[A-Za-z])\.(\s+[a-z])/g, '$1@DOT@$2'); // Singkatan di tengah kalimat
      
    // Split berdasarkan tanda baca akhir kalimat untuk bahasa Inggris
    // [LUMERA] Izinkan tag penutup setelah tanda baca (".</i> ")
    // dan tag pembuka di awal kalimat berikutnya ("<i>Vibrio</i> ...").
    sentences = preprocessed.split(/(?<=[.!?](?:<\/[a-z]+>)*)\s+(?=[A-Z"<])/);
  } else {
    // Pra-proses untuk bahasa Indonesia
    preprocessed = text
      .replace(/(\b[A-Z][a-z]*\.)(\s*[A-Z][a-z]*\.)+/g, match => match.replace(/\./g, '@DOT@')) // Singkatan
      // [LUMERA] Titik DIGANTI penanda (lihat catatan versi Inggris).
      .replace(/([A-Za-z])\.(\d)/g, '$1@DOT@$2') // Gambar atau halaman
      .replace(/(\b[A-Za-z])\.(\s+[a-z])/g, '$1@DOT@$2') // Singkatan lain
      .replace(/(\bdrs?)\.(\s+[A-Z])/g, '$1@DOT@$2') // dr. atau drs.
      .replace(/(\bbpk?)\.(\s+[A-Z])/g, '$1@DOT@$2'); // bp. atau bpk.
      
    // Split berdasarkan tanda baca akhir kalimat untuk bahasa Indonesia
    // Bahasa Indonesia mungkin menggunakan huruf kecil setelah titik
    sentences = preprocessed.split(/(?<=[.!?](?:<\/[a-z]+>)*)\s+/);
  }
  
  // Pemrosesan pasca-split: pulihkan singkatan dan perbaiki kalimat
  sentences = sentences
    .map(s => s.replace(/@DOT@/g, '.').trim())
    .filter(s => stripHighlightTags(s).length > 10); // Filter kalimat terlalu pendek
  
  return sentences;
}

// Ekstrak konsep utama dari teks berdasarkan bahasa
function extractMainConcepts(text, language) {
  if (!text) return [];
  
  // Bersihkan dan lowercase
  const cleaned = text.toLowerCase()
    .replace(/[^\w\s]/g, ' ') // Ganti tanda baca dengan spasi
    .replace(/\s+/g, ' ')     // Normalisasi spasi
    .trim();
  
  // Pilih stopwords berdasarkan bahasa
  let stopWords = [];
  
  if (language === 'en') {
    // Stopwords bahasa Inggris
    stopWords = [
      'the', 'a', 'an', 'and', 'or', 'but', 'is', 'are', 'was', 'were', 'be', 'been',
      'being', 'in', 'on', 'at', 'to', 'for', 'with', 'by', 'about', 'against', 'between',
      'into', 'through', 'during', 'before', 'after', 'above', 'below', 'from', 'up',
      'down', 'of', 'off', 'over', 'under', 'again', 'further', 'then', 'once', 'here',
      'there', 'when', 'where', 'why', 'how', 'all', 'any', 'both', 'each', 'few', 'more',
      'most', 'other', 'some', 'such', 'no', 'nor', 'not', 'only', 'own', 'same', 'so',
      'than', 'too', 'very', 's', 't', 'can', 'will', 'just', 'don', 'should', 'now', 'i',
      'me', 'my', 'myself', 'we', 'our', 'ours', 'ourselves', 'you', 'your', 'yours',
      'yourself', 'yourselves', 'he', 'him', 'his', 'himself', 'she', 'her', 'hers',
      'herself', 'it', 'its', 'itself', 'they', 'them', 'their', 'theirs', 'themselves',
      'what', 'which', 'who', 'whom', 'this', 'that', 'these', 'those', 'am', 'have', 'has',
      'had', 'having', 'do', 'does', 'did', 'doing', 'would', 'shall', 'should', 'could',
      'may', 'might', 'must', 'study', 'research', 'paper', 'article'
    ];
  } else {
    // Stopwords bahasa Indonesia
    stopWords = [
      'yang', 'di', 'dan', 'itu', 'dengan', 'untuk', 'pada', 'adalah', 'ini', 'dari', 'dalam',
      'akan', 'tidak', 'mereka', 'ke', 'kepada', 'telah', 'tersebut', 'oleh', 'atau', 'sebagai',
      'dapat', 'bisa', 'saya', 'kamu', 'kita', 'kami', 'dia', 'nya', 'anda', 'mereka', 'menjadi',
      'tentang', 'bahwa', 'secara', 'juga', 'ada', 'tanpa', 'para', 'tetapi', 'seperti', 'jika',
      'ketika', 'maka', 'karena', 'belum', 'sudah', 'saat', 'waktu', 'lebih', 'sebuah', 'hingga',
      'penelitian', 'studi', 'jurnal', 'artikel', 'makalah'
    ];
  }
  
  // Ekstrak kata-kata, filter stopwords dan kata pendek
  const words = cleaned.split(' ')
    .filter(word => word.length > 2 && !stopWords.includes(word));
  
  // Hitung frekuensi kata
  const wordFreq = {};
  words.forEach(word => {
    wordFreq[word] = (wordFreq[word] || 0) + 1;
  });
  
  // Ambil kata-kata dengan frekuensi tertinggi (max 5 kata)
  return Object.entries(wordFreq)
    .sort((a, b) => b[1] - a[1])
    .slice(0, 5)
    .map(entry => entry[0]);
}

// Memberi skor pada kalimat berdasarkan beberapa kriteria dengan mempertimbangkan bahasa
function scoreSentence(sentence, titleConcepts, position, totalSentences, language) {
  if (!sentence) return 0;
  
  const words = sentence.toLowerCase().split(/\s+/);
  let score = 0;
  
  // 1. Skor posisi: kalimat di awal dan akhir biasanya lebih penting
  if (position === 0 || position === totalSentences - 1) {
    score += 3; // Kalimat pertama dan terakhir
  } else if (position <= Math.floor(totalSentences * 0.2)) {
    score += 2; // 20% kalimat awal
  } else if (position >= Math.floor(totalSentences * 0.8)) {
    score += 1; // 20% kalimat akhir
  }
  
  // 2. Skor panjang: kalimat terlalu pendek atau terlalu panjang kurang ideal
  const length = words.length;
  if (length >= 10 && length <= 25) {
    score += 2; // Panjang ideal
  } else if (length < 10 && length >= 5) {
    score += 1; // Agak pendek tapi masih ok
  } else if (length > 25 && length <= 40) {
    score -= 1; // Agak panjang
  } else if (length > 40) {
    score -= 2; // Terlalu panjang
  }
  
  // 3. Skor kata kunci: berisi kata-kata penting dari judul
  for (const concept of titleConcepts) {
    if (sentence.toLowerCase().includes(concept)) {
      score += 2; // Berisi konsep dari judul
    }
  }
  
  // 4. Skor indikator konten penting berdasarkan bahasa
  let importantPatterns = [];
  
  if (language === 'en') {
    // Pola untuk bahasa Inggris
    importantPatterns = [
      /\b(result|found|show|reveal|conclude|significant|important)\w*\b/i, // Hasil penting
      /\b(aim|goal|purpose|objective)\w*\b/i,                              // Tujuan
      /\b(\d+\s*%|\d+\.\d+)\b/,                                            // Statistik/angka
      /\b(increase|decrease|higher|lower|better|worse|more|less)\b/i,     // Perbandingan
      /\b(first|novel|new|unique|innovative)\b/i                          // Kebaruan
    ];
  } else {
    // Pola untuk bahasa Indonesia
    importantPatterns = [
      /\b(hasil|menunjukkan|ditemukan|disimpulkan|signifikan|penting)\w*\b/i, // Hasil penting
      /\b(tujuan|bertujuan|dimaksudkan|diharapkan)\w*\b/i,                    // Tujuan
      /\b(\d+\s*%|\d+\,\d+)\b/,                                               // Statistik/angka
      /\b(meningkat|menurun|lebih tinggi|lebih rendah|lebih baik|lebih buruk)\b/i, // Perbandingan
      /\b(pertama|baru|unik|inovatif)\b/i                                     // Kebaruan
    ];
  }
  
  for (const pattern of importantPatterns) {
    if (pattern.test(sentence)) {
      score += 1;
    }
  }
  
  return score;
}

// [LUMERA] Frasa pembuka yang dibuang agar pointer ringkas & padat.
// Hanya frasa "pembingkai" (pengantar temuan/kesimpulan) -- isi kalimat
// tidak diubah.
const HIGHLIGHT_LEAD_PHRASES = {
  en: [
    /^(?:the\s+)?(?:results?|findings?|data|analysis|analyses)\s+(?:of\s+(?:this|the\s+present|the|our)\s+(?:study|research|experiment|work)\s+)?(?:showed|show|shows|indicated|indicate|indicates|revealed|reveal|reveals|demonstrated|demonstrate|demonstrates|suggested|suggest|suggests|confirmed|confirm|confirms)\s+that\s+/i,
    /^(?:this|the\s+present|our)\s+(?:study|research|experiment|work)\s+(?:showed|shows|found|finds|revealed|reveals|demonstrated|demonstrates|indicated|indicates|confirmed|confirms|concluded|concludes)\s+that\s+/i,
    /^(?:these|our|the)\s+(?:results?|findings?)\s+(?:suggest|suggests|indicate|indicates|imply|implies|confirm|confirms|show|shows)\s+that\s+/i,
    /^(?:it\s+(?:was|is)\s+(?:found|concluded|observed|shown|revealed)\s+that)\s+/i,
    /^(?:in\s+conclusion|to\s+conclude|overall|therefore|thus|hence|consequently|furthermore|moreover|in\s+addition|additionally),?\s+/i,
    /^(?:based\s+on\s+(?:the|these|our)\s+(?:results?|findings?)),?\s+/i
  ],
  id: [
    /^hasil\s+(?:dari\s+)?(?:penelitian|studi|kajian|analisis|pengamatan|uji)?\s*(?:ini\s+)?(?:menunjukkan|memperlihatkan|mengindikasikan|membuktikan|menyatakan)\s+bahwa\s+/i,
    /^(?:penelitian|studi|kajian)\s+ini\s+(?:menunjukkan|menemukan|membuktikan|menyimpulkan|mengungkapkan)\s+bahwa\s+/i,
    /^(?:temuan|hasil)\s+ini\s+(?:menunjukkan|mengindikasikan|membuktikan)\s+bahwa\s+/i,
    /^(?:dapat\s+disimpulkan|disimpulkan|diketahui|ditemukan)\s+bahwa\s+/i,
    /^(?:berdasarkan\s+hasil\s+(?:penelitian|analisis|pengamatan)(?:\s+ini)?),?\s+(?:diketahui\s+bahwa\s+|dapat\s+disimpulkan\s+bahwa\s+)?/i,
    /^(?:oleh\s+karena\s+itu|dengan\s+demikian|sehingga|selain\s+itu|kesimpulannya|secara\s+keseluruhan),?\s+/i
  ]
};

function condenseHighlight(text, language) {
  const patterns = HIGHLIGHT_LEAD_PHRASES[language] || [];
  let result = text;
  // Ulangi agar frasa bertumpuk ikut terbuang ("Therefore, the results
  // showed that ..."). Batasi 3 putaran.
  for (let round = 0; round < 3; round++) {
    const before = result;
    for (const pattern of patterns) result = result.replace(pattern, '');
    if (result === before) break;
  }
  // Jangan sampai kalimat tinggal terlalu pendek; kembalikan aslinya.
  if (stripHighlightTags(result).split(/\s+/).length < 4) return text;
  // Kapitalkan huruf pertama yang terlihat (abaikan tag pembuka, mis. <i>).
  return result.replace(/^((?:<[^>]+>)*)([a-z])/, (m, tags, ch) => tags + ch.toUpperCase());
}

// Buat highlight yang bermakna dari kalimat berdasarkan bahasa
function createHighlight(sentence, concepts, language) {
  if (!sentence) return '';
  
  // Bersihkan kalimat
  let highlight = sentence.trim();
  
  if (language === 'en') {
    // Hapus label bagian dalam bahasa Inggris
    highlight = highlight.replace(/^(introduction|methods|results|conclusions|discussion):\s*/i, '');
  } else {
    // Hapus label bagian dalam bahasa Indonesia
    highlight = highlight.replace(/^(pendahuluan|metode|hasil|kesimpulan|pembahasan):\s*/i, '');
  }

  // [LUMERA] Padatkan: buang frasa pembuka yang tidak membawa isi
  // ("The results showed that ...", "Hasil penelitian menunjukkan bahwa
  // ...") sehingga pointer langsung menyatakan temuannya.
  highlight = condenseHighlight(highlight, language);
  
  // Normalisasi spasi
  highlight = highlight.replace(/\s+/g, ' ');
  
  // Potong kalimat jika terlalu panjang
  const words = highlight.split(/\s+/);
  if (words.length > 40) {
    // Cari titik potong yang baik
    let cutPoint = 30; // Default: 30 kata pertama
    
    // Cari titik potong berdasarkan frasa kunci sesuai bahasa
    if (language === 'en') {
      // Frasa kunci bahasa Inggris
      for (let i = 15; i < Math.min(40, words.length); i++) {
        const phrase = words.slice(i-2, i+1).join(' ').toLowerCase();
        if (phrase.match(/\b(however|therefore|thus|in conclusion|as a result|furthermore|in addition)\b/)) {
          cutPoint = i-2;
          break;
        }
      }
    } else {
      // Frasa kunci bahasa Indonesia
      for (let i = 15; i < Math.min(40, words.length); i++) {
        const phrase = words.slice(i-2, i+1).join(' ').toLowerCase();
        if (phrase.match(/\b(namun|tetapi|oleh karena itu|dengan demikian|sebagai kesimpulan|akibatnya|selain itu)\b/)) {
          cutPoint = i-2;
          break;
        }
      }
    }
    
    // Potong di titik yang ditentukan
    highlight = words.slice(0, cutPoint).join(' ');
    
    // Pastikan tidak berakhir dengan kata penghubung
    const lastWord = highlight.split(/\s+/).pop().toLowerCase();
    
    // Kata penghubung berdasarkan bahasa
    let connectors = [];
    
    if (language === 'en') {
      connectors = ['and', 'or', 'but', 'that', 'which', 'when', 'where', 'while', 'because', 
                    'as', 'if', 'for', 'to', 'with', 'by', 'from', 'of', 'in', 'on', 'at'];
    } else {
      connectors = ['dan', 'atau', 'tetapi', 'yang', 'ketika', 'dimana', 'sementara', 'karena',
                   'sebagai', 'jika', 'untuk', 'ke', 'dengan', 'oleh', 'dari', 'di', 'pada'];
    }
    
    if (connectors.includes(lastWord)) {
      highlight = highlight.substring(0, highlight.lastIndexOf(' '));
    }
    
    // Tambahkan tanda titik jika belum ada
    if (!highlight.match(/[.!?](<\/[a-z]+>)*$/)) {
      highlight += '.';
    }
  }
  
  return highlight;
}

// Membuat highlight lebih singkat dengan fokus pada bagian penting
function shortenHighlight(text, language) {
  if (!text) return '';
  
  const maxLength = 200; // Maksimal 200 karakter
  
  // [LUMERA] Panjang dihitung dari teks yang TERLIHAT (tanpa tag).
  const visibleLength = t => stripHighlightTags(t).length;

  // Jika sudah cukup pendek, gunakan apa adanya
  if (visibleLength(text) <= maxLength) return text;
  
  // Potong berdasarkan kalimat
  // [LUMERA] Lindungi singkatan ("sp.", "et al.", "L.") agar tidak
  // dianggap akhir kalimat -- sebelumnya judul "... of <i>Pseudomonas</i>
  // sp. and molds ..." terpotong menjadi "... of Pseudomonas sp."
  // Titik singkatan diganti sementara dengan U+2024 (panjang sama, 1
  // karakter) agar seluruh logika pemotongan di bawah tidak melihatnya
  // sebagai akhir kalimat; dikembalikan menjadi titik di akhir fungsi.
  const ABBR_DOT = '\u2024';
  const protectedText = text
    .replace(HIGHLIGHT_ABBREVIATIONS, '$1' + ABBR_DOT)
    .replace(/(\b[A-Za-z])\.(\s+[a-z])/g, '$1' + ABBR_DOT + '$2');
  const sentences = protectedText.split(/(?<=[.!?](?:<\/[a-z]+>)*)\s+/);
  let shortened = sentences[0];
  
  // Tambahkan kalimat berikutnya jika masih dalam batas
  for (let i = 1; i < sentences.length; i++) {
    if (visibleLength(shortened + ' ' + sentences[i]) <= maxLength) {
      shortened += ' ' + sentences[i];
    } else {
      break;
    }
  }
  
  // Jika masih terlalu panjang, potong dengan cerdas
  if (visibleLength(shortened) > maxLength) {
    // Cari posisi terakhir dari penanda "., !, ?"
    const lastPunctuation = Math.max(
      shortened.lastIndexOf('. ', maxLength),
      shortened.lastIndexOf('! ', maxLength),
      shortened.lastIndexOf('? ', maxLength)
    );
    
    if (lastPunctuation > maxLength / 2) {
      // Potong di tanda baca terakhir yang masih dalam batas
      shortened = shortened.substring(0, lastPunctuation + 1);
    } else {
      // Jika tidak ada tanda baca yang cocok, potong di spasi terakhir
      const lastSpace = shortened.lastIndexOf(' ', maxLength - 3);
      if (lastSpace > maxLength / 2) {
        shortened = shortened.substring(0, lastSpace) + '...';
      } else {
        // Jika tidak ditemukan titik potong yang baik, potong di batas maksimal
        shortened = shortened.substring(0, maxLength - 3) + '...';
      }
    }
  }
  
  return shortened.replace(/\u2024/g, '.');
}

// Fungsi untuk mendapatkan judul dan abstrak dari halaman artikel
function getArticleComponents() {
  try {
    // Komponen artikel
    const components = {
      title: "",
      abstract: ""
    };
    
    // Coba temukan judul artikel
    const titleSelectors = [
      '#screen-reader-main-title .title-text',
      '.title-text',
      'meta[name="citation_title"]',
      '#screen-reader-main-title',
      'h1.article-title',
      'h1.title',
      'h1.page-title',
      'h1:first-of-type',
      '.article-title',
      '#article-title',
      'meta[name="citation_title"]',
      'meta[property="og:title"]'
    ];
    
    for (const selector of titleSelectors) {
      const titleElement = document.querySelector(selector);
      if (titleElement) {
        if (titleElement.tagName === 'META') {
          components.title = titleElement.content || '';
        } else {
          const clone = titleElement.cloneNode(true);
          clone.querySelectorAll('.article-dochead').forEach(el => el.remove());
          components.title = clone.innerHTML || '';
        }
        break;
      }
    }
    
    // Coba temukan abstrak artikel
    const abstractSelectors = [
      '#ab005[lang="en"] p#sp0005',
      '#ab005[lang="id"] p#sp0005',
      '.abstract',
      '#abstract',
      'section.abstract p',
      'div.abstract-content',
      '#abstract-content',
      'meta[name="description"]',
      'meta[name="citation_abstract"]'
    ];
    
    for (const selector of abstractSelectors) {
      const abstractElement = document.querySelector(selector);
      if (abstractElement) {
        components.abstract = (abstractElement.tagName === 'META' ? abstractElement.content : abstractElement.innerHTML) || '';
        break;
      }
    }
    
    return components;
  } catch (error) {
    console.error('[Wizdam Highlight]: Error mendapatkan komponen artikel:', error);
    return { title: "", abstract: "" };
  }
}

// Fungsi utama untuk menampilkan highlight di halaman
function displayArticleHighlights() {
  try {
    // Dapatkan judul dan abstrak artikel
    const { title, abstract } = getArticleComponents();
    
    if (!abstract) {
      console.error('[Wizdam Highlight]: Abstrak tidak ditemukan.');
      return;
    }
    
    // Deteksi bahasa abstrak
    const language = detectLanguage(stripHighlightTags(normalizeHighlightHtml(abstract)));
    
    // Hanya hasilkan highlight untuk bahasa yang didukung (Inggris dan Indonesia)
    if (language !== 'en' && language !== 'id') {
      console.log(`[Wizdam Highlight]: Bahasa (${language}) tidak didukung. Highlight tidak akan ditampilkan.`);
      return;
    }
    
    // Hasilkan highlight
    const highlights = generateArticleHighlights(title, abstract);
    
    // Jika tidak ada highlight yang dihasilkan, keluar
    if (highlights.length === 0) {
      console.log('[Wizdam Highlight]: Tidak ada highlight yang dihasilkan.');
      return;
    }
    
    // Cari elemen container untuk highlight
    const containerElement = document.getElementById('sp1310') || 
                           document.querySelector('.highlights-container') ||
                           document.querySelector('.article-highlights');
                           
    if (!containerElement) {
      console.error('[Wizdam Highlight]: Container untuk highlight tidak ditemukan.');
      return;
    }
    
    // Cari atau buat elemen untuk daftar highlight
    let highlightsElement = containerElement.querySelector('ul.non-list');
    if (!highlightsElement) {
      // Jika elemen tidak ditemukan, buat elemen baru
      highlightsElement = document.createElement('ul');
      highlightsElement.className = 'non-list';
      containerElement.appendChild(highlightsElement);
    }
    
    // Buat HTML untuk highlight
    let html = '';
    
    highlightsElement.innerHTML = '';
    for (let highlight of highlights) {
      const li = document.createElement('li');
      li.className = 'react-xocs-list-item';

      const labelSpan = document.createElement('span');
      labelSpan.className = 'list-label';
      labelSpan.textContent = '• ';

      const contentSpan = document.createElement('span');
      contentSpan.className = 'u-ml-16';

      const p = document.createElement('p');
      renderHighlightHtml(p, highlight);

      contentSpan.appendChild(p);
      li.appendChild(labelSpan);
      li.appendChild(contentSpan);
      highlightsElement.appendChild(li);
    }
    
    // Tampilkan elemen highlight jika sebelumnya tersembunyi
    const highlightSection = document.getElementById('ab810') || 
                           containerElement.closest('.highlights-section');
    if (highlightSection && highlightSection.classList.contains('u-js-hide')) {
      highlightSection.classList.remove('u-js-hide');
    }
    
    // Atur tag kredit jika ada
    const creditElement = document.querySelector('.highlights.u-font-sans');
    if (creditElement) {
      creditElement.textContent = 'Generate by Wizdam AI';
    }
    
    console.log(`[Wizdam Highlight]: Highlight dalam bahasa ${language === 'en' ? 'Inggris' : 'Indonesia'} berhasil ditampilkan:`, highlights);
  } catch (error) {
    console.error('[Wizdam Highlight]: Error dalam menampilkan highlight:', error);
  }
}

// Jalankan fungsi saat DOM selesai dimuat (dengan pengecekan)
document.addEventListener('DOMContentLoaded', function() {
    // Pastikan fungsi displayArticleHighlights ada sebelum dijalankan
    if (typeof displayArticleHighlights === 'function') {
        displayArticleHighlights();
    }
});

// Untuk penggunaan di luar browser (misalnya dengan Node.js)
if (typeof module !== 'undefined') {
  module.exports = {
    generateArticleHighlights,
    detectLanguage,
    createHighlight,
    shortenHighlight,
    getArticleComponents,
    normalizeHighlightHtml,
    stripHighlightTags
  };
}

/**
 * Smart Link References (View PDF, DOI, dan GS)
 * 1. Fungsi untuk mengelola tampilan elemen <p> pada kelas .bibliography-sec.
 * 2. Jika jumlah elemen <p> melebihi 17, elemen-elemen dihapus, menampilkan 
 *    pemberitahuan via tombol view-more yang ada untuk visibilitas elemen.
 * 3. Mengupdate total elemen <p> dielemen .section-title dispan class "count".
 * @author Rochmady and Wizdam Team
 * @version 0.0.7
 */
document.addEventListener('DOMContentLoaded', function () {
    const bibliographySections = document.querySelectorAll('.ref-bibliography');
    let counter = 7;

    const removeExcessItems = (items) => items.map(item => {
        item.parentNode.removeChild(item);
        return item;
    });

    const toggleItemsVisibility = (section, viewMoreButton, notice, items) => {
        const isExpanded = viewMoreButton.classList.contains('view-less');
        if (isExpanded) {
            removeExcessItems(items);
            section.appendChild(notice);
            viewMoreButton.querySelector('.button-alternative-text').textContent = 'View more references';
            viewMoreButton.classList.remove('view-less');
            viewMoreButton.querySelector('svg').style.transform = 'rotate(0deg)';
        } else {
            items.forEach(item => {
                section.insertBefore(item, viewMoreButton);
            });
            section.removeChild(notice);
            viewMoreButton.querySelector('.button-alternative-text').textContent = 'View less references';
            viewMoreButton.classList.add('view-less');
            viewMoreButton.querySelector('svg').style.transform = 'rotate(180deg)';
        }
    };

    const splitParagraphs = (section) => {
        const paragraphs = section.querySelectorAll('p');
        paragraphs.forEach(paragraph => {
            if (paragraph.innerHTML.includes('<br>')) {
                const splitContent = paragraph.innerHTML.split('<br>');
                splitContent.forEach((content, index) => {
                    if (index === 0) {
                        paragraph.innerHTML = content.trim();
                    } else {
                        const newParagraph = document.createElement('p');
                        newParagraph.innerHTML = content.trim();
                        paragraph.parentNode.insertBefore(newParagraph, paragraph.nextSibling);
                    }
                });
            }
        });
    };

    bibliographySections.forEach(section => {
        splitParagraphs(section);
        let items = Array.from(section.querySelectorAll('p')).filter(item => item.textContent.trim() !== "");
        items.forEach(item => {
            if (!item.hasAttribute('id') && !item.hasAttribute('class')) {
                item.setAttribute('id', `ref-sangia${String(counter).padStart(3, '0')}`);
                item.setAttribute('class', 'reference');
                counter++;
            }
        });

        const totalItems = items.length;
        const sectionTitle = section.closest('.bibliography').querySelector('.section-title .count');
        if (sectionTitle) sectionTitle.textContent = `(${totalItems})`;

        const viewMoreButton = section.querySelector('.view-more');
        const notice = section.querySelector('.notice');

        if (totalItems > 17) {
            const removedItems = removeExcessItems(items.slice(17));
            section.appendChild(notice);
            section.appendChild(viewMoreButton);
            viewMoreButton.addEventListener('click', () => toggleItemsVisibility(section, viewMoreButton, notice, removedItems));
        } else {
            section.removeChild(notice);
            section.removeChild(viewMoreButton);
        }
    });
});

$(document).ready(function() {
    const toggleLoading = show => {
        const loadingSvg = `<div class="loading-indicator"><svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg" fill="#000">
            <circle cx="50" cy="50" r="35" stroke-width="10" stroke="#000" fill="none"></circle>
            <circle cx="50" cy="50" r="25" stroke-width="10" stroke="#000" fill="none">
                <animate attributeName="r" from="25" to="35" dur="1s" repeatCount="indefinite" />
                <animate attributeName="opacity" from="1" to="0" dur="1s" repeatCount="indefinite" />
            </circle>
            <circle cx="50" cy="50" r="15" stroke-width="8" stroke="#585858" fill="none">
                <animate attributeName="r" from="15" to="25" dur="0.8s" repeatCount="indefinite" />
                <animate attributeName="opacity" from="1" to="0" dur="0.8s" repeatCount="indefinite" />
            </circle></svg></div>`;
        show ? $('body').append(loadingSvg) : $('.loading-indicator').remove();
    };

    const extractTitle = content => {
        const yearPattern = /\b\d{4}[a-z]?\b/;
        const yearMatch = content.match(yearPattern);
        if (yearMatch) {
            const yearIndex = content.indexOf(yearMatch[0]);
            const titleStart = content.indexOf('. ', yearIndex) + 2;
            let titleEnd = content.indexOf('. ', titleStart);
            if (titleEnd === -1) titleEnd = content.length;
            const rawTitle = content.substring(titleStart, titleEnd).trim();
            return $('<div>').html(rawTitle).text().trim();
        }
        return '';
    };

    const isElementEmpty = element => $(element).text().trim().length === 0;

    const addLinkWithLoading = (referenceLinks, href, text, svgIcon) => {
        const loadingSvg = `<svg class="icon" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid" viewBox="0 0 100 100" width="20" height="20" fill="#585858">
            <circle cx="50" cy="50" r="25" stroke-width="10" stroke="#000" fill="none">
                <animate attributeName="r" from="25" to="35" dur="1s" repeatCount="indefinite" />
                <animate attributeName="opacity" from="1" to="0" dur="1s" repeatCount="indefinite" />
            </circle>
            <circle cx="50" cy="50" r="15" stroke-width="8" stroke="#585858" fill="none">
                <animate attributeName="r" from="15" to="25" dur="0.8s" repeatCount="indefinite" />
                <animate attributeName="opacity" from="1" to="0" dur="0.8s" repeatCount="indefinite" />
            </circle></svg>`;
        let link = $(text === 'View PDF'
            ? `<a class="anchor link anchor-primary" href="${href}" target="_blank" aria-label="${text}">
                <span class="anchor-text-container">${svgIcon}<span class="anchor-text view-pdf">${text}</span></span></a>`
            : `<a class="anchor link anchor-primary" href="${href}" target="_blank" aria-label="${text}">
                <span class="anchor-text-container"><span class="anchor-text">${text}</span>${svgIcon}</span></a>`
        );
        referenceLinks.append(link);
        link.prepend(loadingSvg);
        setTimeout(() => link.find('svg').first().remove(), 2000);
    };

    const addCrossrefLinks = (item, referenceLinks) => {
        const pdfLink = item.link && item.link.length > 0 ? item.link.find(link => link['content-type'] === 'application/pdf').URL : null;
        const articleLink = item.URL;
        const publisherLink = item.resource.primary ? item.resource.primary.url : null;

        if (pdfLink) addLinkWithLoading(referenceLinks, pdfLink, 'View PDF', '<svg focusable="false" viewBox="0 0 32 32" class="icon pdf-icon" part="icon"><path d="M7 .362h17.875l6.763 6.1V31.64H6.948V16z" stroke="#000" stroke-width=".703" fill="#fff"></path><path d="M.167 2.592H22.39V9.72H.166z" stroke="#aaa" stroke-width=".315" fill="#da0000"></path><path fill="#fff9f9" d="M5.97 3.638h1.62c1.053 0 1.483.677 1.488 1.564.008.96-.6 1.564-1.492 1.564h-.644v1.66h-.977V3.64m.977.897v1.34h.542c.27 0 .596-.068.596"></path><path d="M19.462 13.46c.348 4.274-6.59 16.72-8.508 15.792-1.82-.85 1.53-3.317 2.92-4.366-2.864.894-5.394 3.252-3.837 3.93 2.113.895 7.048-9.25 9.41-15.394zM14.32 24.874c4.767-1.526 14.735-2.974 15.152-1.407.824-3.157-13.72-.37-15.153 1.407zm5.28-5.043c2.31 3.237 9.816 7.498 9.788 3.82-.306 2.046-6.66-1.097-8.925-4.164-4.087-5.534-2.39-8.772-1.682-8.732.917.047 1.074 1.307.67 2.442-.173-1.406-.58-2.44-1.224-2.415-1.835.067-1.905 4.46 1.37 9.065z" fill="#f91d0a"></path></svg>');
        if (articleLink) addLinkWithLoading(referenceLinks, articleLink, 'View Article', '<svg focusable="false" viewBox="0 0 8 8" height="20" aria-label="Opens in new window" class="icon icon-arrow-up-right-tiny arrow-external-link"><path d="M1.12949 2.1072V1H7V6.85795H5.89111V2.90281L0.784057 8L0 7.21635L5.11902 2.1072H1.12949Z"></path></svg>');
        if (publisherLink) addLinkWithLoading(referenceLinks, publisherLink, 'View at Publisher', '<svg focusable="false" viewBox="0 0 8 8" height="20" aria-label="Opens in new window" class="icon icon-arrow-up-right-tiny arrow-external-link"><path d="M1.12949 2.1072V1H7V6.85795H5.89111V2.90281L0.784057 8L0 7.21635L5.11902 2.1072H1.12949Z"></path></svg>');
    };

    const disableActiveLinks = element => $(element).find('a').each(function() {
        const text = $(this).text();
        $(this).replaceWith(document.createTextNode(text));
    });

    const processVisibleReferences = () => {
        $('.reference').each(function() {
            const referenceElement = $(this);
            if (isElementEmpty(referenceElement) || referenceElement.find('.ReferenceLinks').length > 0) return;

            disableActiveLinks(referenceElement);
            const content = referenceElement.html();
            const journalName = $('meta[property="journal_name"]').attr('content');
            const referenceLinks = $('<div class="ReferenceLinks text-s"></div>');
            referenceElement.append(referenceLinks);

            // Ganti atau tambah nama jurnal sesuai kebutuhan
            const journalNames = [
                "Jurnal Akuatiklestari",
                "Agrikan: Jurnal Agribisnis Perikanan",
                "Jurnal Ilmu dan Teknologi Kelautan Tropis"
            ];

            const promises = [];
            const title = extractTitle(content);

            const cacheKey = `crossref_${title}`;
            const cachedData = localStorage.getItem(cacheKey);

            const handleCrossrefResponse = (item) => {
                localStorage.setItem(cacheKey, JSON.stringify(item));
                addCrossrefLinks(item, referenceLinks);
            };

            if (cachedData) {
                const item = JSON.parse(cachedData);
                addCrossrefLinks(item, referenceLinks);
            } else {
                if (content.includes(journalName)) {
                    promises.push($.ajax({
                        url: "https://api.crossref.org/works?query.bibliographic=" + encodeURIComponent(title),
                        success: response => {
                            if (response.message.items.length > 0) handleCrossrefResponse(response.message.items[0]);
                        },
                        error: () => console.error('[Wizdam API]: Failed to fetch data from Crossref.')
                    }));
                }

                journalNames.forEach(journal => {
                    if (content.includes(journal)) {
                        promises.push($.ajax({
                            url: "https://api.crossref.org/works?query.bibliographic=" + encodeURIComponent(title),
                            success: response => {
                                if (response.message.items.length > 0) handleCrossrefResponse(response.message.items[0]);
                            },
                            error: () => console.error('[Wizdam API]: Failed to fetch data from Crossref.')
                        }));
                    }
                });
            }

            const httpMatches = content.match(/https?:\/\/[^\s]+|www\.[^\s]+/g);
            if (httpMatches) {
                httpMatches.forEach(httpUrl => {
                    let isDoiHost = false;
                    try {
                        const parsedUrl = new URL(/^https?:\/\//i.test(httpUrl) ? httpUrl : 'https://' + httpUrl);
                        const host = parsedUrl.hostname.toLowerCase();
                        isDoiHost = host === 'doi.org' || host.endsWith('.doi.org');
                    } catch (e) {
                        isDoiHost = false;
                    }
                    if (!isDoiHost) addLinkWithLoading(referenceLinks, httpUrl, 'View Source', '<svg focusable="false" viewBox="0 0 8 8" height="20" aria-label="Opens in new window" class="icon icon-arrow-up-right-tiny arrow-external-link"><path d="M1.12949 2.1072V1H7V6.85795H5.89111V2.90281L0.784057 8L0 7.21635L5.11902 2.1072H1.12949Z"></path></svg>');
                });
            }

            const doiMatch = content.match(/(?:doi:\s*|DOI:\s*|https:\/\/doi\.org\/|http:\/\/dx\.doi\.org\/)(\S+)/i);
            if (doiMatch) {
                let doiUrl = doiMatch[1].replace(/\.$/, '');
                if (doiUrl.startsWith('10.')) doiUrl = 'https://doi.org/' + doiUrl;
                addLinkWithLoading(referenceLinks, doiUrl, 'Crossref', '<svg focusable="false" viewBox="0 0 8 8" height="20" aria-label="Opens in new window" class="icon icon-arrow-up-right-tiny arrow-external-link"><path d="M1.12949 2.1072V1H7V6.85795H5.89111V2.90281L0.784057 8L0 7.21635L5.11902 2.1072H1.12949Z"></path></svg>');
            }

            const titleForGoogleScholar = extractTitle(content);
            if (titleForGoogleScholar) addLinkWithLoading(referenceLinks, 'https://scholar.google.com/scholar_lookup?title=' + encodeURIComponent(titleForGoogleScholar), 'Google Scholar', '<svg focusable="false" viewBox="0 0 8 8" height="20" aria-label="Opens in new window" class="icon icon-arrow-up-right-tiny arrow-external-link"><path d="M1.12949 2.1072V1H7V6.85795H5.89111V2.90281L0.784057 8L0 7.21635L5.11902 2.1072H1.12949Z"></path></svg>');

            Promise.all(promises).then(() => {
                const links = referenceLinks.children('a');
                links.sort((a, b) => ['View PDF', 'View at Publisher', 'View Article', 'View Source', 'Crossref', 'Google Scholar'].indexOf($(a).text().trim()) - ['View PDF', 'View at Publisher', 'View Article', 'View Source', 'Crossref', 'Google Scholar'].indexOf($(b).text().trim()));
                referenceLinks.append(links);
            }).catch(() => console.error('An error occurred while processing references.'));
        });
    };

    const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                toggleLoading(true);
                processVisibleReferences();
                toggleLoading(false);
                observer.unobserve(entry.target);
            }
        });
    });

    $('.reference').each(function() {
        observer.observe(this);
    });

    $('.view-more').on('click', function() {
        toggleLoading(true);
        setTimeout(() => {
            processVisibleReferences();
            toggleLoading(false);
        }, 500);
    });
});

/** Copyright: @author Rochmady, Khayra, and Rakha */