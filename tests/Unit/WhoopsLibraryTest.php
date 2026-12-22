<?php declare(strict_types=1);

namespace XoopsModules\Xwhoops\Tests\Unit;

use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Whoops\Run;

final class WhoopsLibraryTest extends TestCase
{
    #[RunInSeparateProcess]
    public function testExistingComposerLoaderTakesPrecedenceOverModuleVendor(): void
    {
        $fixture = sys_get_temp_dir() . '/xwhoops-loader-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($fixture . '/include', 0700, true));
        self::assertTrue(mkdir($fixture . '/vendor', 0700));
        $helper = $fixture . '/include/whoops.php';
        $moduleAutoloader = $fixture . '/vendor/autoload.php';
        self::assertTrue(copy(dirname(__DIR__, 2) . '/include/whoops.php', $helper));
        file_put_contents($moduleAutoloader, '<?php throw new \LogicException("Module vendor must not load");');

        try {
            require $helper;
            self::assertTrue(\xwhoops_load_library());
            self::assertTrue(\xwhoops_load_library());
            $source = (new \ReflectionClass(Run::class))->getFileName();
            self::assertIsString($source);
            self::assertStringContainsString('/vendor/filp/whoops/', str_replace('\\', '/', $source));
        } finally {
            unlink($moduleAutoloader);
            unlink($helper);
            rmdir($fixture . '/vendor');
            rmdir($fixture . '/include');
            rmdir($fixture);
        }
    }
}
