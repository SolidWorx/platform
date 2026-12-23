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
use Rector\Configuration\RectorConfigBuilder;
use Rector\Renaming\Rector\Name\RenameClassRector;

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
    ]);
