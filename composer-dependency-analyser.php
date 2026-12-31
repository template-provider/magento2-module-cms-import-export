<?php

declare(strict_types = 1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;

return (new Configuration())
    // the module's root is its autoload path, and vendor/ is in there as well
    ->disableComposerAutoloadPathScan()
    ->addPathToScan(__DIR__ . '/Console', isDev: false)
    ->addPathToScan(__DIR__ . '/Model', isDev: false)
    ->addPathToScan(__DIR__ . '/Test', isDev: true)
    // Magento generates these
    ->ignoreUnknownClassesRegex('/^Magento\\\Cms\\\.+Factory$/');
