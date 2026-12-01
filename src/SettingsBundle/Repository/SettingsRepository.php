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

namespace Augias\SettingsBundle\Repository;

use Augias\CoreBundle\Company\CompanySelector;
use Augias\CoreBundle\Entity\Company;
use Augias\CoreBundle\Repository\CompanyRepository;
use Augias\SettingsBundle\Entity\Setting;
use Doctrine\Persistence\ManagerRegistry;
use InvalidArgumentException;
use SolidWorx\Platform\PlatformBundle\Repository\EntityRepository;
use Symfony\Component\Uid\Ulid;
use Throwable;
use function assert;
use function is_array;

/**
 * @extends EntityRepository<Setting>
 */
class SettingsRepository extends EntityRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly CompanySelector $companySelector,
    ) {
        parent::__construct($registry, Setting::class);
    }

    /**
     * @param array<string, string> $settings
     *
     * @throws InvalidArgumentException|Throwable
     */
    public function store(array $settings): void
    {
        $settings = $this->flatten($settings);
        $entityManager = $this->getEntityManager();

        try {
            $entityManager->wrapInTransaction(function () use ($settings): void {
                foreach ($settings as $key => $value) {
                    if ('system/domain/custom_domain' === $key) {
                        $companyRepository = $this->getEntityManager()->getRepository(Company::class);
                        assert($companyRepository instanceof CompanyRepository);
                        $value = $companyRepository->updateCustomDomain(empty($value) ? null : $value);
                    }

                    $this->createQueryBuilder('s')
                        ->update()
                        ->set('s.value', ':val')
                        ->where('s.key = :key')
                        ->setParameter('key', $key)
                        ->setParameter('val', empty($value) ? null : $value)
                        ->getQuery()
                        ->execute();

                    if ('system/company/company_name' === $key) {
                        $this->getEntityManager()->getRepository(Company::class)->updateCompanyName($value);
                    }
                }
            });
        } finally {
            // Detach the entities, to not keep previous setting values
            $unitOfWork = $entityManager->getUnitOfWork();
            $entities = $unitOfWork->getIdentityMap()[Setting::class] ?? [];

            foreach ($entities as $entity) {
                $entityManager->detach($entity);
            }
        }
    }

    public function delete(string $key): void
    {
        $setting = $this->findOneBy(['key' => $key]);

        if ($setting === null) {
            return;
        }

        $this->getEntityManager()->remove($setting);
        $this->getEntityManager()->flush();
    }

    /**
     * @param array<string, mixed> $array
     * @return array<string, mixed>
     */
    private function flatten(array $array, string $prefix = ''): array
    {
        $result = [];

        foreach ($array as $key => $value) {
            if (is_array($value)) {
                $result = [...$result, ...$this->flatten($value, $prefix . $key . '/')];
            } else {
                $result[$prefix . $key] = $value;
            }
        }

        return $result;
    }

    /**
     * Read for $company, whichever company is selected, which is selected
     * again afterwards — or none, as it was. Switching to $company instead
     * left a command that goes through every company scoped to the first one
     * read for: the hourly e-reporting then saw no provider for the next
     * ones, and reported nothing for them (app-test, 01/12/2026).
     */
    public function getSetting(string $key, ?Company $company): ?Setting
    {
        if (! $company instanceof Company) {
            return $this->findOneBy(['key' => $key]);
        }

        $selected = $this->companySelector->getCompany();
        $this->companySelector->reset();

        try {
            return $this->findOneBy(['key' => $key, 'company' => $company]);
        } finally {
            if ($selected instanceof Ulid) {
                $this->companySelector->switchCompany($selected);
            }
        }
    }
}
