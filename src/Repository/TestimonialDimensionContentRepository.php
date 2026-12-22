<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Repository;

use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Manuxi\SuluTestimonialsBundle\Entity\TestimonialDimensionContent;
use Sulu\Content\Domain\Model\DimensionContentInterface;

/**
 * @extends ServiceEntityRepository<TestimonialDimensionContent>
 */
class TestimonialDimensionContentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TestimonialDimensionContent::class);
    }

    /**
     * Returns the list-relevant data of the localized draft contents of the given testimonials,
     * one row per testimonial and locale.
     *
     * @param string[] $ids
     *
     * @return array<array{testimonial: string, locale: string, title: ?string, rating: ?string, contactFirstName: ?string, contactLastName: ?string}>
     */
    public function findLocalizedDraftContentsByIds(array $ids): array
    {
        if ([] === $ids) {
            return [];
        }

        $qb = $this->createQueryBuilder('dimensionContent');
        $qb->select(
            'IDENTITY(dimensionContent.testimonial) AS testimonial',
            'dimensionContent.locale AS locale',
            'dimensionContent.title AS title',
            'dimensionContent.rating AS rating',
            'contact.firstName AS contactFirstName',
            'contact.lastName AS contactLastName',
        )
            ->leftJoin('dimensionContent.contact', 'contact')
            ->where('dimensionContent.testimonial IN (:ids)')
            ->andWhere('dimensionContent.locale IS NOT NULL')
            ->andWhere('dimensionContent.stage = :stage')
            ->andWhere('dimensionContent.version = 0')
            ->setParameter('ids', $ids)
            ->setParameter('stage', DimensionContentInterface::STAGE_DRAFT);

        return $qb->getQuery()->getArrayResult();
    }
    public function load(string $id, array $options = []): ?TestimonialDimensionContent
    {
        $locale = $options['locale'] ?? null;
        if (!$locale) {
            return null;
        }

        $qb = $this->createQueryBuilder('dimensionContent');
        $qb->where('dimensionContent.testimonial = :id')
            ->andWhere('dimensionContent.locale = :locale')
            ->setParameter('id', $id)
            ->setParameter('locale', $locale)
            ->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }
}
