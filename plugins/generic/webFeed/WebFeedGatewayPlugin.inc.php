<?php
declare(strict_types=1);

/**
 * @file plugins/generic/webFeed/WebFeedGatewayPlugin.inc.php
 * 
 * Copyright (c) 2017-2026 Sangia Lumera Publishing.
 * Copyright (c) 2024-2026 Rochmady and Code Lumera Team.
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING
 *
 * @class WebFeedGatewayPlugin
 * @ingroup plugins_generic_webFeed
 *
 * @brief Gateway component of web feed plugin.
 */

import('classes.plugins.GatewayPlugin');

class WebFeedGatewayPlugin extends GatewayPlugin {

    /** @var string Name of parent plugin */
    public $parentPluginName;

    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward Compatibility
     */
    public function WebFeedGatewayPlugin() {
        if (Config::getVar('debug', 'deprecation_warnings')) {
            trigger_error(
                "Class '" . get_class($this) . "' uses deprecated constructor " . get_class($this) . "(). Please refactor to use __construct().",
                E_USER_DEPRECATED
            );
        }
        $args = func_get_args();
        call_user_func_array([$this, '__construct'], $args);
    }

    /**
     * Hide this plugin from the management interface (it's subsidiary).
     * @return bool
     */
    public function getHideManagement(): bool {
        return true;
    }

    /**
     * Get the name of this plugin.
     * @return string
     */
    public function getName(): string {
        return 'WebFeedGatewayPlugin';
    }

    /**
     * Get display name.
     * @return string
     */
    public function getDisplayName(): string {
        return __('plugins.generic.webfeed.displayName');
    }

    /**
     * Get description.
     * @return string
     */
    public function getDescription(): string {
        return __('plugins.generic.webfeed.description');
    }

    /**
     * Get the web feed plugin.
     * @return GatewayPlugin|null
     */
    public function getWebFeedPlugin() {
        return PluginRegistry::getPlugin('generic', $this->parentPluginName);
    }

    /**
     * Override the builtin to get the correct plugin path.
     * @return string
     */
    public function getPluginPath(): string {
        $plugin = $this->getWebFeedPlugin();
        return $plugin ? $plugin->getPluginPath() : '';
    }

    /**
     * Override the builtin to get the correct template path.
     * @return string
     */
    public function getTemplatePath(): string {
        $plugin = $this->getWebFeedPlugin();
        return $plugin ? $plugin->getTemplatePath() . 'templates/' : '';
    }

    /**
     * Get whether or not this plugin is enabled.
     * @return bool
     */
    public function getEnabled(): bool {
        $plugin = $this->getWebFeedPlugin();
        return $plugin ? $plugin->getEnabled() : false;
    }

    /**
     * Get the management verbs for this plugin (overridden to none).
     * @param array $verbs
     * @param Request $request
     * @return array
     */
    public function getManagementVerbs(array $verbs = [], $request = null): array {
        return [];
    }

    /**
     * Handle fetch requests for this plugin.
     * @param array $args
     * @param Request $request
     * @return bool
     */
    public function fetch($args, $request = null) {
        // Lumera Singleton Fallback
        if (!$request) {
            $request = Application::get()->getRequest();
        }
        AppLocale::requireComponents([LOCALE_COMPONENT_APPLICATION_COMMON]);

        $journal = $request->getJournal();
        if (!$journal) {
            return false;
        }

        /** @var IssueDAO $issueDao */
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $issue = $issueDao->getCurrentIssue((int) $journal->getId(), true);
        if (!$issue) {
            return false;
        }

        $webFeedPlugin = $this->getWebFeedPlugin();
        if (!$webFeedPlugin || !$webFeedPlugin->getEnabled()) {
            return false;
        }

        $type = array_shift($args);
        $typeMap = [
            'rss' => 'rss.tpl',
            'rss2' => 'rss2.tpl',
            'atom' => 'atom.tpl'
        ];
        $mimeTypeMap = [
            'rss' => 'application/rdf+xml',
            'rss2' => 'application/rss+xml',
            'atom' => 'application/atom+xml'
        ];

        if (!isset($typeMap[$type])) {
            return false;
        }

        $journalId = (int) $journal->getId();
        $displayItems = (string) $webFeedPlugin->getSetting($journalId, 'displayItems');
        $recentItems = (int) $webFeedPlugin->getSetting($journalId, 'recentItems');
        
        /** @var PublishedArticleDAO $publishedArticleDao */
        $publishedArticleDao = DAORegistry::getDAO('PublishedArticleDAO');
        $publishedArticles = [];

        if ($displayItems === 'recent' && $recentItems > 0) {
            import('lib.pkp.classes.db.DBResultRange');
            $rangeInfo = new DBResultRange($recentItems, 1);
            $publishedArticleObjects = $publishedArticleDao->getPublishedArticlesByJournalId(
                $journalId, $rangeInfo, true
            );
            
            if ($publishedArticleObjects) {
                while ($publishedArticle = $publishedArticleObjects->next()) {
                    $publishedArticles[] = $publishedArticle;
                }
            }
        } else {
            $publishedArticles = $publishedArticleDao->getPublishedArticlesInSections(
                (int) $issue->getId(), true
            );
        }

        /** @var VersionDAO $versionDao */
        $versionDao = DAORegistry::getDAO('VersionDAO');
        $version = $versionDao->getCurrentVersion();
        $versionString = $version ? $version->getVersionString() : 'Unknown';

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign('ojsVersion', $versionString);
        $templateMgr->assign('publishedArticles', $publishedArticles);
        $templateMgr->assign('journal', $journal);
        $templateMgr->assign('issue', $issue);
        $templateMgr->assign('showToc', true);

        header('Content-Type: ' . $mimeTypeMap[$type] . '; charset=utf-8');

        $templateMgr->display(
            $this->getTemplatePath() . $typeMap[$type],
            $mimeTypeMap[$type]
        );

        return true;
    }

    /**
     * [WIZDAM] Jumlah item feed level situs (root).
     */
    public const SITE_FEED_ITEMS = 27;

    /**
     * [WIZDAM] Feed level situs (root /feed/rss|rss2|atom): artikel terbit
     * terbaru dari semua jurnal aktif, urut tanggal terbit. Tidak
     * bergantung pada status aktif plugin di jurnal (keputusan desain).
     * Feed jurnal (fetch()) tidak terpengaruh.
     * @param string $type rss|rss2|atom
     * @param PKPRequest|null $request
     * @return bool
     */
    public function fetchSite(string $type, $request = null): bool {
        if (!$request) {
            $request = Application::get()->getRequest();
        }
        AppLocale::requireComponents([LOCALE_COMPONENT_APPLICATION_COMMON]);

        $typeMap = [
            'rss' => 'siteRss.tpl',
            'rss2' => 'siteRss2.tpl',
            'atom' => 'siteAtom.tpl'
        ];
        $mimeTypeMap = [
            'rss' => 'application/rdf+xml',
            'rss2' => 'application/rss+xml',
            'atom' => 'application/atom+xml'
        ];
        if (!isset($typeMap[$type])) {
            return false;
        }

        $router = $request->getRouter();
        $site = $request->getSite();
        if (!$router instanceof PKPPageRouter || !$site) {
            return false;
        }

        // Jurnal aktif (dipetakan per ID)
        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journals = [];
        $journalIterator = $journalDao->getJournals(true);
        while ($journal = $journalIterator->next()) {
            $journals[(int) $journal->getId()] = $journal;
        }

        // 27 artikel terbaru lintas jurnal: 1 query ID + 1 batch load
        /** @var PublishedArticleDAO $publishedArticleDao */
        $publishedArticleDao = DAORegistry::getDAO('PublishedArticleDAO');
        $articleIds = $publishedArticleDao->getRecentPublishedArticleIdsAcrossJournals(self::SITE_FEED_ITEMS);
        $articlesById = $publishedArticleDao->getPublishedArticlesByArticleIds($articleIds);

        /** @var IssueDAO $issueDao */
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $issues = [];
        $items = [];
        $latestDate = '';

        foreach ($articleIds as $articleId) {
            $article = $articlesById[$articleId] ?? null;
            if (!$article) continue;
            $journal = $journals[(int) $article->getJournalId()] ?? null;
            if (!$journal) continue;

            $issueId = (int) $article->getIssueId();
            if (!array_key_exists($issueId, $issues)) {
                $issues[$issueId] = $issueDao->getIssueById($issueId, (int) $journal->getId(), true);
            }
            $issue = $issues[$issueId];

            $accessStatus = (int) $article->getAccessStatus();
            $isOpen = $article->isCCLicense() && (
                $accessStatus === ARTICLE_ACCESS_OPEN
                || ($accessStatus === ARTICLE_ACCESS_ISSUE_DEFAULT && $issue && (int) $issue->getAccessStatus() === ISSUE_ACCESS_OPEN)
            );

            $issn = $journal->getSetting('printIssn') ?: $journal->getSetting('onlineIssn');

            $items[] = [
                'article' => $article,
                'journal' => $journal,
                'issue' => $issue,
                'url' => $router->url($request, $journal->getPath(), 'article', 'view', (string) $article->getBestArticleId($journal)),
                'isOpen' => $isOpen,
                'issn' => $issn ? (string) $issn : '',
            ];

            foreach ([(string) $article->getLastModified(), (string) $article->getDatePublished()] as $date) {
                if ($date !== '' && $date > $latestDate) $latestDate = $date;
            }
        }

        $siteDescription = trim(strip_tags((string) $site->getLocalizedIntro()));
        if ($siteDescription === '') {
            $siteDescription = trim(strip_tags((string) $site->getLocalizedAbout()));
        }

        /** @var VersionDAO $versionDao */
        $versionDao = DAORegistry::getDAO('VersionDAO');
        $version = $versionDao->getCurrentVersion();

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign('ojsVersion', $version ? $version->getVersionString() : 'Unknown');
        $templateMgr->assign('feedItems', $items);
        $templateMgr->assign('siteTitle', (string) $site->getLocalizedTitle());
        $templateMgr->assign('siteUrl', $router->url($request, 'index'));
        $templateMgr->assign('siteDescription', $siteDescription);
        $templateMgr->assign('siteLocale', (string) $site->getPrimaryLocale());
        $templateMgr->assign('siteContactName', (string) $site->getLocalizedContactName());
        $templateMgr->assign('siteContactEmail', (string) $site->getLocalizedContactEmail());
        $templateMgr->assign('feedSelfUrl', $router->url($request, 'index', 'feed', $type));
        $templateMgr->assign('feedUpdated', $latestDate !== '' ? $latestDate : date('Y-m-d H:i:s'));

        header('Content-Type: ' . $mimeTypeMap[$type] . '; charset=utf-8');

        $templateMgr->display(
            $this->getTemplatePath() . $typeMap[$type],
            $mimeTypeMap[$type]
        );

        return true;
    }

}
?>