<?php
declare(strict_types=1);

/**
 * @file plugins/generic/tinymce/TinyMCEPlugin.inc.php
 *
 * Copyright (c) 2013-2019 Simon Fraser University
 * Copyright (c) 2003-2019 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class TinyMCEPlugin
 * @ingroup plugins_generic_tinymce
 *
 * @brief TinyMCE WYSIWYG plugin for textareas - to allow cross-browser HTML editing.
 */

import('lib.pkp.classes.plugins.GenericPlugin');

// Define TinyMCE paths with unix-style separators for inclusion in browser.
define('TINYMCE_INSTALL_PATH', 'lib/pkp/lib/tinymce');
define('TINYMCE_JS_PATH', TINYMCE_INSTALL_PATH . '/jscripts/tiny_mce');

class TinyMCEPlugin extends GenericPlugin {
    
    /**
     * Constructor.
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward Compatibility.
     */
    public function TinyMCEPlugin() {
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
     * Register the plugin, if enabled; note that this plugin
     * runs under both Journal and Site contexts.
     * @param string $category
     * @param string $path
     * @return bool
     */
    public function register(string $category, string $path): bool {
        if (parent::register($category, $path)) {
            if ($this->isMCEInstalled() && $this->getEnabled()) {
                HookRegistry::register('TemplateManager::display', [$this, 'callback']);
            }
            return true;
        }
        return false;
    }

    /**
     * Get the name of the settings file to be installed on new journal creation.
     * @return string|null
     */
    public function getContextSpecificPluginSettingsFile(): ?string {
        return $this->getPluginPath() . '/settings.xml';
    }

    /**
     * Get the name of the settings file to be installed site-wide when OJS is installed.
     * @return string|null
     */
    public function getInstallSitePluginSettingsFile(): ?string {
        return $this->getPluginPath() . '/settings.xml';
    }

    /**
     * Given a $page and $op, return a list of field names for which
     * the plugin should be used.
     * @param TemplateManager $templateMgr
     * @param string $page
     * @param string $op
     * @return array
     */
    public function getEnableFields($templateMgr, $page, $op) {
        $formLocale = (string) $templateMgr->get_template_vars('formLocale');
        $fields = [];
        
        switch ("$page/$op") {
            case 'admin/aboutSite':
            case 'admin/saveAboutSite':
                $fields[] = 'publisherMission';
                $fields[] = 'publisherHistory';
                $fields[] = 'publisherLeaderships';
                $fields[] = 'publisherAwards';
                $fields[] = 'crossmarkPolicyText';
                break;
                
            case 'admin/settings':
            case 'admin/saveSettings':
                $fields[] = 'intro';
                $fields[] = 'aboutField';
                break;
                
            case 'admin/createJournal':
            case 'admin/updateJournal':
            case 'admin/editJournal':
                $fields[] = 'description';
                break;
                
            case 'author/submit':
            case 'author/saveSubmit':
                // [WIZDAM] SUDAH TIDAK PERNAH TERCAPAI -- page/op ini
                // dipakai wizard submit LAMA, sudah dipindah ke
                // submission/submit (lihat case di bawah) sejak migrasi
                // routing. LegacySubmitRedirectHandler me-redirect
                // request ke sini SEBELUM sempat di-render, jadi cabang
                // ini murni riwayat, dibiarkan apa adanya (tidak
                // berbahaya, tidak pernah tereksekusi).
                $request = Application::get()->getRequest();
                $routerArgs = $request->getRequestedArgs();
                $step = array_shift($routerArgs);
                
                if ($step === '1') {
                    $fields[] = 'commentsToEditor';
                } elseif ($step === '3') {
                    $authors = $templateMgr->get_template_vars('authors');
                    $count = max(1, is_array($authors) ? count($authors) : 0);
                    for ($i = 0; $i < $count; $i++) {
                        $fields[] = "authors-$i-biography";
                        $fields[] = "authors-$i-competingInterests";
                    }
                    $fields[] = 'abstract';
                }
                break;

            case 'submission/submit':
            case 'submission/saveSubmit':
                $request = Application::get()->getRequest();
                $routerArgs = $request->getRequestedArgs();
                $step = array_shift($routerArgs);

                if ($step === '1') {
                    $fields[] = 'abstract';
                } elseif ($step === '2') {
                    $authors = $templateMgr->get_template_vars('authors');
                    $count = max(1, is_array($authors) ? count($authors) : 0);
                    for ($i = 0; $i < $count; $i++) {
                        $fields[] = "authors-$i-biography";
                    }
                } elseif ($step === '3') {
                    $fields[] = 'competingInterest';
                    $fields[] = 'ethicalApproval';
                    $fields[] = 'generativeAiDeclaration';
                } elseif ($step === '5') {
                    $fields[] = 'commentsToEditor';
                }
                break;
                
            case 'author/submitSuppFile':
            case 'author/saveSubmitSuppFile':
                $fields[] = 'description';
                break;
                
            case 'editor/createIssue':
            case 'editor/issueData':
            case 'editor/editIssue':
                $fields[] = 'description';
                $fields[] = 'coverPageDescription';
                break;
                
            case 'author/viewCopyeditComments':
            case 'author/postCopyeditComment':
            case 'author/viewLayoutComments':
            case 'author/postLayoutComment':
            case 'author/viewProofreadComments':
            case 'author/postProofreadComment':
            case 'author/editComment':
            case 'author/saveComment':
            case 'editor/viewEditorDecisionComments':
            case 'editor/postEditorDecisionComment':
            case 'editor/viewCopyeditComments':
            case 'editor/postCopyeditComment':
            case 'editor/viewLayoutComments':
            case 'editor/postLayoutComment':
            case 'editor/viewProofreadComments':
            case 'editor/postProofreadComment':
            case 'editor/editComment':
            case 'editor/saveComment':
            case 'sectionEditor/viewEditorDecisionComments':
            case 'sectionEditor/postEditorDecisionComment':
            case 'sectionEditor/viewCopyeditComments':
            case 'sectionEditor/postCopyeditComment':
            case 'sectionEditor/viewLayoutComments':
            case 'sectionEditor/postLayoutComment':
            case 'sectionEditor/viewProofreadComments':
            case 'sectionEditor/postProofreadComment':
            case 'sectionEditor/editComment':
            case 'sectionEditor/saveComment':
            case 'copyeditor/viewCopyeditComments':
            case 'copyeditor/postCopyeditComment':
            case 'copyeditor/viewLayoutComments':
            case 'copyeditor/postLayoutComment':
            case 'copyeditor/editComment':
            case 'copyeditor/saveComment':
            case 'proofreader/viewLayoutComments':
            case 'proofreader/postLayoutComment':
            case 'proofreader/viewProofreadComments':
            case 'proofreader/postProofreadComment':
            case 'proofreader/editComment':
            case 'proofreader/saveComment':
            case 'layoutEditor/viewLayoutComments':
            case 'layoutEditor/postLayoutComment':
            case 'layoutEditor/viewProofreadComments':
            case 'layoutEditor/postProofreadComment':
            case 'layoutEditor/editComment':
            case 'layoutEditor/saveComment':
                $fields[] = 'comments';
                break;
                
            case 'manager/createAnnouncement':
            case 'manager/editAnnouncement':
            case 'manager/updateAnnouncement':
                $fields[] = 'descriptionShort';
                $fields[] = 'description';
                break;
                
            case 'manager/importexport':
                $authors = $templateMgr->get_template_vars('authors');
                $authorsCount = is_array($authors) ? count($authors) : 0;
                $count = max(1, $authorsCount);
                for ($i = 0; $i < $count; $i++) {
                    $fields[] = "authors-$i-biography";
                }
                $fields[] = 'abstract';
                $fields[] = 'competingInterest';
                $fields[] = 'ethicalApproval';
                $fields[] = 'generativeAiDeclaration';
                break;
                
            case 'manager/payments':
                $fields[] = 'submissionFeeDescription';
                $fields[] = 'fastTrackFeeDescription';
                $fields[] = 'publicationFeeDescription';
                $fields[] = 'waiverPolicy';
                $fields[] = 'purchaseIssueFeeDescription';
                $fields[] = 'purchaseArticleFeeDescription';
                $fields[] = 'membershipFeeDescription';
                $fields[] = 'donationFeeDescription';
                break;
                
            case 'user/profile':
            case 'user/register':
            case 'user/saveProfile':
            case 'user/update-profile':
            case 'user/affiliation':
            case 'user/signature':
            case 'user/gossip':
            case 'subscriptionManager/createUser':
            case 'subscriptionManager/updateUser':
            case 'manager/createUser':
            case 'manager/editUser':
            case 'manager/updateUser':
                $fields[] = 'mailingAddress';
                $fields[] = 'biography';
                $fields[] = 'signature';
                $fields[] = 'gossip';
                break;
                
            case 'manager/editReviewForm':
            case 'manager/updateReviewForm':
            case 'manager/createReviewForm':
                $fields[] = 'description';
                break;
                
            case 'manager/editReviewFormElement':
            case 'manager/updateReviewFormElement':
            case 'manager/createReviewFormElement':
                $fields[] = 'question';
                break;
                
            case 'manager/editSection':
            case 'manager/updateSection':
            case 'manager/createSection':
                $fields[] = 'policy';
                break;
                
            case 'manager/setup':
            case 'manager/saveSetup':
                $request = Application::get()->getRequest();
                $routerArgs = $request->getRequestedArgs(); // DEPRECATED
                $step = array_shift($routerArgs);
                
                if ($step === '1') {
                    $fields[] = 'mailingAddress';
                    $fields[] = 'contactMailingAddress';
                    $fields[] = 'publisherNote';
                    $fields[] = 'sponsorNote';
                    $fields[] = 'contributorNote';
                    $fields[] = 'history';
                } elseif ($step === '2') {
                    $fields[] = 'focusScopeDesc';
                    $fields[] = 'reviewPolicy';
                    $fields[] = 'reviewGuidelines';
                    $fields[] = 'privacyStatement';
                    $customAboutItems = $templateMgr->get_template_vars('customAboutItems');
                    $count = max(1, isset($customAboutItems[$formLocale]) && is_array($customAboutItems[$formLocale]) ? count($customAboutItems[$formLocale]) : 0);
                    for ($i = 0; $i < $count; $i++) {
                        $fields[] = "customAboutItems-$i-content";
                    }
                    $fields[] = 'lockssLicense';
                } elseif ($step === '3') {
                    $fields[] = 'authorGuidelines';
                    $submissionChecklist = $templateMgr->get_template_vars('submissionChecklist');
                    $count = max(1, isset($submissionChecklist[$formLocale]) && is_array($submissionChecklist[$formLocale]) ? count($submissionChecklist[$formLocale]) : 0);
                    for ($i = 0; $i < $count; $i++) {
                        $fields[] = "submissionChecklist-$i";
                    }
                    $fields[] = 'copyrightNotice';
                    $fields[] = 'competingInterestGuidelines';
                } elseif ($step === '4') {
                    $fields[] = 'openAccessPolicy';
                    $fields[] = 'pubFreqPolicy';
                    $fields[] = 'announcementsIntroduction';
                    $fields[] = 'copyeditInstructions';
                    $fields[] = 'layoutInstructions';
                    $fields[] = 'refLinkInstructions';
                    $fields[] = 'proofInstructions';
                } elseif ($step === '5') {
                    $fields[] = 'description';
                    $fields[] = 'additionalHomeContent';
                    $fields[] = 'journalPageHeader';
                    $fields[] = 'journalPageFooter';
                    $fields[] = 'readerInformation';
                    $fields[] = 'librarianInformation';
                    $fields[] = 'authorInformation';
                }
                break;
                
            case 'reviewer/submission':
                $fields[] = 'competingInterests';
                break;
                
            case 'reviewer/viewPeerReviewComments':
            case 'reviewer/postPeerReviewComment':
            case 'editor/viewPeerReviewComments':
            case 'editor/postPeerReviewComment':
            case 'sectionEditor/viewPeerReviewComments':
            case 'sectionEditor/postPeerReviewComment':
            case 'reviewer/editComment':
            case 'reviewer/saveComment':
                $fields[] = 'authorComments';
                $fields[] = 'comments';
                break;
                
            case 'rtadmin/editContext':
            case 'rtadmin/editSearch':
            case 'rtadmin/editVersion':
            case 'rtadmin/createContext':
            case 'rtadmin/createSearch':
            case 'rtadmin/createVersion':
                $fields[] = 'description';
                break;
                
            case 'editor/createReviewer':
            case 'sectionEditor/createReviewer':
                $fields[] = 'mailingAddress';
                $fields[] = 'biography';
                break;
                
            case 'editor/submissionNotes':
            case 'sectionEditor/submissionNotes':
                $fields[] = 'note';
                break;
                
            case 'author/viewMetadata':
            case 'sectionEditor/viewMetadata':
            case 'editor/viewMetadata':
            case 'author/saveMetadata':
            case 'sectionEditor/saveMetadata':
            case 'editor/saveMetadata':
            case 'copyeditor/viewMetadata':
            case 'copyeditor/saveMetadata':
                $authors = $templateMgr->get_template_vars('authors');
                $count = max(1, is_array($authors) ? count($authors) : 0);
                for ($i = 0; $i < $count; $i++) {
                    $fields[] = "authors-$i-biography";
                }
                $fields[] = 'abstract';
                $fields[] = 'competingInterest';
                $fields[] = 'ethicalApproval';
                $fields[] = 'generativeAiDeclaration';
                break;
                
            case 'sectionEditor/editSuppFile':
            case 'editor/editSuppFile':
            case 'sectionEditor/saveSuppFile':
            case 'editor/saveSuppFile':
                $fields[] = 'description';
                break;
                
            case 'subscriptionManager/editSubscription':
            case 'subscriptionManager/createSubscription':
            case 'subscriptionManager/updateSubscription':
            case 'manager/editSubscription':
            case 'manager/createSubscription':
            case 'manager/updateSubscription':
                $fields[] = 'notes';
                break;
                
            case 'manager/subscriptionPolicies':
            case 'manager/saveSubscriptionPolicies':
            case 'subscriptionManager/subscriptionPolicies':
            case 'subscriptionManager/saveSubscriptionPolicies':
                $fields[] = 'subscriptionMailingAddress';
                $fields[] = 'subscriptionAdditionalInformation';
                $fields[] = 'delayedOpenAccessPolicy';
                $fields[] = 'authorSelfArchivePolicy';
                break;
                
            case 'manager/editSubscriptionType':
            case 'manager/createSubscriptionType':
            case 'manager/updateSubscriptionType':
                $fields[] = 'description';
                break;
                
            case 'comment/add':
                $fields[] = 'commentBody';
                break;
        }
        
        HookRegistry::dispatch('TinyMCEPlugin::getEnableFields', [&$this, &$fields]);
        return $fields;
    }

    /**
     * Hook callback function for TemplateManager::display.
     * @param string $hookName
     * @param array $args
     * @return bool
     */
    public function callback($hookName, $args) {
        // Lumera Singleton Fallback
        $request = Application::get()->getRequest();
        $router = $request->getRouter();
        
        // Only page requests interest us here
        if (!($router instanceof PKPPageRouter)) {
            return false;
        }

        $templateManager = $args[0];

        /** @var PKPPageRouter $router */
        $page = $router->getRequestedPage($request);
        $op = $router->getRequestedOp($request);
        
        $enableFields = $this->getEnableFields($templateManager, $page, $op);

        if (!empty($enableFields)) {
            $baseUrl = (string) $templateManager->get_template_vars('baseUrl');
            $additionalHeadData = (string) $templateManager->get_template_vars('additionalHeadData');
            $enableFieldsStr = implode(',', $enableFields);
            
            $allLocales = AppLocale::getAllLocales();
            $localeList = [];
            foreach ($allLocales as $key => $locale) {
                $localeList[] = PKPString::substr($key, 0, 2);
            }

            $isLoggedIn = Validation::isLoggedIn() ? 'jbimages,' : '';
            
            $tinymceScript = '
            <script type="text/javascript" src="'.$baseUrl.'/'.TINYMCE_JS_PATH.'/tiny_mce_gzip.js"></script>
            <script type="text/javascript">
                tinyMCE_GZ.init({
                    relative_urls : false,
                    plugins : "paste,' . $isLoggedIn . 'fullscreen",
                    themes : "advanced",
                    languages : "' . implode(',', $localeList) . '",
                    disk_cache : true
                });
            </script>
            <script type="text/javascript">
                tinyMCE.init({
                    entity_encoding : "raw",
                    plugins : "paste,' . $isLoggedIn . 'fullscreen",
                    mode : "exact",
                    language : "' . PKPString::substr(AppLocale::getLocale(), 0, 2) . '",
                    elements : "' . $enableFieldsStr . '",
                    relative_urls : false,
                    forced_root_block : false,
                    paste_auto_cleanup_on_paste : true,
                    apply_source_formatting : false,
                    theme : "advanced",
                    theme_advanced_buttons1 : "cut,copy,paste,|,bold,italic,underline,bullist,numlist,|,link,unlink,help,code,fullscreen,jbimages",
                    theme_advanced_buttons2 : "",
                    theme_advanced_buttons3 : ""
                });
            </script>';

            $templateManager->assign('additionalHeadData', $additionalHeadData . "\n" . $tinymceScript);
        }
        return false;
    }

    /**
     * Get the display name of this plugin.
     * @return string
     */
    public function getDisplayName(): string {
        return __('plugins.generic.tinymce.name');
    }

    /**
     * Get the description of this plugin.
     * @return string
     */
    public function getDescription(): string {
        if ($this->isMCEInstalled()) {
            return __('plugins.generic.tinymce.description');
        }
        return __('plugins.generic.tinymce.descriptionDisabled', ['tinyMcePath' => TINYMCE_INSTALL_PATH]);
    }

    /**
     * Check whether or not the TinyMCE library is installed.
     * @return bool
     */
    public function isMCEInstalled(): bool {
        import('lib.pkp.classes.core.Core');
        $absolutePath = Core::getBaseDir() . '/' . str_replace('/', DIRECTORY_SEPARATOR, TINYMCE_JS_PATH) . DIRECTORY_SEPARATOR . 'tiny_mce.js';
        return file_exists($absolutePath);
    }

    /**
     * Get a list of available management verbs for this plugin.
     * @param array $verbs
     * @param mixed $request
     * @return array
     */
    public function getManagementVerbs(array $verbs = [], $request = null): array { 
        $verbs = []; 
        
        if ($this->isMCEInstalled()) {
            $verbs = parent::getManagementVerbs($verbs, $request); 
        }
        
        return $verbs;
    }

}
?>