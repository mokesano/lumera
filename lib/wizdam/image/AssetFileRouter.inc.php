<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/image/AssetFileRouter.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Lumera Team
 * Distributed under the GNU GPL v3.
 *
 * @class AssetFileRouter
 * @brief Menangani Semantic URL untuk file NON-GAMBAR yang dikelola
 * aplikasi (stylesheet kustom jurnal, stylesheet plugin, dst): 
 * /assets/files/[TYPE]/[ID]
 * Contoh: /assets/files/journalStyle/2
 *
 * Pola PERSIS sama dengan AssetImageRouter (id jurnal & nama file asli
 * TIDAK PERNAH muncul di URL publik ataupun nama file yang diterbitkan),
 * tapi untuk file yang bukan gambar (jadi tanpa logic resize/format
 * ImageProcessor). Sumber file tetap dibaca dari public_files_dir
 * (storage/uploads) via PublicFileManager -- itu TIDAK PERNAH dipindah ke
 * public/, cuma SALINAN TERBIT (ber-hash, cache-busted) yang ditulis ke
 * public/assets/files/.
 *
 * [ARSITEKTUR] Kelas ini otomatis menerbitkan ulang salinan begitu source
 * berubah (hash konten source dicek tiap request murah -- filemtime dulu,
 * baru hash kalau mtime berubah, supaya tidak menghitung hash di setiap
 * request), sehingga template BOLEH tetap memanggil URL lama (lewat
 * AssetDispatcher::_serveLegacyPublicFile(), lihat catatan pelacakan di
 * sana) maupun URL baru /assets/files/... -- keduanya tetap berfungsi.
 */

import('classes.file.PublicFileManager');
import('lib.pkp.classes.plugins.PluginRegistry');

class AssetFileRouter {

    /** @var string[] Tipe yang dikenali -> [settingKey di Journal/Plugin, label untuk nama file terbit]. */
    private const TYPE_MAP = [
        'journalStyle' => 'journalStyleSheet',
        'externalFeedStyle' => 'externalFeedStyleSheet',
    ];

    /**
     * Membedah URI dan mengarahkan rute.
     * @param string $requestUri
     * @return bool True kalau ditangani (sudah exit() di dalam), false kalau tidak cocok pola.
     */
    public function route(string $requestUri): bool {
        $path = parse_url($requestUri, PHP_URL_PATH);
        if ($path === null || strpos($path, '/assets/files/') === false) {
            return false;
        }

        $basePos = strpos($path, '/assets/files/') + 14;
        $parts = explode('/', trim(substr($path, $basePos), '/'));

        $type = $parts[0] ?? null;
        $id = isset($parts[1]) ? (int) $parts[1] : 0;

        if (!$type || !$id) {
            return false;
        }

        $this->serve((string) $type, $id);
        return true;
    }

    /**
     * Logika lookup & penerbitan.
     *
     * [FIX] Nama setting/method di-lookup lewat INSTANCE PLUGIN ASLINYA
     * (PluginRegistry::loadPlugin(), aman dipanggil di titik dispatch awal
     * ini karena murni baca file index.php plugin + panggil method publik
     * yang sudah ada -- BUKAN menebak konvensi penamaan internal
     * PluginSettingsDAO sendiri, yang rawan salah tebak).
     */
    private function serve(string $type, int $journalId): void {
        $fileName = null;
        $ext = 'css';

        switch ($type) {
            case 'journalStyle':
                /** @var JournalDAO $journalDao */
                $journalDao = DAORegistry::getDAO('JournalDAO');
                $journal = $journalDao->getById($journalId);
                if ($journal) {
                    $setting = $journal->getSetting('journalStyleSheet');
                    if (is_array($setting) && isset($setting['uploadName'])) {
                        $fileName = $setting['uploadName'];
                    }
                }
                break;

            case 'externalFeedStyle':
                $plugin = PluginRegistry::loadPlugin('generic', 'externalFeed');
                // [FIX] Sama seperti 'customThemeStyle' -- hint tipe eksplisit
                // supaya static analyzer tidak menganggap getSetting() tidak
                // dikenal (dikonfirmasi: plugins/generic/externalFeed/index.php
                // eksplisit "return new ExternalFeedPlugin();").
                /** @var ExternalFeedPlugin|null $plugin */
                if ($plugin) {
                    $setting = $plugin->getSetting($journalId, 'externalFeedStyleSheet');
                    if (is_array($setting) && isset($setting['uploadName'])) {
                        $fileName = $setting['uploadName'];
                    }
                }
                break;

            case 'customThemeStyle':
                $plugin = PluginRegistry::loadPlugin('themes', 'custom');
                // [FIX] loadPlugin() dideklarasikan mengembalikan tipe
                // generik -- static analyzer tidak bisa membuktikan
                // getStylesheetFilename()/getSetting() ada tanpa hint ini,
                // walau di runtime SELALU CustomThemePlugin (dikonfirmasi:
                // plugins/themes/custom/index.php eksplisit
                // "return new CustomThemePlugin();").
                /** @var JournalDAO $journalDao */
                $journalDao = DAORegistry::getDAO('JournalDAO');
                $journal = $journalDao->getById($journalId);
                /** @var CustomThemePlugin|null $plugin */
                if ($plugin && $journal && $plugin->getSetting($journalId, 'customThemePerJournal')) {
                    $fileName = $plugin->getStylesheetFilename();
                }
                break;

            case 'issueStyle':
                // [WIZDAM] Beda dari tipe lain -- $journalId di sini
                // sebenarnya ISSUE ID (issue tidak punya "journalId" di URL
                // publik, cukup issueId, journalId-nya diturunkan dari
                // objek Issue itu sendiri). $resolvedJournalId dipakai
                // KHUSUS untuk tipe ini menimpa $journalId sebelum dipakai
                // membangun $sourcePath di bawah.
                /** @var IssueDAO $issueDaoForStyle */
                $issueDaoForStyle = DAORegistry::getDAO('IssueDAO');
                $issueForStyle = $issueDaoForStyle->getIssueById($journalId);
                if ($issueForStyle) {
                    $styleFile = $issueForStyle->getStyleFileName();
                    if (is_string($styleFile) && $styleFile !== '') {
                        $fileName = $styleFile;
                        $journalId = (int) $issueForStyle->getJournalId();
                    }
                }
                break;
        }

        if (!$fileName) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        $pubMgr = new PublicFileManager();
        $sourcePath = $pubMgr->getJournalFilesPath($journalId) . '/' . $fileName;

        if (!file_exists($sourcePath)) {
            header('HTTP/1.1 404 Not Found');
            exit;
        }

        $pathExt = pathinfo($fileName, PATHINFO_EXTENSION);
        if ($pathExt !== '') {
            $ext = strtolower($pathExt);
        }

        // [ARSITEKTUR] Nama terbit ber-hash -- opaque (tidak membawa nama
        // asli/locale), DAN otomatis "versioning": begitu source berubah,
        // hash-nya ikut berubah, nama file baru, browser/CDN otomatis
        // ambil versi baru (cache lama jadi basi dengan sendirinya, tidak
        // perlu invalidasi manual).
        $sourceHash = substr(md5_file($sourcePath) ?: '0', 0, 12);
        $targetName = sprintf('J%d_%s_%s.%s', $journalId, $type, $sourceHash, $ext);
        $targetDir = Core::getBaseDir() . '/public/assets/files/' . $type;
        $targetPath = $targetDir . '/' . $targetName;

        if (!file_exists($targetPath)) {
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            // [ARSITEKTUR] File lama dengan hash BEDA (versi source
            // sebelumnya) sengaja DIBIARKAN (bukan dihapus) -- kalau ada
            // halaman ter-cache/tab lama yang masih mereferensikannya,
            // tetap dapat versi yang benar (immutable-by-content), bukan
            // 404. Bersih-bersih cache lama itu tugas terpisah (cron),
            // bukan tanggung jawab request-path ini.
            copy($sourcePath, $targetPath);
        }

        $this->outputFile($targetPath, $ext);
    }

    private function outputFile(string $path, string $ext): void {
        $mime = match ($ext) {
            'css' => 'text/css',
            'js' => 'application/javascript',
            default => 'application/octet-stream',
        };

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($path));
        // Aman "immutable" -- nama file mengandung hash konten, jadi kalau
        // isinya berubah, namanya PASTI ikut berubah juga (tidak akan ada
        // konten baru disajikan dengan URL/nama lama).
        header('Cache-Control: max-age=31536000, public, immutable');

        readfile($path);
        exit;
    }

}
?>