<?php declare(strict_types=1);

use Whoops\Handler\PrettyPageHandler;
use Whoops\Run;
use Xmf\Module\Helper\Permission;

function xwhoops_user_can_use(): bool
{
    return class_exists(Permission::class)
        && (new Permission('xwhoops'))->checkPermission('use_xwhoops', 0, false);
}

function xwhoops_load_library(): bool
{
    if (class_exists(PrettyPageHandler::class) && class_exists(Run::class)) {
        return true;
    }

    $autoloader = __DIR__ . '/../vendor/autoload.php';
    if (! is_file($autoloader) || ! is_readable($autoloader)) {
        return false;
    }

    require_once $autoloader;

    return class_exists(PrettyPageHandler::class) && class_exists(Run::class);
}
