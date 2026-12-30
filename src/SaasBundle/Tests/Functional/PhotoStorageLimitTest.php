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

namespace Augias\ClientBundle\Intervention;

namespace Augias\SaasBundle\Tests\Functional;

use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\ClientBundle\Intervention\InterventionFormHandler;
use Augias\ClientBundle\Intervention\InterventionPhotos;
use Augias\ClientBundle\Intervention\NoRoomForPhotos;
use Augias\ClientBundle\Intervention\PhotoRoom;
use Augias\ClientBundle\Repository\InterventionPhotoRepository;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Entity\CompanyCoverage;
use Augias\CoreBundle\Storage\StoredDocument;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\Traits\DoctrineTestTrait;
use Augias\SaasBundle\Feature\Feature;
use Augias\Test\SaasKernel;
use Augias\UserBundle\Entity\User;
use Augias\UserBundle\Enum\CompanyRole;
use Augias\UserBundle\Test\Factory\UserFactory;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use SolidWorx\Platform\PlatformBundle\Feature\FeatureType;
use SolidWorx\Platform\SaasBundle\Entity\Plan;
use SolidWorx\Platform\SaasBundle\Entity\PlanFeature;
use SolidWorx\Platform\SaasBundle\Entity\Subscription;
use SolidWorx\Platform\SaasBundle\Enum\SubscriptionStatus;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use function imagecreatetruecolor;
use function imagejpeg;
use function sys_get_temp_dir;
use function tempnam;

/**
 * The photographs of a subscription take the room its plan gives, all the
 * companies it covers together.
 */
#[CoversClass(PhotoRoom::class)]
#[CoversClass(NoRoomForPhotos::class)]
#[CoversClass(InterventionPhotos::class)]
#[CoversClass(InterventionFormHandler::class)]
#[CoversClass(InterventionPhotoRepository::class)]
#[Group('functional')]
#[Group('saas-kernel')]
final class PhotoStorageLimitTest extends WebTestCase
{
    use DoctrineTestTrait;

    private KernelBrowser $browser;

    private User $owner;

    private Company $host;

    private Company $covered;

    #[Override]
    protected static function getKernelClass(): string
    {
        return SaasKernel::class;
    }

    public function testThereIsRoomAndNothingIsSaid(): void
    {
        $this->agency(limit: 5);

        $page = $this->form($this->covered);
        self::assertCount(0, $page->filter('[data-test="photo-room"]'));

        $this->send($page);
        self::assertResponseRedirects();
        self::assertSame(1, $this->photographs());
    }

    public function testThePhotographsOfTheOtherCompanyCount(): void
    {
        $this->agency(limit: 5);
        $this->photograph($this->host, 4_999_900);

        $page = $this->form($this->covered);
        self::assertStringContainsString('5 MB used out of 5 MB', $page->filter('[data-test="photo-room"]')->text());

        $page = $this->send($page);
        self::assertStringContainsString('not enough room left', $page->filter('.form-page')->text());
        self::assertSame(1, $this->photographs(), 'Only the one that was there.');
    }

    public function testTheWorkIsStillRecordedWithoutPhotographs(): void
    {
        $this->agency(limit: 5);
        $this->photograph($this->host, 6_000_000);

        $page = $this->form($this->covered);
        self::assertStringContainsString('No room left', $page->filter('[data-test="photo-room"]')->text());

        $this->send($page, []);
        self::assertResponseRedirects();
    }

    public function testDeletingOneMakesRoomForAnother(): void
    {
        $this->agency(limit: 5);
        $intervention = $this->photograph($this->covered, 5_000_000);
        $this->open($this->covered);

        $page = $this->browser->request('GET', '/clients/interventions/' . $intervention->getId() . '/edit');
        $form = $page->filter('button.btn-save')->form();
        $values = $form->getPhpValues();
        $values['intervention']['photos'][0]['remove'] = '1';
        $this->browser->request('POST', $form->getUri(), $values, $this->files());

        self::assertResponseRedirects();
        self::assertSame(1, $this->photographs());
    }

    public function testAPlanThatSaysNothingGivesTheLeast(): void
    {
        $this->agency(limit: null);

        self::assertSame(500, $this->room()->of($this->host)?->limitMegabytes());
    }

    public function testAnUnlimitedPlanCountsNothing(): void
    {
        $this->agency(limit: -1);

        self::assertNull($this->room()->of($this->host));
    }

    public function testTheSubscriptionPageSaysHowMuch(): void
    {
        $this->agency(limit: 5_000);
        $this->open($this->host);

        $page = $this->browser->request('GET', '/billing/');

        self::assertResponseIsSuccessful();
        self::assertMatchesRegularExpression('/Room for photos: 5.GB/u', $page->text());
    }

    private function agency(?int $limit): void
    {
        self::ensureKernelShutdown();
        $this->browser = self::createClient();
        $this->browser->disableReboot();

        // The entities set up here must be those of this kernel.
        $em = self::getContainer()->get('doctrine')->getManager();
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;

        $plan = new Plan()->setName('Agence')->setPlanId('price_agence_month')->setPrice(4000);
        $this->em->persist($plan);
        $this->em->persist(new PlanFeature()->setPlan($plan)->setFeatureKey(Feature::Companies->value)->setType(FeatureType::INTEGER)->setValue(5));
        if ($limit !== null) {
            $this->em->persist(new PlanFeature()->setPlan($plan)->setFeatureKey(Feature::PhotoStorage->value)->setType(FeatureType::INTEGER)->setValue($limit));
        }

        $owner = UserFactory::new()->withAuthenticatorApp()->create(['companies' => []]);
        $owner = $this->em->find(User::class, $owner->getId());
        self::assertInstanceOf(User::class, $owner);
        $this->owner = $owner;

        $this->host = $this->company('Agency Co', $plan, SubscriptionStatus::ACTIVE);
        $this->covered = $this->company('Client Co', $plan, SubscriptionStatus::PENDING);
        $this->em->persist(new CompanyCoverage($this->covered, $this->host, new DateTimeImmutable('-1 day')));
        $this->em->flush();

        $this->browser->loginUser($this->owner);
    }

    private function company(string $name, Plan $plan, SubscriptionStatus $status): Company
    {
        $company = CompanyFactory::createOne(['name' => $name]);
        $company = $this->em->find(Company::class, $company->getId());
        self::assertInstanceOf(Company::class, $company);
        $this->owner->addCompany($company, CompanyRole::Owner);

        $subscription = $this->em->getRepository(Subscription::class)->findOneBy(['subscriber' => $company]) ?? new Subscription()->setSubscriber($company);
        $subscription->setPlan($plan)->setStatus($status)
            ->setStartDate(new DateTimeImmutable('-1 month'))
            ->setEndDate(new DateTimeImmutable('+1 month'));
        $this->em->persist($subscription);
        $this->em->flush();

        return $company;
    }

    /** One already there, of that weight. */
    private function photograph(Company $company, int $size): Intervention
    {
        $photo = InterventionPhoto::of(
            new StoredDocument('there.jpg', 'image/jpeg', $size, '', 'there/full.jpg'),
            new StoredDocument('there.jpg', 'image/jpeg', 0, '', 'there/thumbnail.jpg'),
        );
        $photo->setCompany($company);
        $intervention = new Intervention()->setClient($this->customer($company))->setTitle('Before')->setDate(new DateTimeImmutable('today'));
        $intervention->setCompany($company);
        $intervention->addPhoto($photo);
        $this->em->persist($intervention);
        $this->em->flush();

        return $intervention;
    }

    private function customer(Company $company): Client
    {
        $client = $this->em->find(Client::class, ClientFactory::createOne(['company' => $company, 'currencyCode' => 'EUR', 'archived' => null])->getId());
        self::assertInstanceOf(Client::class, $client);

        return $client;
    }

    private function open(Company $company): void
    {
        $this->browser->request('GET', '/select-company/' . $company->getId());
    }

    private function form(Company $company): Crawler
    {
        $customer = $this->customer($company);
        $this->open($company);

        return $this->browser->request('GET', '/clients/' . $customer->getId() . '/interventions/add');
    }

    /**
     * @param array<string, mixed>|null $files
     */
    private function send(Crawler $page, ?array $files = null): Crawler
    {
        $form = $page->filter('button.btn-save')->form();
        $values = $form->getPhpValues();
        $values['intervention']['title'] = 'Boiler replaced';

        return $this->browser->request('POST', $form->getUri(), $values, $files ?? $this->files());
    }

    /**
     * @return array<string, mixed>
     */
    private function files(): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'photo');
        imagejpeg(imagecreatetruecolor(600, 400), $path);

        return ['intervention' => ['newPhotos' => [
            ['name' => 'IMG_1.jpg', 'type' => 'image/jpeg', 'tmp_name' => $path, 'error' => 0, 'size' => 1],
        ]]];
    }

    private function photographs(): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ' . InterventionPhoto::TABLE_NAME);
    }

    private function room(): PhotoRoom
    {
        $room = self::getContainer()->get(PhotoRoom::class);
        self::assertInstanceOf(PhotoRoom::class, $room);

        return $room;
    }
}
