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
import('lib.wizdam.lib.nlp.WizdamHelpSearch');
import('lib.wizdam.lib.nlp.WizdamChatLog');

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

    /** Kunci variabel sesi untuk konteks percakapan chatbox. */
    private const CHAT_CONTEXT_KEY = 'lumeraChatContext';

    /** Masa berlaku konteks percakapan (detik). */
    private const CHAT_CONTEXT_TTL = 900;

    /** Jumlah tombol saran pada sapaan awal. */
    private const CHIPS_GREETING = 4;

    /** Jumlah tombol saran pada daftar topik (jawaban gagal / "tentang"). */
    private const CHIPS_TOPICS = 6;

    /** Klarifikasi bila skor jawaban kedua >= rasio ini dari skor teratas. */
    private const CLARIFY_RATIO = 0.85;

    /**
     * Handle Chatbox AJAX Request.
     * @param array $args
     * @return void
     */
    public function chat($args = []): void {
        $request = PKPApplication::getRequest();
        header('Content-Type: application/json');
        if (!$request->isPost()) {
            http_response_code(403);
            echo json_encode(['error' => 'Method not allowed']);
            exit;
        }

        $query = trim(strip_tags((string) $request->getUserVar('q')));
        $context = trim((string) $request->getUserVar('context'));
        $currentLocale = AppLocale::getLocale();

        if ($query === '') {
            // Pesan pembuka (sapaan + panduan halaman): tidak dicatat, tidak dibatasi.
            $result = $this->_getOpeningResponse($context, $currentLocale);
        } elseif (mb_strlen($query) > WizdamChatLog::MAX_QUERY_LENGTH) {
            $result = $this->_simpleResult('too_long', WizdamNLP::detectLocale($query, $currentLocale), 'limit');
        } elseif (!WizdamChatLog::allowRequest((string) $request->getRemoteAddr())) {
            $result = $this->_simpleResult('rate_limited', WizdamNLP::detectLocale($query, $currentLocale), 'rate_limited');
        } else {
            $result = $this->_getBotResponse($query, $context, $currentLocale);
        }

        // Request yang ditolak pembatas tidak dicatat, agar log tidak dibanjiri spam.
        if ($query !== '' && ($result['log']['source'] ?? '') !== 'rate_limited') {
            $user = $request->getUser();
            WizdamChatLog::record([
                'session' => WizdamChatLog::sessionKey(),
                'user_id' => $user ? (int) $user->getId() : null,
                'username' => $user ? (string) $user->getUsername() : null,
                'locale' => $result['log']['locale'] ?? $currentLocale,
                'page' => (string) parse_url($context, PHP_URL_PATH),
                'query' => mb_substr($query, 0, WizdamChatLog::MAX_QUERY_LENGTH),
                'source' => $result['log']['source'] ?? 'fallback',
                'match' => $result['log']['match'] ?? null,
                'score' => isset($result['log']['score']) ? round((float) $result['log']['score'], 2) : null,
                'answered' => in_array($result['log']['source'] ?? '', ['kb', 'help'], true),
                'followup' => !empty($result['log']['followup']),
            ]);
        }

        echo json_encode(['replies' => $result['replies'], 'reply' => implode("\n", $result['replies'])]);
        exit;
    }

    /**
     * Pesan pembuka: sapaan, lalu panduan halaman sebagai pesan kedua bila ada.
     * Panduan diambil dari basis pengetahuan (field "pages"), lalu dari peta Help.
     * @param string $contextUrl
     * @param string $locale
     * @return array{replies: array, log: array}
     */
    private function _getOpeningResponse(string $contextUrl, string $locale): array {
        $greeting = $this->_getLocalizedMsg('greeting', $locale);
        $intro = "<div class='intro-text' style='margin-bottom:5px;'><i>" . $this->_getLocalizedMsg('context_found', $locale) . "</i></div>";

        $entry = ($contextUrl !== '') ? WizdamKnowledgeBase::findPageEntry($contextUrl, $locale) : null;
        if ($entry !== null) {
            return ['replies' => [$greeting, $intro . $this->_formatKbOutput($entry, $locale)], 'log' => ['source' => 'greeting']];
        }

        $topicId = $this->_mapUrlToTopic($contextUrl);
        if ($topicId !== null) {
            /** @var HelpTopicDAO|DAO $topicDao */
            $topicDao = DAORegistry::getDAO('HelpTopicDAO');
            $topic = $topicDao->getTopic($topicId);
            if ($topic !== false) {
                return ['replies' => [$greeting, $this->_formatHelpOutput($topic, $this->_getLocalizedMsg('context_found', $locale), $locale)], 'log' => ['source' => 'greeting']];
            }
        }

        $replies = [$greeting];
        $chips = $this->_suggestButtons(WizdamKnowledgeBase::getTopicChips($locale, self::CHIPS_GREETING), $this->_getLocalizedMsg('suggest_intro', $locale));
        if ($chips !== '') $replies[] = $chips;
        return ['replies' => $replies, 'log' => ['source' => 'greeting']];
    }

    /**
     * Generate Bot Response untuk pertanyaan pengguna.
     * Urutan: basis pengetahuan -> topik Help -> konteks percakapan sebelumnya
     * (untuk pertanyaan lanjutan) -> jawaban "belum menemukan" + tombol topik.
     * @param string $query
     * @param string $contextUrl
     * @param string $locale
     * @return array{replies: array, log: array}
     */
    private function _getBotResponse(string $query, string $contextUrl, string $locale): array {
        // Bahasa balasan mengikuti pertanyaan. Tanpa kata penanda bahasa,
        // kedua basis pengetahuan dicoba dan skor tertinggi yang dipakai.
        $detected = WizdamNLP::detectLocale($query, '');
        if ($detected !== '') {
            $locale = $detected;
        }

        $context = $this->_getChatContext();
        $isFollowUp = $context !== null && $this->_isFollowUp($query);

        $answer = null;
        if ($isFollowUp) {
            // Pertanyaan lanjutan ("lalu bagaimana caranya?"): gabungkan dengan topik sebelumnya.
            $answer = $this->_answer($query . ' ' . $context['title'], $detected, $contextUrl, $context['locale']);
            if ($answer !== null) {
                $answer['log']['followup'] = true;
            }
        }
        if ($answer === null) {
            $answer = $this->_answer($query, $detected, $contextUrl, $locale);
        }

        if ($answer === null) {
            return [
                'replies' => array_values(array_filter([$this->_getLocalizedMsg('search_fail', $locale, $query), $this->_formatTopicList($locale)])),
                'log' => ['source' => 'fallback', 'locale' => $locale],
            ];
        }

        if (in_array($answer['log']['source'], ['kb', 'help'], true)) {
            $this->_setChatContext((string) $answer['log']['match'], (string) $answer['log']['locale']);
        }
        return $answer;
    }

    /**
     * Cari jawaban: basis pengetahuan dulu (dengan klarifikasi bila dua jawaban
     * sama kuat), lalu topik Help.
     * @param string $query
     * @param string $detected locale terdeteksi ('' = tidak jelas)
     * @param string $contextUrl
     * @param string $locale locale balasan
     * @return array|null {replies, log}
     */
    private function _answer(string $query, string $detected, string $contextUrl, string $locale): ?array {
        $candidates = ($detected === '')
            ? ['id_ID', 'en_US']
            : [$detected, ($detected === 'id_ID') ? 'en_US' : 'id_ID'];

        $ranked = [];
        $rankedLocale = $locale;
        foreach ($candidates as $candidate) {
            $list = WizdamKnowledgeBase::rankMatches($query, $candidate, $contextUrl);
            if (!empty($list) && (empty($ranked) || $list[0]['score'] > $ranked[0]['score'])) {
                $ranked = $list;
                $rankedLocale = $candidate;
                if ($detected !== '') break; // bahasa jelas: hasil pertama cukup
            }
        }

        if (!empty($ranked)) {
            $top = $ranked[0];
            $second = $ranked[1] ?? null;
            if ($second !== null
                && $second['score'] >= self::CLARIFY_RATIO * $top['score']
                && empty($top['entry']['meta']) && empty($second['entry']['meta'])) {
                $titles = [(string) $top['entry']['title'], (string) $second['entry']['title']];
                $chips = [WizdamKnowledgeBase::chipFor($top['entry']), WizdamKnowledgeBase::chipFor($second['entry'])];
                return [
                    'replies' => [$this->_getLocalizedMsg('clarify', $rankedLocale), $this->_suggestButtons($chips, '')],
                    'log' => ['source' => 'clarify', 'match' => implode(' | ', $titles), 'score' => $top['score'], 'locale' => $rankedLocale],
                ];
            }
            $replies = [$this->_formatKbOutput($top['entry'], $rankedLocale)];
            if (!empty($top['entry']['list_topics'])) {
                $replies[] = $this->_formatTopicList($rankedLocale);
            }
            return [
                'replies' => array_values(array_filter($replies)),
                'log' => ['source' => 'kb', 'match' => (string) $top['entry']['title'], 'score' => $top['score'], 'locale' => $rankedLocale],
            ];
        }

        /** @var HelpTopicDAO|DAO $topicDao */
        $topicDao = DAORegistry::getDAO('HelpTopicDAO');
        $topic = WizdamHelpSearch::findBestTopic($query, $topicDao, $locale);
        if ($topic !== null) {
            return [
                'replies' => [$this->_formatHelpOutput($topic, $this->_getLocalizedMsg('search_success', $locale), $locale, $query)],
                'log' => ['source' => 'help', 'match' => (string) $topic->getTitle(), 'locale' => $locale],
            ];
        }
        return null;
    }

    /**
     * Apakah pertanyaan berupa lanjutan dari topik sebelumnya?
     * Ciri: pendek dan memuat kata penunjuk/penyambung.
     * @param string $query
     * @return bool
     */
    private function _isFollowUp(string $query): bool {
        static $markers = ['lalu', 'terus', 'kemudian', 'selanjutnya', 'itu', 'tersebut', 'caranya', 'kalau',
            'gimana', 'berapa lama', 'bagaimana dengan', 'then', 'it', 'that', 'those', 'how long', 'what about', 'and if'];
        $tokens = WizdamKnowledgeBase::tokenize($query);
        if (count($tokens) > 6) {
            return false;
        }
        $lower = ' ' . implode(' ', $tokens) . ' ';
        foreach ($markers as $m) {
            if (strpos($lower, ' ' . $m . ' ') !== false) return true;
        }
        return false;
    }

    /**
     * Konteks percakapan terakhir dari sesi (null bila tidak ada/kedaluwarsa).
     * @return array|null {title, locale, time}
     */
    private function _getChatContext(): ?array {
        $session = $this->_getSession();
        $ctx = $session ? $session->getSessionVar(self::CHAT_CONTEXT_KEY) : null;
        if (!is_array($ctx) || empty($ctx['title']) || (time() - (int) ($ctx['time'] ?? 0)) > self::CHAT_CONTEXT_TTL) {
            return null;
        }
        return $ctx;
    }

    /**
     * Simpan topik jawaban terakhir ke sesi.
     * @param string $title
     * @param string $locale
     * @return void
     */
    private function _setChatContext(string $title, string $locale): void {
        $session = $this->_getSession();
        if ($session && $title !== '') {
            $session->setSessionVar(self::CHAT_CONTEXT_KEY, ['title' => $title, 'locale' => $locale, 'time' => time()]);
        }
    }

    /**
     * @return Session|null
     */
    private function _getSession() {
        if (!class_exists('SessionManager')) return null;
        $manager = SessionManager::getManager();
        return $manager ? $manager->getUserSession() : null;
    }

    /**
     * Hasil sederhana berisi satu pesan.
     * @param string $msgKey
     * @param string $locale
     * @param string $source
     * @return array{replies: array, log: array}
     */
    private function _simpleResult(string $msgKey, string $locale, string $source): array {
        return ['replies' => [$this->_getLocalizedMsg($msgKey, $locale)], 'log' => ['source' => $source, 'locale' => $locale]];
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
        // [LUMERA] Pipeline WizdamNLP yang sama dengan pencarian: kalimat dinilai
        // dari jumlah term pertanyaan (stem/sinonim) yang dikandungnya.
        $plain = WizdamHelpSearch::plainText($html);
        if ($plain === '') {
            return '';
        }

        $lang = WizdamHelpSearch::getHelpLang();
        $sentences = preg_split('/(?<=[.!?])\s+/u', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [$plain];
        $terms = array_unique(WizdamNLP::analyze($query, $lang));

        $scores = [];
        if (!empty($terms)) {
            foreach ($sentences as $idx => $sentence) {
                $score = count(array_intersect($terms, array_unique(WizdamNLP::analyze($sentence, $lang))));
                if ($score > 0) {
                    $scores[$idx] = $score;
                }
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


        return "<h4 class='topic-title' style='margin:0 0 5px 0; color:#004e82;'>{$title}</h4>
                <div class='summary'>{$answer}</div>{$linkHtml}";
    }

    /**
     * [LUMERA] Daftar topik yang bisa ditanyakan (dari basis pengetahuan).
     * @param string $locale
     * @return string
     */
    private function _formatTopicList(string $locale): string {
        return $this->_suggestButtons(
            WizdamKnowledgeBase::getTopicChips($locale, self::CHIPS_TOPICS),
            $this->_getLocalizedMsg('topics_intro', $locale)
        );
    }

    /**
     * [LUMERA] Tombol saran yang bisa diklik, sebagai gelembung tersendiri
     * (class "chat-chips"; chatbox menampilkannya tanpa latar gelembung).
     * Tombol memakai label pendek; data-q = judul entri yang dikirim saat diklik.
     * @param array $chips daftar ['label' => ..., 'q' => ...]
     * @param string $intro teks kecil di atas tombol (boleh kosong)
     * @return string
     */
    private function _suggestButtons(array $chips, string $intro): string {
        $buttons = '';
        foreach ($chips as $chip) {
            $label = trim((string) ($chip['label'] ?? ''));
            $q = trim((string) ($chip['q'] ?? $label));
            if ($label === '' || $q === '') continue;
            $buttons .= "<button type='button' class='chat-suggest' data-q='" . htmlspecialchars($q, ENT_QUOTES)
                . "' title='" . htmlspecialchars($q, ENT_QUOTES) . "'>" . htmlspecialchars($label, ENT_QUOTES) . "</button>";
        }
        if ($buttons === '') {
            return '';
        }
        $introHtml = ($intro !== '') ? "<div class='chat-chips-intro'>" . htmlspecialchars($intro) . "</div>" : '';
        return "<div class='chat-chips'>{$introHtml}<div class='chat-suggest-list'>{$buttons}</div></div>";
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
            case 'suggest_intro':
                return $isIndo ? 'Contoh topik:' : 'Try asking about:';
            case 'clarify':
                return $isIndo ? 'Maksud Anda yang mana?' : 'Which one do you mean?';
            case 'too_long':
                return $isIndo
                    ? 'Pertanyaan terlalu panjang. Mohon ringkas menjadi maksimal ' . WizdamChatLog::MAX_QUERY_LENGTH . ' karakter.'
                    : 'Your question is too long. Please shorten it to at most ' . WizdamChatLog::MAX_QUERY_LENGTH . ' characters.';
            case 'rate_limited':
                return $isIndo
                    ? 'Terlalu banyak pertanyaan dalam waktu singkat. Silakan coba lagi sebentar lagi.'
                    : 'Too many questions in a short time. Please try again in a moment.';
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
     * Map URL to Help Topic ID (cadangan bila tidak ada FAQ untuk halaman itu).
     * [LUMERA] ID topik diperbaiki sesuai isi file Help, dan peran dicocokkan
     * sebagai segmen path utuh (/ISLE/editor/..., bukan sekadar mengandung "editor").
     * @param string $url
     * @return string|null
     */
    private function _mapUrlToTopic(string $url): ?string {
        static $map = [
            'manager' => 'journal/topic/000001',       // Management Pages
            'editor' => 'editorial/topic/000001',      // Editor's Role
            'sectionEditor' => 'editorial/topic/000004', // Section Editor's Role
            'reviewer' => 'editorial/topic/000008',    // Reviewer's Role
            'author' => 'editorial/topic/000009',      // Author's Role
            'copyeditor' => 'editorial/topic/000012',  // Copyeditor's Role
            'layoutEditor' => 'editorial/topic/000013', // Layout Editor's Role
            'proofreader' => 'editorial/topic/000014', // Proofreader's Role
            'register' => 'user/topic/000003',         // Register and Profile
            'admin' => 'site/topic/000000',            // Site Administration
        ];
        $segments = array_values(array_filter(explode('/', (string) parse_url($url, PHP_URL_PATH)), 'strlen'));
        // Peran ada di awal path, setelah path jurnal, atau setelah "user" (/ISLE/user/register).
        foreach (array_slice($segments, 0, 3) as $segment) {
            if (isset($map[$segment])) return $map[$segment];
        }
        return null;
    }

}
?>