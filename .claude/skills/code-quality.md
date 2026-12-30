# Code Quality & Standards

## Required File Header

Augias forks SolidInvoice, so the tree carries two copyrights. **Which one a file
gets depends on which bundle it is in, not on who typed it.**

Bundles written for Augias — `AccountingBundle`, `BillBundle`, `CatalogBundle`,
`ElectronicInvoicingBundle`, `SupplierBundle`:

```php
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
```

Everywhere else — bundles inherited from upstream, including new files added to
them, and `migrations/`:

```php
/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
```

An inherited file that HERC SI changes keeps its author's notice and adds
HERC SI below it (Rémi, 11/12/2026). **When you change such a PHP or Twig file,
add the HERC SI line by hand**, once:

```php
/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */
```

From then on `ecs-shared.php` keeps that header and `ecs.php` leaves it alone
(`ecs-shared-files.php` finds those files by their header). Never remove
Pierre du Plessis's line: the MIT licence asks that it stay.

Otherwise do not hand-edit headers — they are stamped automatically. A new
file simply needs `declare(strict_types=1);`, and the fix command adds the
right one.

## ECS (Easy Coding Standard)

Configs: `ecs.php` (everything), `ecs-herc.php` (headers for the bundles
above) and `ecs-shared.php` (two-name headers of inherited files HERC SI
changed). Three are needed because `HeaderCommentFixer` takes a single header
string. **Always run all three, and never with a path argument** (a path
replaces the config's own list: `-c ecs-herc.php src/ClientBundle` stamps HERC
SI over every upstream file of the bundle) — the composer scripts do:

```bash
composer cs        # Check
composer cs-fix    # Fix
```

Standards: PSR-12, Symfony, PHPUnit, clean code principles

Running `bin/ecs check --fix` alone still works, but skips the header check on
those five bundles and on the two-name files.

## PHPStan (Static Analysis)

Config: `phpstan.neon`
Level: 6
Baseline: `phpstan-baseline.neon`

```bash
bin/phpstan analyse              # With baseline
bin/phpstan analyse --no-baseline # Without baseline
```

## Rector (Refactoring)

Config: `rector.php`

Rules: PHP upgrades, Symfony best practices, Doctrine improvements, PHPUnit modernization

```bash
bin/rector process --dry-run  # Preview
bin/rector process            # Apply
```

## Pre-commit Checklist

1. `composer cs-fix`
2. `bin/phpstan analyse`
3. `bin/phpunit`
4. File header present
5. `declare(strict_types=1);`

## PHP Standards

- Always use strict types
- Always specify parameter and return types
- Prefer `final` classes
- Always specify visibility
- **Use PHP 8.1+ backed enums for fixed sets of values (status, type, etc.), NEVER class constants**
- Use class constants for configuration values, not for enum-like values

## CI/CD Checks

Every PR triggers:
- Unit tests (PHP 8.4/8.5)
- Database tests (`db-tests.yml`: MySQL, MariaDB, PostgreSQL)
- ECS + Super-Linter
- PHPStan
- Security checks (Composer, CodeQL)
