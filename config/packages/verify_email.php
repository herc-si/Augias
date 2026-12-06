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

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

return App::config([
    'symfonycasts_verify_email' => [
        // Three days: at one hour (the default), a mail read the same evening
        // was already too late, and a reminder pointless. The link signs in,
        // so VerifyEmail takes it once: a verified address is not verified again.
        'lifetime' => 259200,
    ],
]);
