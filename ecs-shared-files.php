<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

/*
 * The inherited files HERC SI has changed: outside the bundles of ecs-herc.php,
 * a PHP file whose header names HERC SI next to Pierre du Plessis.
 *
 * A file inherited from SolidInvoice keeps its author's notice (the MIT licence
 * asks it), and one HERC SI changes adds its own below it (Rémi, 11/12/2026).
 * The second line is written by hand the first time the file is changed;
 * from then on ecs-shared.php keeps that two-name header, and ecs.php skips
 * the file. Read by both configs, so the two lists cannot drift apart.
 *
 * @return list<string>
 */

$hercBundles = ['AccountingBundle', 'BillBundle', 'CatalogBundle', 'ElectronicInvoicingBundle', 'SupplierBundle'];
$files = [];

foreach (['config', 'src', 'tests', 'migrations'] as $directory) {
    if (! is_dir(__DIR__ . '/' . $directory)) {
        continue;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/' . $directory, FilesystemIterator::SKIP_DOTS));

    foreach ($iterator as $file) {
        if (! $file instanceof SplFileInfo || $file->getExtension() !== 'php') {
            continue;
        }

        $path = $file->getPathname();

        foreach ($hercBundles as $bundle) {
            if (str_starts_with($path, __DIR__ . '/src/' . $bundle . '/')) {
                continue 2;
            }
        }

        $head = (string) file_get_contents($path, false, null, 0, 600);

        if (str_contains($head, '(c) HERC SI <opensource@herc-si.fr>') && str_contains($head, '(c) Pierre du Plessis')) {
            $files[] = $path;
        }
    }
}

sort($files);

return $files;
