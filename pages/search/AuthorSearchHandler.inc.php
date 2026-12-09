<?php
declare(strict_types=1);

/**
 * @file pages/search/AuthorSearchHandler.inc.php
 * 
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Lumera Team
 * Distributed under the GNU GPL v3.
 *
 * @class AuthorSearchHandler
 * @ingroup pages_search
 *
 * @brief Handle requests for browsing/searching published articles by author.
 *
 * [WIZDAM] Dipecah dari SearchHandler.inc.php (sebelumnya satu class
 * menangani search+authors+titles+categories+category sekaligus) menjadi
 * 4 class terpisah: SearchHandler (base + Search itu sendiri),
 * AuthorSearchHandler (file ini), TitleSearchHandler, CategorySearchHandler.
 * Isi method authors() di bawah ini SALINAN PERSIS dari SearchHandler.inc.php
 * asli -- termasuk seluruh perbaikan N+1 (memoization getAuthorUserMatch,
 * batch DAO lookups) yang sudah dikerjakan sebelumnya -- tidak ada logika
 * yang diubah, cuma dipindah lokasi filenya.
 */

import('pages.search.SearchHandler');

class AuthorSearchHandler extends SearchHandler {

    /**
     * Show index of published articles by author.
     * 
     * @param array $args
     * @param PKPRequest|null $request
     */
    public function authors($args, $request = null) {
        $request = $request instanceof PKPRequest ? $request : Application::get()->getRequest();
        $this->validate();
        $this->setupTemplate($request, true);

        $journal = $request->getJournal();
        
        /** @var AuthorDAO $authorDao */
        $authorDao = DAORegistry::getDAO('AuthorDAO');
        /** @var UserDAO $userDao */
        $userDao = DAORegistry::getDAO('UserDAO');

        if (isset($args[0]) && $args[0] === 'view') {
            $firstName = trim((string) $request->getUserVar('firstName'));
            $middleName = trim((string) $request->getUserVar('middleName'));
            $lastName = trim((string) $request->getUserVar('lastName'));
            $affiliation = trim((string) $request->getUserVar('affiliation'));
            $country = trim((string) $request->getUserVar('country'));
            
            // 1. Identitas penulis & pencocokan user
            $authorId = $request->getUserVar('authorId');
            $authorData = ['email' => null, 'url' => null, 'orcid' => null];
            $matchData = [];

            if ($authorId && $authorDao) {
                // ID eksplisit dari URL: perilaku lama dipertahankan.
                $fetchedData = $authorDao->getAuthorAdditionalData($authorId);
                if (is_array($fetchedData)) {
                    $authorData = array_merge($authorData, $fetchedData);
                }
                if ($userDao) {
                    $matchData = $userDao->getAuthorUserMatch(
                        $firstName, $lastName, $authorData['email'] ?? null, $authorData['orcid'] ?? null
                    ) ?: [];
                }
            } elseif ($firstName && $lastName && $authorDao) {
                $authorRecords = $authorDao->getAuthorRecordsForIdentity(
                    $journal ? $journal->getId() : null,
                    $firstName, $middleName, $lastName, $affiliation, $country
                );

                $chosenRecord = null;
                if ($userDao) {
                    foreach ($authorRecords as $record) {
                        if (empty($record['email']) && empty($record['orcid'])) continue;
                        $candidate = $userDao->getAuthorUserMatch(
                            $firstName, $lastName, $record['email'], $record['orcid']
                        ) ?: [];
                        if (!empty($candidate['found'])) {
                            $matchData = $candidate;
                            $chosenRecord = $record;
                            break;
                        }
                    }
                }
                // Tanpa kecocokan user: pakai record dengan bukti terkuat
                // (urutan dari DAO: ber-ORCID, ber-email, terbaru).
                if ($chosenRecord === null && !empty($authorRecords)) {
                    $chosenRecord = $authorRecords[0];
                }

                if ($chosenRecord !== null) {
                    $authorId = $chosenRecord['author_id'];
                    $authorData = [
                        'email' => $chosenRecord['email'],
                        'url' => $chosenRecord['url'],
                        'orcid' => $this->_cleanOrcid($chosenRecord['orcid']),
                    ];
                } else {
                    // Fallback terakhir: perilaku lama.
                    $authorId = $authorDao->getAuthorIdByName($firstName, $lastName);
                    if ($authorId) {
                        $fetchedData = $authorDao->getAuthorAdditionalData($authorId);
                        if (is_array($fetchedData)) {
                            $authorData = array_merge($authorData, $fetchedData);
                        }
                        if ($userDao) {
                            $matchData = $userDao->getAuthorUserMatch(
                                $firstName, $lastName, $authorData['email'] ?? null, $authorData['orcid'] ?? null
                            ) ?: [];
                        }
                    }
                }
            }

            $matchedUser = $matchData['user'] ?? null;

            // 2. Process Affiliations
            $affiliationsArray = !empty($affiliation) 
                ? array_filter(explode("\n", $affiliation), 'trim') 
                : [];

            // 3. Assign to Template
            $templateMgr = TemplateManager::getManager($request);
            
            // [WIZDAM] Micro-payloads
            $templateMgr->assign([
                'authorId' => $authorId,
                'authorEmail' => $authorData['email'] ?? null,
                'authorUrl' => $authorData['url'] ?? null,
                'authorOrcid' => $authorData['orcid'] ?? null,
                'matchedUserId' => $matchData['userId'] ?? null,
                'hasProfileImage' => !empty($matchData['hasImage']),
                'profileImageUrl' => $matchData['imgUrl'] ?? '',
                'user' => $matchedUser ?? new User(),
                'userGender' => ($matchedUser && method_exists($matchedUser, 'getGender')) ? (string) $matchedUser->getGender() : '',
                'affiliations' => $affiliationsArray
            ]);

            $publishedArticles = $authorDao ? $authorDao->getPublishedArticlesForAuthor(
                $journal ? $journal->getId() : null, 
                $firstName, 
                $middleName, 
                $lastName, 
                $affiliation, 
                $country
            ) : [];

            // Inject User Match Data
            $articleAuthors = [];
            if (!empty($publishedArticles)) {
                $articleIds = [];
                $galleysForViews = [];
                foreach ($publishedArticles as $article) {
                    $articleIds[] = (int) $article->getId();
                    foreach ((array) $article->getGalleys() as $galley) {
                        $galleysForViews[] = $galley;
                    }
                }

                if ($authorDao) {
                    $articleAuthors = $authorDao->getAuthorsBySubmissionIds($articleIds);
                }

                $viewsContextId = $journal ? (int) $journal->getId() : null;
                $articleViews = $this->_getPrimaryMetricsBatch(ASSOC_TYPE_ARTICLE, $articleIds, $viewsContextId);
                if ($articleViews !== null) {
                    foreach ($publishedArticles as $article) {
                        $article->setCachedViews($articleViews[(int) $article->getId()] ?? 0);
                    }
                }
                $galleyViews = $this->_getPrimaryMetricsBatch(
                    ASSOC_TYPE_GALLEY,
                    array_map(fn($g) => (int) $g->getId(), $galleysForViews),
                    $viewsContextId
                );
                if ($galleyViews !== null) {
                    foreach ($galleysForViews as $galley) {
                        $galley->setCachedViews($galleyViews[(int) $galley->getId()] ?? 0);
                    }
                }
            }

            $journals = [];
            $issues = [];
            $sections = [];
            $issuesUnavailable = [];

            /** @var IssueDAO $issueDao */
            $issueDao = DAORegistry::getDAO('IssueDAO');
            /** @var SectionDAO $sectionDao */
            $sectionDao = DAORegistry::getDAO('SectionDAO');
            /** @var JournalDAO $journalDao */
            $journalDao = DAORegistry::getDAO('JournalDAO');

            foreach ($publishedArticles as $article) {
                $articleId = $article->getId();
                $issueId = $article->getIssueId();
                $sectionId = $article->getSectionId();
                $journalId = $article->getJournalId();

                if (!isset($issues[$issueId]) && $issueDao) {
                    import('classes.issue.IssueAction');
                    $issue = $issueDao->getIssueById($issueId);
                    $issues[$issueId] = $issue;
                    $issuesUnavailable[$issueId] = $issue && IssueAction::subscriptionRequired($issue) 
                        && (!IssueAction::subscribedUser($journal, $issueId, $articleId) 
                        && !IssueAction::subscribedDomain($journal, $issueId, $articleId));
                }
                if (!isset($journals[$journalId]) && $journalDao) {
                    $journals[$journalId] = $journalDao->getById($journalId);
                }
                if (!isset($sections[$sectionId]) && $sectionDao) {
                    $sections[$sectionId] = $sectionDao->getSection($sectionId, $journalId, true);
                }
            }

            if (empty($publishedArticles)) {
                $request->redirect(null, $request->getRequestedPage());
            }

            // [WIZDAM] Isi label Tipe Artikel untuk SELURUH artikel penulis
            import('classes.article.ArticleType');
            ArticleType::attachDisplayLabels($publishedArticles);

            // [WIZDAM] Micro-payloads
            $templateMgr->assign([
                'publishedArticles' => $publishedArticles,
                'articleAuthors' => $articleAuthors,
                'issues' => $issues,
                'issuesUnavailable' => $issuesUnavailable,
                'sections' => $sections,
                'journals' => $journals,
                'firstName' => $firstName,
                'middleName' => $middleName,
                'lastName' => $lastName,
                'affiliation' => $affiliation
            ]);

            /** @var CountryDAO $countryDao */
            $countryDao = DAORegistry::getDAO('CountryDAO');
            $countryObj = $countryDao ? $countryDao->getCountry($country) : null;
            $templateMgr->assign('country', $countryObj);

            $templateMgr->display('search/authorDetails.tpl');

        } else {
            $searchInitial = trim((string) $request->getUserVar('searchInitial'));
            $searchInitial = preg_match('/^[A-Z]$/i', $searchInitial) ? strtoupper($searchInitial) : '';
            
            $rangeInfo = $this->getRangeInfo('authors');

            $authorsFactory = $authorDao ? $authorDao->getAuthorsAlphabetizedByJournal(
                $journal ? $journal->getId() : null,
                $searchInitial,
                $rangeInfo,
                true
            ) : null;
            
            $authors = $authorsFactory ? $authorsFactory->toArray() : [];

            foreach ($authors as $key => $author) {
                // 1. Fix Missing ID
                if (empty($author->getId()) && $authorDao) {
                    $recoveredId = $authorDao->getAuthorIdByName(
                        $author->getFirstName(), 
                        $author->getLastName()
                    );
                    if ($recoveredId) {
                        $author->setData('id', $recoveredId);
                    }
                }

                // 2. Check User Match
                $matchData = $userDao ? $userDao->getAuthorUserMatch(
                    $author->getFirstName(),
                    $author->getLastName(),
                    $author->getEmail(),
                    $author->getData('orcid')
                ) : [];

                if (!empty($matchData['found'])) {
                    $author->setData('id', $matchData['userId'] ?? null);
                    $author->setData('isVerifiedAuthor', true);
                    $author->setData('userGender', $matchData['gender'] ?? '');
                    $author->setData('hasProfileImage', !empty($matchData['hasImage']));
                    $author->setData('profileImageUrl', $matchData['imgUrl'] ?? '');
                    $author->setData('userInterests', $matchData['interests'] ?? '');
                    $author->setData('userSalutation', $matchData['salutation'] ?? '');
                    $author->setData('userPhone', $matchData['phone'] ?? '');
                    $author->setData('userFax', $matchData['fax'] ?? '');
                } else {
                    $author->setData('isVerifiedAuthor', false);
                }
                
                $authors[$key] = $author;
            }

            import('lib.pkp.classes.core.VirtualArrayIterator');
            $totalCount = $authorsFactory ? $authorsFactory->getCount() : count($authors);
            $currentPage = $authorsFactory ? $authorsFactory->getPage() : 1;
            $itemsPerPage = ($rangeInfo && $rangeInfo->isValid()) ? $rangeInfo->getCount() : max(1, count($authors));
            $authorsIterator = new VirtualArrayIterator($authors, $totalCount, $currentPage, $itemsPerPage);

            $templateMgr = TemplateManager::getManager($request);
            $templateMgr->assign([
                'searchInitial' => $request->getUserVar('searchInitial'),
                'alphaList' => explode(' ', __('common.alphaList')),
                'authors' => $authorsIterator
            ]);
            
            $templateMgr->display('search/authorIndex.tpl');
        }
    }

    /**
     * [LUMERA] Bersihkan ORCID dengan aturan yang SAMA seperti
     * AuthorDAO::getAuthorAdditionalData(): buang prefiks URL dan format
     * 16 digit polos menjadi 0000-0000-0000-0000.
     * @param string|null $orcid
     * @return string|null
     */
    private function _cleanOrcid(?string $orcid): ?string {
        if ($orcid === null || $orcid === '') return null;
        $s = preg_replace('/(https?:\/\/)?(orcid\.org\/)?/', '', $orcid);
        if (preg_match('/^\d{16}$/', $s)) {
            $s = substr($s, 0, 4) . '-' . substr($s, 4, 4) . '-' . substr($s, 8, 4) . '-' . substr($s, 12, 4);
        }
        return $s;
    }

    /**
     * [LUMERA PERF] Ambil metrik utama (primary metric) untuk banyak assoc_id
     * sekaligus, dengan semantik SAMA PERSIS seperti
     * Application::getPrimaryMetricByAssoc() yang dipanggil getViews() per item:
     * metric type default, filter context jurnal aktif, total per assoc_id.
     * Bedanya hanya: satu panggilan getMetrics() untuk semua ID (filter
     * assoc_id berupa array -> IN (...)), dikelompokkan per assoc_id.
     *
     * @param int $assocType ASSOC_TYPE_ARTICLE / ASSOC_TYPE_GALLEY
     * @param array $assocIds
     * @param int|null $contextId
     * @return array|null [assocId => int]; null
     */
    private function _getPrimaryMetricsBatch(int $assocType, array $assocIds, ?int $contextId): ?array {
        $assocIds = array_values(array_unique(array_map('intval', $assocIds)));
        if (empty($assocIds)) return [];

        $filter = [
            STATISTICS_DIMENSION_ASSOC_TYPE => $assocType,
            STATISTICS_DIMENSION_ASSOC_ID => $assocIds,
        ];
        if ($contextId !== null) {
            $filter[STATISTICS_DIMENSION_CONTEXT_ID] = $contextId;
        }

        $application = PKPApplication::getApplication();
        $rows = $application->getMetrics(null, [STATISTICS_DIMENSION_ASSOC_ID], $filter);
        if (!is_array($rows)) return null;

        $views = [];
        foreach ($rows as $row) {
            if (!isset($row[STATISTICS_DIMENSION_ASSOC_ID])) continue;
            $id = (int) $row[STATISTICS_DIMENSION_ASSOC_ID];
            // Sama seperti getPrimaryMetricByAssoc(): baris PERTAMA per assoc_id.
            if (isset($views[$id])) continue;
            $metric = $row[STATISTICS_METRIC] ?? 0;
            $views[$id] = is_numeric($metric) ? (int) $metric : 0;
        }
        return $views;
    }

}
?>