<?php
declare(strict_types=1);

/**
 * @file classes/article/AuthorDAO.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Lumera Team
 * Distributed under the GNU GPL v3.
 *
 * @class AuthorDAO
 * @ingroup article
 * @see Author
 *
 * @brief Operations for retrieving and modifying Author objects.
 */

import('classes.article.Author');
import('classes.article.Article');
import('lib.pkp.classes.submission.PKPAuthorDAO');

class AuthorDAO extends PKPAuthorDAO {
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
    }

    /**
     * [SHIM] Backward Compatibility
     */
    public function AuthorDAO() {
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
     * Retrieve all published submissions associated with authors with
     * the given first name, middle name, last name, affiliation, and country.
     * 
     * @param int|null $journalId (null if no restriction desired)
     * @param string $firstName
     * @param string $middleName
     * @param string $lastName
     * @param string $affiliation
     * @param string $country
     * @return array PublishedArticles
     */
    public function getPublishedArticlesForAuthor($journalId, $firstName, $middleName, $lastName, $affiliation, $country) {
        $publishedArticles = [];
        
        /** @var PublishedArticleDAO $publishedArticleDao */
        $publishedArticleDao = DAORegistry::getDAO('PublishedArticleDAO');
        if (!$publishedArticleDao) return [];
        
        $params = [
            'affiliation',
            $firstName, 
            $middleName, 
            $lastName,
            $affiliation, 
            $country
        ];
        if ($journalId !== null) $params[] = (int) $journalId;

        $result = $this->retrieve(
            'SELECT DISTINCT
                aa.submission_id
            FROM authors aa
                LEFT JOIN articles a ON (aa.submission_id = a.article_id)
                LEFT JOIN author_settings asl ON (asl.author_id = aa.author_id AND asl.setting_name = ?)
            WHERE aa.first_name = ?
                AND a.status = ' . STATUS_PUBLISHED . '
                AND (aa.middle_name = ?' . (empty($middleName) ? ' OR aa.middle_name IS NULL' : '') . ')
                AND aa.last_name = ?
                AND (asl.setting_value = ?' . (empty($affiliation) ? ' OR asl.setting_value IS NULL' : '') . ')
                AND (aa.country = ?' . (empty($country) ? ' OR aa.country IS NULL' : '') . ') ' .
                ($journalId !== null ? (' AND a.journal_id = ?') : ''),
            $params
        );

        // [LUMERA PERF] Kumpulkan ID dulu (urutan dipertahankan), lalu muat
        // SEMUA artikel dalam satu query lewat getPublishedArticlesByArticleIds()
        // -- sebelumnya satu getPublishedArticleByArticleId() per artikel (N+1).
        $articleIds = [];
        while (!$result->EOF) {
            $row = $result->getRowAssoc(false);
            $articleIds[] = (int) $row['submission_id'];
            $result->moveNext();
        }

        $result->Close();
        unset($result);

        $articlesById = $publishedArticleDao->getPublishedArticlesByArticleIds($articleIds);
        foreach ($articleIds as $articleId) {
            if (isset($articlesById[$articleId])) {
                $publishedArticles[] = $articlesById[$articleId];
            }
        }

        return $publishedArticles;
    }

    /**
     * [LUMERA] Ambil SEMUA record penulis (author_id, email, url, ORCID) yang
     * cocok dengan identitas yang sama persis dipakai daftar artikel di
     * halaman detail penulis (getPublishedArticlesForAuthor): nama depan,
     * tengah, belakang, afiliasi, negara, artikel terbit, dan jurnal.
     *
     * Dipakai agar halaman detail mencocokkan user dari record penulis YANG
     * SAMA dengan yang tampil di author index (baris author index juga
     * dibentuk dari email + ORCID record penulis tersebut), bukan dari record
     * acak yang kebetulan bernama sama (getAuthorIdByName LIMIT 1).
     *
     * Urutan: record ber-ORCID dulu, lalu yang ber-email, lalu author_id
     * terbaru -- supaya pencocokan mencoba bukti terkuat lebih dulu.
     * 
     * @param int|null $journalId (null jika tidak ada batasan)
     * @param string $firstName
     * @param string $middleName
     * @param string $lastName
     * @param string $affiliation
     * @param string $country
     * @return array List of ['author_id' => int, 'email' => ?string, 'url' => ?string, 'orcid' => ?string]
     */
    public function getAuthorRecordsForIdentity($journalId, $firstName, $middleName, $lastName, $affiliation, $country) {
        $params = [
            'orcid',
            'affiliation',
            $firstName,
            $middleName,
            $lastName,
            $affiliation,
            $country
        ];
        if ($journalId !== null) $params[] = (int) $journalId;

        $result = $this->retrieve(
            'SELECT DISTINCT
                aa.author_id,
                aa.email,
                aa.url,
                ao.setting_value AS orcid
            FROM authors aa
                LEFT JOIN articles a ON (aa.submission_id = a.article_id)
                LEFT JOIN author_settings ao ON (ao.author_id = aa.author_id AND ao.setting_name = ?)
                LEFT JOIN author_settings asl ON (asl.author_id = aa.author_id AND asl.setting_name = ?)
            WHERE aa.first_name = ?
                AND a.status = ' . STATUS_PUBLISHED . '
                AND (aa.middle_name = ?' . (empty($middleName) ? ' OR aa.middle_name IS NULL' : '') . ')
                AND aa.last_name = ?
                AND (asl.setting_value = ?' . (empty($affiliation) ? ' OR asl.setting_value IS NULL' : '') . ')
                AND (aa.country = ?' . (empty($country) ? ' OR aa.country IS NULL' : '') . ') ' .
                ($journalId !== null ? (' AND a.journal_id = ?') : '') . '
            ORDER BY (ao.setting_value IS NULL OR ao.setting_value = \'\') ASC,
                (aa.email IS NULL OR aa.email = \'\') ASC,
                aa.author_id DESC',
            $params
        );

        $records = [];
        $seen = [];
        while ($result && !$result->EOF) {
            $row = $result->GetRowAssoc(false);
            $id = (int) $row['author_id'];
            if (!isset($seen[$id])) {
                $seen[$id] = true;
                $records[] = [
                    'author_id' => $id,
                    'email' => ($row['email'] ?? '') !== '' ? (string) $row['email'] : null,
                    'url' => ($row['url'] ?? '') !== '' ? (string) $row['url'] : null,
                    'orcid' => ($row['orcid'] ?? '') !== '' ? (string) $row['orcid'] : null,
                ];
            }
            $result->MoveNext();
        }
        if ($result) $result->Close();

        return $records;
    }

    /**
     * [LUMERA PERF] Muat penulis untuk banyak submission sekaligus: TEPAT 2
     * query (authors + author_settings) berapa pun jumlah artikel/penulisnya.
     * Hasil identik dengan getAuthorsBySubmissionId() per submission (urutan
     * seq, settings termasuk locale, hook _returnAuthorFromRow tetap dipanggil).
     *
     * @param array $submissionIds
     * @return array [submissionId => Author[]] -- setiap ID yang diminta selalu
     *               punya entri (array kosong jika tidak ada penulis).
     */
    public function getAuthorsBySubmissionIds(array $submissionIds) {
        $submissionIds = array_values(array_unique(array_filter(array_map('intval', $submissionIds))));
        $authorsBySubmission = array_fill_keys($submissionIds, []);
        if (empty($submissionIds)) return $authorsBySubmission;

        $rows = [];
        $authorIds = [];
        foreach (array_chunk($submissionIds, 500) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $result = $this->retrieve(
                "SELECT * FROM authors WHERE submission_id IN ($placeholders) ORDER BY submission_id, seq",
                $chunk
            );
            while ($result && !$result->EOF) {
                $row = $result->GetRowAssoc(false);
                $rows[] = $row;
                $authorIds[] = (int) $row['author_id'];
                $result->MoveNext();
            }
            if ($result) $result->Close();
        }

        $settingsByAuthor = [];
        foreach (array_chunk($authorIds, 500) as $chunk) {
            if (empty($chunk)) continue;
            $placeholders = implode(',', array_fill(0, count($chunk), '?'));
            $result = $this->retrieve(
                "SELECT * FROM author_settings WHERE author_id IN ($placeholders)",
                $chunk
            );
            while ($result && !$result->EOF) {
                $settingRow = $result->GetRowAssoc(false);
                $settingsByAuthor[(int) $settingRow['author_id']][] = $settingRow;
                $result->MoveNext();
            }
            if ($result) $result->Close();
        }

        foreach ($rows as $row) {
            $author = $this->_returnAuthorFromRowWithSettings($row, $settingsByAuthor[(int) $row['author_id']] ?? []);
            $authorsBySubmission[(int) $row['submission_id']][] = $author;
        }

        return $authorsBySubmission;
    }

    /**
     * [LUMERA PERF] Sama persis dengan PKPAuthorDAO::_returnAuthorFromRow(),
     * kecuali settings diambil dari baris yang sudah dimuat batch (bukan
     * satu query getDataObjectSettings() per penulis).
     * @param array $row Baris tabel authors
     * @param array $settingRows Baris author_settings milik penulis ini
     * @return Author
     */
    protected function _returnAuthorFromRowWithSettings($row, array $settingRows) {
        $author = $this->newDataObject();
        $author->setId((int) $row['author_id']);
        $author->setSubmissionId((int) $row['submission_id']);
        $author->setFirstName((string) $row['first_name']);
        $author->setMiddleName((string) $row['middle_name']);
        $author->setLastName((string) $row['last_name']);
        $author->setSuffix(isset($row['suffix']) ? (string) $row['suffix'] : null);
        $author->setCountry((string) $row['country']);
        $author->setEmail((string) $row['email']);
        $author->setUrl((string) $row['url']);
        $author->setUserGroupId(isset($row['user_group_id']) ? (int) $row['user_group_id'] : null);
        $author->setPrimaryContact((int) $row['primary_contact']);
        $author->setSequence((int) $row['seq']);

        foreach ($settingRows as $settingRow) {
            $author->setData(
                $settingRow['setting_name'],
                $this->convertFromDB($settingRow['setting_value'], $settingRow['setting_type']),
                empty($settingRow['locale']) ? null : $settingRow['locale']
            );
        }

        $tempAuthor = $author;
        $tempRow = $row;
        HookRegistry::dispatch('AuthorDAO::_returnAuthorFromRow', [&$tempAuthor, &$tempRow]);

        return $author;
    }

    /**
     * Retrieve all published authors for a journal in an associative array by
     * the first letter of the last name.
     * 
     * @param int|null $journalId Optional journal ID to restrict results to
     * @param string|null $initial An initial the last names must begin with
     * @param DBResultRange|null $rangeInfo Range information
     * @param bool $includeEmail Whether or not to include the email in the select distinct
     * @param bool $disallowRepeatedEmail Whether or not to include duplicated emails in the array
     * @return DAOResultFactory Authors ordered by sequence
     */
    public function getAuthorsAlphabetizedByJournal($journalId = null, $initial = null, $rangeInfo = null, $includeEmail = false, $disallowRepeatedEmail = false) {
        $params = [
            'affiliation', AppLocale::getPrimaryLocale(),
            'affiliation', AppLocale::getLocale()
        ];

        if (isset($journalId)) $params[] = (int) $journalId;
        $params[] = AUTHOR_TOC_DEFAULT;
        $params[] = AUTHOR_TOC_SHOW;
        
        $initialSql = '';
        if (isset($initial)) {
            $params[] = PKPString::strtolower($initial) . '%';
            $initialSql = ' AND LOWER(aa.last_name) LIKE LOWER(?)';
        }

        $result = $this->retrieveRange(
            'SELECT DISTINCT
                CAST(\'\' AS CHAR) AS url,
                0 AS author_id,
                0 AS submission_id,
                ' . ($includeEmail ? 'aa.email AS email,' : 'CAST(\'\' AS CHAR) AS email,') . '
                0 AS primary_contact,
                0 AS seq,
                aa.first_name,
                aa.middle_name,
                aa.last_name,
                CASE WHEN asl.setting_value = \'\' THEN NULL ELSE SUBSTRING(asl.setting_value FROM 1 FOR 255) END AS affiliation_l,
                CASE WHEN asl.setting_value = \'\' THEN NULL ELSE asl.locale END AS locale,
                CASE WHEN aspl.setting_value = \'\' THEN NULL ELSE SUBSTRING(aspl.setting_value FROM 1 FOR 255) END AS affiliation_pl,
                CASE WHEN aspl.setting_value = \'\' THEN NULL ELSE aspl.locale END AS primary_locale,
                CASE WHEN aa.country = \'\' THEN NULL ELSE aa.country END AS country,
                CASE WHEN ao.setting_value = \'\' THEN NULL ELSE ao.setting_value END AS orcid
            FROM authors aa
                LEFT JOIN author_settings aspl ON (aa.author_id = aspl.author_id AND aspl.setting_name = ? AND aspl.locale = ?)
                LEFT JOIN author_settings asl ON (aa.author_id = asl.author_id AND asl.setting_name = ? AND asl.locale = ?)
                LEFT JOIN author_settings ao ON (aa.author_id = ao.author_id AND ao.setting_name = \'orcid\')
                ' . ($disallowRepeatedEmail ? " LEFT JOIN authors aa2 ON (aa.email=aa2.email AND aa.author_id < aa2.author_id) " : '') . '
                JOIN articles a ON (a.article_id = aa.submission_id AND a.status = ' . STATUS_PUBLISHED . ')
                JOIN published_articles pa ON (pa.article_id = a.article_id)
                JOIN issues i ON (pa.issue_id = i.issue_id AND i.published = 1)
                JOIN sections s ON (a.section_id = s.section_id)
                JOIN journals j ON (a.journal_id = j.journal_id)
            WHERE ' . (isset($journalId) ? 'a.journal_id = ?' : 'j.enabled = 1') . '
                AND (aa.last_name IS NOT NULL AND aa.last_name <> \'\')
                AND ((s.hide_author = 0 AND a.hide_author = ?) OR a.hide_author = ?)
                ' . ($disallowRepeatedEmail ? ' AND aa2.email IS NULL ' : '')
                . $initialSql . '
            ORDER BY aa.last_name, aa.first_name',
            $params,
            $rangeInfo
        );

        return new DAOResultFactory($result, $this, '_returnSimpleAuthorFromRow');
    }

    /**
     * Get a new data object
     * @return Author
     */
    public function newDataObject() {
        return new Author();
    }

    /**
     * Insert a new Author.
     * 
     * @param Author $author
     * @return int
     */
    public function insertAuthor($author) {
        $this->update(
            'INSERT INTO authors
                (submission_id, first_name, middle_name, last_name, country, email, url, primary_contact, seq)
                VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                (int) $author->getSubmissionId(),
                $author->getFirstName(),
                $author->getMiddleName() . '', // make non-null string
                $author->getLastName(),
                $author->getCountry(),
                $author->getEmail(),
                $author->getUrl(),
                (int) $author->getPrimaryContact(),
                (float) $author->getSequence()
            ]
        );

        $author->setId($this->getInsertAuthorId());
        $this->updateLocaleFields($author);

        return $author->getId();
    }

    /**
     * Update an existing Author.
     * 
     * @param Author $author
     * @return bool
     */
    public function updateAuthor($author) {
        $returner = $this->update(
            'UPDATE authors
            SET first_name = ?,
                middle_name = ?,
                last_name = ?,
                country = ?,
                email = ?,
                url = ?,
                primary_contact = ?,
                seq = ?
            WHERE author_id = ?',
            [
                $author->getFirstName(),
                $author->getMiddleName() . '', // make non-null
                $author->getLastName(),
                $author->getCountry(),
                $author->getEmail(),
                $author->getUrl(),
                (int) $author->getPrimaryContact(),
                (float) $author->getSequence(),
                (int) $author->getId()
            ]
        );
        $this->updateLocaleFields($author);
        return $returner;
    }

    /**
     * Delete authors by submission.
     * 
     * @param int $submissionId
     */
    public function deleteAuthorsByArticle($submissionId) {
        $authors = $this->getAuthorsBySubmissionId($submissionId);
        foreach ($authors as $author) {
            $this->deleteAuthor($author);
        }
    }

    /**
     * Get additional fields.
     * @return array
     */
    public function getAdditionalFieldNames() {
        $additionalFields = parent::getAdditionalFieldNames();
        $additionalFields[] = 'orcid';
        $additionalFields[] = 'creditRoles';
        return $additionalFields;
    }
    
    /**
     * [LUMERA] Mengambil data profil gabungan (User, App, Gravatar)
     * untuk array objek Penulis (Author) yang diberikan.
     * 
     * @param array $authors (Array dari objek Author)
     * @return array (Berisi 3 peta: profileImages, gravatars, userData)
     */
    public function getAuthorProfileDataMaps($authors) {
        /** @var UserDAO $userDao */
        $userDao = DAORegistry::getDAO('UserDAO');
        
        $authorProfileImageMap = [];
        $authorGravatarMap = [];
        $authorUserDataMap = [];
        
        if (!is_array($authors)) {
            return ['profileImages' => [], 'gravatars' => [], 'userData' => []];
        }

        foreach ($authors as $author) {
            $authorId = $author->getId();
            $authorEmail = $author->getEmail(); // Email dari data naskah (fallback)
            $authorOrcid = $author->getData('orcid');
            $authorFirstName = $author->getFirstName();
            $authorLastName = $author->getLastName();

            $matchingUserId = null;
            $emailToUseForGravatar = $authorEmail; // Default: gunakan email naskah

            // 1. Normalisasi ORCID
            $normalizedOrcid = null;
            if ($authorOrcid) {
                $normalizedOrcid = preg_replace('/^https?:\/\/(www\.)?orcid\.org\//', '', $authorOrcid);
            }

            // 2. Cari berdasarkan ORCID
            if ($normalizedOrcid && $userDao && method_exists($userDao, 'getUserIdByNormalizedOrcid')) {
                $userId = $userDao->getUserIdByNormalizedOrcid($normalizedOrcid);
                if ($userId) $matchingUserId = $userId;
            }

            // 3. Fallback ke email
            if (!$matchingUserId && !empty($authorEmail) && $userDao) {
                $user = $userDao->getUserByEmail($authorEmail);
                if ($user) $matchingUserId = $user->getId();
            }
            
            // 4. Fallback ke Nama (menggunakan query SQL langsung)
            if (!$matchingUserId && !empty($authorFirstName) && !empty($authorLastName)) {
                $result = $this->retrieve(
                    'SELECT user_id FROM users WHERE first_name = ? AND last_name = ? LIMIT 1',
                    [$authorFirstName, $authorLastName]
                );
                
                if (!$result->EOF) {
                    /** @var array|bool $fields */
                    $fields = $result->fields;
                    if (is_array($fields) && isset($fields['user_id'])) {
                        $matchingUserId = (int) $fields['user_id'];
                    }
                }
                $result->Close();
            }

            // --- Jika Pengguna Ditemukan, Ambil Datanya ---
            if ($matchingUserId && $userDao) {
                $user = $userDao->getById($matchingUserId);
                if ($user) {
                    // PETA 1: Simpan data gambar profil OJS
                    $profileImage = $user->getData('profileImage');
                    if ($profileImage && !empty($profileImage['uploadName'])) {
                        $authorProfileImageMap[$authorId] = $profileImage;
                    }
                    
                    // Prioritaskan email User yang cocok untuk Gravatar
                    $emailToUseForGravatar = $user->getEmail();
                    
                    // PETA 3: Simpan data pengguna lainnya
                    $authorUserDataMap[$authorId] = [
                        'id' => $user->getId(),
                        'gender' => $user->getGender(),
                        'url' => $user->getUrl(),
                        'phone' => $user->getPhone(),
                        'fax' => $user->getFax(),
                        'biography' => $user->getBiography(null)
                    ];
                }
            }

            // --- PETA 2: Buat Fallback Gravatar ---
            if (!empty($emailToUseForGravatar)) {
                $hash = md5(strtolower(trim($emailToUseForGravatar)));
                $authorGravatarMap[$authorId] = "https://www.gravatar.com/avatar/" . $hash . "?s=150&d=mm";
            }
        }
        
        // Kembalikan semua peta sebagai satu array
        return [
            'profileImages' => $authorProfileImageMap,
            'gravatars' => $authorGravatarMap,
            'userData' => $authorUserDataMap
        ];
    }
    
    /**
     * Retrieve author ID by first and last name.
     * 
     * @param string $firstName
     * @param string $lastName
     * @return int|null
     */
    public function getAuthorIdByName($firstName, $lastName) {
        $result = $this->retrieve(
            'SELECT author_id FROM authors WHERE first_name = ? AND last_name = ? LIMIT 1',
            [$firstName, $lastName]
        );

        $authorId = null;
        if (!$result->EOF) {
            $row = $result->GetRowAssoc(false);
            $authorId = isset($row['author_id']) ? (int) $row['author_id'] : null;
        }
        
        $result->Close();
        unset($result);
        
        return $authorId;
    }
    
    /**
     * Get extended author data (Email, URL, ORCID)
     * 
     * @param int $authorId
     * @return array
     */
    public function getAuthorAdditionalData($authorId) {
        $data = ['email' => null, 'url' => null, 'orcid' => null];
        
        // Get Email & URL
        $result = $this->retrieve(
            'SELECT email, url FROM authors WHERE author_id = ?',
            [(int) $authorId]
        );

        if (!$result->EOF) {
            $row = $result->GetRowAssoc(false);
            $data['email'] = $row['email'] ?? null;
            $data['url'] = $row['url'] ?? null;
        }
        
        $result->Close();

        // Get ORCID from settings
        $result = $this->retrieve(
            "SELECT setting_value FROM author_settings WHERE author_id = ? AND setting_name = 'orcid'",
            [(int) $authorId]
        );

        if (!$result->EOF) {
            $row = $result->GetRowAssoc(false);
            // Clean ORCID Logic inline
            $s = $row['setting_value'] ?? '';
            $s = preg_replace('/(https?:\/\/)?(orcid\.org\/)?/', '', $s);
            if (preg_match('/^\d{16}$/', $s)) {
                $s = substr($s, 0, 4) . '-' . substr($s, 4, 4) . '-' . substr($s, 8, 4) . '-' . substr($s, 12, 4);
            }
            $data['orcid'] = $s;
        }
        
        $result->Close();
        unset($result);

        return $data;
    }
    
}
?>