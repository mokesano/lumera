<?php
declare(strict_types=1);

/**
 * @file tools/externalFeedDiagAjax.php
 *
 * [ALAT SEKALI PAKAI - BUKAN BAGIAN PERMANEN SISTEM]
 * Dipasang sejajar index.php, diakses via browser oleh Site Administrator.
 * Pola sama dengan tools/migrateCompetingInterestsAjax.php.
 *
 * Diagnosis READ-ONLY plugin External Feed. Untuk setiap feed, alat ini
 * mengulang pengambilan PERSIS seperti ExternalFeedPlugin::displayHomepage()
 * dan ExternalFeedBlockPlugin::getContents() -- opsi cURL, user agent, dan
 * CURLOPT_RESOLVE ke $_SERVER['SERVER_ADDR'] untuk host yang dianggap "sendiri"
 * -- lalu menampilkan hal yang selama ini dibuang diam-diam oleh plugin:
 * pesan error SimplePie, kode HTTP, Content-Type, IP tujuan, redirect,
 * waktu, jumlah item. Karena berjalan di web server yang sama, nilai
 * SERVER_ADDR / HTTP_HOST identik dengan yang dilihat plugin.
 *
 * TIDAK mengubah data apa pun: tidak ada INSERT/UPDATE/DELETE, dan cache
 * SimplePie dinonaktifkan selama tes (cache produksi tidak tersentuh).
 *
 * Alur:
 *  1) LIST (?action=list)            -- daftar jurnal yang punya feed + status
 *                                       plugin, blok sidebar, opsi tampil.
 *  2) TEST (?action=test&feedId=N)   -- uji SATU feed per panggilan (dipicu
 *                                       berulang oleh front-end) supaya timeout
 *                                       30 detik per feed tidak menabrak
 *                                       max_execution_time.
 *
 * Setelah selesai, HAPUS file ini dari server.
 */

require('tools/bootstrap.inc.php');

import('classes.security.Validation');
if (!Validation::isLoggedIn() || !Validation::isSiteAdmin()) {
    header('HTTP/1.1 403 Forbidden');
    die("Akses Ditolak. Harap login sebagai Site Administrator.");
}

import('plugins.generic.externalFeed.ExternalFeedDAO');
import('plugins.generic.externalFeed.ExternalFeed');

/**
 * Muat SimplePie dengan cara yang sama seperti plugin.
 * @return bool
 */
function feedDiagLoadSimplePie(): bool {
    $autoload = Core::getBaseDir() . '/lib/wizdam/library/autoload.php';
    if (is_file($autoload)) {
        require_once $autoload;
    }
    if (!class_exists('SimplePie') && class_exists('SimplePie\SimplePie')) {
        class_alias('SimplePie\SimplePie', 'SimplePie');
    }
    return class_exists('SimplePie');
}

/**
 * Host saat ini PERSIS seperti di plugin.
 * @return string
 */
function feedDiagCurrentHost(): string {
    return (string) ($_SERVER['HTTP_HOST'] ?? '');
}

/**
 * Logika "host sendiri" PERSIS seperti plugin (pencocokan substring).
 * @return array [pluginTreatsAsLocal, exactSameHost, feedHost]
 */
function feedDiagHostCheck(string $url): array {
    $feedHost = (string) (parse_url($url, PHP_URL_HOST) ?? '');
    $currentHost = feedDiagCurrentHost();
    $cleanFeedHost = str_replace('www.', '', $feedHost);
    $cleanCurrentHost = str_replace('www.', '', $currentHost);
    $pluginTreatsAsLocal = ($feedHost !== '' && stripos($cleanCurrentHost, $cleanFeedHost) !== false);
    $exactSameHost = ($feedHost !== '' && strcasecmp(
        preg_replace('/:\d+$/', '', $cleanFeedHost),
        preg_replace('/:\d+$/', '', $cleanCurrentHost)
    ) === 0);
    return [$pluginTreatsAsLocal, $exactSameHost, $feedHost];
}

/**
 * Opsi cURL + user agent PERSIS seperti plugin.
 * @return array [curlOptions, userAgent]
 */
function feedDiagPluginOptions(bool $pinToServer, string $feedHost): array {
    $serverIp = (string) ($_SERVER['SERVER_ADDR'] ?? '127.0.0.1');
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
    return [$curlOptions, $userAgent];
}

/**
 * Nama file cache SimplePie milik PLUGIN untuk feed ini. SimplePie 1.9
 * menurunkan nama dari URL + opsi (user agent, cURL), jadi dihitung
 * dengan konfigurasi plugin yang sama, bukan sekadar md5(url).
 * @return string|null Path file cache, atau null bila tak bisa dihitung.
 */
function feedDiagPluginCacheFile(string $url, bool $pinToServer, string $feedHost): ?string {
    if (!feedDiagLoadSimplePie()) return null;
    [$curlOptions, $userAgent] = feedDiagPluginOptions($pinToServer, $feedHost);
    $sp = new SimplePie();
    $sp->set_useragent($userAgent);
    $sp->set_curl_options($curlOptions);
    $sp->set_feed_url($url);
    return CacheManager::getFileCachePath() . DIRECTORY_SEPARATOR . $sp->get_cache_filename($url) . '.spc';
}

/**
 * Satu percobaan pengambilan: HTTP mentah + SimplePie (cache mati).
 * @return array
 */
function feedDiagFetch(string $url, bool $pinToServer, string $feedHost): array {
    $serverIp = (string) ($_SERVER['SERVER_ADDR'] ?? '127.0.0.1');
    [$curlOptions, $userAgent] = feedDiagPluginOptions($pinToServer, $feedHost);

    $out = [
        'pinnedTo' => $pinToServer ? $serverIp : null,
        'userAgent' => $userAgent,
        'httpCode' => null,
        'contentType' => null,
        'primaryIp' => null,
        'finalUrl' => null,
        'seconds' => null,
        'curlError' => null,
        'bytes' => null,
        'looksLikeFeed' => null,
        'bodyStart' => null,
        'simplepieOk' => null,
        'simplepieItems' => null,
        'simplepieError' => null,
        'firstItemTitle' => null,
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, $curlOptions + [CURLOPT_RETURNTRANSFER => true, CURLOPT_USERAGENT => $userAgent]);
        $body = curl_exec($ch);
        $info = curl_getinfo($ch);
        $out['httpCode'] = $info['http_code'] ?? null;
        $out['contentType'] = $info['content_type'] ?? null;
        $out['primaryIp'] = $info['primary_ip'] ?? null;
        $out['finalUrl'] = (($info['url'] ?? $url) !== $url) ? $info['url'] : null;
        $out['seconds'] = round((float) ($info['total_time'] ?? 0), 2);
        if (curl_errno($ch)) {
            $out['curlError'] = 'cURL ' . curl_errno($ch) . ': ' . curl_error($ch);
        } elseif (is_string($body)) {
            $head = ltrim(substr($body, 0, 400));
            $out['bytes'] = strlen($body);
            $out['looksLikeFeed'] = (stripos($head, '<?xml') === 0 || stripos($head, '<rss') !== false
                || stripos($head, '<feed') !== false || stripos($head, '<rdf') !== false);
            if (!$out['looksLikeFeed']) {
                $out['bodyStart'] = mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($head))), 0, 200);
            }
        }
        if (PHP_VERSION_ID < 80000) curl_close($ch);
    } else {
        $out['curlError'] = 'Ekstensi cURL tidak tersedia';
    }

    if (feedDiagLoadSimplePie()) {
        $feed = new SimplePie();
        $feed->set_useragent($userAgent);
        $feed->set_curl_options($curlOptions);
        $feed->set_feed_url($url);
        $feed->enable_cache(false);
        $feed->enable_order_by_date(false);
        $out['simplepieOk'] = (bool) $feed->init();
        $out['simplepieItems'] = (int) $feed->get_item_quantity();
        $error = $feed->error();
        $out['simplepieError'] = $error ? (is_array($error) ? implode('; ', $error) : (string) $error) : null;
        $first = $feed->get_item(0);
        if ($first) {
            $out['firstItemTitle'] = mb_substr(trim(strip_tags((string) $first->get_title())), 0, 120);
        }
    } else {
        $out['simplepieError'] = 'SimplePie tidak bisa dimuat dari lib/wizdam/library/autoload.php';
    }

    return $out;
}

if (isset($_GET['action'])) {
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json');

    try {
        $feedDao = new ExternalFeedDAO('externalfeedplugin');

        if ($_GET['action'] === 'list') {
            /** @var JournalDAO $journalDao */
            $journalDao = DAORegistry::getDAO('JournalDAO');
            /** @var PluginSettingsDAO $pluginSettingsDao */
            $pluginSettingsDao = DAORegistry::getDAO('PluginSettingsDAO');

            $cacheDir = CacheManager::getFileCachePath();
            $env = [
                'php' => PHP_VERSION,
                'curl' => function_exists('curl_version') ? (curl_version()['version'] ?? '?') : null,
                'simplepie' => feedDiagLoadSimplePie()
                    ? (defined('SimplePie\SimplePie::VERSION') ? \SimplePie\SimplePie::VERSION : 'ada')
                    : null,
                'httpHost' => feedDiagCurrentHost(),
                'serverAddr' => (string) ($_SERVER['SERVER_ADDR'] ?? ''),
                'cacheDir' => $cacheDir,
                'cacheWritable' => is_writable($cacheDir),
                'maxExecutionTime' => (int) ini_get('max_execution_time'),
            ];

            $journals = [];
            $result = $journalDao->getJournals();
            while ($journal = $result->next()) {
                $journalId = (int) $journal->getId();
                $feeds = $feedDao->getExternalFeedsByJournalId($journalId);
                $feedList = [];
                while ($feed = $feeds->next()) {
                    $url = (string) $feed->getUrl();
                    [$asLocal, $exactSame, $feedHost] = feedDiagHostCheck($url);
                    $cacheFile = feedDiagPluginCacheFile($url, $asLocal, $feedHost);
                    $feedList[] = [
                        'id' => (int) $feed->getId(),
                        'title' => (string) $feed->getLocalizedTitle(),
                        'url' => $url,
                        'feedHost' => $feedHost,
                        'displayHomepage' => (bool) $feed->getDisplayHomepage(),
                        'displayBlock' => (int) $feed->getDisplayBlock(),
                        'limitItems' => (bool) $feed->getLimitItems(),
                        'recentItems' => (int) $feed->getRecentItems(),
                        'pluginTreatsAsLocal' => $asLocal,
                        'exactSameHost' => $exactSame,
                        'simplepieCacheAgeMinutes' => ($cacheFile !== null && is_file($cacheFile)) ? (int) round((time() - (int) filemtime($cacheFile)) / 60) : null,
                    ];
                }
                if (empty($feedList)) continue;

                $journals[] = [
                    'id' => $journalId,
                    'path' => (string) $journal->getPath(),
                    'pluginEnabled' => (bool) $pluginSettingsDao->getSetting($journalId, 'externalfeedplugin', 'enabled'),
                    'blockEnabled' => (bool) $pluginSettingsDao->getSetting($journalId, 'externalfeedblockplugin', 'enabled'),
                    'blockContext' => $pluginSettingsDao->getSetting($journalId, 'externalfeedblockplugin', 'context'),
                    'feeds' => $feedList,
                ];
            }

            echo json_encode(['status' => 'done', 'env' => $env, 'journals' => $journals]);
            exit;
        }

        if ($_GET['action'] === 'test') {
            $feedId = (int) ($_GET['feedId'] ?? 0);
            $feed = $feedId > 0 ? $feedDao->getExternalFeed($feedId) : null;
            if (!$feed) {
                echo json_encode(['status' => 'error', 'message' => "Feed #{$feedId} tidak ditemukan"]);
                exit;
            }
            @set_time_limit(90);
            $url = (string) $feed->getUrl();
            [$asLocal, $exactSame, $feedHost] = feedDiagHostCheck($url);

            $attempts = [];
            $attempts[] = ['label' => 'A. Persis seperti plugin', 'result' => feedDiagFetch($url, $asLocal, $feedHost)];
            if ($asLocal) {
                $attempts[] = ['label' => 'B. Tanpa CURLOPT_RESOLVE (lewat DNS normal)', 'result' => feedDiagFetch($url, false, $feedHost)];
            }

            echo json_encode(['status' => 'done', 'feedId' => $feedId, 'url' => $url, 'attempts' => $attempts]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenal']);
        exit;
    } catch (Throwable $e) {
        echo json_encode(['status' => 'error', 'message' => get_class($e) . ': ' . $e->getMessage()]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="robots" content="noindex,nofollow">
    <title>Diagnosis External Feed -- Alat Sekali Pakai</title>
    <style>
        body { font-family: -apple-system, sans-serif; max-width: 1000px; margin: 30px auto; padding: 0 20px; background: #0f1117; color: #e6e6e6; }
        h1 { font-size: 20px; }
        h2 { font-size: 16px; margin-top: 28px; border-bottom: 1px solid #2a2d36; padding-bottom: 6px; }
        .warn { background: #3a2a12; border: 1px solid #ffa502; color: #ffd580; padding: 12px; border-radius: 6px; margin-bottom: 20px; }
        button { background: #2f6feb; color: #fff; border: none; padding: 10px 18px; border-radius: 6px; cursor: pointer; font-size: 14px; margin-right: 8px; }
        button:disabled { background: #444; cursor: not-allowed; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 13px; }
        th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #2a2d36; vertical-align: top; }
        th { color: #9aa4b2; width: 220px; }
        .ok { color: #2ed573; } .bad { color: #ff6b81; } .mid { color: #ffa502; }
        .card { background: #12141c; border-radius: 6px; padding: 10px 14px; margin-top: 12px; }
        code { color: #9ecbff; word-break: break-all; }
        #progressWrap { background: #1e212b; border-radius: 6px; height: 20px; margin-top: 12px; overflow: hidden; display: none; }
        #progressBar { background: #2f6feb; height: 100%; width: 0%; text-align: center; color: #fff; font-size: 12px; line-height: 20px; transition: width 0.2s; }
    </style>
</head>
<body>
    <h1>Diagnosis External Feed</h1>
    <div class="warn">Alat sekali pakai dan hanya membaca: tidak mengubah data atau cache produksi. HAPUS dari server setelah selesai.</div>

    <button id="btnList" onclick="doList()">1. Muat daftar feed</button>
    <button id="btnTest" onclick="doTestAll()" disabled>2. Uji semua feed</button>

    <div id="env"></div>
    <div id="progressWrap"><div id="progressBar">0%</div></div>
    <div id="journals"></div>

    <script>
        let allFeedIds = [];
        let idx = 0;
        const BLOCK_LABEL = {0: 'tidak', 1: 'homepage', 2: 'semua halaman'};

        function el(tag, attrs, text) {
            const e = document.createElement(tag);
            if (attrs) Object.entries(attrs).forEach(([k, v]) => e.setAttribute(k, v));
            if (text !== undefined && text !== null) e.textContent = String(text);
            return e;
        }
        function row(table, label, value, cls) {
            const tr = el('tr'); tr.appendChild(el('th', null, label));
            const td = el('td', cls ? {class: cls} : null, value); tr.appendChild(td); table.appendChild(tr);
        }

        function doList() {
            document.getElementById('btnList').disabled = true;
            document.getElementById('env').textContent = 'Memuat...';
            fetch('?action=list').then(r => r.json()).then(data => {
                document.getElementById('btnList').disabled = false;
                if (data.status !== 'done') { document.getElementById('env').textContent = 'Gagal: ' + (data.message || 'unknown'); return; }

                const envBox = document.getElementById('env'); envBox.textContent = '';
                const t = el('table'); const e = data.env;
                row(t, 'PHP / cURL / SimplePie', `${e.php} / ${e.curl || 'TIDAK ADA'} / ${e.simplepie || 'TIDAK ADA'}`, (e.curl && e.simplepie) ? 'ok' : 'bad');
                row(t, 'HTTP_HOST', e.httpHost);
                row(t, 'SERVER_ADDR (dipakai CURLOPT_RESOLVE)', e.serverAddr || '(kosong -> 127.0.0.1)');
                row(t, 'Folder cache SimplePie', `${e.cacheDir} ${e.cacheWritable ? '(writable)' : '(TIDAK writable)'}`, e.cacheWritable ? 'ok' : 'bad');
                row(t, 'max_execution_time', e.maxExecutionTime + ' dtk');
                envBox.appendChild(t);

                const box = document.getElementById('journals'); box.textContent = '';
                allFeedIds = [];
                if (!data.journals.length) { box.appendChild(el('p', {class: 'mid'}, 'Tidak ada jurnal yang punya feed.')); }
                data.journals.forEach(j => {
                    box.appendChild(el('h2', null, `Jurnal ${j.path} (id ${j.id})`));
                    const jt = el('table');
                    row(jt, 'Plugin External Feed aktif', j.pluginEnabled ? 'ya' : 'TIDAK', j.pluginEnabled ? 'ok' : 'bad');
                    row(jt, 'Blok sidebar aktif / posisi', `${j.blockEnabled ? 'ya' : 'tidak'} / ${j.blockContext === null ? '(belum diatur)' : j.blockContext}`, j.blockEnabled ? 'ok' : 'mid');
                    box.appendChild(jt);
                    j.feeds.forEach(f => {
                        allFeedIds.push(f.id);
                        const card = el('div', {class: 'card', id: 'feed-' + f.id});
                        card.appendChild(el('strong', null, `Feed #${f.id} — ${f.title}`));
                        const ft = el('table');
                        row(ft, 'URL', f.url);
                        row(ft, 'Tampil di homepage', f.displayHomepage ? 'ya' : 'TIDAK', f.displayHomepage ? 'ok' : 'mid');
                        row(ft, 'Tampil di blok', BLOCK_LABEL[f.displayBlock] ?? f.displayBlock);
                        row(ft, 'Batas item', f.limitItems ? f.recentItems : 'tanpa batas');
                        row(ft, 'Dianggap host sendiri oleh plugin',
                            f.pluginTreatsAsLocal ? (f.exactSameHost ? 'ya (host sama)' : 'YA, padahal host BERBEDA (pencocokan substring)') : 'tidak',
                            f.pluginTreatsAsLocal && !f.exactSameHost ? 'bad' : null);
                        row(ft, 'Cache SimplePie produksi', f.simplepieCacheAgeMinutes === null ? 'tidak ada' : `ada, umur ${f.simplepieCacheAgeMinutes} menit`);
                        card.appendChild(ft);
                        card.appendChild(el('div', {class: 'result'}, ''));
                        box.appendChild(card);
                    });
                });
                document.getElementById('btnTest').disabled = allFeedIds.length === 0;
            }).catch(err => { document.getElementById('btnList').disabled = false; document.getElementById('env').textContent = 'Gagal: ' + err.message; });
        }

        function doTestAll() {
            document.getElementById('btnTest').disabled = true;
            document.getElementById('btnList').disabled = true;
            document.getElementById('progressWrap').style.display = 'block';
            idx = 0; testNext();
        }

        function testNext() {
            const bar = document.getElementById('progressBar');
            if (idx >= allFeedIds.length) {
                bar.style.width = '100%'; bar.textContent = 'Selesai';
                document.getElementById('btnTest').disabled = false;
                document.getElementById('btnList').disabled = false;
                return;
            }
            const feedId = allFeedIds[idx];
            const target = document.querySelector('#feed-' + feedId + ' .result');
            target.textContent = 'Menguji...';
            fetch('?action=test&feedId=' + feedId).then(r => r.json()).then(data => {
                target.textContent = '';
                if (data.status !== 'done') { target.appendChild(el('p', {class: 'bad'}, 'Gagal: ' + (data.message || 'unknown'))); }
                else data.attempts.forEach(a => {
                    const r = a.result;
                    target.appendChild(el('p', null, a.label));
                    const t = el('table');
                    if (r.pinnedTo) row(t, 'Dipaksa ke IP', r.pinnedTo + ' (User-Agent: ' + r.userAgent + ')', 'mid');
                    row(t, 'HTTP', r.httpCode === null ? '-' : r.httpCode, (r.httpCode >= 200 && r.httpCode < 300) ? 'ok' : 'bad');
                    row(t, 'Content-Type', r.contentType || '-');
                    row(t, 'IP tujuan / waktu', `${r.primaryIp || '-'} / ${r.seconds ?? '-'} dtk`, (r.seconds !== null && r.seconds > 8) ? 'mid' : null);
                    if (r.finalUrl) row(t, 'URL akhir (redirect)', r.finalUrl, 'mid');
                    if (r.curlError) row(t, 'Error cURL', r.curlError, 'bad');
                    if (r.looksLikeFeed !== null) row(t, 'Isi', r.looksLikeFeed ? `XML feed (${r.bytes} byte)` : `BUKAN feed (${r.bytes} byte)`, r.looksLikeFeed ? 'ok' : 'bad');
                    if (r.bodyStart) row(t, 'Awal isi', r.bodyStart, 'bad');
                    row(t, 'SimplePie', `${r.simplepieOk ? 'OK' : 'GAGAL'} — ${r.simplepieItems ?? 0} item`, (r.simplepieOk && r.simplepieItems > 0) ? 'ok' : 'bad');
                    if (r.simplepieError) row(t, 'Error SimplePie', r.simplepieError, 'bad');
                    if (r.firstItemTitle) row(t, 'Item pertama', r.firstItemTitle, 'ok');
                    target.appendChild(t);
                });
            }).catch(err => { target.textContent = 'Gagal: ' + err.message; })
            .finally(() => {
                idx++;
                const pct = Math.round(idx / allFeedIds.length * 100);
                bar.style.width = pct + '%'; bar.textContent = pct + '%';
                setTimeout(testNext, 200);
            });
        }
    </script>
</body>
</html>
