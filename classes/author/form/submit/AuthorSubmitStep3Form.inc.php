<?php
declare(strict_types=1);

/**
 * @file classes/author/form/submit/AuthorSubmitStep3Form.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Lumera Team
 * Distributed under the GNU GPL v3.
 *
 * @class AuthorSubmitStep3Form
 * @ingroup author_form_submit
 *
 * @brief [WIZDAM] Step 3 dari wizard submit yang DIRESTRUKTURISASI --
 * Deklarasi: Submission Checklist + Copyright Notice Agreement (dari
 * Step 1 lama, dipindahkan ke sini sesuai keputusan eksplisit), PLUS
 * tiga deklarasi baru level artikel -- Competing Interest, Ethical
 * Approval, Declaration of Generative AI.
 *
 * KETIGANYA level artikel (SATU pernyataan mencakup seluruh penulis),
 * BUKAN per-penulis -- dikonfirmasi lewat riset publikasi akademik
 * nyata (Elsevier, Springer, Taylor & Francis, Cell Press, arXiv):
 * "The authors declare...", bukan entri terpisah per penulis. Field
 * disimpan lewat Article::setCompetingInterest()/setEthicalApproval()/
 * setGenerativeAiDeclaration() (lihat classes/article/Article.inc.php)
 * -- mekanisme generic settings yang sama seperti sponsor, TIDAK ada
 * kolom tabel baru.
 * 
 * Handles the submission checklist, copyright notice agreement, and 
 * article-level declarations (Competing Interest, Ethical Approval, 
 * and Generative AI). These declarations apply to the article as a 
 * whole (covering all authors) and are stored using generic article 
 * settings without requiring new database columns.
 */

import('classes.author.form.submit.AuthorSubmitForm');

class AuthorSubmitStep3Form extends AuthorSubmitForm {

    /**
     * Array of required journal checklist item IDs.
     * @var string[]
     */
    protected $requiredChecklistIds = [];

    /**
     * Constructor.
     * @param Article $article
     * @param Journal $journal
     * @param PKPRequest $request
     */
    public function __construct($article, $journal, $request) {
        parent::__construct($article, 3, $journal, $request);

        // Conditionally add validation for the submission checklist.
        // Validation is only enforced if the journal actually has checklist items,
        // preventing submission blocks for journals without this feature.
        $checklist = $journal->getLocalizedSetting('submissionChecklist');
        if (is_array($checklist)) {
            foreach ($checklist as $checklistId => $checklistItem) {
                if (is_array($checklistItem) && !empty($checklistItem['content'])) {
                    $this->requiredChecklistIds[] = (string) $checklistId;
                }
            }
        }
        if (!empty($this->requiredChecklistIds)) {
            $this->addCheck(new FormValidator($this, 'submissionChecklist', 'required', 'author.submit.form.checklistRequired'));
        }
        
        // Conditionally add validation for copyright notice agreement.
        // Only enforced if the journal has a copyright notice AND requires authors to agree to it.
        if (trim((string) $journal->getLocalizedSetting('copyrightNotice')) !== ''
            && (bool) $journal->getSetting('copyrightNoticeAgree')) {
            $this->addCheck(new FormValidator($this, 'copyrightNoticeAgree', 'required', 'author.submit.form.copyrightNoticeAgreeRequired'));
        }

        // Add required validation for the three article-level declarations.
        $this->addCheck(new FormValidatorLocale($this, 'competingInterest', 'required', 'author.submit.form.competingInterestRequired', $this->getRequiredLocale()));
        $this->addCheck(new FormValidatorLocale($this, 'ethicalApproval', 'required', 'author.submit.form.ethicalApprovalRequired', $this->getRequiredLocale()));
        $this->addCheck(new FormValidatorLocale($this, 'generativeAiDeclaration', 'required', 'author.submit.form.generativeAiDeclarationRequired', $this->getRequiredLocale()));
    }

    /**
     * [SHIM] Backward Compatibility
     * @param Article $article
     * @param Journal $journal
     * @param PKPRequest $request
     */
    public function AuthorSubmitStep3Form($article, $journal, $request) {
        if (Config::getVar('debug', 'deprecation_warnings')) {
            trigger_error(
                "Class '" . get_class($this) . "' uses deprecated constructor parent::" . get_class($this) . "(). Please refactor to use parent::__construct().",
                E_USER_DEPRECATED
            );
        }
        $args = func_get_args();
        call_user_func_array([$this, '__construct'], $args);
    }

    /**
     * Get the article associated with this object.
     * @return Article The article instance.
     */
    public function getArticle() {
        return $this->article;
    }

    /**
     * Initialize form data from current article.
     * Sets default boilerplate text for declarations if they are empty,
     * while avoiding saving broken locale keys (e.g., "##key##").
     */
    public function initData() {
        $formLocales = $this->getSubmissionLocales();

        if (isset($this->article)) {
            $article = $this->article;
            $this->_data = [
                'competingInterest' => $article->getCompetingInterest(null),
                'ethicalApproval' => $article->getEthicalApproval(null),
                'generativeAiDeclaration' => $article->getGenerativeAiDeclaration(null),
            ];

            $declarationDefaults = [
                'competingInterest' => 'article.competingInterest.statement',
                'ethicalApproval' => 'article.ethicalApproval.statement',
                'generativeAiDeclaration' => 'article.generativeAiDeclaration.statement',
            ];
            foreach ($formLocales as $locale) {
                AppLocale::requireComponents(LOCALE_COMPONENT_CORE_SUBMISSION, $locale);
            }
            foreach ($declarationDefaults as $field => $defaultKey) {
                if (!is_array($this->_data[$field])) $this->_data[$field] = [];
                foreach ($formLocales as $locale) {
                    if (trim((string) ($this->_data[$field][$locale] ?? '')) === '') {
                        $default = __($defaultKey, [], $locale);
                        $this->_data[$field][$locale] = (strpos($default, '##') === 0) ? '' : $default;
                    }
                }
            }
        }
        return parent::initData();
    }

    /**
     * Assign form data to user-submitted data.
     * Converts the 'checklist' array into a 'submissionChecklist' flag 
     * only if all required checklist items are checked.
     */
    public function readInputData() {
        $this->readUserVars([
            'checklist',
            'copyrightNoticeAgree',
            'competingInterest',
            'ethicalApproval',
            'generativeAiDeclaration',
        ]);

        $checkedIds = array_map('strval', (array) ($this->_data['checklist'] ?? []));
        $missing = array_diff($this->requiredChecklistIds, $checkedIds);
        $this->_data['submissionChecklist'] = (!empty($this->requiredChecklistIds) && empty($missing)) ? 1 : null;

        $formLocales = $this->getSubmissionLocales();
        foreach (['competingInterest', 'ethicalApproval', 'generativeAiDeclaration'] as $field) {
            if (!is_array($this->_data[$field])) $this->_data[$field] = [];
            foreach ($formLocales as $formLocale) {
                if (!isset($this->_data[$field][$formLocale])) $this->_data[$field][$formLocale] = '';
            }
        }
    }

    /**
     * Get the names of fields for which data should be localized
     * @return array
     */
    public function getLocaleFieldNames() {
        return array_merge(parent::getLocaleFieldNames(), [
            'competingInterest', 'ethicalApproval', 'generativeAiDeclaration'
        ]);
    }

    /**
     * Save changes to article.
     * @param object|null $object
     * @return int the article ID
     */
    public function execute($object = null) {
        /** @var ArticleDAO $articleDao */
        $articleDao = DAORegistry::getDAO('ArticleDAO');
        $article = $this->article;

        $article->setCompetingInterest($this->getData('competingInterest'), null);
        $article->setEthicalApproval($this->getData('ethicalApproval'), null);
        $article->setGenerativeAiDeclaration($this->getData('generativeAiDeclaration'), null);

        if ($article->getSubmissionProgress() <= $this->step) {
            $article->stampStatusModified();
            $article->setSubmissionProgress($this->step + 1);
        }
        $articleDao->updateArticle($article);

        parent::execute();

        return $this->articleId;
    }

}
?>