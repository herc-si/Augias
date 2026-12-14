<?php

declare(strict_types=1);

/*
 * This file is part of Augias project.
 *
 * (c) Pierre du Plessis <open-source@solidworx.co>
 * (c) HERC SI <opensource@herc-si.fr>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Augias\McpBundle\Enum;

/**
 * What happened, in the assistant's journal.
 */
enum AssistantEventKind: string
{
    /** A question asked, typed or spoken: what the monthly quota counts. */
    case Question = 'question';

    /** A tool that reads, run as the model asked. */
    case Tool = 'tool';

    /** A change the model proposed, shown to the person. */
    case Proposed = 'proposed';

    /** A proposed change the person confirmed, and so made (or refused by the tool). */
    case Confirmed = 'confirmed';

    /** A proposed change the person cancelled. */
    case Cancelled = 'cancelled';

    /** The owner turned the assistant on or off. */
    case Activated = 'activated';

    case Deactivated = 'deactivated';

    /**
     * One call to the model: a turn of a conversation, or a document read
     * (`tool` = `read:<what>`). Carries the model and its tokens, what the
     * service bills (14/12/2026, for the console's cost page).
     */
    case Completion = 'completion';

    /** A question spoken, turned into text: carries the seconds of audio when the service gives them. */
    case Transcription = 'transcription';
}
