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

namespace Augias\ClientBundle\Tests\Functional;

use Augias\CatalogBundle\Entity\Product;
use Augias\CatalogBundle\Enum\ProductType;
use Augias\ClientBundle\Action\Intervention\Add;
use Augias\ClientBundle\Action\Intervention\Bill;
use Augias\ClientBundle\Action\Intervention\ChooseClient;
use Augias\ClientBundle\Action\Intervention\ClientPhoto;
use Augias\ClientBundle\Action\Intervention\Delete;
use Augias\ClientBundle\Action\Intervention\Edit;
use Augias\ClientBundle\Action\Intervention\Index;
use Augias\ClientBundle\Action\Intervention\Photo;
use Augias\ClientBundle\Action\Intervention\SharePhoto;
use Augias\ClientBundle\Action\Intervention\View;
use Augias\ClientBundle\DataGrid\InterventionGrid;
use Augias\ClientBundle\Entity\Client;
use Augias\ClientBundle\Entity\Intervention;
use Augias\ClientBundle\Entity\InterventionPhoto;
use Augias\ClientBundle\Entity\InterventionSupply;
use Augias\ClientBundle\Export\InterventionPhotosProvider;
use Augias\ClientBundle\Form\Type\InterventionSupplyType;
use Augias\ClientBundle\Intervention\InterventionFormHandler;
use Augias\ClientBundle\Intervention\InterventionPhotos;
use Augias\ClientBundle\Listener\Doctrine\InterventionPhotoFileListener;
use Augias\ClientBundle\Repository\ClientRepository;
use Augias\ClientBundle\Test\Factory\ClientFactory;
use Augias\ClientBundle\Test\Factory\ContactFactory;
use Augias\CoreBundle\Storage\DocumentStorage;
use Augias\CoreBundle\Test\Factory\CompanyFactory;
use Augias\CoreBundle\Test\LiveComponentTest;
use Augias\InvoiceBundle\DTO\InvoiceFormDTO;
use Augias\InvoiceBundle\Entity\Invoice;
use Augias\InvoiceBundle\Entity\Line;
use Augias\InvoiceBundle\Test\Factory\InvoiceFactory;
use Augias\InvoiceBundle\Twig\Components\CreateInvoice;
use Augias\QuoteBundle\Enum\QuoteStatus;
use Augias\QuoteBundle\Test\Factory\QuoteFactory;
use Brick\Math\BigInteger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Bridge\Doctrine\Types\UlidType;
use Symfony\Component\DomCrawler\Crawler;
use function array_map;
use function file_put_contents;
use function imagecreatetruecolor;
use function imagejpeg;
use function iterator_to_array;
use function sys_get_temp_dir;
use function tempnam;
use function unlink;

/**
 * Work recorded for a client, its photographs, and the invoice made from it.
 */
#[CoversClass(Add::class)]
#[CoversClass(Bill::class)]
#[CoversClass(ChooseClient::class)]
#[CoversClass(Index::class)]
#[CoversClass(InterventionGrid::class)]
#[CoversClass(InterventionSupply::class)]
#[CoversClass(InterventionSupplyType::class)]
#[CoversClass(ClientPhoto::class)]
#[CoversClass(SharePhoto::class)]
#[CoversClass(Delete::class)]
#[CoversClass(Edit::class)]
#[CoversClass(Photo::class)]
#[CoversClass(View::class)]
#[CoversClass(InterventionFormHandler::class)]
#[CoversClass(InterventionPhotos::class)]
#[CoversClass(InterventionPhotosProvider::class)]
#[CoversClass(InterventionPhotoFileListener::class)]
#[Group('functional')]
final class InterventionTest extends LiveComponentTest
{
    private Client $customer;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->client->loginUser($this->getUser());
        $this->customer = ClientFactory::createOne(['company' => $this->company, 'name' => 'Johnston PLC', 'currencyCode' => 'EUR']);
        ContactFactory::createOne(['client' => $this->customer, 'company' => $this->company, 'email' => 'client@example.org']);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);

        parent::tearDown();
    }

    public function testAnInterventionIsRecordedWithItsPhotographs(): void
    {
        $page = $this->add(['title' => 'Boiler replaced', 'performedBy' => 'Karim'], [$this->photo(), $this->photo()]);

        self::assertStringContainsString('Boiler replaced', $page->filter('h1')->text());
        self::assertCount(2, $page->filter('#intervention-photos img'));
        self::assertStringContainsString('your client only sees', $page->filter('.card')->text());

        $photo = $this->intervention()->getPhotos()->first();
        self::assertInstanceOf(InterventionPhoto::class, $photo);

        foreach (['full', 'thumbnail'] as $size) {
            $this->client->request('GET', '/clients/interventions/photo/' . $photo->getId() . '/' . $size);
            self::assertSame(200, $this->client->getResponse()->getStatusCode());
            self::assertSame('image/jpeg', $this->client->getResponse()->headers->get('Content-Type'));
            self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        }

        $list = $this->client->request('GET', '/clients/view/' . $this->customer->getId() . '?tab=interventions');
        self::assertCount(1, $list->filter('#interventions.active [data-intervention]'));
        self::assertStringContainsString('To invoice', $list->filter('#interventions')->text());
    }

    public function testAFileThatIsNotAPhotographIsRefusedWithTheOthers(): void
    {
        $text = (string) tempnam(sys_get_temp_dir(), 'note');
        $this->files[] = $text;
        file_put_contents($text, 'Not a picture');

        $page = $this->add(['title' => 'Boiler replaced'], [$this->photo(), $text]);

        self::assertStringContainsString('A photo could not be read', $page->text());
        self::assertSame(0, $this->entityManager()->getRepository(Intervention::class)->count());
        self::assertSame(0, $this->entityManager()->getRepository(InterventionPhoto::class)->count());
    }

    public function testTheListOpensOnWhatIsLeftToInvoice(): void
    {
        $this->add(['title' => 'Boiler replaced']);

        $page = $this->client->request('GET', '/clients/interventions');
        self::assertStringContainsString('Boiler replaced', $page->filter('.page-body')->text());
        self::assertStringContainsString('Johnston PLC', $page->filter('.page-body')->text());

        $intervention = $this->intervention();
        $intervention->setInvoice(InvoiceFactory::createOne(['client' => $intervention->getClient(), 'company' => $this->company, 'archived' => null]));
        $this->entityManager()->flush();

        $page = $this->client->request('GET', '/clients/interventions');
        self::assertStringNotContainsString('Boiler replaced', $page->filter('.page-body')->text());
        self::assertStringContainsString('Every intervention is invoiced', $page->filter('.page-body')->text());

        $page = $this->client->request('GET', '/clients/interventions?all=1');
        self::assertStringContainsString('Boiler replaced', $page->filter('.page-body')->text());
    }

    public function testANewOneAsksForTheClientUnlessThereIsOnlyOne(): void
    {
        $this->client->request('GET', '/clients/interventions/new');
        self::assertTrue($this->client->getResponse()->isRedirect('/clients/' . $this->customer->getId() . '/interventions/add'));

        $other = ClientFactory::createOne(['company' => $this->company, 'isClient' => true, 'archived' => null]);

        $form = $this->client->request('GET', '/clients/interventions/new')->filter('button.btn-save')->form();
        $this->client->request('POST', $form->getUri(), ['form' => [...$form->getPhpValues()['form'], 'client' => (string) $other->getId()]]);
        self::assertTrue($this->client->getResponse()->isRedirect('/clients/' . $other->getId() . '/interventions/add'));
    }

    public function testForgottenPhotographsAreAddedFromTheInvoice(): void
    {
        $invoice = InvoiceFactory::createOne([
            'client' => $this->customer,
            'company' => $this->company,
            'archived' => null,
            'subject' => 'Kitchen fitted',
        ]);

        $page = $this->client->request('GET', '/invoices/view/' . $invoice->getId());
        $form = $this->client->click($page->filter('#invoice-add-photos')->link())->filter('button.btn-save')->form();
        self::assertSame('Kitchen fitted', $form->getPhpValues()['intervention']['title']);

        $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['intervention' => ['newPhotos' => [
            ['name' => 'IMG_1.jpg', 'type' => 'image/jpeg', 'tmp_name' => $this->photo(), 'error' => 0, 'size' => 1],
        ]]]);
        self::assertTrue($this->client->getResponse()->isRedirect('/invoices/view/' . $invoice->getId()));

        $page = $this->client->followRedirect();
        self::assertStringContainsString('one photo', $page->filter('#invoice-interventions')->text());

        // And more, to the same intervention.
        $form = $this->client->click($page->filter('#invoice-interventions a.btn')->link())->filter('button.btn-save')->form();
        $this->client->submit($form);
        self::assertTrue($this->client->getResponse()->isRedirect('/invoices/view/' . $invoice->getId()));
        self::assertSame(1, $this->entityManager()->getRepository(Intervention::class)->count());
    }

    public function testAnotherClientsInvoiceIsNotTaken(): void
    {
        $other = ClientFactory::createOne(['company' => $this->company]);
        $invoice = InvoiceFactory::createOne(['client' => $other, 'company' => $this->company, 'archived' => null, 'subject' => 'Secret work']);

        $page = $this->client->request('GET', '/clients/' . $this->customer->getId() . '/interventions/add?invoice=' . $invoice->getId());

        self::assertSame('', $page->filter('button.btn-save')->form()->getPhpValues()['intervention']['title']);
    }

    /**
     * A field that takes several pictures opens the gallery alone on some
     * phones (app-test, 29/12/2026): the camera has its own.
     */
    public function testAPhoneIsOfferedItsCamera(): void
    {
        $page = $this->client->request('GET', '/clients/' . $this->customer->getId() . '/interventions/add');

        $camera = $page->filter('input[type="file"][capture="environment"]');
        self::assertCount(1, $camera);
        self::assertNull($camera->attr('multiple'));
        self::assertNull($camera->attr('name'), 'Its photographs are sent with the others.');
    }

    public function testATitleAndADateAreAskedFor(): void
    {
        $page = $this->add(['title' => '', 'date' => '']);

        self::assertCount(2, $page->filter('.invalid-feedback'));
        self::assertSame(0, $this->entityManager()->getRepository(Intervention::class)->count());
    }

    public function testAPhotographIsCaptionedThenRemoved(): void
    {
        $this->add(['title' => 'Boiler replaced'], [$this->photo(), $this->photo()]);
        $intervention = $this->intervention();
        $kept = $intervention->getPhotos()->first();
        $gone = $intervention->getPhotos()->last();
        self::assertInstanceOf(InterventionPhoto::class, $kept);
        self::assertInstanceOf(InterventionPhoto::class, $gone);
        $path = $this->storage()->path($gone->getStoragePath());
        $thumbnail = $this->storage()->path($gone->getThumbnailPath());

        $form = $this->client->request('GET', '/clients/interventions/' . $intervention->getId() . '/edit')->filter('button.btn-save')->form();
        $values = $form->getPhpValues();
        $values['intervention']['photos'][0]['caption'] = 'Before';
        $values['intervention']['photos'][1]['remove'] = '1';
        $this->client->request('POST', $form->getUri(), $values);
        self::assertTrue($this->client->getResponse()->isRedirect());

        $this->entityManager()->clear();
        $photos = $this->intervention()->getPhotos();
        self::assertCount(1, $photos);
        self::assertSame('Before', $photos->first() instanceof InterventionPhoto ? $photos->first()->getCaption() : null);
        self::assertFileDoesNotExist($path);
        self::assertFileDoesNotExist($thumbnail);
    }

    public function testDeletingAnInterventionDeletesItsFiles(): void
    {
        $page = $this->add(['title' => 'Boiler replaced'], [$this->photo()]);
        $photo = $this->intervention()->getPhotos()->first();
        self::assertInstanceOf(InterventionPhoto::class, $photo);
        $path = $this->storage()->path($photo->getStoragePath());

        $this->client->submit($page->filter('#delete-intervention-modal form')->form());

        self::assertTrue($this->client->getResponse()->isRedirect('/clients/view/' . $this->customer->getId() . '?tab=interventions'));
        self::assertSame(0, $this->entityManager()->getRepository(Intervention::class)->count());
        self::assertFileDoesNotExist($path);
    }

    public function testDeletingTheClientDeletesTheFilesToo(): void
    {
        $this->add(['title' => 'Boiler replaced'], [$this->photo()]);
        $photo = $this->intervention()->getPhotos()->first();
        self::assertInstanceOf(InterventionPhoto::class, $photo);
        $path = $this->storage()->path($photo->getStoragePath());

        $this->entityManager()->clear();
        $clients = self::getContainer()->get(ClientRepository::class);
        $customer = $clients->find($this->customer->getId());
        self::assertInstanceOf(Client::class, $customer);
        $clients->delete($customer);

        self::assertFileDoesNotExist($path);
    }

    public function testTheInvoiceFormOpensFilledAndSavesNothing(): void
    {
        $this->add(['title' => 'Boiler replaced']);

        $this->client->request('GET', '/clients/interventions/' . $this->intervention()->getId() . '/invoice');

        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Boiler replaced', (string) $this->client->getResponse()->getContent());
        self::assertSame(0, $this->entityManager()->getRepository(Invoice::class)->count());
    }

    public function testSavingTheInvoiceTiesItToTheIntervention(): void
    {
        $this->add(['title' => 'Boiler replaced'], [$this->photo()]);
        $intervention = $this->intervention();

        $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $this->invoiceFor($intervention->getClient()), 'fromIntervention' => $intervention],
            client: $this->client,
        )->actingAs($this->getUser())->call('saveDraft');

        $this->entityManager()->clear();
        $invoice = $this->intervention()->getInvoice();
        self::assertInstanceOf(Invoice::class, $invoice);
        $uuid = $invoice->getUuid()->toRfc4122();

        $page = $this->client->request('GET', '/invoices/view/' . $invoice->getId());
        self::assertStringContainsString('Boiler replaced', $page->filter('#invoice-interventions')->text());

        // Not on what the client is given.
        $this->client->request('GET', '/view/invoice/' . $uuid);
        self::assertStringNotContainsString('/clients/interventions/', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/clients/interventions/' . $this->intervention()->getId() . '/invoice');
        self::assertTrue($this->client->getResponse()->isRedirect('/invoices/view/' . $invoice->getId()));
    }

    public function testSuppliesAndHoursBecomeTheLinesOfTheInvoice(): void
    {
        $product = $this->product();
        $this->add(['title' => 'Roof repaired', 'supplies' => [
            ['product' => (string) $product->getId(), 'description' => 'Ridge tile', 'qty' => '12', 'unit' => 'unit'],
            ['product' => '', 'description' => 'Time spent', 'qty' => '1.5', 'unit' => 'hour'],
        ]]);
        $intervention = $this->intervention();
        self::assertCount(2, $intervention->getSupplies());

        $view = $this->client->request('GET', '/clients/interventions/' . $intervention->getId());
        self::assertStringContainsString("1.5\u{00A0}hours", $view->filter('#intervention-supplies')->text(normalizeWhitespace: false));

        $form = $this->client->request('GET', '/clients/interventions/' . $intervention->getId() . '/invoice');
        self::assertSame('Roof repaired', $form->filter('[name="invoice[subject]"]')->attr('value'));
        self::assertSame('Ridge tile', $form->filter('[name="invoice[lines][0][description]"]')->text());
        self::assertSame('12', $form->filter('[name="invoice[lines][0][qty]"]')->attr('value'));
        self::assertSame('4.50', $form->filter('[name="invoice[lines][0][price]"]')->attr('value'));
        self::assertStringContainsString('€54.00', $form->filter('.billing-totals-body')->text());
        self::assertSame('Time spent', $form->filter('[name="invoice[lines][1][description]"]')->text());
        self::assertSame('1.5', $form->filter('[name="invoice[lines][1][qty]"]')->attr('value'));
        self::assertSame('hour', $form->filter('[name="invoice[lines][1][unit]"] option[selected]')->attr('value'));
    }

    public function testWithAnAcceptedQuoteTheSuppliesAreOnlyReminded(): void
    {
        $quote = QuoteFactory::createOne(['client' => $this->customer, 'company' => $this->company, 'status' => QuoteStatus::Accepted, 'archived' => null]);
        $this->add(['title' => 'Roof repaired', 'quote' => (string) $quote->getId(), 'supplies' => [
            ['product' => '', 'description' => 'Zinc flashing', 'qty' => '2', 'unit' => 'metre'],
        ]]);

        $page = $this->client->request('GET', '/clients/interventions/' . $this->intervention()->getId() . '/invoice');

        self::assertStringContainsString('Zinc flashing', $page->filter('#intervention-supplies')->text());
        self::assertStringNotContainsString('Zinc flashing', $page->filter('form')->text());
    }

    public function testASupplyIsRemovedAndAWrongQuantityRefused(): void
    {
        $line = ['product' => '', 'description' => 'Time spent', 'qty' => '2', 'unit' => 'hour'];
        $page = $this->add(['title' => 'Roof repaired', 'supplies' => [['qty' => '0'] + $line]]);
        self::assertStringContainsString('Enter a quantity above zero', $page->filter('#intervention-supplies')->text());
        self::assertSame(0, $this->entityManager()->getRepository(Intervention::class)->count());

        $this->add(['title' => 'Roof repaired', 'supplies' => [$line, ['description' => 'Tile'] + $line]]);
        $form = $this->client->request('GET', '/clients/interventions/' . $this->intervention()->getId() . '/edit')->filter('button.btn-save')->form();
        $values = $form->getPhpValues();
        unset($values['intervention']['supplies'][0]);
        $this->client->request('POST', $form->getUri(), $values);

        $this->entityManager()->clear();
        $supplies = $this->intervention()->getSupplies();
        self::assertCount(1, $supplies);
        self::assertSame('Tile', $supplies->first() ? $supplies->first()->getDescription() : null);
    }

    public function testAProductGoneFromTheCatalogueLeavesItsName(): void
    {
        $product = $this->product();
        $this->add(['title' => 'Roof repaired', 'supplies' => [
            ['product' => (string) $product->getId(), 'description' => 'Ridge tile', 'qty' => '12', 'unit' => 'unit'],
        ]]);

        $id = $product->getId();
        $this->entityManager()->clear();
        $gone = $this->entityManager()->getRepository(Product::class)->find($id);
        self::assertInstanceOf(Product::class, $gone);
        $this->entityManager()->remove($gone);
        $this->entityManager()->flush();
        $this->entityManager()->clear();

        $supply = $this->intervention()->getSupplies()->first();
        self::assertInstanceOf(InterventionSupply::class, $supply);
        self::assertNull($supply->getProduct());
        self::assertSame('Ridge tile', $supply->getDescription());
    }

    /**
     * None is shown unless it is chosen, and the invoice's link opens those of
     * that invoice alone.
     */
    public function testTheClientSeesOnlyThePhotographsChosenForThem(): void
    {
        $this->add(['title' => 'Private title'], [$this->photo(), $this->photo()]);
        $intervention = $this->intervention();
        $invoice = InvoiceFactory::createOne(['client' => $this->customer, 'company' => $this->company, 'archived' => null]);
        $other = InvoiceFactory::createOne(['client' => $this->customer, 'company' => $this->company, 'archived' => null]);
        $intervention->setInvoice($invoice);
        $this->entityManager()->flush();

        $page = '/view/invoice/' . $invoice->getUuid();
        self::assertCount(0, $this->asTheClient($page)->filter('#work-photos'));
        $last = $intervention->getPhotos()->last();
        self::assertInstanceOf(InterventionPhoto::class, $last);
        $hidden = (string) $last->getId();

        $this->client->loginUser($this->getUser());
        $view = $this->client->request('GET', '/clients/interventions/' . $intervention->getId());
        $this->client->submit($view->filter('#intervention-photos form')->first()->selectButton('Show to the client')->form());
        self::assertStringContainsString('Visible to the client', $this->client->followRedirect()->filter('#intervention-photos')->text());

        $copy = $this->asTheClient($page);
        self::assertCount(1, $copy->filter('#work-photos img'));
        self::assertStringNotContainsString('Private title', $copy->text());

        $link = (string) $copy->filter('#work-photos a')->attr('href');
        self::assertSame(200, $this->statusOf($link));
        self::assertSame('image/jpeg', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertSame(404, $this->statusOf($page . '/photo/' . $hidden . '/full'));
        self::assertSame(404, $this->statusOf(str_replace((string) $invoice->getUuid(), (string) $other->getUuid(), $link)));

        // Taken back, the address that worked no longer does.
        $this->client->loginUser($this->getUser());
        $view = $this->client->request('GET', '/clients/interventions/' . $intervention->getId());
        $this->client->submit($view->filter('#intervention-photos form')->first()->selectButton('Stop showing')->form());
        $this->client->getCookieJar()->clear();
        self::assertSame(404, $this->statusOf($link));
    }

    public function testTheTimeSpentIsBilledAtTheRateOfTheCatalogue(): void
    {
        $page = $this->client->request('GET', '/catalog/');
        $form = $this->client->click($page->filter('#hourly-rate')->link())->filter('form[name="product_form"], .form-page form')->form();
        $values = $form->getPhpValues();
        $name = (string) array_key_first($values);
        self::assertSame('Labour', $values[$name]['name']);
        $values[$name]['salePrice'] = '45';

        $this->client->request('POST', $form->getUri(), [$name => ['unit' => 'day'] + $values[$name]]);
        self::assertStringContainsString('choose the Hour unit', (string) $this->client->getResponse()->getContent());

        $this->client->request('POST', $form->getUri(), $values);
        self::assertTrue($this->client->getResponse()->isRedirect('/catalog/'));

        // A second one takes its place.
        $values[$name]['name'] = 'Night work';
        $this->client->request('POST', $form->getUri(), $values);
        $this->entityManager()->clear();
        $rates = $this->entityManager()->getRepository(Product::class)->findBy(['timeSpent' => true]);
        self::assertCount(1, $rates);
        self::assertSame('Night work', $rates[0]->getName());

        $button = $this->client->request('GET', '/clients/' . $this->customer->getId() . '/interventions/add')->filter('#intervention-supplies button[data-unit="hour"]');
        self::assertSame((string) $rates[0]->getId(), $button->attr('data-product'));
        self::assertSame('Night work', $button->attr('data-description'));
        self::assertStringContainsString('Hourly rate', $this->client->request('GET', '/catalog/')->filter('#hourly-rate')->text());
    }

    private function asTheClient(string $path): Crawler
    {
        $this->client->getCookieJar()->clear();
        $page = $this->client->request('GET', $path);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());

        return $page;
    }

    private function statusOf(string $path): int
    {
        $this->client->request('GET', $path);

        return $this->client->getResponse()->getStatusCode();
    }

    private function product(): Product
    {
        $product = new Product()
            ->setName('Ridge tile')
            ->setSalePrice(BigInteger::of(450))
            ->setType(ProductType::Product);
        $product->setCompany($this->company);
        $this->entityManager()->persist($product);
        $this->entityManager()->flush();

        return $product;
    }

    public function testAnInvoiceForAnotherClientIsNotTiedToIt(): void
    {
        $this->add(['title' => 'Boiler replaced']);
        $other = ClientFactory::createOne(['company' => $this->company, 'currencyCode' => 'EUR']);
        ContactFactory::createOne(['client' => $other, 'company' => $this->company]);

        $this->createLiveComponent(
            name: CreateInvoice::class,
            data: ['dto' => $this->invoiceFor($other), 'fromIntervention' => $this->intervention()],
            client: $this->client,
        )->actingAs($this->getUser())->call('saveDraft');

        $this->entityManager()->clear();
        self::assertSame(1, $this->entityManager()->getRepository(Invoice::class)->count());
        self::assertNull($this->intervention()->getInvoice());
    }

    public function testAnotherCompanysInterventionIsNotFound(): void
    {
        $this->add(['title' => 'Boiler replaced'], [$this->photo()]);
        $intervention = $this->intervention();
        $photo = $intervention->getPhotos()->first();
        self::assertInstanceOf(InterventionPhoto::class, $photo);

        $other = CompanyFactory::createOne();
        $this->entityManager()->getConnection()->executeStatement('UPDATE client_interventions SET company_id = :company', ['company' => $other->getId()], ['company' => UlidType::NAME]);
        $this->entityManager()->getConnection()->executeStatement('UPDATE client_intervention_photos SET company_id = :company', ['company' => $other->getId()], ['company' => UlidType::NAME]);
        $this->entityManager()->clear();

        foreach (['', '/edit', '/invoice'] as $page) {
            $this->client->request('GET', '/clients/interventions/' . $intervention->getId() . $page);
            self::assertSame(404, $this->client->getResponse()->getStatusCode(), $page);
        }

        $this->client->request('GET', '/clients/interventions/photo/' . $photo->getId() . '/full');
        self::assertSame(404, $this->client->getResponse()->getStatusCode());
    }

    public function testThePhotographsAreInTheCompanysExport(): void
    {
        $this->add(['title' => 'Boiler replaced'], [$this->photo()]);

        $files = iterator_to_array(self::getContainer()->get(InterventionPhotosProvider::class)->attachments(), false);

        self::assertCount(1, $files);
        self::assertStringStartsWith('interventions/', $files[0]->path);
        self::assertStringStartsWith("\xFF\xD8", ($files[0]->contents)());
    }

    /**
     * @param array<string, string|list<array<string, string>>> $fields
     * @param list<string>                                      $photos
     */
    private function add(array $fields, array $photos = []): Crawler
    {
        $form = $this->client->request('GET', '/clients/' . $this->customer->getId() . '/interventions/add')->filter('button.btn-save')->form();
        $values = $form->getPhpValues();
        $values['intervention'] = [...$values['intervention'], ...$fields];

        $page = $this->client->request('POST', $form->getUri(), $values, ['intervention' => ['newPhotos' => array_map(
            static fn (string $path): array => ['name' => 'IMG_1.jpg', 'type' => 'image/jpeg', 'tmp_name' => $path, 'error' => 0, 'size' => 1],
            $photos,
        )]]);

        return $this->client->getResponse()->isRedirect() ? $this->client->followRedirect() : $page;
    }

    private function photo(): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'photo');
        imagejpeg(imagecreatetruecolor(800, 600), $path);
        $this->files[] = $path;

        return $path;
    }

    private function invoiceFor(Client $client): InvoiceFormDTO
    {
        $dto = new InvoiceFormDTO();
        $dto->client = $client;
        $dto->invoiceDate = new DateTimeImmutable('today');
        $dto->lines->add(new Line()->setDescription('Boiler')->setPrice(BigInteger::of(90000))->setQty(1));

        return $dto;
    }

    private function intervention(): Intervention
    {
        return $this->entityManager()->getRepository(Intervention::class)->findOneBy([]) ?? throw new RuntimeException('No intervention was saved.');
    }

    private function storage(): DocumentStorage
    {
        return self::getContainer()->get(DocumentStorage::class);
    }

    private function entityManager(): EntityManagerInterface
    {
        return self::getContainer()->get(EntityManagerInterface::class);
    }
}
