<?php
declare(strict_types=1);

/**
 * @defgroup pages_admin
 */
 
/**
 * @file pages/admin/index.php
 *
 * Copyright (c) 2024-2026 Sangia Lumera Frontedge
 * Copyright (c) 2024-2026 Rochmady and Codecanau
 * Distributed under the GNU GPL v3.
 *
 * @ingroup pages_admin
 * @brief Handle requests for site administration functions. 
 *
 */

/** @var string $op */
switch ($op) {
	//
	// Settings
	//
	case 'settings':
	case 'saveSettings':
		define('HANDLER_CLASS', 'AdminSettingsHandler');
		import('pages.admin.AdminSettingsHandler');
		break;
	//
	// Journal Management
	//
	case 'journals':
	case 'createJournal':
	case 'editJournal':
	case 'updateJournal':
	case 'deleteJournal':
	case 'moveJournal':
		define('HANDLER_CLASS', 'AdminJournalHandler');
		import('pages.admin.AdminJournalHandler');
		break;
	//
	// Languages
	//
	case 'languages':
	case 'saveLanguageSettings':
	case 'installLocale':
	case 'uninstallLocale':
	case 'reloadLocale':
	case 'reloadDefaultEmailTemplates':
	case 'downloadLocale':
		define('HANDLER_CLASS', 'AdminLanguagesHandler');
		import('pages.admin.AdminLanguagesHandler');
		break;
	//
	// Authentication sources
	//
	case 'auth':
	case 'updateAuthSources':
	case 'createAuthSource':
	case 'editAuthSource':
	case 'updateAuthSource':
	case 'deleteAuthSource':
		define('HANDLER_CLASS', 'AuthSourcesHandler');
		import('pages.admin.AuthSourcesHandler');
		break;
	//
	// Merge users
	//
	case 'mergeUsers':
		define('HANDLER_CLASS', 'AdminPeopleHandler');
		import('pages.admin.AdminPeopleHandler');
		break;
	//
    // ADMIN PAYMENT ---
    //
	case 'payment-settings':
	case 'save-payment-settings':
	case 'manualPayments':
	case 'confirmManualPaymentAction':
	case 'rejectManualPaymentAction':
		define('HANDLER_CLASS', 'AdminPaymentHandler'); 
		import('pages.admin.AdminPaymentHandler');
		break;
	//
	// DOI and API Credential
	//
	case 'doi-settings':
	case 'save-doi-settings':
		define('HANDLER_CLASS', 'AdminDoiHandler');
		import('pages.admin.AdminDoiHandler');
		break;
	//
	// Administrative functions
	//
	case 'systemInfo':
	case 'phpinfo':
	case 'expireSessions':
	case 'clearTemplateCache':
	case 'clearDataCache':
	case 'downloadScheduledTaskLogFile':
	case 'clearScheduledTaskLogFiles':
		define('HANDLER_CLASS', 'AdminFunctionsHandler');
		import('pages.admin.AdminFunctionsHandler');
		break;
		
	// 
	// Main administration page
	// 
	// Categories
	//
	case 'categories':
	case 'createCategory':
	case 'editCategory':
	case 'updateCategory':
	case 'deleteCategory':
	case 'moveCategory':
	case 'setCategoriesEnabled':
		define('HANDLER_CLASS', 'AdminCategoriesHandler');
		import('pages.admin.AdminCategoriesHandler');
		break;
	//
	// Publisher Leadership (/about/leadership)
	//
	case 'leadership':
	case 'createLeadershipGroup':
	case 'editLeadershipGroup':
	case 'updateLeadershipGroup':
	case 'deleteLeadershipGroup':
	case 'moveLeadershipGroup':
	case 'leadershipMembers':
	case 'addLeadershipMember':
	case 'deleteLeadershipMember':
	case 'moveLeadershipMember':
	case 'leadershipPositions':
	case 'createLeadershipPosition':
	case 'editLeadershipPosition':
	case 'updateLeadershipPosition':
	case 'deleteLeadershipPosition':
	case 'moveLeadershipPosition':
	case 'leadershipMemberPositions':
	case 'saveLeadershipMemberPositions':
		define('HANDLER_CLASS', 'AdminLeadershipHandler');
		import('pages.admin.AdminLeadershipHandler');
		break;
	// 
	// About Publisher
	//
	case 'index':
	case 'aboutSite':
    case 'saveAboutSite':
		define('HANDLER_CLASS', 'AdminHandler');
		import('pages.admin.AdminHandler');
		break;

}
?>