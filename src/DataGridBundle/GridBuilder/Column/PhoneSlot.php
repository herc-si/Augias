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

namespace Augias\DataGridBundle\GridBuilder\Column;

/**
 * Where a column goes when the list is drawn on a phone, one card a row
 * rather than a table too wide for the screen.
 */
enum PhoneSlot: string
{
    /** Who or what the row is about: first line, in bold. */
    case Title = 'title';

    /** Its amount: first line, on the right. */
    case Amount = 'amount';

    /** A number, a date: second line, one after the other. */
    case Detail = 'detail';

    /** Its badge: second line, on the right. */
    case Status = 'status';

    /** What calls for attention, such as what is left to pay: a line of its own. */
    case Note = 'note';
}
