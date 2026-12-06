<?php
declare(strict_types=1);

/**
 * @file pages/submission/SubmitHandler.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Lumera Team
 * Distributed under the GNU GPL v3.
 *
 * @class SubmitHandler
 * @ingroup pages_submission
 *
 * @brief Handle requests for journal article submission.
 *
 * [WIZDAM] Dipindahkan dari pages/author/SubmitHandler.inc.php ke
 * pages/submission/ -- skema URL yang lebih rasional dan agnostik
 * terhadap peran (submission bukan konsep eksklusif milik role
 * "author" semata).
 */

import('pages.author.AuthorHandler');

class SubmitHandler extends AuthorHandler {
    
    /** @var Article|null article associated with the request */
    public $article;

    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward Compatibility
     */
    public function SubmitHandler() {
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
     * Display journal author article submission.
     * Displays author index page if a valid step is not specified.
     * @param array $args optional, if set the first parameter is the step to display
     * @param PKPRequest $request
     */
    public function submit($args, $request) {
        $step = (int) array_shift($args);
        $articleId = (int) $request->getUserVar('articleId');
        $journal = $request->getJournal();

        // Pass $step explicitly to validate, since $args is shifted
        $this->validate(null, $request, $articleId, null, $step);
        if ($step < 1 || $step > 5) {
             $step = 1; 
        }

        $article = $this->article;
        $this->setupTemplate($request, true);

        $formClass = "AuthorSubmitStep{$step}Form";
        import("classes.author.form.submit.$formClass");

        $submitForm = new $formClass($article, $journal, $request);
        if ($submitForm->isLocaleResubmit()) {
            $submitForm->readInputData();
        } else {
            $submitForm->initData();
        }
        $submitForm->display();
    }

    /**
     * Save a submission step.
     * @param array $args first parameter is the step being saved
     * @param PKPRequest $request
     */
    public function saveSubmit($args, $request) {
        $step = (int) array_shift($args);
        $articleId = (int) $request->getUserVar('articleId');
        $journal = $request->getJournal();

        $this->validate(null, $request, $articleId, null); // Pass explicit args to avoid confusion
        $this->setupTemplate($request, true);
        $article = $this->article;

        $formClass = "AuthorSubmitStep{$step}Form";
        import("classes.author.form.submit.$formClass");

        $submitForm = new $formClass($article, $journal, $request);
        $submitForm->readInputData();

        // [LUMERA] Check hook signature compatibility (references)
        if (!HookRegistry::dispatch('SubmitHandler::saveSubmit', [$step, &$article, &$submitForm])) {

            // Check for any special cases before trying to save
            switch ($step) {
                case 2:
                    // [WIZDAM] Authors + Funders (grid tambah/hapus/pindah)
                    // -- DIPINDAHKAN dari case 3 LAMA. Wizard submit
                    // direstrukturisasi: Step 2 sekarang Authors+CRediT+
                    // Funders (sebelumnya Step 3 lama menggabungkan
                    // metadata+authors -- lihat AuthorSubmitStep2Form
                    // untuk detail lengkap restrukturisasi ini).
                    if ($request->getUserVar('addAuthor')) {
                        // Add a author
                        $editData = true;
                        $authors = (array) $submitForm->getData('authors');
                        $authors[] = [
                            'authorId' => 0,
                            'firstName' => '',
                            'middleName' => '',
                            'lastName' => '',
                            'email' => '',
                            'orcid' => '',
                            'url' => '',
                            'country' => '',
                            'affiliation' => [],
                            'biography' => [],
                            'creditRoles' => [],
                        ];
                        $submitForm->setData('authors', $authors);

                    } elseif (($delAuthor = $request->getUserVar('delAuthor')) && count($delAuthor) == 1) {
                        // Delete an author
                        $editData = true;
                        list($delAuthor) = array_keys($delAuthor);
                        $delAuthor = (int) $delAuthor;
                        $authors = $submitForm->getData('authors');
                        if (isset($authors[$delAuthor]['authorId']) && !empty($authors[$delAuthor]['authorId'])) {
                            $deletedAuthors = explode(':', $submitForm->getData('deletedAuthors'));
                            array_push($deletedAuthors, $authors[$delAuthor]['authorId']);
                            $submitForm->setData('deletedAuthors', join(':', $deletedAuthors));
                        }
                        array_splice($authors, $delAuthor, 1);
                        $submitForm->setData('authors', $authors);

                        // [WIZDAM] primaryContact sekarang ARRAY berisi
                        // BEBERAPA index penulis (lihat penjelasan lengkap di
                        // MetadataForm::execute()/initData()) -- bukan lagi
                        // satu scalar. Buang index yang dihapus, lalu geser
                        // turun setiap index yang berada SETELAH posisi yang
                        // dihapus supaya tetap merujuk penulis yang benar.
                        $primaryContact = [];
                        foreach ((array) $submitForm->getData('primaryContact') as $idx) {
                            $idx = (int) $idx;
                            if ($idx === $delAuthor) continue;
                            $primaryContact[] = $idx > $delAuthor ? $idx - 1 : $idx;
                        }
                        $submitForm->setData('primaryContact', $primaryContact);

                    } elseif ($request->getUserVar('moveAuthor')) {
                        // Move an author up/down
                        $editData = true;
                        $moveAuthorDir = $request->getUserVar('moveAuthorDir');
                        $moveAuthorDir = $moveAuthorDir == 'u' ? 'u' : 'd';
                        $moveAuthorIndex = (int) $request->getUserVar('moveAuthorIndex');
                        $authors = $submitForm->getData('authors');

                        if (!(($moveAuthorDir == 'u' && $moveAuthorIndex <= 0) || ($moveAuthorDir == 'd' && $moveAuthorIndex >= count($authors) - 1))) {
                            $tmpAuthor = $authors[$moveAuthorIndex];
                            $swapWith = $moveAuthorDir == 'u' ? $moveAuthorIndex - 1 : $moveAuthorIndex + 1;
                            if ($moveAuthorDir == 'u') {
                                $authors[$moveAuthorIndex] = $authors[$moveAuthorIndex - 1];
                                $authors[$moveAuthorIndex - 1] = $tmpAuthor;
                            } else {
                                $authors[$moveAuthorIndex] = $authors[$moveAuthorIndex + 1];
                                $authors[$moveAuthorIndex + 1] = $tmpAuthor;
                            }
                            // [WIZDAM] primaryContact ARRAY -- tukar posisi
                            // index yang sama seperti penulisnya ditukar,
                            // biarkan index lain apa adanya.
                            $primaryContact = [];
                            foreach ((array) $submitForm->getData('primaryContact') as $idx) {
                                $idx = (int) $idx;
                                if ($idx === $moveAuthorIndex) {
                                    $idx = $swapWith;
                                } elseif ($idx === $swapWith) {
                                    $idx = $moveAuthorIndex;
                                }
                                $primaryContact[] = $idx;
                            }
                            $submitForm->setData('primaryContact', $primaryContact);
                        }
                        $submitForm->setData('authors', $authors);

                    } elseif ($request->getUserVar('addFunder')) {
                        // [WIZDAM] Tambah baris funder (pendanaan/hibah) --
                        // pola sama persis dengan addAuthor di atas.
                        $editData = true;
                        $funders = $submitForm->getData('funders');
                        array_push($funders, []);
                        $submitForm->setData('funders', $funders);

                    } elseif (($delFunder = $request->getUserVar('delFunder')) && count($delFunder) == 1) {
                        // [WIZDAM] Hapus baris funder -- pola sama persis
                        // dengan delAuthor, TANPA penanganan primaryContact
                        // (funder tidak punya konsep setara itu).
                        $editData = true;
                        list($delFunder) = array_keys($delFunder);
                        $delFunder = (int) $delFunder;
                        $funders = $submitForm->getData('funders');
                        if (isset($funders[$delFunder]['funderId']) && !empty($funders[$delFunder]['funderId'])) {
                            $deletedFunders = explode(':', (string) $submitForm->getData('deletedFunders'));
                            array_push($deletedFunders, $funders[$delFunder]['funderId']);
                            $submitForm->setData('deletedFunders', join(':', $deletedFunders));
                        }
                        array_splice($funders, $delFunder, 1);
                        $submitForm->setData('funders', $funders);

                    } elseif ($request->getUserVar('moveFunder')) {
                        // [WIZDAM] Pindah urutan funder naik/turun -- pola
                        // sama persis dengan moveAuthor, TANPA penyesuaian
                        // primaryContact.
                        $editData = true;
                        $moveFunderDir = $request->getUserVar('moveFunderDir');
                        $moveFunderDir = $moveFunderDir == 'u' ? 'u' : 'd';
                        $moveFunderIndex = (int) $request->getUserVar('moveFunderIndex');
                        $funders = $submitForm->getData('funders');

                        if (!(($moveFunderDir == 'u' && $moveFunderIndex <= 0) || ($moveFunderDir == 'd' && $moveFunderIndex >= count($funders) - 1))) {
                            $tmpFunder = $funders[$moveFunderIndex];
                            if ($moveFunderDir == 'u') {
                                $funders[$moveFunderIndex] = $funders[$moveFunderIndex - 1];
                                $funders[$moveFunderIndex - 1] = $tmpFunder;
                            } else {
                                $funders[$moveFunderIndex] = $funders[$moveFunderIndex + 1];
                                $funders[$moveFunderIndex + 1] = $tmpFunder;
                            }
                        }
                        $submitForm->setData('funders', $funders);
                    }
                    break;

                case 4:
                    // [WIZDAM] Upload naskah utama -- DIPINDAHKAN dari
                    // case 2 LAMA (Step 4 baru = gabungan upload naskah
                    // utama + file pendukung, lihat AuthorSubmitStep4Form).
                    if ($request->getUserVar('uploadSubmissionFile')) {
                        $submitForm->uploadSubmissionFile('submissionFile');
                        $editData = true;
                    }
                    // File pendukung -- TETAP di case 4, TIDAK berubah
                    // dari sebelumnya (kebetulan tetap benar karena file
                    // pendukung tetap tinggal di Step 4 pada struktur baru).
                    if ($request->getUserVar('submitUploadSuppFile')) {
                        $this->submitUploadSuppFile([], $request);
                        return;
                    }
                    break;
            }

            if (!isset($editData) && $submitForm->validate()) {
                $articleId = $submitForm->execute();
                
                // [LUMERA] Check hook signature compatibility (references)
                HookRegistry::dispatch('Author::SubmitHandler::saveSubmit', [&$step, &$article, &$submitForm]);

                if ($step == 5) {
                    // Send a notification to associated users
                    import('classes.notification.NotificationManager');
                    $notificationManager = new NotificationManager();
                    /** @var ArticleDAO $articleDao */
                    $articleDao = DAORegistry::getDAO('ArticleDAO');
                    $article = $articleDao->getArticle($articleId);
                    /** @var RoleDAO $roleDao */
                    $roleDao = DAORegistry::getDAO('RoleDAO');
                    $editors = $roleDao->getUsersByRoleId(ROLE_ID_EDITOR, $journal->getId());
                    while ($editor = $editors->next()) {
                        $notificationManager->createNotification(
                            $request, $editor->getId(), NOTIFICATION_TYPE_ARTICLE_SUBMITTED,
                            $article->getJournalId(), ASSOC_TYPE_ARTICLE, $article->getId()
                        );
                        unset($editor);
                    }

                    $journal = $request->getJournal();
                    $templateMgr = TemplateManager::getManager();
                    $templateMgr->assign('journal', $journal);
                    // If this is an editor and there is a
                    // submission file, article can be expedited.
                    if (Validation::isEditor($journal->getId()) && $article->getSubmissionFileId()) {
                        $templateMgr->assign('canExpedite', true);
                    }
                    $templateMgr->assign('articleId', $articleId);
                    $templateMgr->assign('helpTopicId','submission.index');
                    
                    $templateMgr->display('author/submit/complete.tpl');

                } else {
                    $request->redirect(null, null, 'submit', $step+1, ['articleId' => $articleId]);
                }
            } else {
                $submitForm->display();
            }
        }
    }

    /**
     * Create new supplementary file with a uploaded file.
     * @param array $args
     * @param PKPRequest $request
     */
    public function submitUploadSuppFile($args, $request) {
        $articleId = (int) $request->getUserVar('articleId');
        $journal = $request->getJournal();

        $this->validate(null, $request, $articleId); // Pass null first to skip context check or handle in validate
        $article = $this->article;
        $this->setupTemplate($request, true);

        import('classes.author.form.submit.AuthorSubmitSuppFileForm');
        $submitForm = new AuthorSubmitSuppFileForm($article, $journal);
        $submitForm->setData('title', [$article->getLocale() => __('common.untitled')]);
        $suppFileId = $submitForm->execute();

        $request->redirect(null, null, 'submitSuppFile', $suppFileId, ['articleId' => $articleId]);
    }

    /**
     * Display supplementary file submission form.
     * @param array $args optional, if set the first parameter is the supplementary file to edit
     * @param PKPRequest $request
     */
    public function submitSuppFile($args, $request) {
        $articleId = (int) $request->getUserVar('articleId');
        $suppFileId = isset($args[0]) ? (int) $args[0] : 0;
        $journal = $request->getJournal();

        $this->validate(null, $request, $articleId);
        $article = $this->article;
        $this->setupTemplate($request, true);

        import('classes.author.form.submit.AuthorSubmitSuppFileForm');
        $submitForm = new AuthorSubmitSuppFileForm($article, $journal, $suppFileId);

        if ($submitForm->isLocaleResubmit()) {
            $submitForm->readInputData();
        } else {
            $submitForm->initData();
        }
        $submitForm->display();
    }

    /**
     * Save a supplementary file.
     * @param array $args optional, if set the first parameter is the supplementary file to update
     * @param PKPRequest $request
     */
    public function saveSubmitSuppFile($args, $request) {
        $articleId = (int) $request->getUserVar('articleId');
        $suppFileId = isset($args[0]) ? (int) $args[0] : 0;
        $journal = $request->getJournal();

        $this->validate(null, $request, $articleId);
        $article = $this->article;
        $this->setupTemplate($request, true);

        import('classes.author.form.submit.AuthorSubmitSuppFileForm');
        $submitForm = new AuthorSubmitSuppFileForm($article, $journal, $suppFileId);
        $submitForm->readInputData();

        if ($submitForm->validate()) {
            $submitForm->execute();
            $request->redirect(null, null, 'submit', '4', ['articleId' => $articleId]);
        } else {
            $submitForm->display();
        }
    }

    /**
     * Delete a supplementary file.
     * @param array $args, the first parameter is the supplementary file to delete
     * @param PKPRequest $request
     */
    public function deleteSubmitSuppFile($args, $request) {
        import('classes.file.ArticleFileManager');

        $articleId = (int) $request->getUserVar('articleId');
        $suppFileId = (int) array_shift($args);

        $this->validate(null, $request, $articleId);
        $article = $this->article;
        $this->setupTemplate($request, true);

        /** @var SuppFileDAO $suppFileDao */
        $suppFileDao = DAORegistry::getDAO('SuppFileDAO');
        $suppFile = $suppFileDao->getSuppFile($suppFileId, $articleId);
        $suppFileDao->deleteSuppFileById($suppFileId, $articleId);

        if ($suppFile->getFileId()) {
            $articleFileManager = new ArticleFileManager($articleId);
            $articleFileManager->deleteFile($suppFile->getFileId());
        }

        $request->redirect(null, null, 'submit', '4', ['articleId' => $articleId]);
    }

    /**
     * Expedite a submission -- rush it through the editorial process, for
     * users who are both authors and editors.
     * @param array $args
     * @param PKPRequest $request
     */
    public function expediteSubmission($args, $request) {
        $articleId = (int) $request->getUserVar('articleId');
        $this->validate(null, $request, $articleId);
        $journal = $request->getJournal();
        $article = $this->article;

        // The author must also be an editor to perform this task.
        if (Validation::isEditor($journal->getId()) && $article->getSubmissionFileId()) {
            import('classes.submission.editor.EditorAction');
            EditorAction::expediteSubmission($article, $request);
            $request->redirect(null, 'editor', 'submissionEditing', [$article->getId()]);
        }

        $request->redirect(null, null, 'track');
    }

    /**
     * Validation check for submission.
     * Checks that article ID is valid, if specified.
     * @param mixed $requiredContexts (Legacy)
     * @param PKPRequest $request
     * @param int|null $articleId
     * @param string|null $reason (Legacy)
     * @param int|bool $step (Additional param for SubmitHandler logic)
     * @return bool
     */
    public function validate($requiredContexts = null, $request = null, $articleId = null, $reason = null, $step = false) {
        // 1. Normalisasi Request (Core Security)
        // Jika argumen pertama adalah Request, geser semua
        if ($requiredContexts instanceof PKPRequest) {
            $realRequest = $requiredContexts;
            $realArticleId = (int) $request; 
            $realStep = (int) $articleId;
        } else {
            $realRequest = ($request instanceof PKPRequest) ? $request : Application::get()->getRequest();
            $realArticleId = (int) $articleId;
            $realStep = (int) $step;
        }

        // 2. Jalankan validasi dasar parent (User Login & Journal Context)
        parent::validate(null, $realRequest);

        $journal = $realRequest->getJournal();
        $user = $realRequest->getUser();

        if (!$journal || !$user) {
            $realRequest->redirect(null, 'login');
            return false;
        }

        // 3. Ambil data artikel jika ada ID
        /** @var ArticleDAO $articleDao */
        $articleDao = DAORegistry::getDAO('ArticleDAO');
        $article = null;

        if ($realArticleId > 0) {
            $article = $articleDao->getArticle($realArticleId);
            
            // Keamanan: Pastikan artikel milik user dan jurnal yang benar.
            if (
                !$article
                || (int) $article->getUserId() !== (int) $user->getId()
                || (int) $article->getJournalId() !== (int) $journal->getId()
            ) {
                $realRequest->redirect(null, 'author');
                return false;
            }

            // Validasi Step vs Progress (Penyebab Loop)
            $progress = (int) $article->getSubmissionProgress();
            if ($progress == 0) $progress = 1; // Jika baru mulai

            // Jika user mencoba akses step lebih tinggi dari yang sudah dicapai
            if ($realStep > 0 && $realStep > $progress) {
                $realRequest->redirect(null, null, 'submit', [$progress], ['articleId' => $realArticleId]);
                return false;
            }
        } elseif ($realStep > 1) {
            // Jika tidak ada ID tapi mencoba akses step > 1
            $realRequest->redirect(null, null, 'submit', [1]);
            return false;
        }

        $this->article = $article;
        return true;
    }

}
?>