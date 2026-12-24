<?php
use PHPUnit\Framework\TestCase;

final class GettextTest extends TestCase {
    public function test_readers_load_translations_and_reject_invalid_data(): void {
        $path = __DIR__ . '/../locale/fr_FR/LC_MESSAGES/messages.mo';
        $reader = new gettext_reader(new FileReader($path));
        $this->assertSame(0, $reader->error);
        $this->assertNotEmpty($reader->translate(''));

        $cached = new CachedFileReader($path);
        $this->assertSame(filesize($path), $cached->length());

        $invalid = new gettext_reader(new StringReader('invalid'));
        $this->assertSame(1, $invalid->error);
    }

    public function test_gettext_loads_without_deprecations(): void {
        $script = <<<'PHP'
            set_error_handler(static function (int $severity, string $message): void {
                throw new ErrorException($message, 0, $severity);
            }, E_DEPRECATED);
            require $argv[1] . '/lib/gettext/gettext.inc.php';
            PHP;
        $process = proc_open(
            [PHP_BINARY, '-r', $script, dirname(__DIR__)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);

        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $this->assertSame(0, proc_close($process), $output . $errors);
    }
}
