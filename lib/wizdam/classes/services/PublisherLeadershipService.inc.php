<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/classes/services/PublisherLeadershipService.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class PublisherLeadershipService
 *
 * @brief Sumber TUNGGAL data halaman Leadership Penerbit (/about/leadership).
 *
 * Dibangun di atas infrastruktur Groups yang sudah ada (tabel groups,
 * group_settings, group_memberships) TANPA tabel/kolom baru:
 *
 * - Semua grup Penerbit disimpan dengan assoc_type = ASSOC_TYPE_SITE dan
 *   assoc_id = 0, sehingga terpisah total dari grup milik jurnal
 *   (ASSOC_TYPE_JOURNAL).
 * - GROUP_CONTEXT_PUBLISHER_LEADERSHIP = item besar halaman Leadership
 *   (Founder, Board of Directors, dan item lain buatan admin). Anggota
 *   item = membership user di grup tersebut.
 * - GROUP_CONTEXT_PUBLISHER_POSITION = katalog jabatan kustom (Founder,
 *   Co-Founder, CEO, dst.) -- meniru pola "memberships" OJS di mana judul
 *   grup adalah nama jabatan. Jabatan seseorang = membership user di grup
 *   jabatan. Satu orang bisa punya lebih dari satu jabatan; urutannya
 *   mengikuti urutan katalog jabatan.
 * - Founder dan Board of Directors adalah grup KUNCI: dibuat otomatis,
 *   boleh diganti nama dan diurutkan, tetapi tidak bisa dihapus. ID-nya
 *   dicatat di site setting 'publisherLeadershipCoreGroups'.
 * - Item tanpa anggota yang tampil tidak dirender di halaman publik.
 */

import('lib.pkp.classes.group.Group');

class PublisherLeadershipService {

    /** Site setting yang menyimpan ID grup kunci: ['founder' => id, 'board' => id]. */
    public const CORE_GROUPS_SETTING = 'publisherLeadershipCoreGroups';

    /** Assoc grup level Penerbit. */
    public const ASSOC_ID = 0;

    /**
     * Judul awal grup kunci per locale. Locale lain memakai en_US.
     * Admin bebas mengganti nama setelahnya.
     */
    private const CORE_GROUP_DEFAULT_TITLES = [
        'founder' => ['en_US' => 'Founder', 'id_ID' => 'Pendiri'],
        'board'   => ['en_US' => 'Board of Directors', 'id_ID' => 'Dewan Direksi'],
    ];

    /** @var GroupDAO */
    private $groupDao;

    /** @var GroupMembershipDAO */
    private $membershipDao;

    /**
     * Constructor
     */
    public function __construct() {
        $this->groupDao = DAORegistry::getDAO('GroupDAO');
        $this->membershipDao = DAORegistry::getDAO('GroupMembershipDAO');
    }

    //
    // Grup (item besar & jabatan)
    //

    /**
     * Ambil grup Penerbit berdasarkan ID, dan pastikan konteksnya sesuai.
     * Grup milik jurnal atau konteks lain selalu ditolak (null).
     * @param int $groupId
     * @param int $context GROUP_CONTEXT_PUBLISHER_*
     * @return Group|null
     */
    public function getGroup(int $groupId, int $context): ?Group {
        if ($groupId <= 0) return null;
        $group = $this->groupDao->getById($groupId, ASSOC_TYPE_SITE, self::ASSOC_ID);
        if (!$group || (int) $group->getContext() !== $context) return null;
        return $group;
    }

    /**
     * Semua grup Penerbit untuk satu konteks, terurut.
     * @param int $context
     * @return Group[]
     */
    public function getGroups(int $context): array {
        $groups = [];
        $iterator = $this->groupDao->getGroups(ASSOC_TYPE_SITE, self::ASSOC_ID, $context);
        while ($group = $iterator->next()) {
            $groups[] = $group;
        }
        return $groups;
    }

    /**
     * Buat grup baru di akhir urutan konteksnya.
     * @param int $context
     * @param array $titles [locale => judul]
     * @return Group
     */
    public function createGroup(int $context, array $titles): Group {
        $group = $this->groupDao->newDataObject();
        $group->setAssocType(ASSOC_TYPE_SITE);
        $group->setAssocId(self::ASSOC_ID);
        $group->setContext($context);
        $group->setAboutDisplayed(true);
        $group->setPublishEmail(false);
        $group->setSequence(99999);
        foreach ($titles as $locale => $title) {
            $group->setTitle((string) $title, (string) $locale);
        }
        $this->groupDao->insertGroup($group);
        $this->resequenceGroups($context);
        return $group;
    }

    /**
     * Simpan perubahan judul grup.
     * @param Group $group
     * @param array $titles [locale => judul]
     */
    public function updateGroupTitles(Group $group, array $titles): void {
        foreach ($titles as $locale => $title) {
            $group->setTitle((string) $title, (string) $locale);
        }
        $this->groupDao->updateObject($group);
    }

    /**
     * Hapus grup beserta membership-nya. Grup kunci tidak bisa dihapus.
     * Setelah item besar dihapus, jabatan milik orang yang tidak lagi
     * tercantum di item mana pun ikut dibersihkan.
     * @param Group $group
     * @return bool false jika grup adalah grup kunci
     */
    public function deleteGroup(Group $group): bool {
        if ($this->isCoreGroup((int) $group->getId())) return false;

        $context = (int) $group->getContext();
        $affectedUserIds = [];
        if ($context === GROUP_CONTEXT_PUBLISHER_LEADERSHIP) {
            $affectedUserIds = $this->_getMemberUserIds((int) $group->getId());
        }

        $this->groupDao->deleteGroupById((int) $group->getId());
        $this->resequenceGroups($context);

        foreach ($affectedUserIds as $userId) {
            $this->_cleanupPositionsIfOrphan($userId);
        }
        return true;
    }

    /**
     * Pindahkan grup naik/turun (panah) atau ke posisi setelah $prevId
     * (seret-lepas), lalu urutkan ulang HANYA di dalam konteksnya sendiri.
     * resequenceGroups() bawaan GroupDAO mengurutkan semua grup SITE
     * sekaligus, sehingga item besar dan jabatan bisa saling melompati;
     * karena itu urutan ulang dilakukan per konteks di sini.
     * @param Group $group
     * @param string $direction 'u' | 'd' | ''
     * @param int $prevId
     */
    public function moveGroup(Group $group, string $direction, int $prevId = 0): void {
        $context = (int) $group->getContext();
        if ($direction !== '') {
            $group->setSequence($group->getSequence() + ($direction === 'u' ? -1.5 : 1.5));
        } else {
            $prevSeq = 0;
            if ($prevId > 0) {
                $prevGroup = $this->getGroup($prevId, $context);
                if ($prevGroup) $prevSeq = $prevGroup->getSequence();
            }
            $group->setSequence($prevSeq + 0.5);
        }
        $this->groupDao->updateObject($group);
        $this->resequenceGroups($context);
    }

    /**
     * Urutkan ulang grup Penerbit untuk satu konteks (1, 2, 3, ...).
     * @param int $context
     */
    public function resequenceGroups(int $context): void {
        $i = 1;
        foreach ($this->getGroups($context) as $group) {
            if ((float) $group->getSequence() !== (float) $i) {
                $group->setSequence($i);
                $this->groupDao->updateObject($group);
            }
            $i++;
        }
    }

    //
    // Grup kunci (Founder, Board of Directors)
    //

    /**
     * Pastikan grup kunci ada. Jika belum pernah dibuat, atau ID yang
     * tercatat sudah tidak ditemukan, grup dibuat ulang dengan judul awal.
     * @return array ['founder' => id, 'board' => id]
     */
    public function ensureCoreGroups(): array {
        $coreIds = $this->getCoreGroupIds();
        $changed = false;

        foreach (self::CORE_GROUP_DEFAULT_TITLES as $key => $defaults) {
            $id = (int) ($coreIds[$key] ?? 0);
            if ($id > 0 && $this->getGroup($id, GROUP_CONTEXT_PUBLISHER_LEADERSHIP)) continue;

            $group = $this->createGroup(GROUP_CONTEXT_PUBLISHER_LEADERSHIP, $this->_defaultTitles($defaults));
            $coreIds[$key] = (int) $group->getId();
            $changed = true;
        }

        if ($changed) {
            // Founder selalu di atas Board of Directors saat dibuat pertama kali.
            $founder = $this->getGroup((int) $coreIds['founder'], GROUP_CONTEXT_PUBLISHER_LEADERSHIP);
            if ($founder) {
                $founder->setSequence(-1);
                $this->groupDao->updateObject($founder);
                $this->resequenceGroups(GROUP_CONTEXT_PUBLISHER_LEADERSHIP);
            }
            /** @var SiteSettingsDAO $siteSettingsDao */
            $siteSettingsDao = DAORegistry::getDAO('SiteSettingsDAO');
            $siteSettingsDao->updateSetting(self::CORE_GROUPS_SETTING, $coreIds, 'object');
        }
        return $coreIds;
    }

    /**
     * @return array ['founder' => id, 'board' => id] (bisa kosong)
     */
    public function getCoreGroupIds(): array {
        /** @var SiteSettingsDAO $siteSettingsDao */
        $siteSettingsDao = DAORegistry::getDAO('SiteSettingsDAO');
        $value = $siteSettingsDao->getSetting(self::CORE_GROUPS_SETTING);
        return is_array($value) ? $value : [];
    }

    /**
     * @param int $groupId
     * @return bool
     */
    public function isCoreGroup(int $groupId): bool {
        return in_array($groupId, array_map('intval', array_values($this->getCoreGroupIds())), true);
    }

    //
    // Anggota item besar
    //

    /**
     * @param int $groupId
     * @return DAOResultFactory
     */
    public function getMemberships(int $groupId, $rangeInfo = null) {
        return $this->membershipDao->getMemberships($groupId, $rangeInfo);
    }

    /**
     * Tambahkan user ke item besar (di akhir urutan). Aman dipanggil ulang.
     * @param Group $group
     * @param int $userId
     */
    public function addMember(Group $group, int $userId): void {
        $groupId = (int) $group->getId();
        if ($this->membershipDao->getMembership($groupId, $userId)) return;

        import('lib.pkp.classes.group.GroupMembership');
        $membership = new GroupMembership();
        $membership->setGroupId($groupId);
        $membership->setUserId($userId);
        $membership->setAboutDisplayed(true);
        $membership->setSequence(99999);
        $this->membershipDao->insertMembership($membership);
        $this->membershipDao->resequenceMemberships($groupId);
    }

    /**
     * Keluarkan user dari item besar. Jika user tidak lagi tercantum di
     * item besar mana pun, jabatannya ikut dibersihkan.
     * @param Group $group
     * @param int $userId
     */
    public function removeMember(Group $group, int $userId): void {
        $groupId = (int) $group->getId();
        $this->membershipDao->deleteMembershipById($groupId, $userId);
        $this->membershipDao->resequenceMemberships($groupId);
        $this->_cleanupPositionsIfOrphan($userId);
    }

    /**
     * Pindahkan anggota naik/turun atau ke posisi setelah $prevUserId.
     * @param Group $group
     * @param int $userId
     * @param string $direction 'u' | 'd' | ''
     * @param int $prevUserId
     */
    public function moveMember(Group $group, int $userId, string $direction, int $prevUserId = 0): void {
        $groupId = (int) $group->getId();
        $membership = $this->membershipDao->getMembership($groupId, $userId);
        if (!$membership) return;

        if ($direction !== '') {
            $membership->setSequence($membership->getSequence() + ($direction === 'u' ? -1.5 : 1.5));
        } else {
            $prevSeq = 0;
            if ($prevUserId > 0) {
                $prev = $this->membershipDao->getMembership($groupId, $prevUserId);
                if ($prev) $prevSeq = $prev->getSequence();
            }
            $membership->setSequence($prevSeq + 0.5);
        }
        $this->membershipDao->updateObject($membership);
        $this->membershipDao->resequenceMemberships($groupId);
    }

    /**
     * Apakah user tercantum di item besar mana pun.
     * @param int $userId
     * @param bool $displayedOnly hanya membership yang tampil
     * @return bool
     */
    public function isLeadershipMember(int $userId, bool $displayedOnly = false): bool {
        foreach ($this->getGroups(GROUP_CONTEXT_PUBLISHER_LEADERSHIP) as $group) {
            if ($displayedOnly && !$group->getAboutDisplayed()) continue;
            $membership = $this->membershipDao->getMembership((int) $group->getId(), $userId);
            if ($membership && (!$displayedOnly || $membership->getAboutDisplayed())) return true;
        }
        return false;
    }

    //
    // Jabatan per orang
    //

    /**
     * ID jabatan yang dimiliki user.
     * @param int $userId
     * @return int[]
     */
    public function getUserPositionIds(int $userId): array {
        $ids = [];
        foreach ($this->getGroups(GROUP_CONTEXT_PUBLISHER_POSITION) as $position) {
            if ($this->membershipDao->getMembership((int) $position->getId(), $userId)) {
                $ids[] = (int) $position->getId();
            }
        }
        return $ids;
    }

    /**
     * Set jabatan user persis sesuai daftar (yang tidak dicentang dilepas).
     * ID yang bukan jabatan Penerbit diabaikan.
     * @param int $userId
     * @param int[] $positionIds
     */
    public function setUserPositions(int $userId, array $positionIds): void {
        $wanted = array_map('intval', $positionIds);
        foreach ($this->getGroups(GROUP_CONTEXT_PUBLISHER_POSITION) as $position) {
            $positionId = (int) $position->getId();
            $has = (bool) $this->membershipDao->getMembership($positionId, $userId);
            if (in_array($positionId, $wanted, true) && !$has) {
                $this->addMember($position, $userId);
            } elseif (!in_array($positionId, $wanted, true) && $has) {
                $this->membershipDao->deleteMembershipById($positionId, $userId);
                $this->membershipDao->resequenceMemberships($positionId);
            }
        }
    }

    /**
     * Peta jabatan semua orang: [userId => [judul jabatan, ...]], terurut
     * mengikuti urutan katalog jabatan.
     * @return array
     */
    public function getPositionTitlesByUser(): array {
        $map = [];
        foreach ($this->getGroups(GROUP_CONTEXT_PUBLISHER_POSITION) as $position) {
            $title = (string) $position->getLocalizedTitle();
            if ($title === '') continue;
            foreach ($this->_getMemberUserIds((int) $position->getId()) as $userId) {
                $map[$userId][] = $title;
            }
        }
        return $map;
    }

    //
    // Data halaman publik
    //

    /**
     * Data siap tampil untuk /about/leadership. Item tanpa anggota yang
     * tampil dilewati (mis. Founder tidak muncul selama belum ada orangnya).
     * @return array [['group' => Group, 'members' => [['user' => User,
     *   'positions' => string[]], ...]], ...]
     */
    public function getDisplayData(): array {
        $positionsByUser = $this->getPositionTitlesByUser();
        $sections = [];

        foreach ($this->getGroups(GROUP_CONTEXT_PUBLISHER_LEADERSHIP) as $group) {
            if (!$group->getAboutDisplayed()) continue;

            $members = [];
            $memberships = $this->membershipDao->getMemberships((int) $group->getId());
            while ($membership = $memberships->next()) {
                if (!$membership->getAboutDisplayed()) continue;
                $user = $membership->getUser();
                if (!$user) continue;
                $members[] = [
                    'user' => $user,
                    'positions' => $positionsByUser[(int) $user->getId()] ?? [],
                ];
            }

            if (!empty($members)) {
                $sections[] = ['group' => $group, 'members' => $members];
            }
        }
        return $sections;
    }

    //
    // Helper internal
    //

    /**
     * @param int $groupId
     * @return int[]
     */
    private function _getMemberUserIds(int $groupId): array {
        $ids = [];
        $memberships = $this->membershipDao->getMemberships($groupId);
        while ($membership = $memberships->next()) {
            $ids[] = (int) $membership->getUserId();
        }
        return $ids;
    }

    /**
     * Lepas semua jabatan user yang sudah tidak tercantum di item besar mana pun.
     * @param int $userId
     */
    private function _cleanupPositionsIfOrphan(int $userId): void {
        if (!$this->isLeadershipMember($userId)) {
            $this->setUserPositions($userId, []);
        }
    }

    /**
     * Judul awal grup kunci untuk semua locale situs.
     * @param array $defaults ['en_US' => ..., 'id_ID' => ...]
     * @return array [locale => judul]
     */
    private function _defaultTitles(array $defaults): array {
        $titles = [];
        $site = Application::get()->getRequest()->getSite();
        $locales = $site ? (array) $site->getSupportedLocales() : [];
        if (empty($locales)) $locales = [AppLocale::getPrimaryLocale()];
        foreach ($locales as $locale) {
            $titles[$locale] = $defaults[$locale] ?? $defaults['en_US'];
        }
        return $titles;
    }
    
}
?>