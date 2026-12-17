<?php
declare(strict_types=1);

/**
 * @file pages/admin/AdminLeadershipHandler.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class AdminLeadershipHandler
 * @ingroup pages_admin
 *
 * @brief Pengelolaan halaman Leadership Penerbit (/about/leadership) oleh
 * Site Admin. Meniru alur Groups milik manager jurnal (groups,
 * groupMembership, addMembership, ...) tetapi seluruh data dikunci ke level
 * Penerbit (ASSOC_TYPE_SITE) lewat PublisherLeadershipService.
 *
 * - Item besar (Founder, Board of Directors, + item buatan admin):
 *   leadership, createLeadershipGroup, editLeadershipGroup,
 *   updateLeadershipGroup, deleteLeadershipGroup, moveLeadershipGroup.
 * - Anggota item: leadershipMembers, addLeadershipMember,
 *   deleteLeadershipMember, moveLeadershipMember.
 * - Katalog jabatan: leadershipPositions, createLeadershipPosition,
 *   editLeadershipPosition, updateLeadershipPosition,
 *   deleteLeadershipPosition, moveLeadershipPosition.
 * - Jabatan per orang: leadershipMemberPositions,
 *   saveLeadershipMemberPositions.
 */

import('pages.admin.AdminHandler');
import('lib.wizdam.classes.services.PublisherLeadershipService');
import('classes.notification.NotificationManager');

class AdminLeadershipHandler extends AdminHandler {

    /** @var PublisherLeadershipService */
    private $service;

    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        $this->service = new PublisherLeadershipService();
    }

    //
    // Item besar
    //

    /**
     * Daftar item besar halaman Leadership.
     * @param array $args
     * @param PKPRequest $request
     */
    public function leadership($args, $request) {
        $this->validate();
        $this->setupTemplate(true);

        $coreIds = array_map('intval', array_values($this->service->ensureCoreGroups()));

        $groups = [];
        foreach ($this->service->getGroups(GROUP_CONTEXT_PUBLISHER_LEADERSHIP) as $group) {
            $memberCount = 0;
            $memberships = $this->service->getMemberships((int) $group->getId());
            while ($memberships->next()) $memberCount++;
            $groups[] = [
                'group'       => $group,
                'isCore'      => in_array((int) $group->getId(), $coreIds, true),
                'memberCount' => $memberCount,
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $this->_addDragDropScripts($templateMgr);
        $templateMgr->assign('groups', $groups);
        $templateMgr->assign('positionCount', count($this->service->getGroups(GROUP_CONTEXT_PUBLISHER_POSITION)));
        $templateMgr->display('admin/leadership/groups.tpl');
    }

    /**
     * Create/edit Leadership Group (item besar) form. 
     * Rute: /admin/leadershipGroup/{groupId?}
     * @param array $args
     * @param PKPRequest $request
     */
    public function createLeadershipGroup($args, $request) {
        $this->_editGroup(GROUP_CONTEXT_PUBLISHER_LEADERSHIP, 0, $request);
    }

    /**
     * Edit Leadership Group (item besar) form. 
     * Rute: /admin/leadershipGroup/{groupId}
     * @param array $args
     * @param PKPRequest $request
     */
    public function editLeadershipGroup($args, $request) {
        $this->_editGroup(GROUP_CONTEXT_PUBLISHER_LEADERSHIP, (int) ($args[0] ?? 0), $request);
    }

    /**
     * Save Leadership Group (item besar) form (POST).
     * Rute: /admin/updateLeadershipGroup
     * @param array $args
     * @param PKPRequest $request
     */
    public function updateLeadershipGroup($args, $request) {
        $this->_updateGroup(GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
    }

    /**
     * Hapus item besar. Founder dan Board of Directors ditolak.
     * @param array $args
     * @param PKPRequest $request
     */
    public function deleteLeadershipGroup($args, $request) {
        $this->validate();
        $group = $this->service->getGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_LEADERSHIP);
        if ($group && !$this->service->deleteGroup($group)) {
            $this->_notify($request, NOTIFICATION_TYPE_ERROR, 'admin.leadership.coreGroupLocked');
        }
        $request->redirect(null, null, 'leadership');
    }

    /**
     * Naik/turun (panah) atau seret-lepas.
     * @param array $args
     * @param PKPRequest $request
     */
    public function moveLeadershipGroup($args, $request) {
        $this->_moveGroup(GROUP_CONTEXT_PUBLISHER_LEADERSHIP, 'leadership', $request);
    }

    //
    // Anggota item besar
    //

    /**
     * Daftar anggota satu item besar, beserta jabatannya.
     * @param array $args
     * @param PKPRequest $request
     */
    public function leadershipMembers($args, $request) {
        $this->validate();
        $group = $this->_requireGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
        $this->setupTemplate(true);
        $this->_appendHierarchy($request, $group);

        $positionsByUser = $this->service->getPositionTitlesByUser();
        $members = [];
        $memberships = $this->service->getMemberships((int) $group->getId());
        while ($membership = $memberships->next()) {
            $user = $membership->getUser();
            if (!$user) continue;
            $members[] = [
                'user'      => $user,
                'positions' => $positionsByUser[(int) $user->getId()] ?? [],
            ];
        }

        $templateMgr = TemplateManager::getManager($request);
        $this->_addDragDropScripts($templateMgr);
        $templateMgr->assign('group', $group);
        $templateMgr->assign('members', $members);
        $templateMgr->display('admin/leadership/members.tpl');
    }

    /**
     * Tanpa userId: tampilkan pencarian user terdaftar (seluruh aplikasi).
     * Dengan userId: tambahkan user ke item besar.
     * @param array $args
     * @param PKPRequest $request
     */
    public function addLeadershipMember($args, $request) {
        $this->validate();
        $group = $this->_requireGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
        $userId = isset($args[1]) ? (int) $args[1] : 0;

        /** @var UserDAO $userDao */
        $userDao = DAORegistry::getDAO('UserDAO');

        if ($userId > 0) {
            if ($userDao->getById($userId)) {
                $this->service->addMember($group, $userId);
            }
            $request->redirect(null, null, 'leadershipMembers', (int) $group->getId());
            return;
        }

        $this->setupTemplate(true);
        $this->_appendHierarchy($request, $group);

        $searchType = USER_FIELD_NONE;
        $searchMatch = null;
        $search = $searchQuery = trim((string) $request->getUserVar('search'));
        $searchInitial = trim((string) $request->getUserVar('searchInitial'));
        if (!preg_match('/^[A-Z]$/i', $searchInitial)) $searchInitial = '';

        if ($search !== '') {
            $searchType = trim((string) $request->getUserVar('searchField'));
            $allowedFields = [USER_FIELD_FIRSTNAME, USER_FIELD_LASTNAME, USER_FIELD_USERNAME, USER_FIELD_EMAIL];
            if (!in_array($searchType, $allowedFields)) $searchType = USER_FIELD_LASTNAME;
            $searchMatch = trim((string) $request->getUserVar('searchMatch'));
            if (!in_array($searchMatch, ['is', 'contains', 'startsWith'], true)) $searchMatch = 'contains';
        } elseif ($searchInitial !== '') {
            $searchInitial = PKPString::strtoupper($searchInitial);
            $searchType = USER_FIELD_INITIAL;
            $search = $searchInitial;
        }

        $rangeInfo = $this->getRangeInfo('users');
        $users = $userDao->getUsersByField($searchType, $searchMatch, $search, false, $rangeInfo);

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'group'         => $group,
            'users'         => $users,
            'searchField'   => $searchType === USER_FIELD_NONE ? null : $searchType,
            'searchMatch'   => $searchMatch,
            'search'        => $searchQuery,
            'searchInitial' => $searchInitial,
            'fieldOptions'  => [
                USER_FIELD_FIRSTNAME => 'user.firstName',
                USER_FIELD_LASTNAME  => 'user.lastName',
                USER_FIELD_USERNAME  => 'user.username',
                USER_FIELD_EMAIL     => 'user.email',
            ],
            'alphaList'     => explode(' ', __('common.alphaList')),
        ]);
        $templateMgr->display('admin/leadership/selectUser.tpl');
    }

    /**
     * Hapus anggota item besar.
     * @param array $args
     * @param PKPRequest $request
     */
    public function deleteLeadershipMember($args, $request) {
        $this->validate();
        $group = $this->_requireGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
        $this->service->removeMember($group, (int) ($args[1] ?? 0));
        $request->redirect(null, null, 'leadershipMembers', (int) $group->getId());
    }

    /**
     * Naik/turun (panah) atau seret-lepas.
     * @param array $args
     * @param PKPRequest $request
     */
    public function moveLeadershipMember($args, $request) {
        $this->validate();
        $group = $this->_requireGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
        $direction = trim((string) $request->getUserVar('d'));
        $this->service->moveMember(
            $group,
            (int) $request->getUserVar('id'),
            $direction,
            (int) $request->getUserVar('prevId')
        );
        if ($direction !== '') {
            $request->redirect(null, null, 'leadershipMembers', (int) $group->getId());
        }
    }

    //
    // Katalog jabatan
    //

    /**
     * Daftar jabatan (katalog).
     * @param array $args
     * @param PKPRequest $request
     */
    public function leadershipPositions($args, $request) {
        $this->validate();
        $this->setupTemplate(true);
        TemplateManager::getManager($request)->append('pageHierarchy', [$request->url(null, 'admin', 'leadership'), 'admin.leadership']);

        $positions = [];
        foreach ($this->service->getGroups(GROUP_CONTEXT_PUBLISHER_POSITION) as $position) {
            $holderCount = 0;
            $memberships = $this->service->getMemberships((int) $position->getId());
            while ($memberships->next()) $holderCount++;
            $positions[] = ['group' => $position, 'holderCount' => $holderCount];
        }

        $templateMgr = TemplateManager::getManager($request);
        $this->_addDragDropScripts($templateMgr);
        $templateMgr->assign('positions', $positions);
        $templateMgr->display('admin/leadership/positions.tpl');
    }

    /**
     * Create/edit Leadership Position (jabatan) form. 
     * Rute: /admin/leadershipPosition/{groupId?}
     * @param array $args
     * @param PKPRequest $request
     */
    public function createLeadershipPosition($args, $request) {
        $this->_editGroup(GROUP_CONTEXT_PUBLISHER_POSITION, 0, $request);
    }

    /**
     * Edit Leadership Position (jabatan) form. 
     * Rute: /admin/leadershipPosition/{groupId}
     * @param array $args
     * @param PKPRequest $request
     */
    public function editLeadershipPosition($args, $request) {
        $this->_editGroup(GROUP_CONTEXT_PUBLISHER_POSITION, (int) ($args[0] ?? 0), $request);
    }

    /**
     * Save Leadership Position (jabatan) form (POST).
     * Rute: /admin/updateLeadershipPosition
     * @param array $args
     * @param PKPRequest $request
     */
    public function updateLeadershipPosition($args, $request) {
        $this->_updateGroup(GROUP_CONTEXT_PUBLISHER_POSITION, $request);
    }

    /**
     * Hapus jabatan. Jika ada anggota yang memegang jabatan ini, ditolak.
     * @param array $args
     * @param PKPRequest $request
     */
    public function deleteLeadershipPosition($args, $request) {
        $this->validate();
        $position = $this->service->getGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_POSITION);
        if ($position) $this->service->deleteGroup($position);
        $request->redirect(null, null, 'leadershipPositions');
    }

    /**
     * Naik/turun (panah) atau seret-lepas.
     * @param array $args
     * @param PKPRequest $request
     */
    public function moveLeadershipPosition($args, $request) {
        $this->_moveGroup(GROUP_CONTEXT_PUBLISHER_POSITION, 'leadershipPositions', $request);
    }

    //
    // Jabatan per orang
    //

    /**
     * Form centang jabatan untuk satu anggota item besar.
     * Rute: /admin/leadershipMemberPositions/{groupId}/{userId}
     * @param array $args
     * @param PKPRequest $request
     */
    public function leadershipMemberPositions($args, $request) {
        $this->validate();
        $group = $this->_requireGroup((int) ($args[0] ?? 0), GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
        $user = $this->_requireMember($group, (int) ($args[1] ?? 0), $request);

        $this->setupTemplate(true);
        $this->_appendHierarchy($request, $group);

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'group'             => $group,
            'member'            => $user,
            'positions'         => $this->service->getGroups(GROUP_CONTEXT_PUBLISHER_POSITION),
            'selectedPositions' => array_fill_keys($this->service->getUserPositionIds((int) $user->getId()), true),
        ]);
        $templateMgr->display('admin/leadership/memberPositions.tpl');
    }

    /**
     * Simpan jabatan anggota (POST).
     * @param array $args
     * @param PKPRequest $request
     */
    public function saveLeadershipMemberPositions($args, $request) {
        $this->validate();
        $group = $this->_requireGroup((int) $request->getUserVar('groupId'), GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $request);
        $user = $this->_requireMember($group, (int) $request->getUserVar('userId'), $request);

        if ($request->isPost()) {
            $positionIds = (array) ($request->getUserVar('positionIds') ?? []);
            $this->service->setUserPositions((int) $user->getId(), $positionIds);
        }
        $request->redirect(null, null, 'leadershipMembers', (int) $group->getId());
    }

    //
    // Helper
    //

    /**
     * Tampilkan form judul (item besar atau jabatan).
     * @param PKPRequest $request
     */
    private function _editGroup(int $context, int $groupId, $request): void {
        $this->validate();
        $group = null;
        if ($groupId > 0) {
            $group = $this->_requireGroup($groupId, $context, $request);
        }
        $this->setupTemplate(true);
        $this->_appendListHierarchy($request, $context);

        import('classes.admin.form.PublisherGroupForm');
        $form = new PublisherGroupForm($context, $group);
        if ($form->isLocaleResubmit()) {
            $form->readInputData();
        } else {
            $form->initData();
        }

        TemplateManager::getManager($request)->assign('pageTitle', $this->_formTitleKey($context, $group !== null));
        $form->display($request);
    }

    /**
     * Simpan form judul (item besar atau jabatan).
     * @param PKPRequest $request
     */
    private function _updateGroup(int $context, $request): void {
        $this->validate();
        $groupId = (int) $request->getUserVar('groupId');
        $group = $groupId > 0 ? $this->_requireGroup($groupId, $context, $request) : null;

        import('classes.admin.form.PublisherGroupForm');
        $form = new PublisherGroupForm($context, $group);
        $form->readInputData();

        if ($form->validate()) {
            $form->execute();
            $request->redirect(null, null, $context === GROUP_CONTEXT_PUBLISHER_POSITION ? 'leadershipPositions' : 'leadership');
            return;
        }

        $this->setupTemplate(true);
        $this->_appendListHierarchy($request, $context);
        TemplateManager::getManager($request)->assign('pageTitle', $this->_formTitleKey($context, $group !== null));
        $form->display($request);
    }

    /**
     * Naik/turun (panah) atau seret-lepas.
     * @param PKPRequest $request
     */
    private function _moveGroup(int $context, string $listOp, $request): void {
        $this->validate();
        $group = $this->service->getGroup((int) $request->getUserVar('id'), $context);
        $direction = trim((string) $request->getUserVar('d'));
        if ($group) {
            $this->service->moveGroup($group, $direction, (int) $request->getUserVar('prevId'));
        }
        if ($direction !== '' || !$group) {
            $request->redirect(null, null, $listOp);
        }
    }

    /**
     * @param PKPRequest $request
     * @return Group
     */
    private function _requireGroup(int $groupId, int $context, $request) {
        $group = $this->service->getGroup($groupId, $context);
        if (!$group) {
            $request->redirect(null, null, $context === GROUP_CONTEXT_PUBLISHER_POSITION ? 'leadershipPositions' : 'leadership');
        }
        return $group;
    }

    /**
     * User harus anggota item besar tersebut.
     * @param Group $group
     * @param int $userId
     * @param PKPRequest $request
     * @return User
     */
    private function _requireMember($group, int $userId, $request) {
        /** @var GroupMembershipDAO $membershipDao */
        $membershipDao = DAORegistry::getDAO('GroupMembershipDAO');
        $membership = $userId > 0 ? $membershipDao->getMembership((int) $group->getId(), $userId) : null;
        $user = $membership ? $membership->getUser() : null;
        if (!$user) {
            $request->redirect(null, null, 'leadershipMembers', (int) $group->getId());
        }
        return $user;
    }

    /**
     * @param int $context
     * @param bool $isEdit
     * @return string
     */
    private function _formTitleKey(int $context, bool $isEdit): string {
        if ($context === GROUP_CONTEXT_PUBLISHER_POSITION) {
            return $isEdit ? 'admin.leadership.positions.edit' : 'admin.leadership.positions.create';
        }
        return $isEdit ? 'admin.leadership.groups.edit' : 'admin.leadership.groups.create';
    }

    /**
     * Tambahkan breadcrumb untuk halaman anggota item besar.
     * @param PKPRequest $request
     * @param Group $group
     */
    private function _appendHierarchy($request, $group): void {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->append('pageHierarchy', [$request->url(null, 'admin', 'leadership'), 'admin.leadership']);
        $templateMgr->append('pageHierarchy', [
            $request->url(null, 'admin', 'leadershipMembers', (int) $group->getId()),
            $group->getLocalizedTitle(),
            true
        ]);
    }

    /**
     * Tambahkan breadcrumb untuk halaman daftar item besar atau daftar jabatan.
     * @param PKPRequest $request
     * @param int $context
     */
    private function _appendListHierarchy($request, int $context): void {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->append('pageHierarchy', [$request->url(null, 'admin', 'leadership'), 'admin.leadership']);
        if ($context === GROUP_CONTEXT_PUBLISHER_POSITION) {
            $templateMgr->append('pageHierarchy', [$request->url(null, 'admin', 'leadershipPositions'), 'admin.leadership.positions']);
        }
    }

    /**
     * Tambahkan script drag-and-drop untuk tabel.
     * @param TemplateManager $templateMgr
     */
    private function _addDragDropScripts($templateMgr): void {
        $templateMgr->addJavaScript('lib/pkp/js/lib/jquery/plugins/jquery.tablednd.js');
        $templateMgr->addJavaScript('lib/pkp/js/functions/tablednd.js');
    }

    /**
     * Kirim notifikasi.
     * @param PKPRequest $request
     * @param int $type
     * @param string $key
     */
    private function _notify($request, int $type, string $key): void {
        $user = $request->getUser();
        (new NotificationManager())->createTrivialNotification(
            $user ? (int) $user->getId() : 0,
            $type,
            ['contents' => __($key)]
        );
    }
    
}
?>