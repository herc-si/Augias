<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\CoreBundle\Response;

use Generator;
use Override;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * Back to a document whose state no longer allows what was asked: a button
 * clicked twice, or left on a page opened before the document moved on. Its
 * page shows where it stands now; that is an answer, not a failure.
 *
 * @see \Augias\CoreBundle\Tests\Functional\StaleTransitionTest
 */
final class ActionUnavailableResponse extends RedirectResponse implements FlashResponse
{
    #[Override]
    public function getFlash(): Generator
    {
        yield self::FLASH_WARNING => 'flash.action_unavailable';
    }
}
