<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/lib/nlp/WizdamKnowledgeBase.inc.php
 *
 * Copyright (c) 2017-2026 Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class WizdamKnowledgeBase
 * @brief Basis pengetahuan chatbot Lumera (FAQ per bahasa, file kb/{lang}.json).
 *
 * Format entri:
 *   { "title": "...", "keywords": ["kata", "frasa dua kata"], "answer": "teks", "link": "/feed/rss2" }
 * "link" opsional: URL absolut (http...) atau path relatif terhadap base URL situs.
 * "meta": true  -> entri tentang aplikasi/asisten; tidak ikut daftar topik.
 * "list_topics": true -> jawaban ditambah daftar topik yang bisa ditanyakan.
 * "questions": ["contoh pertanyaan", ...] -> contoh kalimat pengguna (bobot x2).
 * "short": "label pendek" -> teks tombol saran di chatbox (default: title).
 * "pages": ["/submission", ...] -> potongan path URL halaman terkait: entri jadi
 *   panduan halaman itu saat chatbox dibuka, dan diprioritaskan saat bertanya.
 *
 * Pencocokan memakai pipeline WizdamNLP (sinonim, stemming, koreksi ejaan)
 * dan peringkat BM25. Bobot field: keywords x3, title x2, questions x2, answer x1.
 * Indeks disimpan di cache file dan dibangun ulang hanya bila sumber berubah.
 */

import('lib.wizdam.lib.nlp.WizdamNLP');

class WizdamKnowledgeBase {

    private const DEFAULT_LANG = 'id';

    /** Skor BM25 minimum agar jawaban dianggap relevan. */
    private const MIN_SCORE = 1.0;

    /** Porsi minimum term pertanyaan yang harus cocok dengan keywords/title/questions. */
    private const MIN_COVERAGE = 0.34;

    /** Pengali skor untuk entri yang terkait halaman yang sedang dibuka. */
    private const PAGE_BOOST = 1.25;

    /** @var array<string, array> */
    private static array $_cache = [];

    /** @var array<string, array> Indeks per bahasa. */
    private static array $_index = [];

    /**
     * Cari entri yang paling cocok dengan pertanyaan.
     * @param string $query
     * @param string $locale mis. 'id_ID', 'en_US'
     * @return array|null entri KB atau null jika tidak ada yang cukup cocok
     */
    public static function findBestMatch(string $query, string $locale): ?array {
        $match = self::findBestMatchScored($query, $locale);
        return $match['entry'] ?? null;
    }

    /**
     * Seperti findBestMatch(), tetapi juga mengembalikan skor BM25-nya,
     * agar hasil dari dua bahasa bisa dibandingkan.
     * @param string $query
     * @param string $locale
     * @return array{entry: array, score: float}|null
     */
    public static function findBestMatchScored(string $query, string $locale, string $contextUrl = ''): ?array {
        $ranked = self::rankMatches($query, $locale, $contextUrl);
        return $ranked[0] ?? null;
    }

    /**
     * Semua entri yang relevan, terurut skor menurun.
     * Judul yang diketik/diklik persis (mis. dari tombol saran) langsung menang.
     * @param string $query
     * @param string $locale
     * @param string $contextUrl URL halaman pengguna (untuk prioritas halaman)
     * @return array<int, array{entry: array, score: float, id: int}>
     */
    public static function rankMatches(string $query, string $locale, string $contextUrl = ''): array {
        $plainQuery = trim(strip_tags($query));
        if ($plainQuery === '') {
            return [];
        }
        $entries = self::_load($locale);
        foreach ($entries as $id => $entry) {
            if (mb_strtolower(trim((string) ($entry['title'] ?? ''))) === mb_strtolower($plainQuery)) {
                return [['entry' => $entry, 'score' => 100.0, 'id' => $id]];
            }
        }

        $index = self::_getIndex($locale);
        if (empty($index['docs'])) {
            return [];
        }
        $terms = WizdamNLP::analyze($query, $index['lang'], $index['vocab'], true);
        if (empty($terms)) {
            return [];
        }

        $ranked = [];
        foreach (WizdamNLP::bm25($terms, $index['docs']) as $id => $score) {
            // Wajib cukup banyak term pertanyaan yang cocok di keywords/title/questions,
            // agar satu kata umum (mis. "baru") tidak menyeret jawaban yang salah.
            $uniqueTerms = array_unique($terms);
            $covered = count(array_intersect($uniqueTerms, $index['fieldTerms'][$id]));
            if ($covered === 0 || $covered / count($uniqueTerms) < self::MIN_COVERAGE) continue;
            if ($contextUrl !== '' && self::_pageMatchLength($entries[$id], $contextUrl) > 0) {
                $score *= self::PAGE_BOOST;
            }
            if ($score >= self::MIN_SCORE) {
                $ranked[] = ['entry' => $entries[$id], 'score' => (float) $score, 'id' => (int) $id];
            }
        }
        usort($ranked, static fn($a, $b) => $b['score'] <=> $a['score']);
        return $ranked;
    }

    /**
     * Entri yang menjadi panduan untuk halaman tertentu (field "pages").
     * Jika beberapa cocok, potongan path terpanjang (paling spesifik) menang.
     * @param string $contextUrl
     * @param string $locale
     * @return array|null
     */
    public static function findPageEntry(string $contextUrl, string $locale): ?array {
        $best = null;
        $bestLen = 0;
        foreach (self::_load($locale) as $entry) {
            $len = self::_pageMatchLength($entry, $contextUrl);
            if ($len > $bestLen) {
                $bestLen = $len;
                $best = $entry;
            }
        }
        return $best;
    }

    /**
     * Panjang potongan "pages" terpanjang yang cocok dengan path URL (0 = tidak cocok).
     * Potongan dicocokkan sebagai segmen utuh di awal path atau setelah path jurnal.
     * @param array $entry
     * @param string $url
     * @return int
     */
    private static function _pageMatchLength(array $entry, string $url): int {
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/') . '/';
        $best = 0;
        foreach ((array) ($entry['pages'] ?? []) as $fragment) {
            $fragment = '/' . trim((string) $fragment, '/') . '/';
            // Hanya di awal path, atau tepat setelah segmen path jurnal
            // (mis. /ISLE/submission/...), agar /editor/submission tidak ikut cocok.
            if ($fragment !== '//' && (strpos($path, $fragment) === 0
                || preg_match('#^/[^/]+' . preg_quote($fragment, '#') . '#', $path))) {
                $best = max($best, strlen($fragment));
            }
        }
        return $best;
    }

    /**
     * Tebak locale pertanyaan. Dipertahankan untuk kompatibilitas.
     * @see WizdamNLP::detectLocale()
     */
    public static function detectLocale(string $query, string $locale): string {
        return WizdamNLP::detectLocale($query, $locale);
    }

    /**
     * Judul entri yang bisa ditawarkan ke pengguna (tanpa entri "meta").
     * @param string $locale
     * @return array
     */
    public static function getTopicTitles(string $locale): array {
        $titles = [];
        foreach (self::_load($locale) as $entry) {
            if (empty($entry['meta']) && !empty($entry['title'])) {
                $titles[] = (string) $entry['title'];
            }
        }
        return $titles;
    }

    /**
     * Tombol saran: label pendek + teks yang dikirim saat diklik (judul entri).
     * Entri "meta" tidak ikut.
     * @param string $locale
     * @param int $limit 0 = semua
     * @return array<int, array{label: string, q: string}>
     */
    public static function getTopicChips(string $locale, int $limit = 0): array {
        $chips = [];
        foreach (self::_load($locale) as $entry) {
            if (!empty($entry['meta']) || empty($entry['title'])) continue;
            $chips[] = self::chipFor($entry);
            if ($limit > 0 && count($chips) >= $limit) break;
        }
        return $chips;
    }

    /**
     * Tombol saran untuk satu entri.
     * @param array $entry
     * @return array{label: string, q: string}
     */
    public static function chipFor(array $entry): array {
        $title = (string) ($entry['title'] ?? '');
        $short = trim((string) ($entry['short'] ?? ''));
        return ['label' => $short !== '' ? $short : $title, 'q' => $title];
    }

    /**
     * Pecah teks menjadi kata (huruf/angka, lowercase, unik).
     * @param string $text
     * @return array
     */
    public static function tokenize(string $text): array {
        $text = mb_strtolower(strip_tags($text));
        $words = preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY);
        return array_values(array_unique($words ?: []));
    }

    /**
     * Apakah $needle muncul sebagai kata/frasa utuh di $haystack (case-insensitive).
     * @param string $haystack
     * @param string $needle
     * @return bool
     */
    public static function containsWholeWord(string $haystack, string $needle): bool {
        if ($needle === '') return false;
        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($needle, '/') . '(?![\p{L}\p{N}])/iu';
        return preg_match($pattern, $haystack) === 1;
    }

    /**
     * Bangun indeks BM25 untuk satu bahasa (sekali per request).
     * @param string $locale
     * @return array{lang:string, entries:array, docs:array, fieldTerms:array, vocab:array}
     */
    private static function _getIndex(string $locale): array {
        $entries = self::_load($locale);
        $lang = self::_langOf($locale);
        if (!is_readable(dirname(__FILE__) . DIRECTORY_SEPARATOR . 'kb' . DIRECTORY_SEPARATOR . $lang . '.json')) {
            $lang = self::DEFAULT_LANG; // _load() sudah jatuh ke file bahasa default
        }
        if (isset(self::$_index[$lang])) {
            return self::$_index[$lang];
        }
        $source = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'kb' . DIRECTORY_SEPARATOR . $lang . '.json';
        return self::$_index[$lang] = WizdamNLP::cached(
            'kb-' . $lang,
            WizdamNLP::signature([$source, __FILE__]),
            static fn(): array => self::_buildIndex($entries, $lang)
        );
    }

    /**
     * Bangun indeks BM25 dari entri KB.
     * @param array $entries
     * @param string $lang
     * @return array
     */
    private static function _buildIndex(array $entries, string $lang): array {

        // Akar kata dikenal = kata pada keywords & judul (dipakai stemmer).
        $roots = [];
        foreach ($entries as $entry) {
            $text = implode(' ', (array) ($entry['keywords'] ?? [])) . ' ' . ($entry['title'] ?? '')
                . ' ' . implode(' ', (array) ($entry['questions'] ?? []));
            foreach (WizdamNLP::analyze($text, $lang) as $t) $roots[$t] = true;
            foreach (self::tokenize($text) as $t) $roots[$t] = true;
        }

        $docs = [];
        $fieldTerms = [];
        $vocab = $roots;
        foreach ($entries as $id => $entry) {
            $kw = WizdamNLP::analyze(implode(' . ', (array) ($entry['keywords'] ?? [])), $lang, $roots);
            $title = WizdamNLP::analyze((string) ($entry['title'] ?? ''), $lang, $roots);
            $answer = WizdamNLP::analyze((string) ($entry['answer'] ?? ''), $lang, $roots);
            $questions = WizdamNLP::analyze(implode(' . ', (array) ($entry['questions'] ?? [])), $lang, $roots);

            $tf = [];
            WizdamNLP::addTerms($tf, $kw, 3.0);
            WizdamNLP::addTerms($tf, $title, 2.0);
            WizdamNLP::addTerms($tf, $questions, 2.0);
            WizdamNLP::addTerms($tf, $answer, 1.0);
            $docs[$id] = $tf;
            $fieldTerms[$id] = array_values(array_unique(array_merge($kw, $title, $questions)));
            foreach ($tf as $term => $unused) $vocab[$term] = true;
        }

        return [
            'lang' => $lang,
            'entries' => $entries,
            'docs' => $docs,
            'fieldTerms' => $fieldTerms,
            'vocab' => $vocab,
        ];
    }

    /**
     * @param string $locale
     * @return string kode bahasa 2 huruf
     */
    private static function _langOf(string $locale): string {
        $lang = strtolower(substr($locale, 0, 2));
        return $lang !== '' ? $lang : self::DEFAULT_LANG;
    }

    /**
     * Muat entri KB untuk bahasa locale, fallback ke bahasa default.
     * @param string $locale
     * @return array
     */
    private static function _load(string $locale): array {
        $lang = self::_langOf($locale);
        if (isset(self::$_cache[$lang])) {
            return self::$_cache[$lang];
        }

        $entries = self::_readFile($lang);
        if (empty($entries) && $lang !== self::DEFAULT_LANG) {
            $entries = self::_readFile(self::DEFAULT_LANG);
        }
        return self::$_cache[$lang] = $entries;
    }

    /**
     * @param string $lang
     * @return array
     */
    private static function _readFile(string $lang): array {
        $file = dirname(__FILE__) . DIRECTORY_SEPARATOR . 'kb' . DIRECTORY_SEPARATOR . $lang . '.json';
        if (!is_readable($file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            error_log('WizdamKnowledgeBase: JSON tidak valid di ' . $file);
            return [];
        }
        return array_values(array_filter($data, 'is_array'));
    }
    
}
?>