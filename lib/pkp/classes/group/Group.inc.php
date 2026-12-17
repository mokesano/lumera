<?php
declare(strict_types=1);

/**
 * @defgroup group
 */

/**
 * @file classes/group/Group.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class Group
 * @ingroup group
 * @see GroupDAO
 *
 * @brief Describes user groups.
 */

define('GROUP_CONTEXT_EDITORIAL_TEAM',    0x000001);
define('GROUP_CONTEXT_PEOPLE',        0x000002);
// [LUMERA] Konteks grup level Penerbit (assoc_type = ASSOC_TYPE_SITE, assoc_id = 0).
// Dipakai oleh PublisherLeadershipService untuk halaman /about/leadership.
define('GROUP_CONTEXT_PUBLISHER_LEADERSHIP', 0x000003); // Item besar: Founder, Board of Directors, dst.
define('GROUP_CONTEXT_PUBLISHER_POSITION',   0x000004); // Katalog jabatan kustom: CEO, Co-Founder, dst.

class Group extends DataObject {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward compatibility.
     */
    public function Group() {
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
     * Get localized title of group.
     */
    public function getLocalizedTitle() {
        return $this->getLocalizedData('title');
    }

    public function getGroupTitle() {
        if (Config::getVar('debug', 'deprecation_warnings')) trigger_error('Deprecated function.');
        return $this->getLocalizedTitle();
    }


    //
    // Get/set methods
    //
    /**
     * Get title of group (primary locale)
     * @param string $locale
     * @return string
     */
    public function getTitle($locale) {
        return $this->getData('title', $locale);
    }

    /**
     * Set title of group
     * @param string $title
     * @param string $locale
     */
    public function setTitle($title, $locale) {
        return $this->setData('title', $title, $locale);
    }

    /**
     * Get context of group
     * @return int
     */
    public function getContext() {
        return $this->getData('context');
    }

    /**
     * Set context of group
     * @param mixed $context int
     */
    public function setContext($context) {
        return $this->setData('context',$context);
    }

    /**
     * Get publish email flag
     * @return int
     */
    public function getPublishEmail() {
        return $this->getData('publishEmail');
    }

    /**
     * Set publish email flag
     * @param mixed $publishEmail int
     */
    public function setPublishEmail($publishEmail) {
        return $this->setData('publishEmail',$publishEmail);
    }

    /**
     * Get flag indicating whether or not the group is displayed in "About"
     * @return boolean
     */
    public function getAboutDisplayed() {
        return $this->getData('aboutDisplayed');
    }

    /**
     * Set flag indicating whether or not the group is displayed in "About"
     * @param mixed $aboutDisplayed boolean
     */
    public function setAboutDisplayed($aboutDisplayed) {
        return $this->setData('aboutDisplayed',$aboutDisplayed);
    }

    /**
     * Get ID of group. Deprecated in favour of getId.
     * @return int
     */
    public function getGroupId() {
        if (Config::getVar('debug', 'deprecation_warnings')) trigger_error('Deprecated function.');
        return $this->getId();
    }

    /**
     * Set ID of group. DEPRECATED in favour of setId.
     * @param int $groupId
     */
    public function setGroupId($groupId) {
        if (Config::getVar('debug', 'deprecation_warnings')) trigger_error('Deprecated function.');
        return $this->setId($groupId);
    }

    /**
     * Get assoc ID for this group.
     * @return int
     */
    public function getAssocId() {
        return $this->getData('assocId');
    }

    /**
     * Set assoc ID for this group.
     * @param int $assocId
     */
    public function setAssocId($assocId) {
        return $this->setData('assocId', $assocId);
    }

    /**
     * Get assoc type for this group.
     * @return int
     */
    public function getAssocType() {
        return $this->getData('assocType');
    }

    /**
     * Set assoc type for this group.
     * @param mixed $assocType int
     */
    public function setAssocType($assocType) {
        return $this->setData('assocType', $assocType);
    }

    /**
     * Get sequence of group.
     * @return float
     */
    public function getSequence() {
        return $this->getData('sequence');
    }

    /**
     * Set sequence of group.
     * @param mixed $sequence float
     */
    public function setSequence($sequence) {
        return $this->setData('sequence', $sequence);
    }

}
?>