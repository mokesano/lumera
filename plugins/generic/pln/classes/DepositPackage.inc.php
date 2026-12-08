<?php
declare(strict_types=1);

/**
 * @file plugins/generic/pln/classes/DepositPackage.inc.php
 *
 * Copyright (c) 2013-2019 Simon Fraser University
 * Copyright (c) 2003-2019 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class DepositPackage
 * @ingroup plugins_generic_pln
 *
 * @brief Handle PLN requests.
 */

import('classes.file.JournalFileManager');
import('lib.pkp.classes.scheduledTask.ScheduledTask');

class DepositPackage {

    /** @var Deposit */
    protected $_deposit;
    
    /**
     * If the DepositPackage object was created as part of a scheduled task
     * run, then save the task so error messages can be logged there.
     * @var ScheduledTask|null
     */
    protected $_task;
    

    /**
     * Constructor. 
     * @param Deposit $deposit
     * @param ScheduledTask|null $task
     */
    public function __construct($deposit, $task = null) {
        $this->_deposit = $deposit;
        $this->_task = $task;
    }

    /**
     * [SHIM] Backward Compatibility
     * @param Deposit $deposit
     * @param ScheduledTask|null $task
     */
    public function DepositPackage($deposit, $task = null) {
        if (Config::getVar('debug', 'deprecation_warnings')) {
            trigger_error(
                "Class '" . get_class($this) . "' uses deprecated constructor parent::DepositPackage(). Please refactor to parent::__construct().",
                E_USER_DEPRECATED
            );
        }
        $args = func_get_args();
        call_user_func_array([$this, '__construct'], $args);
    }
    
    /**
     * Send a message to a log. If the deposit package is aware of a 
     * a scheduled task, the message will be sent to the task's 
     * log. Otherwise it will be sent to error_log().
     * @param string $message
     */
    protected function _logMessage($message) {
        if ($this->_task !== null) {
            $this->_task->addExecutionLogEntry($message, SCHEDULED_TASK_MESSAGE_TYPE_NOTICE);
        } else {
            error_log($message);
        }
    }

    /**
     * Get the directory used to store deposit data.
     * @return string
     */
    public function getDepositDir() {
        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $fileManager = new JournalFileManager($journalDao->getById((int) $this->_deposit->getJournalId()));
        return $fileManager->filesDir . PLN_PLUGIN_ARCHIVE_FOLDER . DIRECTORY_SEPARATOR . $this->_deposit->getUUID();
    }

    /**
     * Get the filename used to store the deposit's atom document.
     * @return string
     */
    public function getAtomDocumentPath() {
        return $this->getDepositDir() . DIRECTORY_SEPARATOR . $this->_deposit->getUUID() . '.xml';
    }

    /**
     * Get the filename used to store the deposit's bag.
     * @return string
     */
    public function getPackageFilePath() {
        return $this->getDepositDir() . DIRECTORY_SEPARATOR . $this->_deposit->getUUID() . '.zip';
    }
    
    /**
     * Create a DOMElement in the $dom, and set the element name, namespace, and
     * content. Any invalid UTF-8 characters will be dropped. 
     * The content will be placed inside a CDATA section.
     * @param DOMDocument $dom
     * @param string $elementName
     * @param string $content
     * @param string|null $namespace
     * @return DOMElement
     */
    protected function _generateElement($dom, $elementName, $content, $namespace = null) {
        // Remove any invalid UTF-8.
        $original = mb_substitute_character();
        mb_substitute_character(0xFFFD);
        $filtered = mb_convert_encoding((string) ($content ?? ''), 'UTF-8', 'UTF-8');
        mb_substitute_character($original);
        
        // Put the filtered content in a CDATA, as it may contain markup that isn't valid XML.
        $node = $dom->createCDATASection($filtered);
        $element = $dom->createElementNS($namespace, $elementName);
        $element->appendChild($node);
        return $element;
    }

    /**
     * Create an atom document for this deposit.
     * @return string|false
     */
    public function generateAtomDocument() {
        $plnPlugin = PluginRegistry::getPlugin('generic', PLN_PLUGIN_NAME);
        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journal = $journalDao->getById((int) $this->_deposit->getJournalId());
        $fileManager = new JournalFileManager($journal);
        
        // Set up folder and file locations
        $atomFile = $this->getAtomDocumentPath();
        $packageFile = $this->getPackageFilePath();
        
        // Make sure our bag is present
        if (!$fileManager->fileExists($packageFile)) {
            $this->_logMessage(__('plugins.generic.pln.error.depositor.missingpackage', ['file' => $packageFile]));
            return false;
        }
        
        $atom = new DOMDocument('1.0', 'utf-8');
        $entry = $atom->createElementNS('http://www.w3.org/2005/Atom', 'entry');
        $entry->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:dcterms', 'http://purl.org/dc/terms/');
        $entry->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:pkp', 'http://pkp.sfu.ca/SWORD');
        
        $email = $this->_generateElement($atom, 'email', $journal->getSetting('contactEmail'));
        $entry->appendChild($email);
        
        $title = $this->_generateElement($atom, 'title', $journal->getLocalizedTitle());
        $entry->appendChild($title);
        
        $pkpJournalUrl = $this->_generateElement($atom, 'pkp:journal_url', $journal->getUrl(), 'http://pkp.sfu.ca/SWORD');
        $entry->appendChild($pkpJournalUrl);

        $pkpPublisher = $this->_generateElement($atom, 'pkp:publisherName', $journal->getSetting('publisherInstitution'), 'http://pkp.sfu.ca/SWORD');
        $entry->appendChild($pkpPublisher);

        $pkpPublisherUrl = $this->_generateElement($atom, 'pkp:publisherUrl', $journal->getSetting('publisherUrl'), 'http://pkp.sfu.ca/SWORD');
        $entry->appendChild($pkpPublisherUrl);

        $issn = '';
        if ($journal->getSetting('onlineIssn')) {
            $issn = $journal->getSetting('onlineIssn');
        } elseif ($journal->getSetting('printIssn')) {
            $issn = $journal->getSetting('printIssn');
        }
        
        $pkpIssn = $this->_generateElement($atom, 'pkp:issn', $issn, 'http://pkp.sfu.ca/SWORD');
        $entry->appendChild($pkpIssn);
        
        $id = $this->_generateElement($atom, 'id', 'urn:uuid:' . $this->_deposit->getUUID());
        $entry->appendChild($id);
        
        $modifiedTimestamp = strtotime((string) $this->_deposit->getDateModified());
        if ($modifiedTimestamp === false) {
            $modifiedTimestamp = time();
        }
        $updated = $this->_generateElement($atom, 'updated', date('Y-m-d\TH:i:s\Z', $modifiedTimestamp));
        $entry->appendChild($updated);
        
        $url = $journal->getUrl() . '/' . PLN_PLUGIN_ARCHIVE_FOLDER . '/deposits/' . $this->_deposit->getUUID();
        $pkpDetails = $this->_generateElement($atom, 'pkp:content', $url, 'http://pkp.sfu.ca/SWORD');
        $pkpDetails->setAttribute('size', (string) ceil((int) filesize($packageFile) / 1000));
        
        $objectVolume = '';
        $objectIssue = '';
        $objectPublicationDate = 0;
        
        switch ($this->_deposit->getObjectType()) {
            case PLN_PLUGIN_DEPOSIT_OBJECT_ARTICLE:
                $depositObjects = $this->_deposit->getDepositObjects();
                while ($depositObject = $depositObjects->next()) {
                    /** @var PublishedArticleDAO $publishedArticleDao */
                    $publishedArticleDao = DAORegistry::getDAO('PublishedArticleDAO');
                    $article = $publishedArticleDao->getPublishedArticleByArticleId((int) $depositObject->getObjectId(), (int) $journal->getId());
                    if ($article && $article->getDatePublished() > $objectPublicationDate) {
                        $objectPublicationDate = $article->getDatePublished();
                    }
                }
                break;
            case PLN_PLUGIN_DEPOSIT_OBJECT_ISSUE:
                $depositObjects = $this->_deposit->getDepositObjects();
                while ($depositObject = $depositObjects->next()) {
                    /** @var IssueDAO $issueDao */
                    $issueDao = DAORegistry::getDAO('IssueDAO');
                    $issue = $issueDao->getIssueById((int) $depositObject->getObjectId(), (int) $journal->getId());
                    if ($issue) {
                        $objectVolume = (string) $issue->getVolume();
                        $objectIssue = (string) $issue->getNumber();
                        if ($issue->getDatePublished() > $objectPublicationDate) {
                            $objectPublicationDate = $issue->getDatePublished();
                        }
                    }
                }
                break;
        }
        
        $pkpDetails->setAttribute('volume', $objectVolume);
        $pkpDetails->setAttribute('issue', $objectIssue);
        $pkpDetails->setAttribute('pubdate', date('Y-m-d', (int) $objectPublicationDate));
        
        $checksumType = $plnPlugin->getSetting((int) $journal->getId(), 'checksum_type');
        if ($checksumType === 'SHA-1') {
            $pkpDetails->setAttribute('checksumType', 'SHA-1');
            $pkpDetails->setAttribute('checksumValue', sha1_file($packageFile));
        } elseif ($checksumType === 'MD5') {
            $pkpDetails->setAttribute('checksumType', 'MD5');
            $pkpDetails->setAttribute('checksumValue', md5_file($packageFile));
        }

        $entry->appendChild($pkpDetails);
        $atom->appendChild($entry);

        $locale = $journal->getPrimaryLocale();
        $license = $atom->createElementNS('http://pkp.sfu.ca/SWORD', 'license');
        $license->appendChild($this->_generateElement($atom, 'openAccessPolicy', $journal->getLocalizedSetting('openAccessPolicy', $locale), 'http://pkp.sfu.ca/SWORD'));
        $license->appendChild($this->_generateElement($atom, 'licenseURL', $journal->getLocalizedSetting('licenseURL', $locale), 'http://pkp.sfu.ca/SWORD'));
        
        $mode = $atom->createElementNS('http://pkp.sfu.ca/SWORD', 'publishingMode');
        $publishingMode = $journal->getSetting('publishingMode');
        if ($publishingMode === PUBLISHING_MODE_OPEN) {
            $mode->nodeValue = 'Open';
        } elseif ($publishingMode === PUBLISHING_MODE_SUBSCRIPTION) {
            $mode->nodeValue = 'Subscription';
        } elseif ($publishingMode === PUBLISHING_MODE_NONE) {
            $mode->nodeValue = 'None';
        }
        $license->appendChild($mode);
        $license->appendChild($this->_generateElement($atom, 'copyrightNotice', $journal->getLocalizedSetting('copyrightNotice', $locale), 'http://pkp.sfu.ca/SWORD'));
        $license->appendChild($this->_generateElement($atom, 'copyrightBasis', $journal->getLocalizedSetting('copyrightBasis'), 'http://pkp.sfu.ca/SWORD'));
        $license->appendChild($this->_generateElement($atom, 'copyrightHolder', $journal->getLocalizedSetting('copyrightHolder'), 'http://pkp.sfu.ca/SWORD'));
        
        $entry->appendChild($license);
        $atom->save($atomFile);
        
        return $atomFile;
    }
    
    /**
     * Create a temporary file.
     * @param string $prefix
     * @return string|null Path file, or null.
     */
    protected function _createTempFile($prefix) {
        $candidates = [$this->getDepositDir(), sys_get_temp_dir()];
        foreach ($candidates as $dir) {
            if (!is_string($dir) || $dir === '' || !is_dir($dir) || !is_writable($dir)) {
                continue;
            }
            $path = @tempnam($dir, $prefix);
            if (is_string($path) && $path !== '') {
                return $path;
            }
        }
        return null;
    }

    /**
     * Create a package containing the serialized deposit objects. 
     * If the bagit library fails to load, null will be returned.
     * @return string|null The full path of the created zip archive
     */
    public function generatePackage() {
        if (!@include_once(__DIR__ . '/../lib/bagit.php')) {
            $this->_logMessage(__('plugins.generic.pln.error.include.bagit'));
            return null;
        }

        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        /** @var IssueDAO $issueDao */
        $issueDao = DAORegistry::getDAO('IssueDAO');
        /** @var SectionDAO $sectionDao */
        $sectionDao = DAORegistry::getDAO('SectionDAO');
        /** @var PublishedArticleDAO $publishedArticleDao */
        $publishedArticleDao = DAORegistry::getDAO('PublishedArticleDAO');
        
        PluginRegistry::loadCategory('importexport');
        /** @var NativeImportExportPlugin $exportPlugin */
        $exportPlugin = PluginRegistry::getPlugin('importexport', 'NativeImportExportPlugin');
        /** @var PLNPlugin $plnPlugin */
        $plnPlugin = PluginRegistry::getPlugin('generic', PLN_PLUGIN_NAME);
        
        $journal = $journalDao->getById((int) $this->_deposit->getJournalId());
        $depositObjects = $this->_deposit->getDepositObjects();
        
        // Set up folder and file locations
        $bagDir = $this->getDepositDir() . DIRECTORY_SEPARATOR . $this->_deposit->getUUID();
        $packageFile = $this->getPackageFilePath();
        // [LUMERA FIX] File sementara dibuat di folder kerja deposit
        // (files_dir/pln/<UUID>, sudah dibuat oleh packageDeposit()), BUKAN
        // di sys_get_temp_dir(). Di hosting, /tmp bisa tidak bisa ditulis
        // (open_basedir/CageFS/kuota) sehingga tempnam() mengembalikan
        // false. Nilai false itu dulu diteruskan ke exportIssue() --
        // yang menganggapnya "tanpa file" dan mencetak XML ke output
        // (warning "headers already sent") -- lalu DOMDocument::save(false)
        // melempar TypeError dan task gagal setiap kali Acron berjalan.
        $exportFile = $this->_createTempFile('ojs-pln-export-');
        $termsFile = $this->_createTempFile('ojs-pln-terms-');
        if ($exportFile === null || $termsFile === null) {
            $this->_logMessage('[LUMERA] PLN: tidak dapat membuat file sementara di ' . $this->getDepositDir() . ' maupun ' . sys_get_temp_dir() . '. Periksa izin tulis dan kuota disk.');
            if ($exportFile !== null) @unlink($exportFile);
            if ($termsFile !== null) @unlink($termsFile);
            return null;
        }
        
        $bag = new BagIt($bagDir);
        
        switch ($this->_deposit->getObjectType()) {
            case PLN_PLUGIN_DEPOSIT_OBJECT_ARTICLE:
                $articles = [];
                
                // We need to add all of the relevant articles to an array to export as a batch
                while ($depositObject = $depositObjects->next()) {
                    $article = $publishedArticleDao->getPublishedArticleByArticleId((int) $depositObject->getObjectId(), (int) $journal->getId());
                    if (!$article) continue;
                    
                    $issue = $issueDao->getIssueById((int) $article->getIssueId(), (int) $journal->getId());
                    $section = $sectionDao->getSection((int) $article->getSectionId());
                    
                    // Add the article to the array we'll pass for export
                    $articles[] = [
                        'publishedArticle' => $article,
                        'section' => $section,
                        'issue' => $issue,
                        'journal' => $journal
                    ];
                }
                
                // Export all of the articles together
                if ($exportPlugin && $exportPlugin->exportArticles($articles, $exportFile) !== true) {
                    $this->_logMessage(__('plugins.generic.pln.error.depositor.export.articles.error'));
                    return null;
                }
                break;
                
            case PLN_PLUGIN_DEPOSIT_OBJECT_ISSUE:
                // We only ever do one issue at a time, so get that issue
                $depositObject = $depositObjects->next();
                if ($depositObject) {
                    $issue = $issueDao->getIssueByBestIssueId((string) $depositObject->getObjectId(), (int) $journal->getId());
                    // [LUMERA FIX] Terbitan bisa sudah dihapus.
                    if (!$issue) {
                        $this->_logMessage(__('plugins.generic.pln.error.depositor.export.issue.error'));
                        @unlink($exportFile);
                        @unlink($termsFile);
                        return null;
                    }
                    
                    // Export the issue
                    if ($exportPlugin && $exportPlugin->exportIssue($journal, $issue, $exportFile) !== true) {
                        $this->_logMessage(__('plugins.generic.pln.error.depositor.export.issue.error'));
                        return null;
                    }
                }
                break;
        }
        
        // Add the current terms to the bag
        $termsXml = new DOMDocument('1.0', 'utf-8');
        $entry = $termsXml->createElementNS('http://www.w3.org/2005/Atom', 'entry');
        $entry->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:dcterms', 'http://purl.org/dc/terms/');
        $entry->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:pkp', PLN_PLUGIN_NAME);

        $terms = unserialize((string) $plnPlugin->getSetting((int) $this->_deposit->getJournalId(), 'terms_of_use'));
        $agreement = unserialize((string) $plnPlugin->getSetting((int) $this->_deposit->getJournalId(), 'terms_of_use_agreement'));
        
        $pkpTermsOfUse = $termsXml->createElementNS(PLN_PLUGIN_NAME, 'pkp:terms_of_use');
        if (is_array($terms)) {
            foreach ($terms as $termName => $termData) {
                $element = $termsXml->createElementNS(PLN_PLUGIN_NAME, $termName, $termData['term']);
                $element->setAttribute('updated', $termData['updated']);
                $element->setAttribute('agreed', $agreement[$termName] ?? '');
                $pkpTermsOfUse->appendChild($element);
            }
        }

        $entry->appendChild($pkpTermsOfUse);
        $termsXml->appendChild($entry);
        if ($termsXml->save($termsFile) === false) {
            $this->_logMessage('[LUMERA] PLN: gagal menulis ' . $termsFile);
            @unlink($exportFile);
            @unlink($termsFile);
            return null;
        }

        // Add the exported content to the bag
        $bag->addFile($exportFile, $this->_deposit->getObjectType() . $this->_deposit->getUUID() . '.xml');
        $bag->addFile($termsFile, 'terms' . $this->_deposit->getUUID() . '.xml');
        $bag->update();
        
        // Create the bag
        $bag->package($packageFile, 'zip');
        
        // Remove the temporary bag directory and temp files
        $fileManager = new JournalFileManager($journal);
        $fileManager->rmtree($bagDir);
        $fileManager->deleteFile($exportFile);
        $fileManager->deleteFile($termsFile);
        
        return $packageFile;
    }

    /**
     * Transfer the atom document to the PLN.
     */
    public function transferDeposit() {
        $journalId = (int) $this->_deposit->getJournalId();
        /** @var DepositDAO $depositDao */
        $depositDao = DAORegistry::getDAO('DepositDAO');
        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        /** @var PLNPlugin $plnPlugin */
        $plnPlugin = PluginRegistry::getPlugin('generic', PLN_PLUGIN_NAME);
        $fileManager = new JournalFileManager($journalDao->getById($journalId));
        $plnDir = $fileManager->filesDir . PLN_PLUGIN_ARCHIVE_FOLDER;
        
        // Post the atom document
        $url = $plnPlugin->getSetting($journalId, 'pln_network');
        if ($this->_deposit->getLockssAgreementStatus()) {
            $url .= PLN_PLUGIN_CONT_IRI . '/' . $plnPlugin->getSetting($journalId, 'journal_uuid');
            $url .= '/' . $this->_deposit->getUUID() . '/edit';
            $result = $plnPlugin->_curlPutFile($url, $this->getAtomDocumentPath());
        } else {
            $url .= PLN_PLUGIN_COL_IRI . '/' . $plnPlugin->getSetting($journalId, 'journal_uuid');
            $result = $plnPlugin->_curlPostFile($url, $this->getAtomDocumentPath());
        }
                        
        // If we get the OK, set the status as transferred
        if (($result['status'] === PLN_PLUGIN_HTTP_STATUS_OK) || ($result['status'] === PLN_PLUGIN_HTTP_STATUS_CREATED)) {
            $this->_deposit->setTransferredStatus();
            // Unset a remote error if this worked
            $this->_deposit->setLockssReceivedStatus(false);
            // If this was an update, unset the update flag
            $this->_deposit->setLockssAgreementStatus(false);
            $this->_deposit->setLastStatusDate(time());
            $depositDao->updateDeposit($this->_deposit);
        } else {
            // We got an error back from the staging server
            if ($result['status'] === false) {
                $this->_logMessage(__('plugins.generic.pln.error.network.deposit', ['error' => $result['error']]));
            } else {
                $this->_logMessage(__('plugins.generic.pln.error.http.deposit', ['error' => $result['status']]));
            }
            $this->_deposit->setLockssReceivedStatus();
            $this->_deposit->setLastStatusDate(time());
            $depositDao->updateDeposit($this->_deposit);
        }
    }

    /**
     * Package a deposit for transfer to and retrieval by the PLN.
     */
    public function packageDeposit() {
        /** @var DepositDAO $depositDao */
        $depositDao = DAORegistry::getDAO('DepositDAO');
        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $fileManager = new JournalFileManager($journalDao->getById((int) $this->_deposit->getJournalId()));
        $plnDir = $fileManager->filesDir . PLN_PLUGIN_ARCHIVE_FOLDER;
        
        // Make sure the pln work directory exists
        if ($fileManager->fileExists($plnDir, 'dir') !== true) { 
            $fileManager->mkdir($plnDir); 
        }
        
        // Make a location for our work and clear it out if it's there
        $depositDir = $plnDir . DIRECTORY_SEPARATOR . $this->_deposit->getUUID();
        if ($fileManager->fileExists($depositDir, 'dir')) {
            $fileManager->rmtree($depositDir);
        }
        $fileManager->mkdir($depositDir);
        
        $packagePath = $this->generatePackage();
        if (!$packagePath) {
            return;
        }
        if (!$fileManager->fileExists($packagePath)) {
            $this->_deposit->setPackagedStatus(false);
            $depositDao->updateDeposit($this->_deposit);
            return;
        }
        
        if (!$fileManager->fileExists($this->generateAtomDocument())) {
            $this->_deposit->setPackagedStatus(false);
            $depositDao->updateDeposit($this->_deposit);
            return;
        }
        
        // Update the deposit's status
        $this->_deposit->setPackagedStatus();
        $depositDao->updateDeposit($this->_deposit);
    }

    /**
     * Update the deposit's status by checking with the PLN.
     */
    public function updateDepositStatus() {
        $journalId = (int) $this->_deposit->getJournalId();
        /** @var DepositDAO $depositDao */
        $depositDao = DAORegistry::getDAO('DepositDAO');
        /** @var PLNPlugin $plnPlugin */
        $plnPlugin = PluginRegistry::getPlugin('generic', 'plnplugin');

        $url = $plnPlugin->getSetting($journalId, 'pln_network') . PLN_PLUGIN_CONT_IRI;
        $url .= '/' . $plnPlugin->getSetting($journalId, 'journal_uuid');
        $url .= '/' . $this->_deposit->getUUID() . '/state';

        // Retrieve the content document
        $result = $plnPlugin->_curlGet($url);

        if ($result['status'] !== PLN_PLUGIN_HTTP_STATUS_OK) {
            // Stop here if we didn't get an OK
            if ($result['status'] === false) {
                error_log(__('plugins.generic.pln.error.network.swordstatement', ['error' => $result['error']]));
            } else {
                error_log(__('plugins.generic.pln.error.http.swordstatement', ['error' => $result['status']]));
            }
            return;
        }

        $contentDOM = new DOMDocument();
        $contentDOM->preserveWhiteSpace = false;
        $contentDOM->loadXML($result['result']);

        // Get the remote deposit state
        $processingState = $contentDOM->getElementsByTagName('category')->item(0)->getAttribute('term');
        switch ($processingState) {
            case 'depositedByJournal':
                $this->_deposit->setTransferredStatus(true);
                break;
            case 'harvested':
            case 'xml-validated':
            case 'payload-validated':
            case 'virus-checked':
                $this->_deposit->setReceivedStatus(true);
                break;
            case 'bag-validated':
            case 'reserialized':
                $this->_deposit->setValidatedStatus(true);
                break;
            case 'deposited':
                $this->_deposit->setSentStatus(true);
                break;
            default:
                $this->_logMessage('Deposit ' . $this->_deposit->getId() . ' has unknown processing state ' . $processingState);
        }
        
        $lockssState = $contentDOM->getElementsByTagName('category')->item(1)->getAttribute('term');
        switch ($lockssState) {
            case '':
                // Do nothing.
                break;
            case 'received':
                $this->_deposit->setLockssReceivedStatus();
                break;
            case 'syncing':
                $this->_deposit->setLockssSyncingStatus();
                break;
            case 'agreement':
                if (!$this->_deposit->getLockssAgreementStatus()) {
                    /** @var JournalDAO $journalDao */
                    $journalDao = DAORegistry::getDAO('JournalDAO');
                    $fileManager = new JournalFileManager($journalDao->getById($journalId));
                    $depositDir = $this->getDepositDir();
                    $fileManager->rmtree($depositDir);
                }
                $this->_deposit->setLockssAgreementStatus(true);
                break;
            default:
                $this->_logMessage('Deposit ' . $this->_deposit->getId() . ' has unknown LOCKSS state ' . $processingState);
        }
        
        $this->_deposit->setLastStatusDate(time());
        $depositDao->updateDeposit($this->_deposit);
    }

}
?>