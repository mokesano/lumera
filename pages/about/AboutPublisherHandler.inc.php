<?php
declare(strict_types=1);

/**
 * @file pages/about/AboutPublisherHandler.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class AboutPublisherHandler
 * @ingroup pages_about
 *
 * @brief Handler KHUSUS level Publisher/Site -- terpisah total dari
 * AboutJournalHandler (yang berurusan dengan konteks Jurnal). Semua tugas "about" untuk
 * konteks site/publisher (index, contact, sitemap, mission, history,
 * leadership, award) ditangani di sini -- AboutJournalHandler tidak lagi
 * punya kode untuk konteks ini sama sekali.
 */

import('pages.about.AboutHandler');

class AboutPublisherHandler extends AboutHandler {

    /**
     * [LUMERA] ATURAN TEGAS: halaman Penerbit HANYA berlaku di root.
     * Op Penerbit yang punya padanan resmi di level Jurnal dialihkan (301)
     * ke padanan tersebut saat diminta dalam konteks jurnal -- bukan
     * menampilkan konten Penerbit di dalam jurnal. Key = op yang sudah
     * dinormalisasi (huruf kecil, tanpa tanda hubung), value = op tujuan
     * di AboutJournalHandler.
     */
    private const JOURNAL_EQUIVALENT_OPS = [
        'history' => 'journal-history',
        'contact' => 'contact-editorial-office',
    ];

    /**
     * [LUMERA] Titik pusat penegakan aturan "slug Penerbit hanya berlaku
     * di root". Dipanggil router (PKPRouter::_authorizeInitializeAndCallRequest)
     * SEBELUM method op dijalankan, untuk SETIAP op yang diarahkan
     * pages/about/index.php ke handler ini -- termasuk halaman Penerbit
     * dinamis /about/{slug} yang akan datang, sehingga aturan ini tidak
     * perlu diulang di tiap method.
     * @param PKPRequest $request
     * @param array|null $args
     */
    public function initialize($request, $args = null) {
        parent::initialize($request, $args);
        $this->_enforceSiteContext($request);
    }

    /**
     * [LUMERA] Jika op Penerbit diminta dalam konteks jurnal:
     * - op yang punya padanan jurnal (history, contact) -> 301 ke padanan
     *   jurnalnya (journal-history, contact-editorial-office);
     * - op Penerbit lainnya -> 301 ke URL yang sama di root (site).
     * Di root, method ini tidak melakukan apa-apa.
     * @param PKPRequest $request
     */
    private function _enforceSiteContext($request): void {
        if (!$request->getJournal()) return;

        $router = $request->getRouter();
        if (!($router instanceof PKPPageRouter)) return;
        $op = (string) $router->getRequestedOp($request);
        $op = preg_replace('/[^A-Za-z0-9-]/', '', $op);
        $normalizedOp = strtolower(str_replace('-', '', $op));

        if (isset(self::JOURNAL_EQUIVALENT_OPS[$normalizedOp])) {
            $targetUrl = $request->url(null, 'about', self::JOURNAL_EQUIVALENT_OPS[$normalizedOp]);
        } else {
            $targetUrl = $request->url('index', 'about', $op !== '' ? $op : null);
        }

        header("Location: $targetUrl", true, 301);
        exit();
    }

    /**
     * Memuat dependensi antarmuka dan Locale
     * @param bool $subclass
     */
    public function setupTemplate($subclass = false) {
        parent::setupTemplate();
        $templateMgr = TemplateManager::getManager();
        $request = Application::get()->getRequest();

        AppLocale::requireComponents(LOCALE_COMPONENT_APP_MANAGER, LOCALE_COMPONENT_CORE_MANAGER);
        $templateMgr->setCacheability(CACHEABILITY_PUBLIC);

        if ($subclass) {
            $templateMgr->assign('pageHierarchy', [[$request->url(null, 'about'), 'about.aboutThePublisher']]);
        }
    }

    /**
     * Display about index page (Site/Publisher root).
     * HANYA UNTUK KONTEKS SITE/PUBLISHER. Versi Jurnal ada di
     * AboutJournalHandler::index().
     * @param array $args
     * @param PKPRequest $request
     */
    public function contact($args = [], $request = null) {
        $this->validate();
        $this->setupTemplate(true);

        if (!$request) $request = Application::get()->getRequest();

        $templateMgr = TemplateManager::getManager($request);
        $site = $request->getSite();

        $templateMgr->assign('pageTitle', 'about.contact');
        $templateMgr->assign([
            'sitePrincipalContactName'  => $site->getLocalizedData('contactName'),
            'sitePrincipalContactEmail' => $site->getLocalizedData('contactEmail'),
            'siteMailingAddress'        => $site->getLocalizedData('contactMailingAddress'),
        ]);

        $templateMgr->display('about/contact.tpl');
    }

    /**
     * Menangkap URL lama 'aboutThisPublishingSystem' dalam konteks
     * Site/Publisher dan mengalihkannya (301) ke halaman utama situs.
     * HANYA UNTUK KONTEKS SITE/PUBLISHER. Versi Jurnal ada di
     * AboutJournalHandler::aboutThisPublishingSystem().
     * @param array $args
     * @param PKPRequest $request
     */
    public function aboutThisPublishingSystem($args, $request = null) {
        $this->validate();

        if (!$request) $request = Application::get()->getRequest();

        $baseUrl = $request->getBaseUrl();
        header("Location: $baseUrl", true, 301);
        exit();
    }

    /**
     * Menampilkan halaman statis Penerbit (Misi).
     * Rute: /about/mission
     * @param array $args
     * @param PKPRequest $request
     */
    public function mission($args, $request = null) {
        if (!$request) $request = Application::get()->getRequest();
        $this->_renderPublisherPage($request, 'about.publisher.mission', 'publisherMission');
    }

    /**
     * Menampilkan halaman statis Penerbit (Sejarah).
     * Rute: /about/history
     * @param PKPRequest $request
     */
    public function history($args, $request = null) {
        if (!$request) $request = Application::get()->getRequest();
        $this->_renderPublisherPage($request, 'about.publisher.history', 'publisherHistory');
    }

    /**
     * Menampilkan halaman Kepemimpinan Penerbit.
     * Rute: /about/leadership            -> daftar item (Founder, Board of
     *                                       Directors, dst.) beserta orangnya
     *       /about/leadership/{userId}   -> profil (bio) satu orang
     *
     * Teks lama 'publisherLeaderships' (Admin > About Publisher Settings)
     * tetap dipakai sebagai paragraf pembuka. Data orang dan jabatan
     * dikelola di Admin > Publisher Leadership (AdminLeadershipHandler),
     * lihat PublisherLeadershipService.
     * @param array $args
     * @param PKPRequest $request
     */
    public function leadership($args, $request = null) {
        if (!$request) $request = Application::get()->getRequest();
        $this->validate();
        $this->setupTemplate(true);

        import('lib.wizdam.classes.services.PublisherLeadershipService');
        $service = new PublisherLeadershipService();
        $templateMgr = TemplateManager::getManager($request);

        // /about/leadership/{userId} -> profil satu orang.
        $userId = isset($args[0]) ? (int) $args[0] : 0;
        if ($userId > 0) {
            $this->_leadershipBio($request, $service, $userId);
            return;
        }

        import('lib.wizdam.classes.services.PublisherProfileService');
        $templateMgr->assign([
            'publisher'   => (new PublisherProfileService())->getProfile(),
            'pageContent' => $request->getSite()->getLocalizedSetting('publisherLeaderships'),
            'sections'    => $service->getDisplayData(),
        ]);
        $templateMgr->display('about/leadership.tpl');
    }

    /**
     * Profil satu orang Leadership. Hanya user yang tercantum (dan tampil)
     * di salah satu item Leadership yang boleh dibuka; selain itu kembali
     * ke daftar Leadership.
     * @param PKPRequest $request
     * @param PublisherLeadershipService $service
     * @param int $userId
     */
    private function _leadershipBio($request, $service, int $userId): void {
        if (!$service->isLeadershipMember($userId, true)) {
            $request->redirect(null, 'about', 'leadership');
        }

        /** @var UserDAO $userDao */
        $userDao = DAORegistry::getDAO('UserDAO');
        $user = $userDao->getById($userId);
        if (!$user) {
            $request->redirect(null, 'about', 'leadership');
        }

        $country = null;
        if ($user->getCountry() != '') {
            /** @var CountryDAO $countryDao */
            $countryDao = DAORegistry::getDAO('CountryDAO');
            $country = $countryDao->getCountry($user->getCountry());
        }

        $positionsByUser = $service->getPositionTitlesByUser();
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->append('pageHierarchy', [$request->url(null, 'about', 'leadership'), 'about.publisher.leadership']);
        $templateMgr->assign([
            'user'      => $user,
            'country'   => $country,
            'positions' => $positionsByUser[$userId] ?? [],
        ]);
        $templateMgr->display('about/leadershipBio.tpl');
    }

    /**
     * Menampilkan halaman statis Penerbit (Penghargaan).
     * Rute: /about/award
     * @param array $args
     * @param PKPRequest $request
     */
    public function awards($args, $request = null) {
        if (!$request) $request = Application::get()->getRequest();
        $this->_renderPublisherPage($request, 'about.publisher.award', 'publisherAwards');
    }

    /**
     * Menampilkan halaman statis Penerbit (Kebijakan Pembaruan Crossmark).
     * Rute: /about/crossmarkPolicy -- URL INI yang didaftarkan (dengan DOI
     * dari pengaturan crossmarkPolicyDoi, lihat AboutSiteForm) ke Crossref
     * sebagai halaman kebijakan Crossmark resmi Penerbit -- isinya
     * mencakup kebijakan editorial, panduan etik, cara pembaca melaporkan
     * masalah, dan kondisi pembaruan/retraksi pasca-publikasi, sesuai
     * panduan resmi Crossref (crossmark-policy-page).
     * @param array $args
     * @param PKPRequest $request
     */
    public function crossmarkPolicy($args, $request = null) {
        if (!$request) $request = Application::get()->getRequest();
        $this->_renderPublisherPage($request, 'about.publisher.crossmarkPolicy', 'crossmarkPolicyText');
    }

    /**
     * Helper bersama untuk keempat halaman statis Penerbit di atas --
     * satu template generik (about/publisherPage.tpl), dibedakan lewat
     * $pageTitleKey + $pageContent.
     * @param PKPRequest $request
     * @param string $pageTitleKey
     * @param string $settingName
     */
    private function _renderPublisherPage($request, string $pageTitleKey, string $settingName): void {
        $this->validate();
        $this->setupTemplate(true);

        $templateMgr = TemplateManager::getManager($request);
        $site = $request->getSite();

        // [BARU] Identitas resmi Penerbit
        import('lib.wizdam.classes.services.PublisherProfileService');
        $templateMgr->assign('publisher', (new PublisherProfileService())->getProfile());
        $templateMgr->assign('pageTitleKey', $pageTitleKey);
        $templateMgr->assign('pageContent', $site->getLocalizedSetting($settingName));

        $templateMgr->display('about/publisherPage.tpl');
    }

}
?>