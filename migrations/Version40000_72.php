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

namespace DoctrineMigrations;

use Doctrine\DBAL\Exception;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stripe goes through Checkout Sessions (the augias_stripe gateway factory):
 * payum/stripe's checkout.js and Stripe.js had no 3-D Secure, and most cards
 * issued in Europe were declined.
 *
 * A Stripe method already set up keeps its secret key and is moved onto the
 * new factory; a Stripe.js one becomes Stripe Checkout, the only Stripe
 * gateway left. The publishable key is no longer used and stays in the
 * stored config, unread.
 */
final class Version40000_72 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Stripe payment methods moved to Checkout Sessions';
    }

    public function up(Schema $schema): void
    {
        // Data only — see postUp().
    }

    public function down(Schema $schema): void
    {
        // Not put back: payum/stripe's gateways are no longer wired.
    }

    /**
     * @throws Exception
     */
    public function postUp(Schema $schema): void
    {
        $this->connection->executeStatement(
            'UPDATE payment_methods SET gateway_name = ?, factory = ? WHERE gateway_name IN (?, ?)',
            ['stripe_checkout', 'augias_stripe', 'stripe_checkout', 'stripe_js'],
        );
    }
}
