<?php
declare(strict_types=1);

/**
 * @file plugins/generic/webFeed/WebFeedPlugin.inc.php
 * 
 * Copyright (c) 2017-2026 Sangia Lumera Publishing.
 * Copyright (c) 2024-2026 Rochmady and Code Lumera Team.
 * Distributed under the GNU GPL v3.
 *
 * @class WebFeedPlugin
 * @ingroup plugins_block_webFeed
 *
 * @brief Web Feeds plugin class.
 */

import('lib.pkp.classes.plugins.GenericPlugin');

class WebFeedPlugin extends GenericPlugin {

    /**
     * Get the display name of this plugin.
     * @return string
     */
    public function getDisplayName(): string {
        return __('plugins.generic.webfeed.displayName');
    }

    /**
     * Get the description of this plugin.
     * @return string
     */
    public function getDescription(): string {
        return __('plugins.generic.webfeed.description');
    }

    /**
     * Register plugin and assign hooks.
     * @param string $category
     * @param string $path
     * @return bool
     */
    public function register(string $category, string $path): bool {
        if (parent::register($category, $path)) {
            // [WIZDAM] Di level situs (root) plugin selalu aktif, tidak
            // bergantung pada status plugin di jurnal (keputusan desain).
            if ($this->getEnabled() || $this->_isSiteRequest()) {
                HookRegistry::register('TemplateManager::display', [$this, 'callbackAddLinks']);
                HookRegistry::register('PluginRegistry::loadCategory', [$this, 'callbackLoadCategory']);
                HookRegistry::register('LoadHandler', [$this, 'callbackHandleShortURL']);
            }
            return true;
        }
        return false;
    }

    /**
     * Settings for new context creation.
     * @return string|null
     */
    public function getContextSpecificPluginSettingsFile(): ?string {
        return $this->getPluginPath() . '/settings.xml';
    }

    /**
     * Register block & gateway plugins.
     * @param string $hookName
     * @param array $args
     * @return bool
     */
    public function callbackLoadCategory($hookName, $args) {
        $category = $args[0];

        switch ($category) {
            case 'blocks':
                $this->import('WebFeedBlockPlugin');
                $blockPlugin = new WebFeedBlockPlugin();
                $blockPlugin->parentPluginName = $this->getName();
                $args[1][$blockPlugin->getSeq()][$blockPlugin->getPluginPath()] = $blockPlugin;
                break;

            case 'gateways':
                $this->import('WebFeedGatewayPlugin');
                $gatewayPlugin = new WebFeedGatewayPlugin();
                $gatewayPlugin->parentPluginName = $this->getName();
                $args[1][$gatewayPlugin->getSeq()][$gatewayPlugin->getPluginPath()] = $gatewayPlugin;
                break;
        }

        return false;
    }

    /**
     * Insert RSS/Atom headers into <head>.
     * @param string $hookName
     * @param array $args
     * @return bool
     */
    public function callbackAddLinks($hookName, $args) {
        // Lumera Singleton Fallback
        $request = Application::get()->getRequest();
        $router = $request->getRouter();
        if (!($router instanceof PKPPageRouter)) {
            return false;
        }

        $templateManager = $args[0];
        $currentJournal = $templateManager->get_template_vars('currentJournal');

        // [WIZDAM] Beranda root: <link rel="alternate"> feed level situs.
        if (!$currentJournal) {
            if ($this->_isSiteRequest()) {
                $this->_addSiteFeedLinks($templateManager, $request, $router);
            }
            return false;
        }

        if (!$this->getEnabled()) {
            return false;
        }

        $requestedPage = $router->getRequestedPage($request);

        /** @var IssueDAO $issueDao */
        $issueDao = DAORegistry::getDAO('IssueDAO');
        $currentIssue = $issueDao->getCurrentIssue((int) $currentJournal->getId(), true);

        $journalId = (int) $currentJournal->getId();
        $displayPage = (string) $this->getSetting($journalId, 'displayPage');
        $journalTitle = $this->sanitize((string) $currentJournal->getLocalizedTitle());

        if (
            $currentIssue &&
            (
                $displayPage === 'all'
                || ($displayPage === 'homepage' && (empty($requestedPage) || $requestedPage === 'index' || $requestedPage === 'issue'))
                || ($displayPage === 'issue' && $displayPage === $requestedPage)
            )
        ) {
            $additionalHeadData = (string) $templateManager->get_template_vars('additionalHeadData');
            $baseUrl = rtrim((string) $currentJournal->getUrl(), '/');

            // [WIZDAM] URL publik feed/* (proxy WebFeedHandler), bukan gateway.
            $feedUrl1 = '<link rel="alternate" type="application/atom+xml" title="' . $journalTitle .
                        ' (atom+xml)" href="' . $baseUrl . '/feed/atom" />';
            $feedUrl2 = '<link rel="alternate" type="application/rdf+xml" title="' . $journalTitle .
                        ' (rdf+xml)" href="' . $baseUrl . '/feed/rss" />';
            $feedUrl3 = '<link rel="alternate" type="application/rss+xml" title="' . $journalTitle .
                        ' (rss+xml)" href="' . $baseUrl . '/feed/rss2" />';

            $templateManager->assign('additionalHeadData',
                $additionalHeadData . "\n\t" . $feedUrl1 . "\n\t" . $feedUrl2 . "\n\t" . $feedUrl3
            );
        }

        return false;
    }

    /**
     * [WIZDAM] true bila request saat ini berada di level situs (root,
     * tanpa jurnal). Aman dipanggil saat register() (router sudah dipilih
     * Dispatcher sebelum plugin generic dimuat) maupun dari CLI (false).
     * @return bool
     */
    private function _isSiteRequest(): bool {
        $request = Application::get()->getRequest();
        if (!$request) {
            return false;
        }
        $router = $request->getRouter();
        if (!$router instanceof PKPPageRouter) {
            return false;
        }
        return $router->getContext($request, 1) === null;
    }

    /**
     * [WIZDAM] Tambahkan <link rel="alternate"> feed situs di beranda root.
     * @param TemplateManager $templateManager
     * @param PKPRequest $request
     * @param PKPPageRouter $router
     */
    private function _addSiteFeedLinks($templateManager, $request, $router): void {
        $requestedPage = (string) $router->getRequestedPage($request);
        if ($requestedPage !== '' && $requestedPage !== 'index') {
            return;
        }

        $site = $request->getSite();
        $siteTitle = $this->sanitize($site ? (string) $site->getLocalizedTitle() : '');

        $atomUrl = htmlspecialchars($router->url($request, 'index', 'feed', 'atom'), ENT_QUOTES, 'UTF-8');
        $rssUrl = htmlspecialchars($router->url($request, 'index', 'feed', 'rss'), ENT_QUOTES, 'UTF-8');
        $rss2Url = htmlspecialchars($router->url($request, 'index', 'feed', 'rss2'), ENT_QUOTES, 'UTF-8');

        $links = '<link rel="alternate" type="application/atom+xml" title="' . $siteTitle . ' (atom+xml)" href="' . $atomUrl . '" />'
            . "\n\t" . '<link rel="alternate" type="application/rdf+xml" title="' . $siteTitle . ' (rdf+xml)" href="' . $rssUrl . '" />'
            . "\n\t" . '<link rel="alternate" type="application/rss+xml" title="' . $siteTitle . ' (rss+xml)" href="' . $rss2Url . '" />';

        $additionalHeadData = (string) $templateManager->get_template_vars('additionalHeadData');
        $templateManager->assign('additionalHeadData', $additionalHeadData . "\n\t" . $links);
    }

    /**
     * Support short URLs (journal/feed/atom).
     * @param string $hookName
     * @param array $args
     * @return bool
     */
    public function callbackHandleShortURL($hookName, $args) {
        if (!$this->getEnabled() && !$this->_isSiteRequest()) {
            return false;
        }

        $page = $args[0];
        $op =& $args[1];

        // URL lama dipindahkan permanen (301) ke feed/{rss|rss2|atom}.
        if ($page === 'gateway' && $op === 'plugin') {
            $request = Application::get()->getRequest();
            $router = $request->getRouter();
            if (!$router instanceof PKPPageRouter) {
                return false;
            }
            $pathArgs = $router->getRequestedArgs($request);
            if (($pathArgs[0] ?? '') === 'WebFeedGatewayPlugin') {
                $type = (string) ($pathArgs[1] ?? '');
                $targetUrl = in_array($type, ['rss', 'rss2', 'atom'], true)
                    ? $router->url($request, null, 'feed', $type)
                    : $router->url($request, null, 'index');
                header('Location: ' . $targetUrl, true, 301);
                exit();
            }
            return false;
        }

        if ($page !== 'feed') {
            return false;
        }

        // [WIZDAM] Proxy tanpa redirect: halaman feed/* ditangani
        // WebFeedHandler (di dalam plugin, tanpa folder pages/feed).
        if (!in_array($op, ['rss', 'rss2', 'atom'], true)) {
            $op = 'index';
        }

        if (!defined('HANDLER_CLASS')) {
            define('HANDLER_CLASS', 'WebFeedHandler');
        }
        $this->import('WebFeedHandler');

        return true;
    }

    /**
     * Management verbs.
     * @param array $verbs
     * @param mixed $request
     * @return array
     */
    public function getManagementVerbs(array $verbs = [], $request = null): array {
        $verbs = parent::getManagementVerbs($verbs, $request);

        if ($this->getEnabled($request)) {
            $verbs[] = ['settings', __('plugins.generic.webfeed.settings')];
        }

        return $verbs;
    }

    /**
     * Manage function.
     * @param string $verb
     * @param array $args
     * @param string|null $message
     * @param array|null $messageParams
     * @param mixed $request
     * @return bool
     */
    public function manage(string $verb, array $args, ?string &$message = null, ?array &$messageParams = null, $request = null): bool {
        if (!parent::manage($verb, $args, $message, $messageParams, $request)) {
            return false;
        }

        // Lumera Singleton Fallback
        if (!$request) {
            $request = Application::get()->getRequest();
        }

        switch ($verb) {
            case 'settings':
                $journal = $request->getJournal();
                if (!$journal) {
                    return false;
                }

                AppLocale::requireComponents(
                    LOCALE_COMPONENT_APPLICATION_COMMON,
                    LOCALE_COMPONENT_CORE_MANAGER
                );

                $templateMgr = TemplateManager::getManager($request);
                $templateMgr->register_function('plugin_url', [$this, 'smartyPluginUrl']);

                $this->import('SettingsForm');
                $form = new SettingsForm($this, (int) $journal->getId());

                if ($request->getUserVar('save')) {
                    $form->readInputData();
                    if ($form->validate()) {
                        $form->execute();
                        $request->redirect(null, null, 'plugins');
                        return false;
                    }
                }

                $form->initData();
                $form->display($request);
                return true;

            default:
                throw new \BadMethodCallException('Unknown management verb');
        }
    }

    /**
     * Clean the journal title.
     * @param string $string
     * @return string
     */
    public function sanitize($string): string {
        return htmlspecialchars(strip_tags((string) $string), ENT_QUOTES, 'UTF-8');
    }

}
?>