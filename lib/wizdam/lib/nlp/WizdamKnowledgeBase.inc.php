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
 * Taruh entri umum/meta di akhir file: jika skor seri, entri yang lebih awal menang.
 */

class WizdamKnowledgeBase {

    private const DEFAULT_LANG = 'id';
    private const MIN_SCORE = 3;

    /** @var array<string, array> */
    private static array $_cache = [];

    /**
     * Cari entri yang paling cocok dengan pertanyaan.
     * @param string $query
     * @param string $locale mis. 'id_ID', 'en_US'
     * @return array|null entri KB atau null jika tidak ada yang cukup cocok
     */
    public static function findBestMatch(string $query, string $locale): ?array {
        $query = mb_strtolower(trim(strip_tags($query)));
        if ($query === '') {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach (self::_load($locale) as $entry) {
            $score = 0;
            foreach ((array) ($entry['keywords'] ?? []) as $keyword) {
                $keyword = mb_strtolower(trim((string) $keyword));
                if ($keyword !== '' && self::containsWholeWord($query, $keyword)) {
                    // Frasa multi-kata lebih spesifik daripada satu kata.
                    $score += (strpos($keyword, ' ') !== false) ? 4 : 3;
                }
            }
            foreach (self::tokenize((string) ($entry['title'] ?? '')) as $word) {
                if (mb_strlen($word) >= 4 && self::containsWholeWord($query, $word)) {
                    $score += 1;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $entry;
            }
        }

        return ($bestScore >= self::MIN_SCORE) ? $best : null;
    }

    /**
     * Tebak bahasa pertanyaan (id/en) dari kata penanda; seri = bahasa locale.
     * @param string $query
     * @param string $locale locale aplikasi, mis. 'en_US'
     * @return string locale hasil, 'id_ID' atau 'en_US'
     */
    public static function detectLocale(string $query, string $locale): string {
        static $id = ['yang','apa','apakah','bagaimana','cara','mengapa','kenapa','saya','anda','kamu','ini','itu',
            'dan','untuk','dengan','tidak','bisa','dari','ke','di','lalu','sementara','aplikasi','naskah','jurnal',
            'terkait','tentang','mau','ingin','tolong','gimana','dimana','kapan','siapa','sudah','belum'];
        static $en = ['the','what','how','why','is','are','do','does','can','you','i','my','this','that','to',
            'of','and','for','with','not','about','where','when','who','please','want','have','journal','article'];
        $tokens = self::tokenize($query);
        $scoreId = count(array_intersect($tokens, $id));
        $scoreEn = count(array_intersect($tokens, $en));
        if ($scoreId > $scoreEn) return 'id_ID';
        if ($scoreEn > $scoreId) return 'en_US';
        return $locale;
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
     * Muat entri KB untuk bahasa locale, fallback ke bahasa default.
     * @param string $locale
     * @return array
     */
    private static function _load(string $locale): array {
        $lang = strtolower(substr($locale, 0, 2)) ?: self::DEFAULT_LANG;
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