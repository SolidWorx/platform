<?php

declare(strict_types=1);

/*
 * This file is part of SolidWorx Platform project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

use Rector\Arguments\Rector\ClassMethod\ArgumentAdderRector;
use Rector\CodeQuality\Rector\Catch_\ThrowWithPreviousExceptionRector;
use Rector\Configuration\RectorConfigBuilder;
use Rector\Renaming\Rector\Name\RenameClassRector;
use Rector\Symfony\Configs\Rector\Closure\ServiceSettersToSettersAutodiscoveryRector;

/** @var RectorConfigBuilder $config */
$config = require __DIR__ . '/src/Tools/config/rector/default.php';

return $config
    ->withPaths([
        __DIR__ . '/src',
    ])
    ->withRootFiles()
    ->withSkip([
        // False positive: it drops #[SensitiveParameter] from the user checker's $token, which we keep.
        ArgumentAdderRector::class => [__DIR__ . '/src/Bundle/Platform/Security/EmailVerification/VerifiedUserChecker.php'],

        // instantiateBundle() must return the HttpKernel BundleInterface the parent declares; the
        // DependencyInjection one it renames to is wider and fails on Symfony 8.2.
        RenameClassRector::class => [__DIR__ . '/src/Bundle/Platform/Kernel.php'],

        // The HTTP client's exceptions hold the request in their stack trace, with the claim secret and
        // license keys that LicensingClient marks as sensitive to keep them out of logs.
        ThrowWithPreviousExceptionRector::class => [__DIR__ . '/src/Bundle/Licensing/Client/LicensingClient.php'],

        /**
         * In `Resources/config/services.php` this rule replaces explicit registrations for classes
         * outside the bundle's own autoloaded namespace (e.g. `EmailChecker\Adapter\BuiltInAdapter`,
         * `Symfony\Component\Process\ExecutableFinder`) with a directory-based `$services->load()`
         * pointed at the third-party vendor package's source tree — deleting the registrations
         * those services actually need and adding a load() call against a path that was never meant
         * to be autodiscovered. Confirmed by running the rule for real: it broke the container.
         */
        ServiceSettersToSettersAutodiscoveryRector::class,
    ]);
