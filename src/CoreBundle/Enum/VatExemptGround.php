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

namespace Augias\CoreBundle\Enum;

/**
 * Why a company charges no VAT. Each ground has its own wording on the
 * invoice, its own code on the electronic one, and its own duties.
 */
enum VatExemptGround: string
{
    /** Under the turnover thresholds: franchise en base, CGI art. 293 B. */
    case Franchise = 'franchise';

    /**
     * Care given by a health professional, exempt whatever the turnover (CGI
     * art. 261, 4-1°). The electronic invoicing reform leaves out what articles
     * 261 to 261 E exempt: such care is not e-reported.
     */
    case Care = 'care';

    /** What the document must print, the article being mandatory. */
    public function mention(): string
    {
        return match ($this) {
            self::Franchise => 'TVA non applicable, article 293 B du CGI',
            self::Care => 'Exonération de TVA, article 261, 4-1° du CGI',
        };
    }

    /** The code of the exemption on an electronic invoice (VATEX list). */
    public function vatexCode(): string
    {
        return match ($this) {
            self::Franchise => 'VATEX-FR-FRANCHISE',
            self::Care => 'VATEX-FR-CGI261-4',
        };
    }
}
