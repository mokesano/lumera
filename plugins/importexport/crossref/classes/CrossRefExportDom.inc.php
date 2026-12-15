<?php
declare(strict_types=1);

/**
 * @file plugins/importexport/crossref/classes/CrossRefExportDom.inc.php
 *
 * Copyright (c) 2013-2019 Simon Fraser University
 * Copyright (c) 2003-2019 John Willinsky
 * Distributed under the GNU GPL v2. For full terms see the file docs/COPYING.
 *
 * @class CrossRefExportDom
 * @ingroup plugins_importexport_crossref_classes
 *
 * @brief CrossRef XML export format implementation.
 */

import('plugins.importexport.crossref.classes.CrossrefDOIExportDom');

// XML attributes
define('CROSSREF_XMLNS_XSI' , 'http://www.w3.org/2001/XMLSchema-instance');
// [WIZDAM] Skema 5.5.0 (4.3.6 dijadwalkan deprecated akhir 2028).
// Perubahan struktural yang wajib hanya <affiliation> -> <affiliations>.
define('CROSSREF_XMLNS' , 'http://www.crossref.org/schema/5.5.0');
define('CROSSREF_VERSION' , '5.5.0');
define('CROSSREF_XSI_SCHEMAVERSION' , '5.5.0');
define('CROSSREF_XSI_SCHEMALOCATION' , 'http://www.crossref.org/schema/5.5.0 https://www.crossref.org/schemas/crossref5.5.0.xsd');

class CrossRefExportDom extends CrossrefDOIExportDom {

    /**
     * Constructor
     * @param PKPRequest $request
     * @param CrossrefDoiExportPlugin $plugin
     * @param Journal $journal
     * @param PubObjectCache $objectCache
     */
    public function __construct($request, $plugin, $journal, $objectCache) {
        parent::__construct($request, $plugin, $journal, $objectCache);
    }

    /**
     * [SHIM] Backward Compatibility
     * @param PKPRequest $request
     * @param CrossrefDoiExportPlugin $plugin
     * @param Journal $journal
     * @param PubObjectCache $objectCache
     */
    public function CrossRefExportDom($request, $plugin, $journal, $objectCache) {
        if (Config::getVar('debug', 'deprecation_warnings')) {
            trigger_error(
                "Class '" . get_class($this) . "' uses deprecated constructor " . get_class($this) . "(). Please refactor to use __construct().",
                E_USER_DEPRECATED
            );
        }
        $args = func_get_args();
        call_user_func_array([$this, '__construct'], $args);
    }

    //
    // Public methods
    //
    /**
     * Generate the CrossRef XML document.
     * @param array $objects Array of objects to export
     * @return object XMLDocument
     * @see CrossrefDOIExportDom::generate()
     */
    public function generate($objects) {
        $journal = $this->getJournal();

        // Create the XML document and its root element.
        $doc = $this->getDoc();
        $rootElement = $this->rootElement();
        XMLCustomWriter::appendChild($doc, $rootElement);

        // Create Head Node and all parts inside it
        $head = $this->_generateHeadDom($doc, $journal);
        XMLCustomWriter::appendChild($rootElement, $head);

        // The body node contains everything
        $bodyNode = XMLCustomWriter::createElement($doc, 'body');
        XMLCustomWriter::appendChild($rootElement, $bodyNode);

        // [WIZDAM] Satu <journal> per issue: journal_metadata + journal_issue
        // ditulis sekali, semua journal_article issue itu di bawahnya.
        $journalNodesByIssue = [];

        foreach ($objects as $object) {
            // Retrieve required publication objects.
            $pubObjects = $this->retrievePublicationObjects($object);
            $issue = $pubObjects['issue'] ?? null;
            $article = $pubObjects['article'] ?? null;

            if ($object instanceof Issue && $issue) {
                $articlesByIssue = $pubObjects['articlesByIssue'] ?? [];
                foreach ($articlesByIssue as $articleItem) {
                    if ($articleItem->getPubId('doi')) {
                        $this->_appendArticleXML($doc, $journal, $issue, $articleItem, $bodyNode, $journalNodesByIssue);
                    }
                }
            } elseif ($object instanceof PublishedArticle && $article) {
                if ($article->getPubId('doi')) {
                    $this->_appendArticleXML($doc, $journal, $issue, $article, $bodyNode, $journalNodesByIssue);
                }
            }
        }

        return $doc;
    }

    //
    // Implementation of template methods from DOIExportDom
    //
    /**
     * Get the name of the root element.
     * @see CrossrefDOIExportDom::getRootElementName()
     * @return string
     */
    public function getRootElementName(): string {
        return 'doi_batch';
    }

    /**
     * Get the XML namespace.
     * @see CrossrefDOIExportDom::getNamespace()
     * @return string
     */
    public function getNamespace(): string {
        return CROSSREF_XMLNS;
    }

    /**
     * Get the XML schema version.
     * @see CrossrefDOIExportDom::getXmlSchemaVersion()
     * @return string
     */
    public function getXmlSchemaVersion(): string {
        return CROSSREF_XSI_SCHEMAVERSION;
    }

    /**
     * Get the XML schema location.
     * @see CrossrefDOIExportDom::getXmlSchemaLocation()
     * @return string
     */
    public function getXmlSchemaLocation(): string {
        return CROSSREF_XSI_SCHEMALOCATION;
    }

    /**
     * Retrieve the publication objects required for export.
     * @param Issue|PublishedArticle|ArticleGalley $object
     * @return array
     * @see CrossrefDOIExportDom::retrievePublicationObjects()
     */
    public function retrievePublicationObjects($object): array {
        // Retrieve basic Lumera objects.
        $publicationObjects = parent::retrievePublicationObjects($object);

        // For issues: Retrieve all articles of the issue.
        if ($object instanceof Issue && isset($publicationObjects['issue'])) {
            $publicationObjects['articlesByIssue'] = $this->retrieveArticlesByIssue($publicationObjects['issue']);
        }

        return $publicationObjects;
    }

    //
    // Private helper methods
    //
    /**
     * Generate the <head> tag that accompanies each submission
     * @see CrossrefDOIExportDom::generateHeadDom()
     * @param object $doc
     * @param Journal $journal
     * @return object
     */
    public function _generateHeadDom($doc, $journal) {
        $head = XMLCustomWriter::createElement($doc, 'head');

        // DOI batch ID is a simple tracking ID: initials + timestamp
        $initials = (string) $journal->getSetting('initials', $journal->getPrimaryLocale());
        XMLCustomWriter::createChildWithText($doc, $head, 'doi_batch_id', $initials . '_' . time());
        $microtime = microtime(true);
        $timestamp = date('YmdHis', (int) $microtime)
            . sprintf('%03d', (int) (($microtime - floor($microtime)) * 1000));
        XMLCustomWriter::createChildWithText($doc, $head, 'timestamp', $timestamp);

        $journalId = (int) $journal->getId();
        $plugin = $this->_plugin;

        // [WIZDAM] Resolusi lewat DoiCredentialService dulu -- jurnal
        // Ownership (publisherPartnerships=false) memakai nama/email
        // depositor Publisher terpusat (halaman DOI Settings site admin).
        // Jurnal Partnership tetap memakai setting plugin miliknya sendiri
        // (DoiCredentialService::resolveForJournal() sudah menanganinya).
        // Fallback ke kontak dukungan jurnal DIPERTAHANKAN sebagai jaring
        // pengaman terakhir kalau kredensial Publisher pun belum diisi.
        import('lib.wizdam.classes.services.DoiCredentialService');
        $doiCredentials = DoiCredentialService::resolveForJournal($journal);

        $depositorName = $doiCredentials->getCrossrefDepositorName();
        if ($depositorName === '') {
            $depositorName = (string) $journal->getSetting('supportName');
        }

        $depositorEmail = $doiCredentials->getCrossrefEmail();
        if ($depositorEmail === '') {
            $depositorEmail = (string) $journal->getSetting('supportEmail');
        }
        
        $depositorNode = $this->_generateDepositorDom($doc, $depositorName, $depositorEmail);
        XMLCustomWriter::appendChild($head, $depositorNode);

        /* The registrant is assumed to be the Publishing institution */
        $publisherInstitution = (string) $journal->getSetting('publisherInstitution');
        XMLCustomWriter::createChildWithText($doc, $head, 'registrant', $publisherInstitution);

        return $head;
    }

    /**
     * Generate depositor node
     * @see CrossrefDOIExportDom::generateDepositorDom()
     * @param object $doc
     * @param string $name
     * @param string $email
     * @return object
     */
    public function _generateDepositorDom($doc, $name, $email) {
        $depositor = XMLCustomWriter::createElement($doc, 'depositor');
        XMLCustomWriter::createChildWithText($doc, $depositor, 'depositor_name', $name);
        XMLCustomWriter::createChildWithText($doc, $depositor, 'email_address', $email);

        return $depositor;
    }

    /**
     * Generate and append the XML per article
     * @see CrossrefDOIExportDom::appendArticleXML()
     * @param object $doc
     * @param Journal $journal
     * @param Issue $issue
     * @param PublishedArticle $article
     * @param object $bodyNode
     */
    public function _appendArticleXML($doc, $journal, $issue, $article, $bodyNode, array &$journalNodesByIssue = []) {
        $sectionId = (int) $article->getSectionId();
        /** @var SectionDAO $sectionDao */
        $sectionDao = DAORegistry::getDAO('SectionDAO');
        $section = $sectionDao->getSection($sectionId);

        // Pakai ulang <journal> milik issue yang sama bila sudah
        // dibuat di batch ini (lihat generate()).
        $issueKey = $issue ? (int) $issue->getId() : 0;
        if ($issueKey > 0 && isset($journalNodesByIssue[$issueKey])) {
            $journalNode = $journalNodesByIssue[$issueKey];
        } else {
            // Create the journal node
            $journalNode = XMLCustomWriter::createElement($doc, 'journal');
            $journalMetadataNode = $this->_generateJournalMetadataDom($doc, $journal);
            XMLCustomWriter::appendChild($journalNode, $journalMetadataNode);

            // Create the journal_issue node
            $journalIssueNode = $this->_generateJournalIssueDom($doc, $journal, $issue, $section, $article);
            XMLCustomWriter::appendChild($journalNode, $journalIssueNode);

            XMLCustomWriter::appendChild($bodyNode, $journalNode);
            if ($issueKey > 0) {
                $journalNodesByIssue[$issueKey] = $journalNode;
            }
        }

        // Create the article node
        $journalArticleNode = $this->_generateJournalArticleDom($doc, $journal, $issue, $section, $article);
        XMLCustomWriter::appendChild($journalNode, $journalArticleNode);
    }

    /**
     * Generate metadata for journal - accompanies every article
     * @see CrossrefDOIExportDom::generateJournalMetadataDom()
     * @param object $doc
     * @param Journal $journal
     * @return object
     */
    public function _generateJournalMetadataDom($doc, $journal) {
        $journalMetadataNode = XMLCustomWriter::createElement($doc, 'journal_metadata');

        /* Full Title of Journal */
        $journalTitle = (string) $journal->getTitle($journal->getPrimaryLocale());
        // Attempt a fall back, in case the localized name is not set.
        if ($journalTitle === '') {
            $journalTitle = (string) $journal->getSetting('abbreviation', $journal->getPrimaryLocale());
        }
        XMLCustomWriter::createChildWithText($doc, $journalMetadataNode, 'full_title', $journalTitle);

        /* Abbreviated title - defaulting to initials if no abbreviation found */
        $abbreviation = (string) $journal->getSetting('abbreviation', $journal->getPrimaryLocale());
        if ($abbreviation !== '') {
            XMLCustomWriter::createChildWithText($doc, $journalMetadataNode, 'abbrev_title', $abbreviation);
        } else {
            $initials = (string) $journal->getSetting('initials', $journal->getPrimaryLocale());
            XMLCustomWriter::createChildWithText($doc, $journalMetadataNode, 'abbrev_title', $initials);
        }

        /* Both ISSNs are permitted for CrossRef, so sending whichever one (or both) */
        $onlineIssn = (string) $journal->getSetting('onlineIssn');
        if ($onlineIssn !== '') {
            $onlineISSNNode = XMLCustomWriter::createChildWithText($doc, $journalMetadataNode, 'issn', $onlineIssn);
            XMLCustomWriter::setAttribute($onlineISSNNode, 'media_type', 'electronic');
        }

        $printIssn = (string) $journal->getSetting('printIssn');
        if ($printIssn !== '') {
            $printISSNNode = XMLCustomWriter::createChildWithText($doc, $journalMetadataNode, 'issn', $printIssn);
            XMLCustomWriter::setAttribute($printISSNNode, 'media_type', 'print');
        }

        return $journalMetadataNode;
    }

    /**
     * Generate journal issue tag to accompany every article
     * @see CrossrefDOIExportDom::generateJournalIssueDom()
     * @param object $doc
     * @param Journal $journal
     * @param Issue $issue
     * @param Section $section
     * @param PublishedArticle $article
     * @return object
     */
    public function _generateJournalIssueDom($doc, $journal, $issue, $section, $article) {
        $journalIssueNode = XMLCustomWriter::createElement($doc, 'journal_issue');

        if ($issue->getDatePublished()) {
            $publicationDateNode = $this->_generatePublisherDateDom($doc, $issue->getDatePublished());
            XMLCustomWriter::appendChild($journalIssueNode, $publicationDateNode);
        }

        $volume = $issue->getVolume();
        if ($volume !== null && $volume !== '') {
            $journalVolumeNode = XMLCustomWriter::createElement($doc, 'journal_volume');
            XMLCustomWriter::appendChild($journalIssueNode, $journalVolumeNode);
            XMLCustomWriter::createChildWithText($doc, $journalVolumeNode, 'volume', (string) $volume);
        }
        
        $number = $issue->getNumber();
        if ($number !== null && $number !== '') {
            XMLCustomWriter::createChildWithText($doc, $journalIssueNode, 'issue', (string) $number);
        }

        $issueDoi = $issue->getPubId('doi');
        if ($issue->getDatePublished() && $issueDoi) {
            $request = $this->getRequest();
            $issueUrl = $request->url($journal->getPath(), 'issue', 'view', [$issue->getBestIssueId($journal)]);
            $issueDoiNode = $this->_generateDOIdataDom($doc, $issueDoi, $issueUrl);
            XMLCustomWriter::appendChild($journalIssueNode, $issueDoiNode);
        }

        return $journalIssueNode;
    }

    /**
     * Generate the journal_article node (the heart of the file).
     * @see CrossrefDOIExportDom::generateJournalArticleDom()
     * @param object $doc
     * @param Journal $journal
     * @param Issue $issue
     * @param Section $section
     * @param PublishedArticle $article
     * @return object
     */
    public function _generateJournalArticleDom($doc, $journal, $issue, $section, $article) {
        // Create the base node
        $journalArticleNode = XMLCustomWriter::createElement($doc, 'journal_article');
        XMLCustomWriter::setAttribute($journalArticleNode, 'publication_type', 'full_text');

        /* Titles */
        // markup HTML mentah seperti <i>...</i> untuk nama spesies latin.
        $titlesNode = XMLCustomWriter::createElement($doc, 'titles');
        $titleNode = XMLCustomWriter::createElement($doc, 'title');
        $this->_appendFaceMarkup($doc, $titleNode, (string) $article->getTitle($article->getLocale()));
        XMLCustomWriter::appendChild($titlesNode, $titleNode);
        XMLCustomWriter::appendChild($journalArticleNode, $titlesNode);

        /* AuthorList */
        $contributorsNode = XMLCustomWriter::createElement($doc, 'contributors');
        $isFirst = true;
        $authors = $article->getAuthors();
        if (is_array($authors)) {
            foreach ($authors as $author) {
                $authorNode = $this->_generateAuthorDom($doc, $author, $isFirst);
                $isFirst = false;
                XMLCustomWriter::appendChild($contributorsNode, $authorNode);
            }
        }
        XMLCustomWriter::appendChild($journalArticleNode, $contributorsNode);

        /* Abstracts */
        $abstract = $article->getAbstract($journal->getPrimaryLocale());
        if (!empty($abstract)) {
            $abstractNode = XMLCustomWriter::createElement($doc, 'jats:abstract');
            $abstractPNode = XMLCustomWriter::createElement($doc, 'jats:p');
            // Mode JATS: di dalam jats:p Schema 5.x hanya menerima
            // jats:italic/jats:bold/jats:sub/jats:sup/... -- <i> Crossref
            $this->_appendFaceMarkup($doc, $abstractPNode, (string) $abstract, true);
            XMLCustomWriter::appendChild($abstractNode, $abstractPNode);
            XMLCustomWriter::appendChild($journalArticleNode, $abstractNode);
        }

        /* publication date of article */
        $datePublished = $article->getDatePublished() ?: $issue->getDatePublished();
        if ($datePublished) {
            $publicationDateNode = $this->_generatePublisherDateDom($doc, $datePublished);
            XMLCustomWriter::appendChild($journalArticleNode, $publicationDateNode);
        }

        /* publisher_item is the article pages */
        $pages = $article->getPageArray();
        if (is_array($pages) && !empty($pages)) {
            $firstRange = array_shift($pages);
            $firstPage = (string) array_shift($firstRange);
            $lastPage = !empty($firstRange) ? (string) array_shift($firstRange) : '';
            
            // CrossRef accepts no punctuation in first_page or last_page
            if ((!empty($firstPage) || $firstPage === "0") && !preg_match('/[^[:alnum:]]/', $firstPage) && !preg_match('/[^[:alnum:]]/', $lastPage)) {
                $pageNode = XMLCustomWriter::createElement($doc, 'pages');
                XMLCustomWriter::createChildWithText($doc, $pageNode, 'first_page', $firstPage);
                if ($lastPage !== '') {
                    XMLCustomWriter::createChildWithText($doc, $pageNode, 'last_page', $lastPage);
                }
                $otherPages = '';
                foreach ($pages as $range) {
                    $otherPages .= ($otherPages !== '' ? ',' : '') . implode('-', $range);
                }
                if ($otherPages !== '') {
                    XMLCustomWriter::createChildWithText($doc, $pageNode, 'other_pages', $otherPages);
                }
                XMLCustomWriter::appendChild($journalArticleNode, $pageNode);
            }
        }

        /* License URL */
        $licenseUrl = $article->getLicenseUrl();
        $licenseNode = null;
        if (!empty($licenseUrl)) {
            $licenseNode = XMLCustomWriter::createElement($doc, 'ai:program');
            XMLCustomWriter::setAttribute($licenseNode, 'name', 'AccessIndicators');

            // free_to_read hanya untuk artikel open access (definisi OA aplikasi)
            import('lib.wizdam.trends.TrendsManager');
            if (TrendsManager::checkWizdamOpenAccessStatus($article, (int) $journal->getId(), $journal)) {
                XMLCustomWriter::appendChild($licenseNode, XMLCustomWriter::createElement($doc, 'ai:free_to_read'));
            }

            // applies_to="vor" + start_date: tanpa ini Crossref mencatat content-version "unspecified"
            $licenseRefNode = XMLCustomWriter::createChildWithText($doc, $licenseNode, 'ai:license_ref', (string) $licenseUrl);
            XMLCustomWriter::setAttribute($licenseRefNode, 'applies_to', 'vor');
            $licenseStart = strtotime((string) $article->getDatePublished());
            if ($licenseStart !== false && $licenseStart > 0) {
                XMLCustomWriter::setAttribute($licenseRefNode, 'start_date', date('Y-m-d', $licenseStart));
            }
        }

        // fr:program (FundRef)
        $fundRefNode = $this->_generateFundRefDom($doc, $article);

        // Crossmark
        $crossmarkNode = $this->_generateCrossmarkDom($doc, $journal, $article, $licenseNode, $fundRefNode);
        if ($crossmarkNode) {
            XMLCustomWriter::appendChild($journalArticleNode, $crossmarkNode);
        } else {
            if ($fundRefNode) {
                XMLCustomWriter::appendChild($journalArticleNode, $fundRefNode);
            }
            if ($licenseNode) {
                XMLCustomWriter::appendChild($journalArticleNode, $licenseNode);
            }
        }

        // DOI data node
        /** @var ArticleGalleyDAO $articleGalleyDao */
        $articleGalleyDao = DAORegistry::getDAO('ArticleGalleyDAO');
        $request = $this->getRequest();
        $articleUrl = $request->url($journal->getPath(), 'article', 'view', [$article->getBestArticleId()]);
        $galleys = $articleGalleyDao->getGalleysByArticle((int) $article->getId());
        
        $DOIdataNode = $this->_generateDOIdataDom($doc, (string) $article->getPubId('doi'), $articleUrl, $galleys);
        XMLCustomWriter::appendChild($journalArticleNode, $DOIdataNode);

        // Sitasi (referensi) artikel
        $citationListNode = $this->_generateCitationListDom($doc, $article);
        if ($citationListNode) {
            XMLCustomWriter::appendChild($journalArticleNode, $citationListNode);
        }

        $componentListNode = $this->_generateComponentListDom($doc, $journal, $article);
        if ($componentListNode) {
            XMLCustomWriter::appendChild($journalArticleNode, $componentListNode);
        }

        return $journalArticleNode;
    }

    /**
     * Generate elemen fr:program (FundRef)
     * @param object $doc
     * @param PublishedArticle $article
     * @return object|null
     */
    public function _generateFundRefDom($doc, $article) {
        /** @var ArticleFunderDAO $funderDao */
        $funderDao = DAORegistry::getDAO('ArticleFunderDAO');
        $funders = $funderDao->getByArticleId((int) $article->getId())->toArray();

        // sponsor (field lama, bebas format)
        $sponsorText = trim((string) $article->getLocalizedSponsor());

        if (empty($funders) && $sponsorText === '') {
            return null;
        }

        // FundRef: fr:program
        $fundRefNode = XMLCustomWriter::createElement($doc, 'fr:program');
        XMLCustomWriter::setAttribute($fundRefNode, 'name', 'fundref');

        foreach ($funders as $funder) {
            $funderName = trim((string) $funder->getFunderName());
            if ($funderName === '') {
                continue;
            }

            $fundgroupNode = XMLCustomWriter::createElement($doc, 'fr:assertion');
            XMLCustomWriter::setAttribute($fundgroupNode, 'name', 'fundgroup');

            $funderNameNode = XMLCustomWriter::createElement($doc, 'fr:assertion');
            XMLCustomWriter::setAttribute($funderNameNode, 'name', 'funder_name');
            XMLCustomWriter::appendChild($funderNameNode, XMLCustomWriter::createTextNode($doc, PKPString::html2utf($funderName)));
            XMLCustomWriter::appendChild($fundgroupNode, $funderNameNode);

            $awardNumber = trim((string) $funder->getAwardNumber());
            if ($awardNumber !== '') {
                $awardNumberNode = XMLCustomWriter::createElement($doc, 'fr:assertion');
                XMLCustomWriter::setAttribute($awardNumberNode, 'name', 'award_number');
                XMLCustomWriter::appendChild($awardNumberNode, XMLCustomWriter::createTextNode($doc, PKPString::html2utf($awardNumber)));
                XMLCustomWriter::appendChild($fundgroupNode, $awardNumberNode);
            }

            XMLCustomWriter::appendChild($fundRefNode, $fundgroupNode);
        }

        // Sponsor sebagai fundgroup TAMBAHAN
        if ($sponsorText !== '') {
            $sponsorFundgroupNode = XMLCustomWriter::createElement($doc, 'fr:assertion');
            XMLCustomWriter::setAttribute($sponsorFundgroupNode, 'name', 'fundgroup');

            $sponsorFunderNameNode = XMLCustomWriter::createElement($doc, 'fr:assertion');
            XMLCustomWriter::setAttribute($sponsorFunderNameNode, 'name', 'funder_name');
            XMLCustomWriter::appendChild($sponsorFunderNameNode, XMLCustomWriter::createTextNode($doc, PKPString::html2utf($sponsorText)));
            XMLCustomWriter::appendChild($sponsorFundgroupNode, $sponsorFunderNameNode);

            XMLCustomWriter::appendChild($fundRefNode, $sponsorFundgroupNode);
        }

        return $fundRefNode;
    }

    /**
     * Generate the citation_list node
     * @param object $doc
     * @param PublishedArticle $article
     * @return object|null
     */
    public function _generateCitationListDom($doc, $article) {
        /** @var CitationDAO $citationDao */
        $citationDao = DAORegistry::getDAO('CitationDAO');
        $citations = $citationDao->getObjectsByAssocId(ASSOC_TYPE_ARTICLE, (int) $article->getId());

        $citationListNode = null;
        $key = 0;
        while ($citation = $citations->next()) {
            $rawCitation = trim((string) $citation->getRawCitation());
            if ($rawCitation === '') {
                continue;
            }
            if ($citationListNode === null) {
                $citationListNode = XMLCustomWriter::createElement($doc, 'citation_list');
            }
            $key++;
            $citationNode = XMLCustomWriter::createElement($doc, 'citation');
            XMLCustomWriter::setAttribute($citationNode, 'key', 'ref' . $key);
            XMLCustomWriter::createChildWithText(
                $doc,
                $citationNode,
                'unstructured_citation',
                PKPString::html2utf(strip_tags($rawCitation))
            );
            XMLCustomWriter::appendChild($citationListNode, $citationNode);
        }

        return $citationListNode;
    }

    /**
     * Generates the <crossmark> element. 
     * Returns null without appending anything if the publisher's Crossmark policy is not configured.
     * @param object $doc
     * @param Journal $journal
     * @param PublishedArticle $article
     * @param object|null $licenseNode Node ai:program
     * @param object|null $fundRefNode Node fr:program
     * @return object|null
     */
    public function _generateCrossmarkDom($doc, $journal, $article, $licenseNode, $fundRefNode = null) {
        import('lib.wizdam.classes.services.DoiCredentialService');
        $doiCredentials = DoiCredentialService::resolveForJournal($journal);
        $crossmarkPolicyDoi = $doiCredentials->getCrossmarkPolicyDoi();

        if ($crossmarkPolicyDoi === '') {
            return null;
        }

        $crossmarkNode = XMLCustomWriter::createElement($doc, 'crossmark');
        XMLCustomWriter::createChildWithText($doc, $crossmarkNode, 'crossmark_version', '1');
        XMLCustomWriter::createChildWithText($doc, $crossmarkNode, 'crossmark_policy', $crossmarkPolicyDoi);

        $customMetadataNode = XMLCustomWriter::createElement($doc, 'custom_metadata');

        /** @var ArticleDAO $articleDao */
        $articleDao = DAORegistry::getDAO('ArticleDAO');
        $timeline = $articleDao->getEditorialTimeline((int) $article->getId());

        $order = 0;
        $received = $article->getDateSubmitted();
        if (!empty($received)) {
            $this->_appendPublicationHistoryAssertion($doc, $customMetadataNode, 'received', 'Received', $received, $order++);
        }
        $accepted = $timeline['acceptedDate'] ?? null;
        if (!empty($accepted)) {
            $this->_appendPublicationHistoryAssertion($doc, $customMetadataNode, 'accepted', 'Accepted', $accepted, $order++);
        }
        $publishedOnline = $article->getDatePublished();
        if (!empty($publishedOnline)) {
            $this->_appendPublicationHistoryAssertion($doc, $customMetadataNode, 'published_online', 'Published Online', $publishedOnline, $order++);
        }

        if ($fundRefNode) {
            XMLCustomWriter::appendChild($customMetadataNode, $fundRefNode);
        }

        if ($licenseNode) {
            XMLCustomWriter::appendChild($customMetadataNode, $licenseNode);
        }

        XMLCustomWriter::appendChild($crossmarkNode, $customMetadataNode);

        return $crossmarkNode;
    }

    /**
     * Helper -- satu <assertion> grup publication_history, format tanggal
     * YYYY-MM-DD (cocok dengan contoh XML resmi Crossref dan hasil nyata
     * yang sudah terdeposit sebelumnya untuk publisher ini).
     * @param object $doc
     * @param object $parentNode
     * @param string $name
     * @param string $label
     * @param string $rawDate
     * @param int $order
     */
    private function _appendPublicationHistoryAssertion($doc, $parentNode, $name, $label, $rawDate, $order) {
        $timestamp = strtotime((string) $rawDate);
        if ($timestamp === false) {
            return;
        }
        $assertionNode = XMLCustomWriter::createElement($doc, 'assertion');
        XMLCustomWriter::setAttribute($assertionNode, 'name', $name);
        XMLCustomWriter::setAttribute($assertionNode, 'label', $label);
        XMLCustomWriter::setAttribute($assertionNode, 'group_name', 'publication_history');
        XMLCustomWriter::setAttribute($assertionNode, 'group_label', 'Publication History');
        XMLCustomWriter::setAttribute($assertionNode, 'order', (string) $order);
        $textNode = XMLCustomWriter::createTextNode($doc, date('Y-m-d', $timestamp));
        XMLCustomWriter::appendChild($assertionNode, $textNode);
        XMLCustomWriter::appendChild($parentNode, $assertionNode);
    }

    /**
     * Parses raw HTML into safe mixed-content XML for Crossref titles and abstracts.
     * Processing rules:
     * - Only standard Crossref face markup is allowed: <i>, <b>, <sub>, <sup>, <u>, <scp>.
     * - <em> and <strong> are automatically normalized to <i> and <b>.
     * - All other unknown tags are stripped to prevent invalid XML.
     * - If $jats is true, tags are mapped to JATS equivalents (e.g., <jats:italic>) 
     *   to ensure validity inside <jats:p> elements.
     * 
     * @param object $doc
     * @param object $parentNode
     * @param string $html
     * @param bool $jats
     */
    private function _appendFaceMarkup($doc, $parentNode, $html, $jats = false) {
        $html = (string) $html;
        if (trim($html) === '') {
            return;
        }

        // Normalisasi tag semantik-setara ke bentuk yang dipakai Crossref.
        $html = preg_replace('/<\s*em\s*>/i', '<i>', $html);
        $html = preg_replace('/<\s*\/\s*em\s*>/i', '</i>', $html);
        $html = preg_replace('/<\s*strong\s*>/i', '<b>', $html);
        $html = preg_replace('/<\s*\/\s*strong\s*>/i', '</b>', $html);

        $allowedTags = ['i', 'b', 'sub', 'sup', 'u', 'scp'];
        $jatsTagMap = [
            'i' => 'jats:italic', 'b' => 'jats:bold', 'sub' => 'jats:sub',
            'sup' => 'jats:sup', 'u' => 'jats:underline', 'scp' => 'jats:sc',
        ];
        $pattern = '/<(' . implode('|', $allowedTags) . ')>(.*?)<\/\1>/is';

        $lastPos = 0;
        $hasMatch = preg_match_all($pattern, $html, $matches, PREG_OFFSET_CAPTURE);

        if ($hasMatch) {
            foreach ($matches[0] as $i => $fullMatch) {
                $matchText = $fullMatch[0];
                $matchPos = $fullMatch[1];
                $tag = strtolower($matches[1][$i][0]);
                $inner = $matches[2][$i][0];

                if ($matchPos > $lastPos) {
                    $plainBefore = $this->_stripKnownHtmlTagsOnly(substr($html, $lastPos, $matchPos - $lastPos));
                    if ($plainBefore !== '') {
                        XMLCustomWriter::appendChild($parentNode, $this->_createFaceTextNode($doc, PKPString::html2utf($plainBefore)));
                    }
                }

                $innerPlain = $this->_stripKnownHtmlTagsOnly($inner);
                if ($innerPlain !== '') {
                    $tagNode = XMLCustomWriter::createElement($doc, $jats ? $jatsTagMap[$tag] : $tag);
                    XMLCustomWriter::appendChild($tagNode, $this->_createFaceTextNode($doc, PKPString::html2utf($innerPlain)));
                    XMLCustomWriter::appendChild($parentNode, $tagNode);
                }

                $lastPos = $matchPos + strlen($matchText);
            }
        }

        if ($lastPos < strlen($html)) {
            $plainAfter = $this->_stripKnownHtmlTagsOnly(substr($html, $lastPos));
            if ($plainAfter !== '') {
                XMLCustomWriter::appendChild($parentNode, $this->_createFaceTextNode($doc, PKPString::html2utf($plainAfter)));
            }
        }
    }

    /**
     * Text node untuk mixed content (title/abstract) yang
     * MEMPERTAHANKAN spasi di tepi potongan teks.
     * @param object $doc
     * @param string $text
     * @return object
     */
    private function _createFaceTextNode($doc, $text) {
        $text = (string) $text;
        $lead = preg_match('/^\s/', $text) === 1;
        $trail = preg_match('/\s$/', $text) === 1;
        $clean = Core::cleanVar($text);
        if ($clean === '') {
            $value = ($lead || $trail) ? ' ' : '';
        } else {
            $value = ($lead ? ' ' : '') . $clean . ($trail ? ' ' : '');
        }
        if (method_exists($doc, 'createTextNode')) {
            return $doc->createTextNode($value);
        }
        $node = new XMLNode();
        $node->setValue($value);
        return $node;
    }

    /**
     * Strip semua tag HTML (tag yang valid menurut skema Crossref) dari teks, 
     * tapi biarkan teks di dalamnya tetap ada.
     * @param string $text
     * @return string
     */
    private function _stripKnownHtmlTagsOnly($text) {
        return preg_replace('/<\/?[a-zA-Z][a-zA-Z0-9]*(\s[^<>]*)?>/', '', (string) $text);
    }

    /**
     * Generate the component_list node (supplementary files).
     * @see CrossrefDOIExportDom::generateComponentListDom()
     * @param object $doc
     * @param Journal $journal
     * @param PublishedArticle $article
     * @return object|null
     */
    public function _generateComponentListDom($doc, $journal, $article) {
        $suppFiles = $article->getSuppFiles();
        if (!is_array($suppFiles)) {
            return null;
        }

        $createComponentList = false;
        foreach ($suppFiles as $suppFile) {
            if ($suppFile->getPubId('doi')) {
                $createComponentList = true;
                break;
            }
        }
        
        if (!$createComponentList) {
            return null;
        }

        // Create the base node
        $componentListNode = XMLCustomWriter::createElement($doc, 'component_list');
        $request = $this->getRequest();

        // Run through supp files and add component nodes.
        foreach ($suppFiles as $suppFile) {
            if ($suppFile->getPubId('doi')) {
                $componentNode = XMLCustomWriter::createElement($doc, 'component');
                XMLCustomWriter::setAttribute($componentNode, 'parent_relation', 'isPartOf');

                /* Titles */
                $suppFileTitle = (string) $suppFile->getSuppFileTitle();
                if ($suppFileTitle !== '') {
                    $titlesNode = XMLCustomWriter::createElement($doc, 'titles');
                    XMLCustomWriter::createChildWithText($doc, $titlesNode, 'title', $suppFileTitle);
                    XMLCustomWriter::appendChild($componentNode, $titlesNode);
                }

                // DOI data node
                $suppFileUrl = $request->url(
                    $journal->getPath(), 'article', 'downloadSuppFile', 
                    [(int) $article->getId(), $suppFile->getBestSuppFileId($journal)]
                );
                $suppFileDoiNode = $this->_generateDOIdataDom($doc, (string) $suppFile->getPubId('doi'), $suppFileUrl);
                XMLCustomWriter::appendChild($componentNode, $suppFileDoiNode);
                XMLCustomWriter::appendChild($componentListNode, $componentNode);
            }
        }

        return $componentListNode;
    }

    /**
     * Generate doi_data element - this is what assigns the DOI
     * @param object $doc 
     * @param string $DOI
     * @param string $url
     * @param array|null $galleys
     * @return object
     */
    public function _generateDOIdataDom($doc, $DOI, $url, $galleys = null) {
        $journal = $this->getJournal();
        $request = $this->getRequest();
        $DOIdataNode = XMLCustomWriter::createElement($doc, 'doi_data');
        XMLCustomWriter::createChildWithText($doc, $DOIdataNode, 'doi', $DOI);
        XMLCustomWriter::createChildWithText($doc, $DOIdataNode, 'resource', $url);

        /* article galleys */
        if (is_array($galleys) && !empty($galleys)) {
            foreach ($galleys as $galley) {
                $collectionNode = XMLCustomWriter::createElement($doc, 'collection');
                XMLCustomWriter::setAttribute($collectionNode, 'property', 'crawler-based');
                XMLCustomWriter::appendChild($DOIdataNode, $collectionNode);
                
                $itemNode = XMLCustomWriter::createElement($doc, 'item');
                XMLCustomWriter::setAttribute($itemNode, 'crawler', 'iParadigms');
                XMLCustomWriter::appendChild($collectionNode, $itemNode);
                
                $resourceNode = XMLCustomWriter::createElement($doc, 'resource');
                XMLCustomWriter::appendChild($itemNode, $resourceNode);

                $galleyUrl = $request->url($journal->getPath(), 'article', 'viewFile', [(int) $galley->getArticleId(), $galley->getBestGalleyId($journal)]);
                $urlNode = XMLCustomWriter::createTextNode($doc, $galleyUrl);
                XMLCustomWriter::appendChild($resourceNode, $urlNode);
            }

            // text-mining collection element
            $collectionNode = XMLCustomWriter::createElement($doc, 'collection');
            XMLCustomWriter::setAttribute($collectionNode, 'property', 'text-mining');
            XMLCustomWriter::appendChild($DOIdataNode, $collectionNode);
            
            foreach ($galleys as $galley) {
                $itemNode = XMLCustomWriter::createElement($doc, 'item');
                XMLCustomWriter::appendChild($collectionNode, $itemNode);
                
                $resourceNode = XMLCustomWriter::createElement($doc, 'resource');
                XMLCustomWriter::appendChild($itemNode, $resourceNode);
                
                $remoteGalleyURL = $galley->getRemoteURL();
                if (empty($remoteGalleyURL)) {
                    XMLCustomWriter::setAttribute($resourceNode, 'mime_type', (string) $galley->getFileType());
                }

                $galleyUrl = $request->url($journal->getPath(), 'article', 'viewFile', [(int) $galley->getArticleId(), $galley->getBestGalleyId($journal)]);
                $urlNode = XMLCustomWriter::createTextNode($doc, $galleyUrl);
                XMLCustomWriter::appendChild($resourceNode, $urlNode);
            }
        }

        return $DOIdataNode;
    }

    /**
     * Generate author node
     * @param object $doc
     * @param Author $author
     * @param bool $isFirst
     * @return object
     */
    public function _generateAuthorDom($doc, $author, $isFirst = false) {
        $authorNode = XMLCustomWriter::createElement($doc, 'person_name');
        XMLCustomWriter::setAttribute($authorNode, 'contributor_role', 'author');
        if ($isFirst) {
            XMLCustomWriter::setAttribute($authorNode, 'sequence', 'first');
        } else {
            XMLCustomWriter::setAttribute($authorNode, 'sequence', 'additional');
        }

        $firstName = ucfirst((string) $author->getFirstName());
        $middleName = $author->getMiddleName() ? ' ' . ucfirst((string) $author->getMiddleName()) : '';
        XMLCustomWriter::createChildWithText($doc, $authorNode, 'given_name', $firstName . $middleName);
        XMLCustomWriter::createChildWithText($doc, $authorNode, 'surname', ucfirst((string) $author->getLastName()));

        // Affiliation
        // Skema 5.x: <affiliations> berisi satu <institution> per
        // baris afiliasi. institution_name saja sudah sah; institution_id
        // (ROR) hanya ditulis bila datanya ada (lihat _getAffiliationRorIds).
        $affiliationLines = $this->_getAuthorAffiliationLines($author);
        if (!empty($affiliationLines)) {
            $rorIds = $this->_getAffiliationRorIds($author, count($affiliationLines));
            $affiliationsNode = XMLCustomWriter::createElement($doc, 'affiliations');
            foreach ($affiliationLines as $index => $line) {
                $institutionNode = XMLCustomWriter::createElement($doc, 'institution');
                XMLCustomWriter::createChildWithText($doc, $institutionNode, 'institution_name', $line);
                if (!empty($rorIds[$index])) {
                    $rorNode = XMLCustomWriter::createChildWithText($doc, $institutionNode, 'institution_id', $rorIds[$index]);
                    XMLCustomWriter::setAttribute($rorNode, 'type', 'ror');
                }
                XMLCustomWriter::appendChild($affiliationsNode, $institutionNode);
            }
            XMLCustomWriter::appendChild($authorNode, $affiliationsNode);
        }

        // ORCID dinormalkan ke https://orcid.org/XXXX-XXXX-XXXX-XXXX;
        // nilai yang tidak valid dilewati (dicatat ke error_log) agar tidak
        // membuat seluruh record ditolak.
        $rawOrcid = trim((string) $author->getData('orcid'));
        if ($rawOrcid !== '') {
            $orcid = self::normalizeOrcid($rawOrcid);
            if ($orcid !== null) {
                XMLCustomWriter::createChildWithText($doc, $authorNode, 'ORCID', $orcid);
            } else {
                error_log('[Crossref export] ORCID tidak valid dilewati (author_id ' . (int) $author->getId() . '): ' . $rawOrcid);
            }
        }

        return $authorNode;
    }

    /**
     * Normalisasi ORCID ke bentuk yang disyaratkan Crossref:
     * https://orcid.org/XXXX-XXXX-XXXX-XXXX. Menerima bentuk http://,
     * https://, orcid.org/ tanpa skema, ID polos, dengan/tanpa tanda hubung.
     * Checksum ISO 7064 MOD 11-2 diverifikasi; null bila tidak valid.
     * @param string $value
     * @return string|null
     */
    public static function normalizeOrcid($value) {
        $value = strtoupper(trim((string) $value));
        $value = preg_replace('~^(HTTPS?://)?(WWW\.)?ORCID\.ORG/~', '', $value);
        $digits = preg_replace('/[^0-9X]/', '', $value);
        if (!preg_match('/^\d{15}[\dX]$/', $digits)) {
            return null;
        }
        $total = 0;
        for ($i = 0; $i < 15; $i++) {
            $total = ($total + (int) $digits[$i]) * 2;
        }
        $check = (12 - ($total % 11)) % 11;
        $expected = ($check === 10) ? 'X' : (string) $check;
        if ($digits[15] !== $expected) {
            return null;
        }
        return 'https://orcid.org/' . implode('-', str_split($digits, 4));
    }

    /**
     * Get ROR IDs for author affiliations. 
     * Each line of affiliation may have a corresponding ROR ID.
     * @param Author $author
     * @param int $lineCount
     * @return array<int,string>
     */
    public function _getAffiliationRorIds($author, $lineCount) {
        $raw = $author->getData('affiliationRor');
        if (empty($raw)) {
            return [];
        }
        $values = is_array($raw) ? array_values($raw) : preg_split('/\r\n|\r|\n/', (string) $raw);
        $result = [];
        for ($i = 0; $i < $lineCount; $i++) {
            $value = isset($values[$i]) ? trim((string) $values[$i]) : '';
            $value = preg_replace('~^(https?://)?(www\.)?ror\.org/~i', '', $value);
            if (preg_match('/^0[a-z0-9]{6}[0-9]{2}$/i', $value)) {
                $result[$i] = 'https://ror.org/' . strtolower($value);
            }
        }
        return $result;
    }

    /**
     * Baris afiliasi penulis (satu baris = satu institusi);
     * negara ditambahkan ke baris terakhir bila belum tercantum.
     * @param Author $author
     * @return array<int,string>
     */
    public function _getAuthorAffiliationLines($author) {
        $lines = preg_split('/\r\n|\r|\n/', (string) $author->getLocalizedAffiliation());
        $lines = array_values(array_filter(array_map('trim', $lines), function ($line) {
            return $line !== '';
        }));

        if (!empty($lines) && $author->getCountry()) {
            $countryName = (string) $author->getCountryLocalized();
            if ($countryName !== '') {
                $lastIndex = count($lines) - 1;
                if (stripos($lines[$lastIndex], $countryName) === false) {
                    $lines[$lastIndex] .= ', ' . $countryName;
                }
            }
        }

        return $lines;
    }

    /**
     * Build author affiliation text -- gabungkan affiliation + country
     * @param Author $author
     * @return string
     */
    public function _buildAuthorAffiliationText($author) {
        return implode('; ', $this->_getAuthorAffiliationLines($author));
    }

    /**
     * Generate publisher date - order matters
     * @param object $doc
     * @param string $pubdate 
     * @return object
     */
    public function _generatePublisherDateDom($doc, $pubdate) {
        $publicationDateNode = XMLCustomWriter::createElement($doc, 'publication_date');
        XMLCustomWriter::setAttribute($publicationDateNode, 'media_type', 'online');

        $parsedPubdate = strtotime((string) $pubdate);
        if ($parsedPubdate !== false) {
            XMLCustomWriter::createChildWithText($doc, $publicationDateNode, 'month', date('m', $parsedPubdate), false);
            XMLCustomWriter::createChildWithText($doc, $publicationDateNode, 'day', date('d', $parsedPubdate), false);
            XMLCustomWriter::createChildWithText($doc, $publicationDateNode, 'year', date('Y', $parsedPubdate));
        }

        return $publicationDateNode;
    }
    
}
?>