<?php declare(strict_types=1);

namespace XoopsModules\Xwhoops\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WhoopsLibraryTest extends TestCase
{
    #[DataProvider('installations')]
    public function testLibrarySelection(
        bool $central,
        bool $centralHandler,
        bool $bundled,
        ?string $source,
        bool $moduleLoaded,
    ): void {
        $fixture = sys_get_temp_dir() . '/xwhoops-loader-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($fixture . '/include', 0700, true));
        self::assertTrue(mkdir($fixture . '/vendor', 0700));
        $helper = $fixture . '/include/whoops.php';
        $moduleAutoloader = $fixture . '/vendor/autoload.php';
        self::assertTrue(copy(dirname(__DIR__, 2) . '/include/whoops.php', $helper));

        $files = [$helper];

        try {
            if ($central) {
                $files[] = $fixture . '/central-run.php';
                file_put_contents($fixture . '/central-run.php', '<?php namespace Whoops; class Run {}');
            }
            if ($centralHandler) {
                $files[] = $fixture . '/central-handler.php';
                file_put_contents($fixture . '/central-handler.php', '<?php namespace Whoops\Handler; class PrettyPageHandler {}');
            }
            if ($bundled) {
                $files[] = $moduleAutoloader;
                file_put_contents($moduleAutoloader, <<<'PHP'
                    <?php
                    namespace Whoops {
                        if (!class_exists(Run::class, false)) {
                            class Run {}
                        }
                    }
                    namespace Whoops\Handler {
                        if (!class_exists(PrettyPageHandler::class, false)) {
                            class PrettyPageHandler {}
                        }
                    }
                    PHP);
            }

            // A standalone PHP process never runs the PHPUnit Composer bootstrap.
            $code = <<<'PHP'
                $root = $argv[1];
                $classes = [
                    Whoops\Run::class => $root . '/central-run.php',
                    Whoops\Handler\PrettyPageHandler::class => $root . '/central-handler.php',
                ];
                spl_autoload_register(static function (string $class) use ($classes): void {
                    if (isset($classes[$class]) && is_file($classes[$class])) {
                        require $classes[$class];
                    }
                });
                require $root . '/include/whoops.php';
                $loaded = xwhoops_load_library();
                echo json_encode([
                    $loaded,
                    xwhoops_load_library(),
                    class_exists(Whoops\Run::class, false)
                        ? (new ReflectionClass(Whoops\Run::class))->getFileName() : null,
                    in_array(realpath($root . '/vendor/autoload.php'), get_included_files(), true),
                    class_exists(Whoops\Handler\PrettyPageHandler::class, false),
                ], JSON_THROW_ON_ERROR);
                PHP;
            $process = proc_open(
                [PHP_BINARY, '-d', 'auto_prepend_file=', '-r', $code, $fixture],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
            );
            self::assertIsResource($process);
            $output = stream_get_contents($pipes[1]);
            fclose($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            self::assertSame(0, proc_close($process), (string) $errors);
            self::assertIsString($output);
            $loaded = $source !== null;
            self::assertSame(
                [$loaded, $loaded, $source === null ? null : realpath($fixture . '/' . $source), $moduleLoaded, $loaded],
                json_decode($output, true, flags: JSON_THROW_ON_ERROR),
            );
        } finally {
            foreach ($files as $file) {
                unlink($file);
            }
            rmdir($fixture . '/vendor');
            rmdir($fixture . '/include');
            rmdir($fixture);
        }
    }

    /** @return iterable<string, array{bool, bool, bool, ?string, bool}> */
    public static function installations(): iterable
    {
        yield 'central only' => [true, true, false, 'central-run.php', false];
        yield 'bundled only' => [false, false, true, 'vendor/autoload.php', true];
        yield 'both' => [true, true, true, 'central-run.php', false];
        yield 'neither' => [false, false, false, null, false];
        yield 'central missing handler' => [true, false, true, 'vendor/autoload.php', true];
    }
}
