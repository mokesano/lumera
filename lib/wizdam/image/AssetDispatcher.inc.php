<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/image/AssetDispatcher.inc.php
 *
 * Copyright (c) 2017-2026 Sangia Publishing House
 * Copyright (c) 2017-2026 Rochmady and Lumera Team
 * Distributed under the GNU GPL v3.
 *
 * @class AssetDispatcher
 * @ingroup wizdam_lib_image
 *
 * @brief Menangkap request gambar (skema URL semantik baru DAN kompatibilitas
 * URL publik lama) langsung di index.php -- SEBELUM Application::execute()
 * penuh dimuat -- murni lewat PHP, TANPA rewrite rule .htaccess baru.
 *
 * Ini memanfaatkan rule .htaccess yang SUDAH ADA (front-controller pattern:
 * request yang bukan file/direktori nyata otomatis diteruskan ke
 * index.php/$1). Sejak file upload dipindah keluar dari public/ (ke
 * public_files_dir yang baru, di luar webroot), path lama seperti
 * "/public/site/pageHeaderTitleImage_en_US.jpg" TIDAK LAGI ada sebagai file
 * nyata -- otomatis diteruskan ke index.php lewat mekanisme yang sudah ada,
 * lalu class ini yang menangkap dan menyajikannya dari lokasi baru.
 *
 * Dua pola yang ditangani:
 *   1. BARU (semantik, kode khusus/opaque): /assets/images/[MODIFIER]/[TYPE]/[ID]?as=[FORMAT]
 *      -> didelegasikan ke AssetImageRouter (cache hasil resize memakai nama
 *         opaque, TIDAK membawa locale/nama file asli -- lihat AssetImageRouter).
 *   2. LAMA (kompatibilitas, transisi bertahap): /public/{site|journals/{id}}/{namaFileAsli}
 *      -> file SUMBER tetap dicari dengan nama aslinya (locale tetap ada di
 *         nama file SUMBER -- itu TIDAK diubah, supaya link lama yang sudah
 *         terindeks Google / dikutip eksternal tetap jalan), tapi kini
 *         dibaca dari public_files_dir yang baru (di luar webroot), bukan
 *         lagi disajikan sebagai file statis langsung oleh webserver.
 */

import('lib.pkp.classes.core.Core');
import('lib.pkp.classes.config.Config');

class AssetDispatcher {

    /** @var string[] Ekstensi yang boleh disajikan lewat jalur kompatibilitas lama. */
    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'ico'];

    /**
     * Titik masuk utama. Dipanggil dari index.php tepat setelah bootstrap
     * (DB/DAORegistry sudah siap untuk AssetImageRouter), sebelum
     * Application::get()->execute().
     *
     * @param string $pathInfo Nilai $_SERVER['PATH_INFO'] apa adanya.
     * @return bool True kalau request ini ditangani di sini (proses sudah
     *   exit() di dalam) -- false kalau tidak cocok pola manapun, caller
     *   (index.php) lanjut ke Application::execute() seperti biasa.
     */
    public static function dispatch(string $pathInfo): bool {
        if ($pathInfo === '') {
            return false;
        }

        $normalized = '/' . ltrim($pathInfo, '/');

        // 1. Skema BARU (semantik/opaque, GAMBAR) -- didelegasikan ke AssetImageRouter.
        if (strpos($normalized, '/assets/images/') === 0) {
            import('lib.wizdam.image.AssetImageRouter');
            $router = new AssetImageRouter();
            $requestUri = $_SERVER['REQUEST_URI'] ?? $normalized;
            // route() sendiri yang exit() di dalam serve()/outputFile() kalau
            // pola cocok. Kalau ternyata tidak cocok (return false), request
            // ini TIDAK dianggap tertangani -- biarkan lanjut ke routing
            // normal supaya tidak diam-diam 404 untuk kasus yang tak terduga.
            if ($router->route($requestUri)) {
                return true;
            }
            return false;
        }

        // 1b. Skema BARU (semantik/opaque, FILE NON-GAMBAR) -- didelegasikan
        // ke AssetFileRouter (pola identik AssetImageRouter, untuk
        // stylesheet kustom jurnal/plugin).
        if (strpos($normalized, '/assets/files/') === 0) {
            import('lib.wizdam.image.AssetFileRouter');
            $router = new AssetFileRouter();
            $requestUri = $_SERVER['REQUEST_URI'] ?? $normalized;
            if ($router->route($requestUri)) {
                return true;
            }
            return false;
        }

        // 2. Skema LAMA (kompatibilitas) -- /public/site/... atau /public/journals/{id}/...
        if (preg_match('#^/public/(.+)$#', $normalized, $m)) {
            self::_trackLegacyUsage($normalized);
            self::_serveLegacyPublicFile($m[1]);
            return true; // _serveLegacyPublicFile() selalu exit() di semua jalurnya.
        }

        // 3. Bundel vendor TinyMCE -- HANYA aset statis (css/js/img/font)
        // yang diterbitkan ke public/ ON-DEMAND (persis pola AssetImageRouter:
        // baca sekali, terbitkan salinan, request berikutnya langsung baca
        // dari salinan itu). Kode PHP-nya (framework CodeIgniter vendor +
        // integrateApp.php) TETAP di lib/pkp/lib/tinymce/ -- TIDAK PERNAH
        // diterbitkan/dipindah ke public/.
        //
        // [FIX] SEBELUMNYA diterbitkan ke public/lib/pkp/lib/tinymce/{path
        // yang sama} -- MASIH MEMBAWA seluruh struktur direktori lama ke
        // dalam public/ (persis yang DILARANG: "kalau masih membawa
        // struktur lama, ini bukan solusi perbaikan, cuma pemindahan").
        // SEKARANG diterbitkan FLAT ke public/{css|js|img|fonts}/, nama
        // file diberi sufiks hash dari path ASLI (bukan konten) supaya
        // dua file dengan nama sama di folder vendor berbeda tidak saling
        // menimpa, dan supaya path yang sama SELALU menghasilkan nama
        // terbit yang sama (idempotent, tidak perlu tabel pemetaan).
        // Permintaan ke URL LAMA tetap dilayani lewat PHP (readfile) --
        // itu memang konsekuensinya kalau publish-nya flat (Apache tidak
        // akan pernah menemukan file itu langsung di path lama), tapi
        // sudah sesuai desain: link lama di template tidak perlu diubah,
        // browser cache (immutable, 1 tahun) yang menanggung beban
        // performanya, bukan Apache static-serve.
        if (preg_match('#^/lib/pkp/lib/tinymce/(.+\.(?:js|css|gif|jpe?g|png|svg|woff2?|ttf|eot))$#i', $normalized, $m)) {
            self::_serveTinyMceStaticAsset($m[1]);
            return true;
        }

        return false;
    }

    /**
     * [ARSITEKTUR] Menerbitkan SATU file statis (js/css/gambar/font) dari
     * bundel vendor TinyMCE ke lokasi FLAT di public/ (public/js/,
     * public/css/, public/img/, atau public/fonts/ -- TANPA membawa
     * struktur direktori lama lib/pkp/lib/tinymce/...), lalu menyajikannya.
     * Diterbitkan sekali saat pertama diminta (atau ulang kalau source
     * berubah, dicek lewat mtime); request LAMA (URL vendor asli) selalu
     * tetap lewat PHP -- lihat catatan di pemanggil.
     *
     * @param string $relativePath Path relatif SETELAH "lib/pkp/lib/tinymce/", mis. "jscripts/tiny_mce/tiny_mce.js".
     */
    private static function _serveTinyMceStaticAsset(string $relativePath): void {
        $relativePath = str_replace('\\', '/', $relativePath);
        $segments = array_filter(
            explode('/', $relativePath),
            fn(string $s): bool => $s !== '' && $s !== '.' && $s !== '..'
        );
        if (empty($segments)) {
            self::_notFound();
        }
        $relativePath = implode('/', $segments);

        $sourcePath = Core::getBaseDir() . '/lib/pkp/lib/tinymce/' . $relativePath;
        $realSource = realpath($sourcePath);
        $realBundleRoot = realpath(Core::getBaseDir() . '/lib/pkp/lib/tinymce');
        if ($realBundleRoot === false || $realSource === false || strpos($realSource, $realBundleRoot) !== 0) {
            self::_notFound();
        }
        if (!is_file($realSource)) {
            self::_notFound();
        }

        $ext = strtolower((string) pathinfo($relativePath, PATHINFO_EXTENSION));
        $subDir = match ($ext) {
            'js' => 'js',
            'css' => 'css',
            'woff', 'woff2', 'ttf', 'eot' => 'fonts',
            default => 'img', // gif/jpe?g/png/svg
        };
        $baseName = pathinfo($relativePath, PATHINFO_FILENAME);
        // Hash dari PATH ASLI (bukan konten) -- deterministik & idempotent:
        // path yang sama selalu hasilkan nama terbit yang sama, tanpa
        // perlu tabel pemetaan terpisah, dan aman dari tabrakan nama antar
        // subfolder vendor yang berbeda (mis. dua "editor_plugin.js" di
        // plugin TinyMCE yang beda).
        $pathHash = substr(md5($relativePath), 0, 10);
        $targetName = $baseName . '-' . $pathHash . '.' . $ext;
        $targetPath = Core::getBaseDir() . '/public/' . $subDir . '/' . $targetName;

        if (!file_exists($targetPath) || filemtime($targetPath) < filemtime($realSource)) {
            $targetDir = dirname($targetPath);
            if (!is_dir($targetDir)) {
                @mkdir($targetDir, 0755, true);
            }
            @copy($realSource, $targetPath);
        }

        self::_streamFile(file_exists($targetPath) ? $targetPath : $realSource);
    }

    /**
     * [ARSITEKTUR] Pelacakan pemanggilan URL lama -- poin panduan migrasi:
     * kode BACKEND tetap melayani pola lama (tidak memaksa migrasi
     * serentak), TAPI setiap kali pola lama itu dipakai, dicatat --
     * supaya pengembang/admin tahu berapa banyak & di mana saja yang masih
     * perlu diubah ke pola baru (/assets/images/... atau /assets/files/...),
     * sampai akhirnya pola lama ini benar-benar tidak dibutuhkan lagi.
     *
     * Counter disimpan per KATEGORI (bukan per file individual, supaya
     * tidak tumbuh tanpa batas) -- 'site' atau 'journals'. Kalau sudah
     * lebih dari 24 jam sejak notifikasi terakhir, kirim notifikasi
     * peringatan ke semua Site Admin berisi jumlah pemanggilan lama sejak
     * notifikasi sebelumnya, lalu counter direset untuk periode berikutnya.
     *
     * @param string $normalizedPath Path yang diminta, mis. "/public/journals/2/cover.jpg".
     */
    private static function _trackLegacyUsage(string $normalizedPath): void {
        $category = (strpos($normalizedPath, '/public/site/') === 0) ? 'site' : 'journals';
        $logFile = Core::getBaseDir() . '/cache/t_wizdam/legacy_asset_usage.json';
        $logDir = dirname($logFile);

        try {
            if (!is_dir($logDir)) {
                @mkdir($logDir, 0755, true);
            }

            $data = ['counts' => [], 'lastNotifiedAt' => 0, 'exampleByCategory' => []];
            if (file_exists($logFile)) {
                $raw = @file_get_contents($logFile);
                $decoded = $raw !== false ? json_decode($raw, true) : null;
                if (is_array($decoded)) {
                    $data = array_merge($data, $decoded);
                }
            }

            $data['counts'][$category] = ($data['counts'][$category] ?? 0) + 1;
            $data['exampleByCategory'][$category] = $normalizedPath;

            $needsNotify = (time() - (int) $data['lastNotifiedAt']) > 86400; // 24 jam

            if ($needsNotify) {
                self::_notifySiteAdminsOfLegacyUsage($data['counts'], $data['exampleByCategory']);
                $data['lastNotifiedAt'] = time();
                $data['counts'] = []; // Reset periode -- notifikasi berikutnya hitung dari nol lagi.
            }

            @file_put_contents($logFile, json_encode($data), LOCK_EX);
        } catch (Exception $e) {
            // Pelacakan ini murni informasional -- kegagalannya TIDAK BOLEH
            // menghentikan penyajian file yang sesungguhnya diminta.
        }
    }

    /**
     * Kirim notifikasi ke seluruh Site Admin berisi ringkasan jumlah
     * pemanggilan URL lama sejak notifikasi sebelumnya -- panduan bagi
     * Journal Manager/Site Admin (dan pengembang) untuk tahu template mana
     * saja yang masih perlu diperbarui ke pola URL baru.
     *
     * @param array $counts ['site' => N, 'journals' => N]
     * @param array $examples ['site' => '/public/site/...', 'journals' => '/public/journals/2/...']
     */
    private static function _notifySiteAdminsOfLegacyUsage(array $counts, array $examples): void {
        $total = array_sum($counts);
        if ($total === 0) {
            return;
        }

        try {
            import('lib.pkp.classes.notification.NotificationManager');
            import('classes.security.RoleDAO');
            /** @var RoleDAO $roleDao */
            $roleDao = DAORegistry::getDAO('RoleDAO');
            $siteAdmins = $roleDao->getUsersByRoleId(ROLE_ID_SITE_ADMIN);

            $notificationManager = new NotificationManager();
            $params = [
                'legacyAssetTotal' => $total,
                'legacyAssetSiteCount' => $counts['site'] ?? 0,
                'legacyAssetJournalsCount' => $counts['journals'] ?? 0,
                'legacyAssetExample' => $examples['journals'] ?? ($examples['site'] ?? ''),
            ];

            while ($admin = $siteAdmins->next()) {
                $notificationManager->createTrivialNotification(
                    $admin->getId(),
                    NOTIFICATION_TYPE_WARNING,
                    $params
                );
            }
        } catch (Exception $e) {
            // Kegagalan kirim notifikasi TIDAK BOLEH menghentikan penyajian
            // file yang sesungguhnya diminta -- ini murni informasional.
        }
    }

    /**
     * Menyajikan file dari lokasi public_files_dir yang BARU, mempertahankan
     * struktur path relatif & nama file yang PERSIS SAMA dengan skema lama --
     * supaya URL yang sudah terlanjur terindeks/dikutip eksternal tetap
     * berfungsi tanpa perlu tabel pemetaan nama lama->baru.
     *
     * @param string $relativePath Bagian path setelah "/public/", apa adanya dari URL.
     */
    private static function _serveLegacyPublicFile(string $relativePath): void {
        // Sanitasi: buang segmen kosong/'.'/'..' -- mencegah directory traversal
        // MURNI lewat normalisasi segmen, bukan cuma string-replace naif.
        $relativePath = str_replace('\\', '/', $relativePath);
        $segments = array_filter(
            explode('/', $relativePath),
            fn(string $s): bool => $s !== '' && $s !== '.' && $s !== '..'
        );

        if (empty($segments)) {
            self::_notFound();
        }

        $ext = strtolower((string) pathinfo(end($segments), PATHINFO_EXTENSION));
        if (!in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
            // Bukan tipe file gambar yang dikenal -- jangan sajikan lewat
            // jalur ini (mencegah jalur ini disalahgunakan untuk membaca
            // file non-gambar sembarangan dari dalam public_files_dir).
            self::_notFound();
        }

        $baseDir = Core::getBaseDir() . '/' . Config::getVar('files', 'public_files_dir');
        $requestedPath = $baseDir . '/' . implode('/', $segments);

        // Pertahanan berlapis: pastikan hasil realpath() BENAR-BENAR masih
        // di dalam $baseDir, bukan cuma percaya hasil sanitasi segmen di atas.
        $realBase = realpath($baseDir);
        $realRequested = realpath($requestedPath);
        if ($realBase === false || $realRequested === false || strpos($realRequested, $realBase) !== 0) {
            self::_notFound();
        }

        if (!is_file($realRequested)) {
            self::_notFound();
        }

        self::_streamFile($realRequested);
    }

    /**
     * Stream file ke browser dengan header caching yang benar (public, bukan
     * private -- file ini memang dimaksudkan untuk diakses publik/dicache
     * CDN), plus dukungan conditional GET (ETag/Last-Modified -> 304) supaya
     * kunjungan berulang tidak perlu transfer ulang seluruh file.
     *
     * @param string $path Path absolut yang SUDAH divalidasi aman.
     */
    private static function _streamFile(string $path): void {
        $mtime = (int) filemtime($path);
        $etag = '"' . md5($path . $mtime) . '"';

        $ifNoneMatch = $_SERVER['HTTP_IF_NONE_MATCH'] ?? null;
        $ifModifiedSince = isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) ? strtotime((string) $_SERVER['HTTP_IF_MODIFIED_SINCE']) : null;

        if (($ifNoneMatch !== null && trim($ifNoneMatch) === $etag)
            || ($ifModifiedSince !== null && $ifModifiedSince >= $mtime)) {
            header('HTTP/1.1 304 Not Modified');
            header('ETag: ' . $etag);
            exit;
        }

        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            default => 'image/jpeg',
        };

        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($path));
        header('ETag: ' . $etag);
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        // [CATATAN] 'public' (bukan 'private') -- ini file publik yang
        // sengaja boleh dicache CDN/proxy/browser bersama, bukan file privat
        // per-pengguna. Beda konteks dari FileManager::downloadFile() yang
        // dipakai untuk file privat (submission/review).
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Pragma: public');

        readfile($path);
        exit;
    }

    private static function _notFound(): void {
        header('HTTP/1.1 404 Not Found');
        exit;
    }

}
?>