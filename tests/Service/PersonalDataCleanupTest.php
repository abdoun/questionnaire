<?php

namespace App\Tests\Service;

use App\Service\PersonalDataCleanup;
use PHPUnit\Framework\TestCase;

class PersonalDataCleanupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/questionnaire-cleanup-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/logs', 0777, true);
        mkdir($this->root.'/sessions', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root.'/{logs,sessions}/*', GLOB_BRACE) ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->root.'/logs');
        @rmdir($this->root.'/sessions');
        @rmdir($this->root);
    }

    public function testDeleteSessionsRemovesOnlyMatchingSessionFiles(): void
    {
        $username = 'delete-me';
        $matching = $this->root.'/sessions/sess_matching';
        $other = $this->root.'/sessions/sess_other';

        file_put_contents($matching, '_sf2_attributes|a:1:{s:8:"username";s:'.strlen($username).':"'.$username.'";}');
        file_put_contents($other, '_sf2_attributes|a:1:{s:8:"username";s:7:"keep-me";}');

        $cleanup = new PersonalDataCleanup($this->root.'/logs', $this->root.'/sessions');

        self::assertSame(1, $cleanup->deleteSessions($username));
        self::assertFileDoesNotExist($matching);
        self::assertFileExists($other);
    }

    public function testScrubLogsReplacesOnlyCompleteIdentifiers(): void
    {
        $username = 'delete-me';
        $email = 'delete-me@example.com';
        $log = $this->root.'/logs/app.log';

        file_put_contents($log, implode("\n", [
            'login user='.$username,
            'login user='.$username.'-extra',
            'mail '.$email,
            'encoded '.rawurlencode($email),
        ]));

        $cleanup = new PersonalDataCleanup($this->root.'/logs', $this->root.'/sessions');

        self::assertSame(1, $cleanup->scrubLogs([$username, $email]));

        $contents = (string) file_get_contents($log);
        self::assertStringContainsString('login user=[deleted]', $contents);
        self::assertStringContainsString('login user='.$username.'-extra', $contents);
        self::assertStringNotContainsString($email, $contents);
        self::assertStringNotContainsString(rawurlencode($email), $contents);
    }

    public function testScrubLogsIgnoresCompressedLogs(): void
    {
        $log = $this->root.'/logs/app.log.gz';
        file_put_contents($log, 'user=delete-me');

        $cleanup = new PersonalDataCleanup($this->root.'/logs', $this->root.'/sessions');
        $cleanup->scrubLogs(['delete-me']);

        self::assertSame('user=delete-me', file_get_contents($log));
    }
}
