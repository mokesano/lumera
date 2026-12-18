<?php
declare(strict_types=1);

/**
 * @file pages/statistics/JournalStatsHandler.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Wizdam Team
 * Distributed under the GNU GPL v3.
 *
 * @class JournalStatsHandler
 * @ingroup pages_statistics
 * 
 * @brief Unified Handler untuk Halaman Standalone Statistik Jurnal & Publisher
 * @version 2.0 (Strict MVC Compliant)
 */

import('classes.handler.Handler');
import('lib.wizdam.statistics.StatsManager');

class JournalStatsHandler extends Handler {

    /**
     * Constructor 
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * Mengizinkan halaman statistik ini diakses di root (Site Level).
     * [LUMERA FIX] Sebelumnya menambahkan ContextRequiredPolicy lewat
     * import('classes.security.authorization.ContextRequiredPolicy') --
     * file itu tidak ada di classes/ (hanya di lib/pkp/), dan policy
     * tersebut justru MEWAJIBKAN konteks jurnal, kebalikan dari tujuan
     * halaman ini. Akibatnya halaman statistik root selalu gagal tampil.
     * Sekarang cukup memakai policy dasar (akses situs + HTTPS).
     * @param Request $request
     * @param array $args
     * @param array $roleAssignments
     * @return bool
     */
    public function authorize($request, $args, $roleAssignments) {
        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * [LUMERA] Rute /about/statistics di root (lihat pages/about/index.php).
     * Memakai logika yang sama dengan /statistics.
     * @param array $args
     * @param Request $request
     */
    public function statistics($args = [], $request = null) {
        $this->index((array) $args, $request);
    }

    /**
     * Menggabungkan logika Site Level dan Journal Level di satu tempat.
     * @param array $args
     * @param Request $request
     */
    public function index(array $args = [], $request = NULL) {
        if (!$request) $request = Application::get()->getRequest();
        $journal = $request->getJournal();
        $templateMgr = TemplateManager::getManager($request);

        // Fitur: Parameter refresh cache via URL (?refresh_stats=true)
        $forceRefresh = ($request->getUserVar('refresh_stats') === 'true');

        if ($journal) {
            import('classes.handler.validation.HandlerValidatorJournal');
            $this->addCheck(new HandlerValidatorJournal($this));
        }

        // Setup dasar halaman
        $this->setupTemplate($request, $journal);

        StatsManager::assignWidgetPayload($templateMgr, $journal, $forceRefresh);
        if ($journal) {
            // Tampilan Level Jurnal
            $templateMgr->display('trends/journalStats_standalone.tpl');
        } else {
            // Tampilan Level Publisher
            $templateMgr->display('trends/siteStats_standalone.tpl');
        }
    }

    /**
     * Helper untuk memuat template header/footer.
     * @param Request $request
     * @param Journal|null $journal
     */
    public function setupTemplate($request = null, $journal = null) {
        parent::setupTemplate($request);
        $templateMgr = TemplateManager::getManager($request);

        $templateMgr->assign('pageHierarchy', []);
        $templateMgr->assign(
            'pageTitle',
            $journal ? 'manager.statistics.statistics' : 'about.statistics'
        );
    }

}
?>