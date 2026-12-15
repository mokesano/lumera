<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/lib/nlp/WizdamNLP.inc.php
 *
 * Copyright (c) 2025 Wizdam Fork Team
 * Distributed under the GNU GPL v2.
 *
 * @class WizdamNLP
 * @ingroup wizdam_lib_nlp
 *
 * @brief Provides lightweight, multi-locale NLP capabilities for the Wizdam Chatbot.
 *
 * This version loads a base (locale-agnostic) file plus an optional
 * per-locale overlay, caches per locale, and never throws for a
 * missing/empty file.
 */

// Imports PKP untuk string utility
if (!class_exists('PKPString')) {
    import('lib.pkp.classes.core.PKPString');
}

class WizdamNLP {

    /** @var string Default locale (2-letter) used when none can be resolved. */
    private const DEFAULT_LOCALE = 'id';

    /** @var array<string,array> Cache stop words per locale code, e.g. ['id' => [...], 'en' => [...]]. */
    private static $_stopWordsCache = [];

    /** @var array<string,array> Cache intent keywords per locale code. */
    private static $_intentKeywordsCache = [];

    // --- UTILITIES DASAR ---

    private static function _splitSentences(string $text): array {
        $sentences = preg_split('/(?<=[.?!])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        return array_map('trim', $sentences ?: []);
    }

    private static function _tokenize(string $text): array {
        $text = function_exists('mb_strtolower') ? mb_strtolower($text) : strtolower($text);
        // [LUMERA] Unicode: huruf non-ASCII (é, ü, dst.) tidak lagi dibuang.
        $parts = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        return array_values($parts ?: []);
    }

    /**
     * Normalisasi kode locale Apps (mis. 'id_ID', 'en_US') menjadi kode
     * pendek 2 huruf yang dipakai sebagai nama file (mis. 'id', 'en').
     * @param string|null $locale
     * @return string
     */
    private static function _normalizeLocale(?string $locale): string {
        if ($locale === null || $locale === '') {
            // Coba ambil locale aktif aplikasi jika tersedia.
            $locale = class_exists('AppLocale') ? (string) AppLocale::getLocale() : self::DEFAULT_LOCALE;
        }
        $short = strtolower(substr($locale, 0, 2));
        return $short !== '' ? $short : self::DEFAULT_LOCALE;
    }

    // --- MANAJEMEN DATA KONFIGURASI (STOPWORDS & INTENT) ---

    /**
     * Parse satu file stopword (format [INTENT]/[LANG] + kata biasa).
     * @param string $filePath
     * @return array{0: array, 1: array} [stopWords, intentKeywords]
     */
    private static function _parseStopWordFile(string $filePath): array {
        $stopWords = [];
        $intentKeywords = [];

        if ($filePath === '' || !is_readable($filePath)) {
            return [$stopWords, $intentKeywords];
        }

        $content = @file_get_contents($filePath);
        if ($content === false || trim($content) === '') {
            return [$stopWords, $intentKeywords];
        }

        $lines = array_map('trim', explode("\n", $content));

        foreach ($lines as $line) {
            if ($line === '' || strpos($line, '#') === 0) continue;

            $lineLower = strtolower($line);

            if (strpos($lineLower, '[intent]') === 0) {
                $keyword = trim(str_replace('[intent]', '', $lineLower));
                if ($keyword !== '') {
                    $intentKeywords[] = $keyword;
                    $stopWords[] = $keyword;
                }
            } elseif (strpos($lineLower, '[lang]') === 0) {
                $keyword = trim(str_replace('[lang]', '', $lineLower));
                if ($keyword !== '') {
                    $stopWords[] = $keyword;
                }
            } else {
                $stopWords[] = $lineLower;
            }
        }

        return [$stopWords, $intentKeywords];
    }

    /**
     * Memuat daftar stop words untuk locale tertentu.
     * Menggabungkan file dasar (stopwords.txt, berlaku untuk semua locale -
     * berisi terutama marker [INTENT] umum) dengan file overlay khusus
     * locale (stopword/{kode}_stopwords.txt), jika ada.
     *
     * Tidak pernah fatal: file yang hilang/kosong hanya menghasilkan
     * kumpulan stopword yang lebih kecil.
     *
     * @param string|null $locale Kode locale OJS penuh atau pendek. Null = locale aktif.
     * @return array Daftar stop words untuk locale tsb.
     */
    private static function _loadStopWords(?string $locale = null): array {
        $code = self::_normalizeLocale($locale);

        if (isset(self::$_stopWordsCache[$code])) {
            return self::$_stopWordsCache[$code];
        }

        $baseDir = dirname(__FILE__);

        // File dasar (global, dipakai lintas locale untuk marker umum).
        [$baseWords, $baseIntents] = self::_parseStopWordFile($baseDir . DIRECTORY_SEPARATOR . 'stopwords.txt');

        // Overlay khusus locale.
        $localeFile = $baseDir . DIRECTORY_SEPARATOR . 'stopword' . DIRECTORY_SEPARATOR . $code . '_stopwords.txt';
        [$localeWords, $localeIntents] = self::_parseStopWordFile($localeFile);

        // Fallback: jika overlay locale kosong/tidak ada dan locale != default,
        // coba locale default supaya chatbot tetap punya stopword dasar.
        if (empty($localeWords) && $code !== self::DEFAULT_LOCALE) {
            $fallbackFile = $baseDir . DIRECTORY_SEPARATOR . 'stopword' . DIRECTORY_SEPARATOR . self::DEFAULT_LOCALE . '_stopwords.txt';
            [$localeWords, $localeIntents] = self::_parseStopWordFile($fallbackFile);
        }

        $stopWords = array_values(array_unique(array_merge($baseWords, $localeWords)));
        $intentKeywords = array_values(array_unique(array_merge($baseIntents, $localeIntents)));

        self::$_stopWordsCache[$code] = $stopWords;
        self::$_intentKeywordsCache[$code] = $intentKeywords;

        return $stopWords;
    }

    /**
     * Mendapatkan daftar kata kunci yang MENGINDIKASIKAN intensi CONTEXT AWARE.
     * @param string|null $locale
     * @return array
     */
    public static function getIntentKeywords(?string $locale = null): array {
        $code = self::_normalizeLocale($locale);
        if (!isset(self::$_intentKeywordsCache[$code])) {
            self::_loadStopWords($code);
        }
        return self::$_intentKeywordsCache[$code] ?? [];
    }

    /**
     * Filter query pengguna untuk mendapatkan kata kunci inti.
     * @param string $query
     * @param bool $removeStopWords
     * @param string|null $locale Kode locale OJS (mis. 'id_ID'). Null = locale aktif.
     */
    public static function filterKeywords(string $query, bool $removeStopWords = true, ?string $locale = null): string {
        $keywordsRaw = trim(function_exists('mb_strtolower') ? mb_strtolower(strip_tags($query)) : strtolower(strip_tags($query)));

        $words = self::_tokenize($keywordsRaw);

        if ($removeStopWords) {
            $stopWords = self::_loadStopWords($locale);
            $keywordsArray = array_diff($words, $stopWords);
        } else {
            $keywordsArray = $words;
        }

        $keywords = trim(implode(' ', $keywordsArray));

        // Logika Fallback
        if (empty($keywords) || strlen($keywords) < 5) {
            $nonStopWords = array_diff($words, self::_loadStopWords($locale));
            if (count($nonStopWords) > 0) {
                usort($nonStopWords, function ($a, $b) { return strlen($b) <=> strlen($a); });
                $keywords = implode(' ', array_slice($nonStopWords, 0, 2));
            }
        }

        return $keywords;
    }

    /**
     * Metode ini mengembalikan tebakan bahasa yang disederhanakan.
     */
    public static function guessLanguageCode(string $query): string {
        // [LUMERA] Didelegasikan ke detectLocale() (berbasis kata penanda utuh).
        return substr(self::detectLocale($query, 'en_US'), 0, 2);
    }

    /**
     * Membuat ringkasan cerdas (extractive summary) dari teks penuh.
     * @param string $text
     * @param int $sentenceCount
     * @param string|null $locale
     */
    public static function summarizeText(string $text, int $sentenceCount = 3, ?string $locale = null): string {
        $sentences = self::_splitSentences($text);
        $cleanSentences = [];
        $scores = [];

        $allKeywords = self::filterKeywords($text, false, $locale);
        $keywordFrequencies = array_count_values(explode(' ', $allKeywords));

        foreach ($sentences as $index => $sentence) {
            $words = self::_tokenize($sentence);
            $score = 0;

            foreach ($words as $word) {
                if (isset($keywordFrequencies[$word])) {
                    $score += $keywordFrequencies[$word];
                }
            }

            if ($index < 2) {
                $score += 1.5 * count($words);
            }

            $scores[$index] = $score;
            $cleanSentences[$index] = $sentence;
        }

        arsort($scores);
        $bestSentenceKeys = array_slice(array_keys($scores), 0, $sentenceCount);
        sort($bestSentenceKeys);

        $summary = '';
        foreach ($bestSentenceKeys as $key) {
            $summary .= $cleanSentences[$key] . ' ';
        }

        return trim($summary);
    }

    // =====================================================================
    // [LUMERA] PIPELINE ANALISIS: deteksi bahasa, sinonim, stemming,
    // koreksi ejaan (fuzzy), dan peringkat BM25. Dipakai bersama oleh
    // basis pengetahuan chatbot, pencarian topik Help, dan ringkasan.
    // =====================================================================

    /** @var array<string,array> Cache peta sinonim per bahasa: frasa => kanonik. */
    private static $_synonymCache = [];

    /**
     * Tebak locale pertanyaan (id_ID/en_US) dari kata penanda utuh.
     * Seri (tidak ada penanda) = $fallbackLocale.
     * @param string $text
     * @param string $fallbackLocale
     * @return string
     */
    public static function detectLocale(string $text, string $fallbackLocale): string {
        static $id = ['yang','apa','apakah','bagaimana','cara','mengapa','kenapa','saya','anda','kamu','ini','itu',
            'dan','untuk','dengan','tidak','bisa','dari','ke','di','lalu','sementara','aplikasi','naskah','jurnal',
            'terkait','tentang','mau','ingin','tolong','gimana','dimana','kapan','siapa','sudah','belum','berapa',
            'bagaimanakah','adalah','pada','akan','saja','juga','atau'];
        static $en = ['the','what','how','why','is','are','do','does','can','you','i','my','this','that','to',
            'of','and','for','with','not','about','where','when','who','please','want','have','journal','article',
            'which','should','could','would','an','a','it','in','on','or'];
        $tokens = array_unique(self::_tokenize(strip_tags($text)));
        $scoreId = count(array_intersect($tokens, $id));
        $scoreEn = count(array_intersect($tokens, $en));
        if ($scoreId > $scoreEn) return 'id_ID';
        if ($scoreEn > $scoreId) return 'en_US';
        return $fallbackLocale;
    }

    /**
     * Analisis teks menjadi daftar term (boleh berulang, untuk frekuensi):
     * huruf kecil -> sinonim frasa -> token -> buang stopword (bentuk asli)
     * -> sinonim kata -> stemming -> koreksi ejaan terhadap $vocab.
     *
     * @param string $text
     * @param string|null $locale
     * @param array $vocab Kosakata dikenal (term => true): dipakai untuk memilih
     *   akar kata yang benar saat stemming dan sebagai kamus koreksi ejaan.
     * @param bool $fuzzy Aktifkan koreksi ejaan untuk kata yang tidak dikenal.
     * @return array
     */
    public static function analyze(string $text, ?string $locale = null, array $vocab = [], bool $fuzzy = false): array {
        $lang = self::_normalizeLocale($locale);
        $text = mb_strtolower(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $synonyms = self::_loadSynonyms($lang);

        // Sinonim berbentuk frasa (mis. "kata sandi" -> "sandi") diganti lebih dulu.
        foreach ($synonyms as $phrase => $canonical) {
            if (strpos($phrase, ' ') !== false && strpos($text, $phrase) !== false) {
                $text = (string) preg_replace(
                    '/(?<![\p{L}\p{N}])' . preg_quote($phrase, '/') . '(?![\p{L}\p{N}])/u',
                    ' ' . $canonical . ' ',
                    $text
                );
            }
        }

        $stopWords = array_flip(self::_loadStopWords($lang));
        $terms = [];
        foreach (self::_tokenize($text) as $token) {
            if (isset($stopWords[$token]) || (mb_strlen($token) < 2 && !ctype_digit($token))) {
                continue;
            }
            if (isset($synonyms[$token])) {
                $terms[] = $synonyms[$token];
                continue;
            }
            $stem = self::stem($token, $lang, $vocab);
            if (isset($synonyms[$stem])) {
                $terms[] = $synonyms[$stem];
                continue;
            }
            if ($fuzzy && !empty($vocab) && !isset($vocab[$stem]) && !isset($vocab[$token])) {
                $corrected = self::_closestTerm($token, $vocab, $synonyms);
                if ($corrected !== null) {
                    $terms[] = $synonyms[$corrected] ?? $corrected;
                    continue;
                }
            }
            $terms[] = $stem;
        }
        return $terms;
    }

    /**
     * Stemming ringan. Jika $roots diberikan, kandidat akar kata yang ada di
     * $roots diutamakan (mis. "mengirim" -> "kirim", bukan "irim").
     * @param string $word kata huruf kecil
     * @param string $lang 'id' atau 'en'
     * @param array $roots term => true
     * @return string
     */
    public static function stem(string $word, string $lang, array $roots = []): string {
        if (mb_strlen($word) <= 3 || isset($roots[$word]) || preg_match('/\d/', $word)) {
            return $word;
        }
        return ($lang === 'id') ? self::_stemId($word, $roots) : self::_stemEn($word, $roots);
    }

    /**
     * Skor BM25 setiap dokumen terhadap term pertanyaan.
     * @param array $queryTerms daftar term pertanyaan (hasil analyze())
     * @param array $docs id => [term => frekuensi berbobot]
     * @param float $k1
     * @param float $b
     * @return array id => skor (hanya dokumen dengan skor > 0), terurut menurun
     */
    public static function bm25(array $queryTerms, array $docs, float $k1 = 1.2, float $b = 0.75): array {
        $n = count($docs);
        if ($n === 0 || empty($queryTerms)) {
            return [];
        }
        $lengths = [];
        $df = [];
        foreach ($docs as $id => $tf) {
            $lengths[$id] = array_sum($tf);
            foreach ($tf as $term => $unused) {
                $df[$term] = ($df[$term] ?? 0) + 1;
            }
        }
        $avgLen = max(1.0, array_sum($lengths) / $n);

        $scores = [];
        foreach ($docs as $id => $tf) {
            $score = 0.0;
            foreach (array_unique($queryTerms) as $term) {
                if (!isset($tf[$term])) continue;
                $idf = log(1 + ($n - $df[$term] + 0.5) / ($df[$term] + 0.5));
                $f = $tf[$term];
                $score += $idf * ($f * ($k1 + 1)) / ($f + $k1 * (1 - $b + $b * $lengths[$id] / $avgLen));
            }
            if ($score > 0) {
                $scores[$id] = $score;
            }
        }
        arsort($scores);
        return $scores;
    }

    /**
     * Tambahkan term ke vektor frekuensi dengan bobot tertentu.
     * @param array $tf term => frekuensi (diubah)
     * @param array $terms
     * @param float $weight
     */
    public static function addTerms(array &$tf, array $terms, float $weight = 1.0): void {
        foreach ($terms as $term) {
            $tf[$term] = ($tf[$term] ?? 0) + $weight;
        }
    }

    // --- internal: sinonim ---

    /**
     * Muat sinonim dari synonyms/{lang}.txt. Format per baris:
     *   kanonik: sinonim1, sinonim dua kata, sinonim3
     * @param string $lang
     * @return array frasa => kanonik (diurut frasa terpanjang lebih dulu)
     */
    private static function _loadSynonyms(string $lang): array {
        if (isset(self::$_synonymCache[$lang])) {
            return self::$_synonymCache[$lang];
        }
        $map = [];
        $file = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'synonyms' . DIRECTORY_SEPARATOR . $lang . '.txt';
        $content = is_readable($file) ? (string) @file_get_contents($file) : '';
        foreach (explode("\n", $content) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, ':') === false) continue;
            [$canonical, $list] = array_map('trim', explode(':', $line, 2));
            $canonical = mb_strtolower($canonical);
            if ($canonical === '') continue;
            foreach (explode(',', $list) as $syn) {
                $syn = mb_strtolower(trim($syn));
                if ($syn !== '' && $syn !== $canonical) {
                    $map[$syn] = $canonical;
                }
            }
        }
        uksort($map, static fn($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        return self::$_synonymCache[$lang] = $map;
    }

    // --- internal: koreksi ejaan ---

    /**
     * Cari term terdekat (Levenshtein) di kosakata/sinonim untuk kata salah ketik.
     * Batas: panjang 4-7 -> jarak 1; panjang >= 8 -> jarak 2.
     * @param string $word
     * @param array $vocab
     * @param array $synonyms
     * @return string|null
     */
    private static function _closestTerm(string $word, array $vocab, array $synonyms): ?string {
        $len = strlen($word);
        if ($len < 4) return null;
        $max = ($len >= 8) ? 2 : 1;
        $best = null;
        $bestDist = $max + 1;
        $candidates = array_keys($vocab);
        foreach (array_keys($synonyms) as $syn) {
            if (strpos($syn, ' ') === false) $candidates[] = $syn;
        }
        foreach ($candidates as $cand) {
            $cand = (string) $cand;
            if (abs(strlen($cand) - $len) > $max || strlen($cand) < 4) continue;
            $d = levenshtein($word, $cand);
            if ($d < $bestDist) {
                $bestDist = $d;
                $best = $cand;
                if ($d === 1 && $max === 1) break;
            }
        }
        return ($bestDist <= $max) ? $best : null;
    }

    // --- internal: stemmer Bahasa Indonesia (aturan imbuhan ringan) ---

    /**
     * @param string $word
     * @param array $roots
     * @return string
     */
    private static function _stemId(string $word, array $roots): string {
        // Tahap akhiran: partikel -> kepemilikan -> turunan.
        $suffixForms = [[$word, false]];
        foreach ([['lah', 'kah', 'tah', 'pun'], ['ku', 'mu', 'nya'], ['kan', 'an', 'i']] as $level => $group) {
            $next = $suffixForms;
            foreach ($suffixForms as [$form, $hasI]) {
                foreach ($group as $suffix) {
                    $rest = self::_cutSuffix($form, $suffix);
                    if ($rest !== null) {
                        $next[] = [$rest, $suffix === 'i'];
                        break;
                    }
                }
            }
            $suffixForms = $next;
        }

        // Kandidat: setiap bentuk akhiran x (tanpa awalan | 1 awalan | 2 awalan).
        $candidates = [];
        foreach ($suffixForms as [$form, $hasI]) {
            $candidates[] = [$form, $hasI ? 0 : 1];
            foreach (self::_idPrefixAlternatives($form) as $p1) {
                $candidates[] = [$p1, 2];
                if (mb_strlen($p1) >= 5) {
                    foreach (self::_idPrefixAlternatives($p1) as $p2) {
                        if (mb_strlen($p2) >= 4) $candidates[] = [$p2, 3];
                    }
                }
            }
        }

        // 1) Akar kata yang dikenal menang.
        if (!empty($roots)) {
            foreach ($candidates as [$cand]) {
                if (isset($roots[$cand])) return $cand;
            }
        }

        // 2) Tanpa kamus: jalur serakah = akhiran terpanjang + alternatif
        //    awalan pertama. Akhiran -i hanya dibuang bila ada awalan.
        [$form, $hasI] = end($suffixForms);
        $prefixed = self::_idPrefixAlternatives($form);
        if (empty($prefixed) && $hasI) {
            $form = $form . 'i';
            $prefixed = self::_idPrefixAlternatives($form);
        }
        if (empty($prefixed)) {
            return $form;
        }
        $stem = $prefixed[0];
        if (mb_strlen($stem) >= 5) {
            $second = self::_idPrefixAlternatives($stem);
            if (!empty($second) && mb_strlen($second[0]) >= 4) {
                $stem = $second[0];
            }
        }
        return $stem;
    }

    /**
     * @param string $word
     * @param string $suffix
     * @return string|null sisa kata bila akhiran cocok dan sisa >= 4 huruf
     */
    private static function _cutSuffix(string $word, string $suffix): ?string {
        $len = mb_strlen($suffix);
        if (mb_substr($word, -$len) !== $suffix) return null;
        $rest = mb_substr($word, 0, mb_strlen($word) - $len);
        return (mb_strlen($rest) >= 4) ? $rest : null;
    }

    /**
     * Alternatif akar setelah membuang satu awalan (urutan = paling mungkin dulu).
     * @param string $w
     * @return array
     */
    private static function _idPrefixAlternatives(string $w): array {
        $vowel = static fn(string $s): bool => $s !== '' && strpos('aiueo', $s[0]) !== false;
        $out = [];
        foreach (['meng', 'peng'] as $p) {
            if (strpos($w, $p) === 0) {
                $r = substr($w, 4);
                $out = $vowel($r) ? [$r, 'k' . $r] : [$r];
                return self::_minLen($out);
            }
        }
        foreach (['meny', 'peny'] as $p) {
            if (strpos($w, $p) === 0) return self::_minLen(['s' . substr($w, 4)]);
        }
        foreach (['mem', 'pem'] as $p) {
            if (strpos($w, $p) === 0) {
                $r = substr($w, 3);
                return self::_minLen($vowel($r) ? ['p' . $r, $r] : [$r]);
            }
        }
        foreach (['men', 'pen'] as $p) {
            if (strpos($w, $p) === 0) {
                $r = substr($w, 3);
                return self::_minLen($vowel($r) ? ['t' . $r, $r] : [$r]);
            }
        }
        foreach (['ber', 'ter', 'per'] as $p) {
            if (strpos($w, $p) === 0) return self::_minLen([substr($w, 3)]);
        }
        foreach (['me', 'pe', 'di', 'ke', 'se', 'be'] as $p) {
            if (strpos($w, $p) === 0) return self::_minLen([substr($w, 2)]);
        }
        return [];
    }

    /**
     * @param array $words
     * @return array kata dengan panjang >= 3
     */
    private static function _minLen(array $words): array {
        return array_values(array_filter($words, static fn($x) => mb_strlen($x) >= 3));
    }

    // --- internal: stemmer Bahasa Inggris (aturan akhiran ringan) ---

    /**
     * @param string $word
     * @param array $roots
     * @return string
     */
    private static function _stemEn(string $word, array $roots): string {
        $candidates = [];
        $rules = [['ies', 'y'], ['sses', 'ss'], ['ing', ''], ['ed', ''], ['es', ''], ['s', ''], ['ly', '']];
        foreach ($rules as [$suffix, $replace]) {
            $len = strlen($suffix);
            if (substr($word, -$len) !== $suffix || strlen($word) - $len < 3) continue;
            if ($suffix === 's' && substr($word, -2) === 'ss') continue;
            $base = substr($word, 0, -$len) . $replace;
            $candidates[] = $base;
            $candidates[] = $base . 'e';
            if (preg_match('/([^aeiouls])\1$/', $base)) {
                $candidates[] = substr($base, 0, -1);
            }
        }
        if (!empty($roots)) {
            foreach ($candidates as $cand) {
                if (isset($roots[$cand])) return $cand;
            }
        }
        if (empty($candidates)) return $word;
        // Tanpa kamus: aturan pertama yang cocok; konsonan ganda dirapikan.
        $first = $candidates[0];
        return preg_match('/([^aeiouls])\1$/', $first) ? substr($first, 0, -1) : $first;
    }

    // =====================================================================
    // [LUMERA] CACHE INDEKS & JEMBATAN BAHASA (ID -> EN)
    // =====================================================================

    /** @var array<string,array> Jembatan istilah per pasangan bahasa. */
    private static $_bridgeCache = [];

    /**
     * Ambil data dari cache file; bangun ulang bila tanda tangan sumber berubah.
     * Disimpan di folder cache Lumera sebagai cache/wizdam_nlp_{name}.ser.
     * Gagal menulis cache tidak mengganggu jawaban (data tetap dikembalikan).
     *
     * @param string $name nama cache (huruf, angka, -, _)
     * @param string $signature penanda versi sumber (mis. gabungan mtime file)
     * @param callable $build fungsi pembangun data jika cache tidak valid
     * @return array
     */
    public static function cached(string $name, string $signature, callable $build): array {
        $file = self::_cacheDir() . DIRECTORY_SEPARATOR . 'wizdam_nlp_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $name) . '.ser';
        if (is_readable($file)) {
            $stored = @unserialize((string) @file_get_contents($file), ['allowed_classes' => false]);
            if (is_array($stored) && ($stored['sig'] ?? null) === $signature && is_array($stored['data'] ?? null)) {
                return $stored['data'];
            }
        }
        $data = $build();
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, serialize(['sig' => $signature, 'data' => $data]), LOCK_EX) !== false) {
            @rename($tmp, $file);
        }
        return $data;
    }

    /**
     * Tanda tangan sumber: gabungan path + mtime + ukuran berkas.
     * Berkas pustaka NLP sendiri ikut dihitung agar perubahan aturan
     * stemming/sinonim/stopword otomatis membatalkan cache.
     * @param array $files
     * @return string
     */
    public static function signature(array $files): string {
        $dir = dirname(__FILE__);
        $files = array_merge($files, [__FILE__], glob($dir . '/synonyms/*.txt') ?: [], glob($dir . '/stopword/*.txt') ?: []);
        $parts = [];
        foreach ($files as $f) {
            $parts[] = $f . ':' . (@filemtime($f) ?: 0) . ':' . (@filesize($f) ?: 0);
        }
        sort($parts);
        return md5(implode('|', $parts));
    }

    /**
     * Terjemahkan pertanyaan berbahasa Indonesia menjadi kata kunci bahasa
     * Inggris lewat kamus synonyms/{from}_{to}.txt (format: istilah: words).
     * Dipakai agar pertanyaan Indonesia bisa menemukan topik Help berbahasa Inggris.
     * @param string $text
     * @param string $from mis. 'id'
     * @param string $to mis. 'en'
     * @return string kata-kata bahasa tujuan (dipisah spasi), bisa kosong
     */
    public static function bridgeText(string $text, string $from, string $to): string {
        $key = $from . '_' . $to;
        if (!isset(self::$_bridgeCache[$key])) {
            $map = [];
            $file = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'synonyms' . DIRECTORY_SEPARATOR . $key . '.txt';
            $content = is_readable($file) ? (string) @file_get_contents($file) : '';
            foreach (explode("\n", $content) as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#' || strpos($line, ':') === false) continue;
                [$term, $words] = array_map('trim', explode(':', $line, 2));
                if ($term !== '' && $words !== '') {
                    $map[mb_strtolower($term)] = $words;
                }
            }
            // Kunci dinormalisasi lewat pipeline bahasa asal (stem/sinonim),
            // dengan kunci itu sendiri sebagai akar kata yang dikenal.
            $roots = array_fill_keys(array_keys($map), true);
            $normalized = [];
            foreach ($map as $term => $words) {
                foreach (array_unique(array_merge([$term], self::analyze($term, $from, $roots))) as $k) {
                    $normalized[$k] = $words;
                }
            }
            self::$_bridgeCache[$key] = ['map' => $normalized, 'roots' => $roots];
        }
        $bridge = self::$_bridgeCache[$key];

        $out = [];
        foreach (self::analyze($text, $from, $bridge['roots']) as $term) {
            if (isset($bridge['map'][$term])) {
                $out[] = $bridge['map'][$term];
            }
        }
        return implode(' ', array_unique($out));
    }

    /**
     * Folder cache Lumera (fallback: folder temp sistem).
     * @return string
     */
    private static function _cacheDir(): string {
        if (class_exists('CacheManager') && method_exists('CacheManager', 'getFileCachePath')) {
            $dir = CacheManager::getFileCachePath();
            if (is_dir($dir) && is_writable($dir)) return $dir;
        }
        return sys_get_temp_dir();
    }

}
?>