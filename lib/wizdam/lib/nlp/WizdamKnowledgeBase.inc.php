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
 *
 * Pencocokan memakai pipeline WizdamNLP (sinonim, stemming, koreksi ejaan)
 * dan peringkat BM25. Bobot field: keywords x3, title x2, answer x1.
 */

import('lib.wizdam.lib.nlp.WizdamNLP');

class WizdamKnowledgeBase {

    private const DEFAULT_LANG = 'id';

    /** Skor BM25 minimum agar jawaban dianggap relevan. */
    private const MIN_SCORE = 1.0;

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
    public static function findBestMatchScored(string $query, string $locale): ?array {
        if (trim(strip_tags($query)) === '') {
            return null;
        }
        $index = self::_getIndex($locale);
        if (empty($index['docs'])) {
            return null;
        }

        $terms = WizdamNLP::analyze($query, $index['lang'], $index['vocab'], true);
        if (empty($terms)) {
            return null;
        }

        foreach (WizdamNLP::bm25($terms, $index['docs']) as $id => $score) {
            // Wajib ada kecocokan di keywords/title, bukan hanya di teks jawaban.
            if ($score >= self::MIN_SCORE && array_intersect($terms, $index['fieldTerms'][$id])) {
                return ['entry' => $index['entries'][$id], 'score' => (float) $score];
            }
            break;
        }
        return null;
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

        // Akar kata dikenal = kata pada keywords & judul (dipakai stemmer).
        $roots = [];
        foreach ($entries as $entry) {
            $text = implode(' ', (array) ($entry['keywords'] ?? [])) . ' ' . ($entry['title'] ?? '');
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

            $tf = [];
            WizdamNLP::addTerms($tf, $kw, 3.0);
            WizdamNLP::addTerms($tf, $title, 2.0);
            WizdamNLP::addTerms($tf, $answer, 1.0);
            $docs[$id] = $tf;
            $fieldTerms[$id] = array_values(array_unique(array_merge($kw, $title)));
            foreach ($tf as $term => $unused) $vocab[$term] = true;
        }

        return self::$_index[$lang] = [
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