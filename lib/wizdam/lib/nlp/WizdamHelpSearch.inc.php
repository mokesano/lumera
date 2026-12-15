<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/lib/nlp/WizdamHelpSearch.inc.php
 *
 * Copyright (c) 2017-2026 Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class WizdamHelpSearch
 * @brief Pencarian topik Help untuk chatbot dengan pipeline WizdamNLP + BM25.
 *
 * Semua topik Help (file topic/NNNNNN.xml di setiap folder) diindeks sekali per request.
 * Bobot field: judul topik x3, judul section x2, isi section x1.
 * Halaman /help/search bawaan tidak berubah (tetap HelpTopicDAO::getTopicsByKeyword).
 * Indeks disimpan di cache file; dibangun ulang hanya bila ada file Help yang berubah.
 * Pertanyaan berbahasa lain (mis. Indonesia) dijembatani ke bahasa file Help
 * lewat synonyms/{bahasa}_{bahasaHelp}.txt.
 */

import('lib.wizdam.lib.nlp.WizdamNLP');
import('lib.pkp.classes.help.PKPHelp');

class WizdamHelpSearch {

    /** Skor BM25 minimum agar topik dianggap relevan. */
    private const MIN_SCORE = 2.0;

    /** Porsi minimum term pertanyaan yang harus ditemukan di topik. */
    private const MIN_COVERAGE = 0.5;

    /** @var array|null */
    private static ?array $_index = null;

    /**
     * Cari topik Help paling relevan.
     * @param string $query
     * @param object $topicDao HelpTopicDAO
     * @return object|null HelpTopic
     */
    public static function findBestTopic(string $query, $topicDao, string $queryLocale = '') {
        $index = self::_getIndex($topicDao);
        if (empty($index['docs'])) {
            return null;
        }

        // Pertanyaan dalam bahasa lain diterjemahkan dulu lewat kamus jembatan;
        // kata yang sudah berbahasa Help (mis. "reviewer") tetap dipakai langsung.
        $text = $query;
        $queryLang = strtolower(substr($queryLocale, 0, 2));
        if ($queryLang !== '' && $queryLang !== $index['lang']) {
            $text .= ' ' . WizdamNLP::bridgeText($query, $queryLang, $index['lang']);
        }

        $terms = array_values(array_unique(WizdamNLP::analyze($text, $index['lang'], $index['vocab'], false)));
        // Hanya term yang ada di kosakata Help yang dihitung untuk cakupan.
        $terms = array_values(array_filter($terms, static fn($t) => isset($index['vocab'][$t])));
        if (empty($terms)) {
            return null;
        }
        foreach (WizdamNLP::bm25($terms, $index['docs']) as $id => $score) {
            $matched = count(array_intersect($terms, array_keys($index['docs'][$id])));
            if ($score >= self::MIN_SCORE && $matched / count($terms) >= self::MIN_COVERAGE) {
                $topic = $topicDao->getTopic((string) $id);
                return $topic ?: null;
            }
            break;
        }
        return null;
    }

    /**
     * Bahasa (2 huruf) file Help yang aktif, untuk menganalisis pertanyaan.
     * @return string
     */
    public static function getHelpLang(): string {
        return strtolower(substr((string) PKPHelp::getLocale(), 0, 2)) ?: 'en';
    }

    /**
     * Ubah isi Help (HTML + tag Smarty) menjadi teks polos.
     * {help_topic ... text="X"} -> X; tag Smarty lain dibuang.
     * @param string $html
     * @return string
     */
    public static function plainText(string $html): string {
        $html = (string) preg_replace('/\{[a-z_]+[^{}]*?\btext="([^"]*)"[^{}]*\}/i', '$1', $html);
        $html = (string) preg_replace('/\{\/?[a-z_$][^{}]*\}/i', '', $html);
        $plain = html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $plain));
    }

    /**
     * @param object $topicDao
     * @return array{lang:string, docs:array, topics:array, vocab:array}
     */
    private static function _getIndex($topicDao): array {
        if (self::$_index !== null) {
            return self::$_index;
        }
        $lang = self::getHelpLang();
        $help = PKPHelp::getHelp();

        $sources = [];
        foreach ($help->getSearchPaths() as $searchPath => $mappingFile) {
            $sources[(string) $searchPath] = [$mappingFile, self::_topicFiles((string) $searchPath)];
        }
        $allFiles = [];
        foreach ($sources as [$unused, $files]) {
            $allFiles = array_merge($allFiles, $files);
        }

        return self::$_index = WizdamNLP::cached(
            'help-' . PKPHelp::getLocale(),
            WizdamNLP::signature(array_merge($allFiles, [__FILE__])),
            static function () use ($sources, $topicDao, $lang): array {
                $docs = [];
                $vocab = [];
                foreach ($sources as [$mappingFile, $files]) {
                    foreach ($files as $file) {
                        $topic = $topicDao->getTopic($mappingFile->getTopicIdForFilename($file));
                        if (!$topic) continue;

                        $tf = [];
                        WizdamNLP::addTerms($tf, WizdamNLP::analyze((string) $topic->getTitle(), $lang), 3.0);
                        foreach ((array) $topic->getSections() as $section) {
                            WizdamNLP::addTerms($tf, WizdamNLP::analyze((string) $section->getTitle(), $lang), 2.0);
                            WizdamNLP::addTerms($tf, WizdamNLP::analyze(self::plainText((string) $section->getContent()), $lang), 1.0);
                        }
                        $docs[(string) $topic->getId()] = $tf;
                        foreach ($tf as $term => $unused) $vocab[$term] = true;
                    }
                }
                return ['lang' => $lang, 'docs' => $docs, 'vocab' => $vocab];
            }
        );
    }

    /**
     * Semua file topik (bukan toc) di bawah folder pencarian Help.
     * @param string $dir
     * @return array path relatif seperti 'help/en_US/journal/topic/000005.xml'
     */
    private static function _topicFiles(string $dir): array {
        $files = [];
        $entries = @scandir($dir);
        if ($entries === false) return $files;
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === 'toc') continue;
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $files = array_merge($files, self::_topicFiles($path));
            } elseif (preg_match('/^\d{6}\.xml$/', $entry) && strpos(str_replace('\\', '/', $path), '/topic/') !== false) {
                $files[] = $path;
            }
        }
        return $files;
    }
    
}
?>