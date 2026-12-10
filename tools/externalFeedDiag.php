<?php
declare(strict_types=1);

/**
 * @file tools/externalFeedDiag.php
 *
 * @class externalFeedDiag
 * @ingroup tools
 *
 * @brief [LUMERA] Diagnosis READ-ONLY plugin External Feed.
 *
 * Menjalankan pengambilan setiap feed PERSIS seperti
 * ExternalFeedPlugin::displayHomepage() / ExternalFeedBlockPlugin::getContents()
 * (opsi cURL, user agent, CURLOPT_RESOLVE untuk host "sendiri"), lalu
 * menampilkan hal yang selama ini dibuang diam-diam oleh plugin:
 * pesan error SimplePie, kode HTTP, Content-Type, URL akhir, waktu, jumlah item.
 *
 * Tidak menulis ke database. Cache SimplePie DINONAKTIFKAN agar hasilnya segar
 * dan tidak mengubah cache produksi.
 *
 * Usage:
 *   php tools/externalFeedDiag.php                 (semua jurnal)
 *   php tools/externalFeedDiag.php AGRIKAN          (satu jurnal)
 *   php tools/externalFeedDiag.php AGRIKAN 203.0.113.10
 *        (argumen ke-2 opsional: IP yang dipakai web server sebagai SERVER_ADDR)
 */

require(__DIR__ . '/bootstrap.inc.php');

class externalFeedDiag extends CommandLineTool {

    /** @var string|null */
    protected $journalPath = null;

    /** @var string|null */
    protected $serverIp = null;

    public function __construct(array $argv = []) {
        parent::__construct($argv);
        $this->journalPath = isset($this->argv[0]) && $this->argv[0] !== '' ? (string) $this->argv[0] : null;
        $this->serverIp = isset($this->argv[1]) && $this->argv[1] !== '' ? (string) $this->argv[1] : null;
    }

    public function usage(): void {
        echo "Diagnosis read-only External Feed\n"
            . "Usage: {$this->scriptName} [journal_path] [server_ip]\n";
    }

    public function execute(): void {
        require_once Core::getBaseDir() . '/lib/wizdam/library/autoload.php';
        if (!class_exists('SimplePie') && class_exists('SimplePie\SimplePie')) {
            class_alias('SimplePie\SimplePie', 'SimplePie');
        }
        import('plugins.generic.externalFeed.ExternalFeedDAO');
        import('plugins.generic.externalFeed.ExternalFeed');

        $baseHost = (string) (parse_url((string) Config::getVar('general', 'base_url'), PHP_URL_HOST) ?? '');
        $serverIp = $this->serverIp ?? ($baseHost !== '' ? gethostbyname($baseHost) : '127.0.0.1');

        echo "== Lingkungan ==\n";
        echo "PHP " . PHP_VERSION . " | cURL " . (function_exists('curl_version') ? (curl_version()['version'] ?? '?') : 'TIDAK ADA')
            . " | SimplePie " . (defined('SimplePie\SimplePie::VERSION') ? \SimplePie\SimplePie::VERSION : (class_exists('SimplePie') ? 'ada' : 'TIDAK ADA')) . "\n";
        echo "base_url host : {$baseHost}\n";
        echo "IP pengganti SERVER_ADDR : {$serverIp}" . ($this->serverIp ? '' : ' (dari DNS; web server bisa memakai IP lain)') . "\n";
        $cacheDir = CacheManager::getFileCachePath();
        echo "Cache SimplePie (plugin) : {$cacheDir} " . (is_writable($cacheDir) ? '[writable]' : '[TIDAK WRITABLE]') . "\n\n";

        /** @var JournalDAO $journalDao */
        $journalDao = DAORegistry::getDAO('JournalDAO');
        $journals = [];
        if ($this->journalPath !== null) {
            $journal = $journalDao->getJournalByPath($this->journalPath);
            if (!$journal) {
                echo "Jurnal '{$this->journalPath}' tidak ditemukan.\n";
                return;
            }
            $journals[] = $journal;
        } else {
            $result = $journalDao->getJournals();
            while ($journal = $result->next()) {
                $journals[] = $journal;
            }
        }

        $feedDao = new ExternalFeedDAO('externalfeedplugin');
        $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');

        foreach ($journals as $journal) {
            $journalId = (int) $journal->getId();
            $enabled = $pluginSettingsDao ? $pluginSettingsDao->getSetting($journalId, 'externalfeedplugin', 'enabled') : null;
            $blockEnabled = $pluginSettingsDao ? $pluginSettingsDao->getSetting($journalId, 'externalfeedblockplugin', 'enabled') : null;
            $blockContext = $pluginSettingsDao ? $pluginSettingsDao->getSetting($journalId, 'externalfeedblockplugin', 'context') : null;

            $feeds = $feedDao->getExternalFeedsByJournalId($journalId);
            $list = [];
            while ($feed = $feeds->next()) {
                $list[] = $feed;
            }
            if (empty($list)) continue;

            echo "==================================================================\n";
            echo "Jurnal: " . $journal->getPath() . " (id {$journalId})\n";
            echo "  Plugin External Feed aktif : " . var_export((bool) $enabled, true) . "\n";
            echo "  Blok sidebar aktif         : " . var_export((bool) $blockEnabled, true)
                . " | context: " . var_export($blockContext, true) . "\n";

            foreach ($list as $feed) {
                $url = (string) $feed->getUrl();
                echo "------------------------------------------------------------------\n";
                echo "  Feed #" . $feed->getId() . " \"" . $feed->getLocalizedTitle() . "\"\n";
                echo "  URL            : {$url}\n";
                $blockLabels = [0 => 'tidak', 1 => 'homepage', 2 => 'semua halaman'];
                $blockValue = (int) $feed->getDisplayBlock();
                echo "  Tampil homepage: " . ($feed->getDisplayHomepage() ? 'ya' : 'TIDAK')
                    . " | Blok: " . ($blockLabels[$blockValue] ?? (string) $blockValue);
                echo " | Batas item: " . ($feed->getLimitItems() ? (int) $feed->getRecentItems() : 'tanpa batas') . "\n";

                $feedHost = (string) (parse_url($url, PHP_URL_HOST) ?? '');
                $cleanFeedHost = str_replace('www.', '', $feedHost);
                $cleanCurrentHost = str_replace('www.', '', $baseHost);
                $pluginTreatsAsLocal = ($feedHost !== '' && stripos($cleanCurrentHost, $cleanFeedHost) !== false);
                $exactLocal = ($feedHost !== '' && strcasecmp($cleanFeedHost, $cleanCurrentHost) === 0);
                echo "  Dianggap host sendiri oleh plugin: " . ($pluginTreatsAsLocal ? 'YA (CURLOPT_RESOLVE -> ' . $serverIp . ')' : 'tidak')
                    . ($pluginTreatsAsLocal && !$exactLocal ? '  <-- PERHATIAN: host BERBEDA tapi lolos pencocokan substring' : '') . "\n";

                $this->_tryFetch('A. Persis seperti plugin', $url, $pluginTreatsAsLocal, $feedHost, $serverIp);
                if ($pluginTreatsAsLocal) {
                    $this->_tryFetch('B. Tanpa CURLOPT_RESOLVE (lewat DNS publik)', $url, false, $feedHost, $serverIp);
                }
            }
        }
        echo "\nSelesai.\n";
    }

    /**
     * Ambil feed dengan opsi yang sama seperti plugin, lalu laporkan hasilnya.
     */
    protected function _tryFetch(string $label, string $url, bool $pinToServer, string $feedHost, string $serverIp): void {
        echo "  [{$label}]\n";

        $curlOptions = [
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_ENCODING       => '',
        ];
        $userAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/91.0.4472.124 Safari/537.36';
        if ($pinToServer) {
            $curlOptions[CURLOPT_RESOLVE] = [$feedHost . ':443:' . $serverIp, $feedHost . ':80:' . $serverIp];
            $userAgent = 'SangiaFeed';
        }

        // 1) Permintaan HTTP mentah: kode, tipe, URL akhir, waktu, error cURL.
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, $curlOptions + [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => $userAgent]);
            $body = curl_exec($ch);
            $info = curl_getinfo($ch);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            echo "    HTTP " . ($info['http_code'] ?? '?')
                . " | Content-Type: " . ($info['content_type'] ?? '-')
                . " | waktu " . round((float) ($info['total_time'] ?? 0), 2) . " dtk"
                . " | IP tujuan: " . ($info['primary_ip'] ?? '-') . "\n";
            if (($info['url'] ?? $url) !== $url) {
                echo "    URL akhir (redirect): " . $info['url'] . "\n";
            }
            if ($errno) {
                echo "    cURL ERROR {$errno}: {$error}\n";
            } elseif (is_string($body)) {
                $head = ltrim(substr($body, 0, 300));
                $looksXml = (stripos($head, '<?xml') === 0 || stripos($head, '<rss') !== false || stripos($head, '<feed') !== false || stripos($head, '<rdf') !== false);
                echo "    Isi tampak " . ($looksXml ? 'XML feed' : 'BUKAN feed') . " (" . strlen($body) . " byte)\n";
                if (!$looksXml) {
                    echo "    Awal isi: " . preg_replace('/\s+/', ' ', substr(strip_tags($head), 0, 160)) . "\n";
                }
            }
            if (PHP_VERSION_ID < 80000) curl_close($ch);
        }

        // 2) SimplePie dengan konfigurasi plugin (cache dimatikan agar segar).
        if (!class_exists('SimplePie')) {
            echo "    SimplePie TIDAK tersedia.\n";
            return;
        }
        $feed = new SimplePie();
        $feed->set_useragent($userAgent);
        $feed->set_curl_options($curlOptions);
        $feed->set_feed_url($url);
        $feed->enable_cache(false);
        $feed->enable_order_by_date(false);
        $ok = $feed->init();
        $error = $feed->error();
        echo "    SimplePie init: " . ($ok ? 'OK' : 'GAGAL')
            . " | item: " . (int) $feed->get_item_quantity()
            . ($error ? " | error: " . (is_array($error) ? implode('; ', $error) : $error) : '') . "\n";
    }
}

$tool = new externalFeedDiag($argv ?? []);
$tool->execute();
