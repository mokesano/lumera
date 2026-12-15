<?php
declare(strict_types=1);

/**
 * @file lib/wizdam/lib/nlp/WizdamChatLog.inc.php
 *
 * Copyright (c) 2017-2026 Code Lumera
 * Distributed under the GNU GPL v3.
 *
 * @class WizdamChatLog
 * @brief Log percakapan chatbox dan pembatas jumlah request.
 *
 * Log: satu baris JSON per pertanyaan di {files_dir}/chatbot/chat-YYYY-MM.jsonl
 * (di luar folder publik). Field: time, session (ID sesi yang di-hash), user_id,
 * username, locale, page (path URL tanpa query string), query, source
 * (kb|help|clarify|fallback|limit), match, score, answered, followup.
 * Tamu tidak dicatat IP-nya; pengguna login dicatat dengan ID akun.
 *
 * Pembatas: maksimal RATE_LIMIT request per RATE_WINDOW detik per sesi dan
 * per alamat IP (IP hanya disimpan sebagai hash, di folder cache, sementara).
 */

class WizdamChatLog {

    /** Panjang maksimum pertanyaan (karakter). */
    public const MAX_QUERY_LENGTH = 300;

    /** Jumlah request maksimum per jendela waktu. */
    public const RATE_LIMIT = 15;

    /** Panjang jendela waktu pembatas (detik). */
    public const RATE_WINDOW = 60;

    /**
     * Catat satu pertanyaan beserta hasilnya. Gagal menulis tidak mengganggu chat.
     * @param array $record
     * @return void
     */
    public static function record(array $record): void {
        $dir = self::_logDir();
        if ($dir === null) return;

        $line = json_encode($record + ['time' => date('c')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($line === false) return;
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'chat-' . date('Y-m') . '.jsonl', $line . "\n", FILE_APPEND | LOCK_EX);
    }

    /**
     * ID sesi yang disamarkan (12 karakter), untuk mengelompokkan percakapan
     * satu pengunjung tanpa menyimpan ID sesi aslinya.
     * @return string
     */
    public static function sessionKey(): string {
        $sid = session_id();
        if ($sid === '' || $sid === false) return '';
        $salt = class_exists('Config') ? (string) Config::getVar('security', 'salt') : '';
        return substr(hash('sha256', $salt . '|' . $sid), 0, 12);
    }

    /**
     * Apakah request ini masih di bawah batas? Dihitung per sesi dan per IP.
     * @param string $ip
     * @return bool
     */
    public static function allowRequest(string $ip): bool {
        $keys = array_filter([self::sessionKey(), $ip !== '' ? 'ip' . substr(hash('sha256', $ip), 0, 16) : '']);
        $allowed = true;
        foreach ($keys as $key) {
            if (!self::_hit($key)) $allowed = false;
        }
        return $allowed;
    }

    /**
     * Catat satu hit untuk kunci; false bila batas terlampaui.
     * @param string $key
     * @return bool
     */
    private static function _hit(string $key): bool {
        $dir = self::_rateDir();
        if ($dir === null) return true; // tanpa penyimpanan: jangan blokir pengguna

        $file = $dir . DIRECTORY_SEPARATOR . preg_replace('/[^a-z0-9]/i', '', $key) . '.json';
        $fp = @fopen($file, 'c+');
        if ($fp === false) return true;

        $allowed = true;
        if (flock($fp, LOCK_EX)) {
            $now = time();
            $hits = json_decode((string) stream_get_contents($fp), true);
            $hits = array_values(array_filter(is_array($hits) ? $hits : [], static fn($t) => is_int($t) && $t > $now - self::RATE_WINDOW));
            if (count($hits) >= self::RATE_LIMIT) {
                $allowed = false;
            } else {
                $hits[] = $now;
            }
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($hits));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);

        // Bersihkan file pembatas lama sesekali (~1% request).
        if (mt_rand(1, 100) === 1) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.json') ?: [] as $old) {
                if (@filemtime($old) < time() - 3600) @unlink($old);
            }
        }
        return $allowed;
    }

    /**
     * Folder log di dalam files_dir Lumera.
     * @return string|null
     */
    private static function _logDir(): ?string {
        $base = class_exists('Config') ? (string) Config::getVar('files', 'files_dir') : '';
        if ($base === '') return null;
        if (!preg_match('#^([a-zA-Z]:)?[/\\\\]#', $base) && class_exists('Core')) {
            $base = Core::getBaseDir() . DIRECTORY_SEPARATOR . $base;
        }
        $dir = self::_ensureDir($base . DIRECTORY_SEPARATOR . 'chatbot');
        // Jaga-jaga jika files_dir berada di dalam folder publik.
        if ($dir !== null && !is_file($dir . DIRECTORY_SEPARATOR . '.htaccess')) {
            @file_put_contents($dir . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\nDeny from all\n");
            @file_put_contents($dir . DIRECTORY_SEPARATOR . 'index.html', '');
        }
        return $dir;
    }

    /**
     * Folder data pembatas di dalam folder cache Lumera.
     * @return string|null
     */
    private static function _rateDir(): ?string {
        $base = (class_exists('CacheManager') && method_exists('CacheManager', 'getFileCachePath'))
            ? CacheManager::getFileCachePath() : sys_get_temp_dir();
        return self::_ensureDir($base . DIRECTORY_SEPARATOR . 'wizdam_chat_ratelimit');
    }

    /**
     * @param string $dir
     * @return string|null
     */
    private static function _ensureDir(string $dir): ?string {
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            return null;
        }
        return is_writable($dir) ? $dir : null;
    }
    
}
?>