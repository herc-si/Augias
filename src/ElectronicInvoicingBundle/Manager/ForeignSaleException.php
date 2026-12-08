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

namespace Augias\ElectronicInvoicingBundle\Manager;

use RuntimeException;

/**
 * A sale abroad that cannot be reported as it stands. The message is a
 * translation key that says what to fill in.
 */
final class ForeignSaleException extends RuntimeException
{
}
