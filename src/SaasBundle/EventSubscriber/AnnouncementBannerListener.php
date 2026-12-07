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

namespace Augias\SaasBundle\EventSubscriber;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\SaasBundle\Announcement\AnnouncementKind;
use Augias\SaasBundle\Announcement\AnnouncementSchedule;
use Augias\SaasBundle\Announcement\ServiceAnnouncements;
use Augias\UserBundle\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Ulid;
use Twig\Environment;
use function str_contains;
use function strlen;
use function strpos;
use function substr_replace;

/**
 * Puts the announcements under way at the top of every page of the workspace,
 * for every member: whoever is typing an invoice when the service stops is
 * not always who reads the e-mails.
 *
 * Not on the pages a customer's own customers open, nor on the operator
 * console: both are without a signed-in user inside a company.
 *
 * @see \Augias\SaasBundle\Tests\Functional\ServiceAnnouncementTest
 */
final readonly class AnnouncementBannerListener
{
    private const string MARKER = '<div class="page-wrapper">';

    public function __construct(
        private ServiceAnnouncements $announcements,
        private AnnouncementSchedule $schedule,
        private CompanySelector $companySelector,
        private Security $security,
        private Environment $twig,
    ) {
    }

    // After the other banners, so above them: each one goes in at the top.
    #[AsEventListener(event: KernelEvents::RESPONSE, priority: -30)]
    public function onResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        if (! $event->isMainRequest() || ! $request->isMethod('GET') || Response::HTTP_OK !== $response->getStatusCode()) {
            return;
        }

        // Console routes are outside any company even when one is selected.
        if ($request->attributes->get('_company_scope') === false) {
            return;
        }

        $content = $response->getContent();

        if ($content === false || ! str_contains($content, self::MARKER)) {
            return;
        }

        if (! $this->security->getUser() instanceof User || ! $this->companySelector->getCompany() instanceof Ulid) {
            return;
        }

        $banners = '';

        foreach ($this->announcements->shown() as $announcement) {
            $banners .= $this->twig->render('@AugiasSaas/_announcement_banner.html.twig', [
                'incident' => $announcement->getKind() === AnnouncementKind::Incident,
                'title' => $announcement->getTitle(),
                'when' => $this->schedule->describe($announcement),
                'message' => $announcement->getMessage(),
            ]);
        }

        if ($banners !== '') {
            // Not preg_replace: a "$1" typed in the message would be read as a group.
            $response->setContent(substr_replace($content, self::MARKER . $banners, (int) strpos($content, self::MARKER), strlen(self::MARKER)));
        }
    }
}
