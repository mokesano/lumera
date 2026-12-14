<?php
declare(strict_types=1);

/**
 * @file plugins/generic/webFeed/WebFeedHandler.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Lumera Publishing.
 * Copyright (c) 2024-2026 Rochmady and Code Lumera Team.
 * Distributed under the GNU GPL v3.
 *
 * @class WebFeedHandler
 * @ingroup plugins_generic_webFeed
 *
 * @brief [WIZDAM] Proxy halaman feed/* (feed/rss, feed/rss2, feed/atom).
 * Dipasang oleh WebFeedPlugin::callbackHandleShortURL() lewat hook
 * LoadHandler, sehingga tidak perlu folder pages/feed. Feed disajikan
 * langsung oleh WebFeedGatewayPlugin::fetch() tanpa redirect, jadi URL
 * gateway/plugin/WebFeedGatewayPlugin/* tidak tampil ke publik.
 */

import('classes.handler.Handler');

class WebFeedHandler extends Handler {

    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * feed (tanpa format) -> beranda jurnal, sama seperti perilaku lama.
     * @param array $args
     * @param PKPRequest|null $request
     */
    public function index($args = [], $request = null) {
        if (!$request) $request = Application::get()->getRequest();
        $request->redirect(null, 'index');
    }

    /**
     * feed/rss -> RSS 1.0 (RDF)
     * @param array $args
     * @param PKPRequest|null $request
     */
    public function rss($args = [], $request = null) {
        $this->_serveFeed('rss', $request);
    }

    /**
     * feed/rss2 -> RSS 2.0
     * @param array $args
     * @param PKPRequest|null $request
     */
    public function rss2($args = [], $request = null) {
        $this->_serveFeed('rss2', $request);
    }

    /**
     * feed/atom -> Atom
     * @param array $args
     * @param PKPRequest|null $request
     */
    public function atom($args = [], $request = null) {
        $this->_serveFeed('atom', $request);
    }

    /**
     * Sajikan feed lewat gateway plugin yang sudah ada (isi & header
     * Content-Type ditangani WebFeedGatewayPlugin::fetch()).
     * Validasi sama dengan GatewayHandler::plugin().
     * @param string $type rss|rss2|atom
     * @param PKPRequest|null $request
     */
    protected function _serveFeed(string $type, $request = null): void {
        if (!$request) $request = Application::get()->getRequest();
        $this->validate();

        $plugins = PluginRegistry::loadCategory('gateways');
        $plugin = $plugins['WebFeedGatewayPlugin'] ?? null;

        // Feed level situs, artikel terbaru dari semua jurnal aktif.
        $served = false;
        if ($plugin) {
            $served = $request->getJournal()
                ? $plugin->fetch([$type], $request)
                : $plugin->fetchSite($type, $request);
        }

        if (!$served) {
            $request->redirect(null, 'index');
        }
    }

}
?>