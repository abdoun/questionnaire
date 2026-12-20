<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Best-effort removal of account identifiers from data that lives outside the
 * database: PHP session files and application log files.
 */
class PersonalDataCleanup
{
    private string $sessionSavePath;

    public function __construct(
        #[Autowire('%kernel.logs_dir%')]
        private string $logDir,
        ?string $sessionSavePath = null,
    ) {
        $path = $sessionSavePath ?? session_save_path();
        if ($path === '') {
            // PHP falls back to the system temp directory when no save path is
            // configured.
            $path = sys_get_temp_dir();
        }
        $this->sessionSavePath = $this->normalizeSessionPath($path);
    }

    /**
     * Delete PHP session files that contain the account's username or email.
     *
     * @return int number of deleted session files
     */
    public function deleteSessions(string $username, ?string $email = null): int
    {
        if ($username === '' || !is_dir($this->sessionSavePath)) {
            return 0;
        }

        $needles = [$this->serializedSessionValue('username', $username)];
        if ($email !== null && $email !== '') {
            $needles[] = $email;
        }

        // The caller handles its own session (e.g. by invalidating it), so do
        // not pull the file out from under the active request.
        $currentSessionFile = session_id() !== ''
            ? $this->sessionSavePath.'/sess_'.session_id()
            : null;

        $deleted = 0;
        foreach (glob($this->sessionSavePath.'/sess_*') ?: [] as $file) {
            if (!is_file($file) || ($currentSessionFile !== null && $file === $currentSessionFile)) {
                continue;
            }
            $contents = @file_get_contents($file);
            if ($contents === false) {
                continue;
            }
            foreach ($needles as $needle) {
                if (str_contains($contents, $needle)) {
                    if (@unlink($file)) {
                        $deleted++;
                    }
                    break;
                }
            }
        }

        return $deleted;
    }

    /**
     * Replace account identifiers in current and rotated (uncompressed) logs.
     *
     * @param string[] $needles
     *
     * @return int number of modified log files
     */
    public function scrubLogs(array $needles): int
    {
        $needles = array_values(array_unique(array_filter(
            array_map(static fn ($needle): string => trim((string) $needle), $needles),
            static fn (string $needle): bool => $needle !== ''
        )));

        if ($needles === [] || !is_dir($this->logDir)) {
            return 0;
        }

        $pattern = $this->needlePattern($needles);
        $modified = 0;

        foreach (glob($this->logDir.'/*.log*') ?: [] as $file) {
            if (!is_file($file) || str_ends_with($file, '.gz') || !is_writable($file)) {
                continue;
            }
            $contents = @file_get_contents($file);
            if ($contents === false) {
                continue;
            }
            $scrubbed = preg_replace($pattern, '[deleted]', $contents);
            if ($scrubbed === null || $scrubbed === $contents) {
                continue;
            }
            if (@file_put_contents($file, $scrubbed, LOCK_EX) !== false) {
                $modified++;
            }
        }

        return $modified;
    }

    /**
     * Match a value only when it is not part of a longer identifier, so that
     * e.g. the username "abd" does not match "abdullah".
     *
     * @param string[] $needles
     */
    private function needlePattern(array $needles): string
    {
        $variants = [];
        foreach ($needles as $needle) {
            $variants[] = preg_quote($needle, '/');
            $encoded = rawurlencode($needle);
            if ($encoded !== $needle) {
                $variants[] = preg_quote($encoded, '/');
            }
        }

        return '/(?<![\w.@-])(?:'.implode('|', array_unique($variants)).')(?![\w.@-])/u';
    }

    private function serializedSessionValue(string $key, string $value): string
    {
        return 's:'.strlen($key).':"'.$key.'";s:'.strlen($value).':"'.$value.'";';
    }

    private function normalizeSessionPath(string $path): string
    {
        // PHP allows a session path with a directory depth prefix, e.g. "2;/var/lib/php/sessions".
        if (str_contains($path, ';')) {
            $path = substr($path, strrpos($path, ';') + 1);
        }

        return rtrim($path, '/');
    }
}
