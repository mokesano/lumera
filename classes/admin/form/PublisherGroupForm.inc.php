<?php
declare(strict_types=1);

/**
 * @file classes/admin/form/PublisherGroupForm.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class PublisherGroupForm
 * @ingroup admin_form
 *
 * @brief Form judul grup level Penerbit untuk halaman Leadership -- dipakai
 * bersama oleh item besar (GROUP_CONTEXT_PUBLISHER_LEADERSHIP) dan katalog
 * jabatan (GROUP_CONTEXT_PUBLISHER_POSITION). Sengaja terpisah dari
 * GroupForm (manager) supaya fitur Groups milik jurnal tidak tersentuh.
 */

import('lib.pkp.classes.form.Form');
import('lib.wizdam.classes.services.PublisherLeadershipService');

class PublisherGroupForm extends Form {

    /** @var Group|null */
    public $group;

    /** @var int */
    public $context;

    /**
     * @param int $context GROUP_CONTEXT_PUBLISHER_*
     * @param Group|null $group null = buat baru
     */
    public function __construct(int $context, $group = null) {
        parent::__construct('admin/leadership/groupForm.tpl');
        $this->context = $context;
        $this->group = $group;

        $this->addCheck(new FormValidatorLocale($this, 'title', 'required', 'admin.leadership.titleRequired'));
        $this->addCheck(new FormValidatorPost($this));
    }

    /**
     * Get the names of fields for which localized data can be set.
     * @return array
     */
    public function getLocaleFieldNames() {
        return ['title'];
    }

    /**
     * Display the form.
     * @param PKPRequest|null $request
     * @param string|null $template
     */
    public function display($request = null, $template = null) {
        $isPosition = $this->context === GROUP_CONTEXT_PUBLISHER_POSITION;
        $templateMgr = TemplateManager::getManager();
        $templateMgr->assign([
            'group'      => $this->group,
            'isPosition' => $isPosition,
            'isCore'     => $this->group ? (new PublisherLeadershipService())->isCoreGroup((int) $this->group->getId()) : false,
            'updateOp'   => $isPosition ? 'updateLeadershipPosition' : 'updateLeadershipGroup',
            'editOp'     => $isPosition ? 'editLeadershipPosition' : 'editLeadershipGroup',
            'createOp'   => $isPosition ? 'createLeadershipPosition' : 'createLeadershipGroup',
            'cancelOp'   => $isPosition ? 'leadershipPositions' : 'leadership',
        ]);
        return parent::display($request, $template);
    }

    /**
     * Initialize form data.
     * @return void
     */
    public function initData() {
        if ($this->group) {
            $this->_data = ['title' => $this->group->getTitle(null)];
        }
    }

    /**
     * Read user-submitted data.
     * @return void
     */
    public function readInputData() {
        $this->readUserVars(['title']);
    }

    /**
     * Save settings.
     * @param mixed $object
     * @return Group
     */
    public function execute($object = null) {
        $service = new PublisherLeadershipService();
        $titles = (array) $this->getData('title');

        if ($this->group) {
            $service->updateGroupTitles($this->group, $titles);
        } else {
            $this->group = $service->createGroup($this->context, $titles);
        }
        return $this->group;
    }

}
?>