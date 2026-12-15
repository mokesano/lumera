<?php
declare(strict_types=1);

/**
 * @file classes/help/HelpTopicDAO.inc.php
 *
 * Copyright (c) 2013-2019 Simon Fraser University
 * Copyright (c) 2000-2019 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class HelpTopicDAO
 * @ingroup help
 * @see HelpTopic
 *
 * @brief Operations for retrieving HelpTopic objects.
 */

import('lib.pkp.classes.help.HelpTopic');
import('lib.pkp.classes.help.PKPHelp');
import('lib.pkp.classes.help.HelpTopicSection');

class HelpTopicDAO extends XMLDAO {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward Compatibility
     */
    public function HelpTopicDAO() {
        trigger_error(
            "Class '" . get_class($this) . "' uses deprecated constructor parent::HelpTopicDAO(). Please refactor to use parent::__construct().",
            E_USER_DEPRECATED
        );
        self::__construct();
    }

    /**
     * Get the cache object for a specific Topic ID.
     * @param $topicId string
     * @return FileCache
     */
    protected function _getCache($topicId) {
        $cache = Registry::get('helpTopicCache', true, null);
        $locale = PKPHelp::getLocale();

        if (!isset($cache[$locale][$topicId])) {
            $help = PKPHelp::getHelp();
            $cacheManager = CacheManager::getManager();
            $cache[$locale][$topicId] = $cacheManager->getFileCache('help-topic-' . $locale, $topicId, array($this, '_cacheMiss'));

            // Check to see if the cache info is outdated.
            $cacheTime = $cache[$locale][$topicId]->getCacheTime();
            if ($cacheTime !== null && file_exists($this->getFilename($topicId)) && $cacheTime < filemtime($this->getFilename($topicId))) {
                // The cached data is out of date.
                $cache[$locale][$topicId]->flush();
            }
        }
        Registry::set('helpTopicCache', $cache);

        return $cache[$locale][$topicId];
    }

    /**
     * Get the HelpMappingFile object associated with the Topic ID.
     * @param $topicId string
     * @return HelpMappingFile|null
     */
    public function getMappingFile($topicId) {
        $help = PKPHelp::getHelp();
        $mappingFiles = $help->getMappingFiles();

        for ($i = 0; $i < count($mappingFiles); $i++) {
            $mappingFile = $mappingFiles[$i];
            if ($mappingFile->containsTopic($topicId)) return $mappingFile;
        }
        return null;
    }

    /**
     * Get the full filename path for a Topic ID.
     * @param $topicId string
     * @return string|null
     */
    public function getFilename($topicId) {
        if ($topicId === null) {
            return null;
        }

        $mappingFile = $this->getMappingFile($topicId);
        return $mappingFile ? $mappingFile->getTopicFilename($topicId) : null;
    }

    /**
     * Callback function for the cache object.
     * Loads the XML file and populates the cache.
     * @param $cache Cache
     * @param $id mixed
     * @return mixed
     */
    public function _cacheMiss($cache, $id) {
        $data = Registry::get('helpTopicData', true, null);
        if ($data === null) {
            $helpFile = $this->getFilename($cache->getCacheId());

            $notes = Registry::get('system.debug.notes', true, array());
            $notes[] = array('debug.notes.helpTopicLoad', array('id' => $id, 'filename' => $helpFile));
            Registry::set('system.debug.notes', $notes);

            if ($helpFile === null || !file_exists($helpFile)) {
                return false;
            }

            $data = $this->parseStruct($helpFile);

            if ($data === false || !is_array($data) || !isset($data['topic'])) {
                return false;
            }

            $cache->setEntireCache($data);
            Registry::set('helpTopicData', $data);
        }

        return $data;
    }

    /**
     * Retrieve a topic by its ID.
     * @param $topicId string
     * @return HelpTopic|false
     */
    public function getTopic($topicId) {
        $cache = $this->_getCache($topicId);
        $data = $cache->getContents();

        // Validasi: harus array non-kosong dengan struktur yang benar
        if (!is_array($data) || !isset($data['topic'][0]['attributes'])) {
            return false;
        }

        $attrs = $data['topic'][0]['attributes'];

        // Validasi atribut wajib sebelum digunakan
        if (!isset($attrs['id'], $attrs['title'], $attrs['toc'])) {
            return false;
        }

        $topic = new HelpTopic();
        $topic->setId($attrs['id']);
        $topic->setTitle($attrs['title']);
        $topic->setTocId($attrs['toc']);

        if (isset($attrs['subtoc'])) {
            $topic->setSubTocId($attrs['subtoc']);
        }

        if (isset($data['section'])) {
            foreach ($data['section'] as $sectionData) {
                $section = new HelpTopicSection();
                $section->setTitle($sectionData['attributes']['title'] ?? null);
                $section->setContent($sectionData['value']);
                $topic->addSection($section);
            }
        }

        if (isset($data['related_topic'])) {
            foreach ($data['related_topic'] as $relatedTopic) {
                $topic->addRelatedTopic([
                    'id'    => $relatedTopic['attributes']['id'],
                    'title' => $relatedTopic['attributes']['title'],
                ]);
            }
        }

        return $topic;
    }

    /**
     * Returns a set of topics matching a specified keyword.
     * @param $keyword string
     * @return array matching HelpTopics
     */
    public function getTopicsByKeyword($keyword) {
        $keyword = PKPString::strtolower((string) $keyword);
        // [LUMERA] Kata kunci kosong: substr_count() PHP 8 melempar ValueError.
        if ($keyword === '') return array();
        $matchingTopics = array();
        $help = PKPHelp::getHelp();

        foreach ($help->getSearchPaths() as $searchPath => $mappingFile) {
            $dir = @opendir($searchPath); // @ ditambahkan untuk menekan warning jika direktori tidak ada
            if ($dir === false) continue; // Skip jika direktori tidak dapat dibuka

            while (($file = readdir($dir)) !== false) {
                $currFile = $searchPath . DIRECTORY_SEPARATOR . $file;
                if (is_dir($currFile) && $file != 'toc' && $file != '.' && $file != '..') {
                    // Panggilan non-statis
                    $this->searchDirectory($mappingFile, $matchingTopics, $keyword, $currFile);
                }
            }
            closedir($dir);
        }

        krsort($matchingTopics);
        $topics = array_values($matchingTopics);

        return $topics; // Menghapus reference (&)
    }

    /**
     * Parses deeper into folders if subdirectories exists otherwise scans the topic xml files
     * @param $mappingFile object The responsible mapping file
     * @param $matchingTopics array stores topics that match the keyword
     * @param $keyword string
     * @param $dir string
     * @modifies $matchingTopics array by reference by making appropriate calls to functions
     */
    protected function searchDirectory($mappingFile, &$matchingTopics, $keyword, $dir) {
        $currDir = @opendir($dir);
        if ($currDir === false) return; // Skip jika direktori tidak dapat dibuka

        while (($file = readdir($currDir)) !== false) {
            $currFile = sprintf('%s/%s', $dir, $file);
            if (is_dir($currFile) && $file != '.' && $file != '..' && $file != 'toc') {
                // Panggilan non-statis, meneruskan $matchingTopics by reference
                $this->searchDirectory($mappingFile, $matchingTopics, $keyword, $currFile);
            } else {
                // Panggilan non-statis, meneruskan $matchingTopics by reference
                $this->scanTopic($mappingFile, $matchingTopics, $keyword, $dir, $file);
            }
        }
        closedir($currDir);
    }

    /**
     * Scans topic xml files for keywords
     * @param $mappingFile object The responsible mapping file
     * @param $matchingTopics array stores topics that match the keyword
     * @param $keyword string
     * @param $dir string
     * @param $file string
     */
    protected function scanTopic($mappingFile, &$matchingTopics, $keyword, $dir, $file) {
        if (preg_match('/^\d{6,6}\.xml$/', $file)) {
            $topicId = $mappingFile->getTopicIdForFilename($dir . DIRECTORY_SEPARATOR . $file);
            $topic = $this->getTopic($topicId);

            if ($topic) {
                $numMatches = $this->_countWholeWord((string) $topic->getTitle(), $keyword);

                // [LUMERA] Cast (string): <section> di file help umumnya tanpa title (null),
                // yang memicu TypeError di bawah strict_types.
                foreach ($topic->getSections() as $section) {
                    $numMatches += $this->_countWholeWord((string) $section->getTitle(), $keyword);
                    $numMatches += $this->_countWholeWord(strip_tags((string) $section->getContent()), $keyword);
                }

                if ($numMatches > 0) {
                    // Penambahan topic ke array dengan key prioritas
                    $matchingTopics[($numMatches << 16) + count($matchingTopics)] = $topic;
                }
            }
        }
    }

    /**
     * [LUMERA] Hitung kemunculan kata kunci sebagai kata utuh (bukan potongan
     * kata), mis. "apa" tidak cocok dengan "Apache". Tidak peka huruf besar.
     * @param string $text
     * @param string $keyword sudah lowercase
     * @return int
     */
    protected function _countWholeWord(string $text, string $keyword): int {
        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($keyword, '/') . '(?![\p{L}\p{N}])/iu';
        $count = preg_match_all($pattern, $text);
        return $count === false ? 0 : $count;
    }
    
}
?>