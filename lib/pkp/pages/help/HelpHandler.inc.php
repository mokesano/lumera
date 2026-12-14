<?php
declare(strict_types=1);

/**
 * @file lib/pkp/pages/help/HelpHandler.inc.php
 *
 * Copyright (c) 2013-2025 Simon Fraser University Library
 * Copyright (c) 2003-2025 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class HelpHandler
 * @ingroup pages_help
 *
 * @brief Handle requests for viewing help pages and Chatbox logic.
 */

if (!defined('HELP_DEFAULT_TOPIC')) {
    define('HELP_DEFAULT_TOPIC', 'index/topic/000000');
}
if (!defined('HELP_DEFAULT_TOC')) {
    define('HELP_DEFAULT_TOC', 'index/toc/000000');
}

import('lib.pkp.classes.help.HelpToc');
import('lib.pkp.classes.help.HelpTocDAO');
import('lib.pkp.classes.help.HelpTopic');
import('lib.pkp.classes.help.HelpTopicDAO');
import('lib.pkp.classes.help.HelpTopicSection');
import('classes.handler.Handler');
import('lib.wizdam.lib.nlp.WizdamNLP');
import('lib.wizdam.lib.nlp.WizdamKnowledgeBase');

class HelpHandler extends Handler {
    
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward Compatibility.
     */
    public function HelpHandler() {
        $args = func_get_args();
        call_user_func_array([$this, '__construct'], $args);
    }

    /**
     * Show the help index page.
     * @param array $args
     * @param PKPRequest|null $request
     * @return void
     */
    public function index($args = [], $request = null): void {
        $this->view(['index', 'topic', '000000'], $request);
    }

    /**
     * Show the help table of contents.
     * @param array $args
     * @param PKPRequest|null $request
     * @return void
     */
    public function toc($args, $request): void {
        $this->validate();
        $this->setupTemplate();
        $templateMgr = TemplateManager::getManager();

        import('classes.help.Help');
        $help = Help::getHelp();

        $templateMgr->assign('helpToc', $help->getTableOfContents());
        $templateMgr->display('help/helpToc.tpl');
    }

    /**
     * View a help topic.
     * @param array $args
     * @param PKPRequest|null $request
     * @return void
     */
    public function view($args, $request): void {
        $this->validate();
        $this->setupTemplate();
        $request = $request instanceof PKPRequest ? $request : PKPApplication::getRequest();

        $topicId = implode('/', $args ?: []);
        $rawKeyword = (string) $request->getUserVar('keyword');
        $keyword = trim(PKPString::regexp_replace('/[^\w\s\.\-]/', '', strip_tags($rawKeyword)));
        $result = (int) $request->getUserVar('result');

        /** @var HelpTopicDAO $topicDao */
        $topicDao = DAORegistry::getDAO('HelpTopicDAO');
        $topic = $topicDao->getTopic($topicId);

        if ($topic === false) {
            $topic = $topicDao->getTopic(HELP_DEFAULT_TOPIC);
        }

        if ($topic === false) {
            error_log("HelpHandler::view - topic not found: {$topicId}");
            $templateMgr = TemplateManager::getManager();
            $templateMgr->assign('helpError', 'Help topic not found.');
            $templateMgr->display('help/view.tpl');
            return;
        }

        /** @var HelpTocDAO $tocDao */
        $tocDao = DAORegistry::getDAO('HelpTocDAO');
        $toc = $tocDao->getToc($topic->getTocId());
        if ($toc === false) {
            $toc = $tocDao->getToc(HELP_DEFAULT_TOC);
        }

        if ($toc === false) {
            error_log("HelpHandler::view - toc not found for topic: {$topicId}");
            $templateMgr = TemplateManager::getManager();
            $templateMgr->assign('helpError', 'Help table of contents not found.');
            $templateMgr->display('help/view.tpl');
            return;
        }

        $subTocId = $topic->getSubTocId();
        $subToc = null;
        if ($subTocId !== null) {
            $resultSubtoc = $tocDao->getToc($subTocId);
            $subToc = $resultSubtoc !== false ? $resultSubtoc : null;
        }

        $relatedTopics = $topic->getRelatedTopics();

        $templateMgr = TemplateManager::getManager();
        $templateMgr->assign('currentTopicId', $topic->getId());
        $templateMgr->assign('topic', $topic);
        $templateMgr->assign('toc', $toc);
        $templateMgr->assign('subToc', $subToc);
        $templateMgr->assign('relatedTopics', $relatedTopics);
        $templateMgr->assign('locale', AppLocale::getLocale());
        $templateMgr->assign('breadcrumbs', $toc->getBreadcrumbs());

        if (!empty($keyword)) {
            $templateMgr->assign('helpSearchKeyword', $keyword);
        }
        if (!empty($result)) {
            $templateMgr->assign('helpSearchResult', $result);
        }

        $templateMgr->display('help/view.tpl');
    }

    /**
     * Search help topics.
     * @param array $args
     * @param PKPRequest|null $request
     * @return void
     */
    public function search($args, $request): void {
        $this->validate();
        $this->setupTemplate();
        $request = $request instanceof PKPRequest ? $request : PKPApplication::getRequest();

        $searchResults = [];
        $rawKeyword = (string) $request->getUserVar('keyword');
        $keyword = trim(PKPString::regexp_replace('/[^\w\s\.\-]/', '', strip_tags($rawKeyword)));

        if (!empty($keyword)) {
            /** @var HelpTopicDAO $topicDao */
            $topicDao = DAORegistry::getDAO('HelpTopicDAO');
            /** @var HelpTocDAO $tocDao */
            $tocDao = DAORegistry::getDAO('HelpTocDAO');
            $topics = $topicDao->getTopicsByKeyword($keyword);

            foreach ($topics as $topic) {
                $toc = $tocDao->getToc($topic->getTocId());
                if ($toc === false) {
                    continue;
                }
                $searchResults[] = ['topic' => $topic, 'toc' => $toc];
            }
        }

        $templateMgr = TemplateManager::getManager();
        $templateMgr->assign('showSearch', true);
        $templateMgr->assign('pageTitle', __('help.searchResults'));
        $templateMgr->assign('helpSearchKeyword', $keyword);
        $templateMgr->assign('searchResults', $searchResults);
        $templateMgr->display('help/searchResults.tpl');
    }

    /**
     * Setup the template.
     * @param PKPRequest|null $request
     * @return void
     */
    public function setupTemplate($request = null): void {
        parent::setupTemplate();
        $templateMgr = TemplateManager::getManager();
        $templateMgr->setCacheability(CACHEABILITY_PUBLIC);
    }

    /**
     * Handle Chatbox AJAX Request.
     * @param array $args
     * @return void
     */
    public function chat($args = []): void {
        $request = PKPApplication::getRequest();
        if (!$request->isPost()) {
            http_response_code(403);
            echo json_encode(['error' => 'Method not allowed']);
            exit;
        }

        $query = trim((string) $request->getUserVar('q'));
        $context = trim((string) $request->getUserVar('context'));
        $currentLocale = AppLocale::getLocale();

        $reply = $this->_getBotResponse($query, $context, $currentLocale);

        header('Content-Type: application/json');
        echo json_encode(['reply' => $reply]);
        exit;
    }

    /**
     * Generate Bot Response.
     * @param string $query
     * @param string $contextUrl
     * @param string $locale
     * @return string
     */
    private function _getBotResponse(string $query, string $contextUrl, string $locale): string {
        /** @var HelpTopicDAO|DAO $topicDao */
        $topicDao = DAORegistry::getDAO('HelpTopicDAO');

        if (!empty($query)) {
            // [LUMERA] Balas dalam bahasa pertanyaan, bukan hanya locale situs.
            $locale = WizdamKnowledgeBase::detectLocale($query, $locale);

            // [LUMERA] Opsi A: jawaban basis pengetahuan Lumera lebih dulu.
            $kbEntry = WizdamKnowledgeBase::findBestMatch($query, $locale);
            if ($kbEntry === null) {
                // Bahasa tak terdeteksi jelas: coba basis pengetahuan bahasa lain.
                $altLocale = ($locale === 'id_ID') ? 'en_US' : 'id_ID';
                $kbEntry = WizdamKnowledgeBase::findBestMatch($query, $altLocale);
                if ($kbEntry !== null) {
                    $locale = $altLocale;
                }
            }
            if ($kbEntry !== null) {
                return $this->_formatKbOutput($kbEntry, $locale);
            }

            $filtered = WizdamNLP::filterKeywords($query, true, $locale);
            $keyword = trim(PKPString::regexp_replace('/[^\w\s\.\-]/', '', strip_tags($filtered)));

            if ($keyword === '') {
                $keyword = trim(PKPString::regexp_replace('/[^\w\s\.\-]/', '', strip_tags($query)));
            }

            $topics = $topicDao->getTopicsByKeyword($keyword);

            if (empty($topics)) {
                return $this->_getLocalizedMsg('search_fail', $locale, $query)
                    . $this->_formatTopicList($locale);
            }
            return $this->_formatHelpOutput($topics[0], $this->_getLocalizedMsg('search_success', $locale), $locale, $query);
        }

        $topicId = $this->_mapUrlToTopic($contextUrl);
        if ($topicId !== null) {
            $topic = $topicDao->getTopic($topicId);
            if ($topic !== false) {
                return $this->_formatHelpOutput($topic, $this->_getLocalizedMsg('context_found', $locale), $locale);
            }
        }

        return $this->_getLocalizedMsg('greeting', $locale);
    }

    /**
     * Format Help Output for Chatbox.
     * @param mixed $topic
     * @param string $introText
     * @param string $locale
     * @param string $query pertanyaan pengguna (kosong = tanpa pertanyaan)
     * @return string
     */
    private function _formatHelpOutput($topic, string $introText, string $locale, string $query = ''): string {
        /** @var HelpTopic $topic */
        $title = htmlspecialchars((string) $topic->getTitle());
        
        // [LUMERA] Opsi B: ringkasan = 2-3 kalimat paling relevan dengan
        // pertanyaan, diambil dari teks polos gabungan section topik.
        $rawContent = '';
        foreach ((array) $topic->getSections() as $section) {
            $rawContent .= ' ' . (string) $section->getContent();
        }
        $plain = $this->_summarize($rawContent, $query);
        $content = htmlspecialchars($plain);
        
        $request = PKPApplication::getRequest();
        $link = $request->url(null, 'help', 'view', explode('/', $topic->getId()));
        $readMoreText = $this->_getLocalizedMsg('read_more', $locale);

        return "<div class='intro-text' style='margin-bottom:5px;'><i>{$introText}</i></div>
                <h4 class='topic-title' style='margin:0 0 5px 0; color:#004e82;'>{$title}</h4>
                <div class='summary'>{$content}</div>
                <div class='link-summary' style='margin-top:8px;'>
                    <a href='{$link}' target='_blank' class='read-more' style='color:#004e82; font-weight:bold;'>📖 {$readMoreText}</a>
                </div>";
    }

    /**
     * [LUMERA] Pilih kalimat paling relevan dari teks bantuan.
     * Kalimat dinilai dari jumlah kata pertanyaan (kata utuh) yang dikandungnya;
     * diambil maksimal 3 kalimat terbaik sesuai urutan aslinya. Tanpa kecocokan,
     * dipakai 2 kalimat pertama. Panjang dibatasi ~450 karakter.
     * @param string $html
     * @param string $query
     * @return string teks polos
     */
    private function _summarize(string $html, string $query): string {
        // Tag Smarty di file help: {help_topic ... text="X"} -> X, tag lain dibuang.
        $html = (string) preg_replace('/\{[a-z_]+[^{}]*?\btext="([^"]*)"[^{}]*\}/i', '$1', $html);
        $html = (string) preg_replace('/\{\/?[a-z_$][^{}]*\}/i', '', $html);
        $plain = html_entity_decode(strip_tags((string) preg_replace('/<[^>]+>/', ' $0 ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = trim((string) preg_replace('/\s+/u', ' ', $plain));
        if ($plain === '') {
            return '';
        }

        $sentences = preg_split('/(?<=[.!?])\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [$plain];
        $terms = array_filter(
            WizdamKnowledgeBase::tokenize($query),
            static fn(string $w): bool => mb_strlen($w) >= 3
        );

        $scores = [];
        foreach ($sentences as $idx => $sentence) {
            $score = 0;
            foreach ($terms as $term) {
                if (WizdamKnowledgeBase::containsWholeWord($sentence, $term)) {
                    $score++;
                }
            }
            if ($score > 0) {
                $scores[$idx] = $score;
            }
        }

        if (!empty($scores)) {
            arsort($scores);
            $picked = array_slice(array_keys($scores), 0, 3);
            sort($picked);
        } else {
            $picked = array_slice(array_keys($sentences), 0, 2);
        }

        $summary = '';
        foreach ($picked as $idx) {
            $candidate = trim($summary . ' ' . $sentences[$idx]);
            if ($summary !== '' && mb_strlen($candidate) > 450) {
                break;
            }
            $summary = $candidate;
        }

        if (mb_strlen($summary) > 450) {
            $cut = mb_substr($summary, 0, 450);
            $space = mb_strrpos($cut, ' ');
            $summary = ($space !== false ? mb_substr($cut, 0, $space) : $cut) . '...';
        }
        return $summary;
    }

    /**
     * [LUMERA] Format jawaban basis pengetahuan untuk chatbox.
     * @param array $entry
     * @param string $locale
     * @return string
     */
    private function _formatKbOutput(array $entry, string $locale): string {
        $title = htmlspecialchars((string) ($entry['title'] ?? ''));
        $answer = nl2br(htmlspecialchars((string) ($entry['answer'] ?? '')));

        $linkHtml = '';
        $link = trim((string) ($entry['link'] ?? ''));
        if ($link !== '') {
            if (!preg_match('#^https?://#i', $link)) {
                $request = PKPApplication::getRequest();
                $link = rtrim($request->getBaseUrl(), '/') . '/' . ltrim($link, '/');
            }
            $linkHtml = "<div class='link-summary' style='margin-top:8px;'>
                    <a href='" . htmlspecialchars($link) . "' target='_blank' style='color:#004e82; font-weight:bold;'>🔗 " . $this->_getLocalizedMsg('open_link', $locale) . "</a>
                </div>";
        }

        $topicsHtml = !empty($entry['list_topics']) ? $this->_formatTopicList($locale) : '';

        return "<h4 class='topic-title' style='margin:0 0 5px 0; color:#004e82;'>{$title}</h4>
                <div class='summary'>{$answer}</div>{$topicsHtml}{$linkHtml}";
    }

    /**
     * [LUMERA] Daftar topik yang bisa ditanyakan (dari basis pengetahuan).
     * @param string $locale
     * @return string
     */
    private function _formatTopicList(string $locale): string {
        $titles = WizdamKnowledgeBase::getTopicTitles($locale);
        if (empty($titles)) {
            return '';
        }
        $items = '';
        foreach ($titles as $t) {
            $items .= '<li>' . htmlspecialchars($t) . '</li>';
        }
        return "<div class='topic-list' style='margin-top:6px;'>" . $this->_getLocalizedMsg('topics_intro', $locale)
            . "<ul style='margin:4px 0 0 18px; padding:0;'>{$items}</ul></div>";
    }

    /**
     * Get Localized Message.
     * @param string $key
     * @param string $locale
     * @param string $extraArg
     * @return string
     */
    private function _getLocalizedMsg(string $key, string $locale, string $extraArg = ''): string {
        $isIndo = ($locale === 'id_ID');
        switch ($key) {
            case 'search_fail':
                return $isIndo
                    ? 'Maaf, saya belum menemukan jawaban untuk pertanyaan itu. Coba tanyakan dengan kata kunci yang lebih spesifik.'
                    : "Sorry, I couldn't find an answer to that yet. Try asking with more specific keywords.";
            case 'topics_intro':
                return $isIndo ? 'Saya bisa membantu tentang:' : 'I can help with:';
            case 'search_success':
                return $isIndo ? 'Hasil pencarian teratas:' : 'Top search result:';
            case 'context_found':
                return $isIndo ? 'Panduan halaman ini:' : 'Guide for this page:';
            case 'greeting':
                return $isIndo ? 'Halo! Saya Asisten Lumera. Ketik sesuatu untuk mencari panduan.' : 'Hello! I am Lumera Assistant. Ask me anything about the system.';
            case 'open_link':
                return $isIndo ? 'Buka tautan' : 'Open link';
            case 'read_more':
                return $isIndo ? 'Baca Selengkapnya' : 'Read Full Article';
            default:
                return '...';
        }
    }

    /**
     * Map URL to Help Topic ID.
     * @param string $url
     * @return string|null
     */
    private function _mapUrlToTopic(string $url): ?string {
        if (strpos($url, '/manager') !== false) return 'journal/topic/000003';
        if (strpos($url, '/editor') !== false) return 'journal/topic/000002';
        if (strpos($url, '/author') !== false) return 'journal/topic/000001';
        if (strpos($url, '/reviewer') !== false) return 'journal/topic/000004';
        if (strpos($url, '/register') !== false) return 'site/topic/000002';
        return null;
    }

}
?>