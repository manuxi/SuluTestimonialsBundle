<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Repository;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Content\Infrastructure\Doctrine\DimensionContentQueryEnhancer;

/**
 * The query for the tile "Open drafts": drafts of the locale whose workflow place is not "published", newest change first.
 */
class TestimonialRepositoryOpenItemsTest extends TestCase
{
    private ?string $dql = null;
    /** @var array<string, mixed> */
    private array $parameters = [];

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function repository(array $rows): TestimonialRepository
    {
        $query = $this->createMock(Query::class);
        $query->method('getArrayResult')->willReturn($rows);
        $query->method('setParameters')->willReturnSelf();
        $query->method('setFirstResult')->willReturnSelf();
        $query->method('setMaxResults')->willReturnSelf();

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getClassMetadata')->willReturn(new ClassMetadata(Testimonial::class));
        $entityManager->method('createQueryBuilder')->willReturnCallback(function () use ($entityManager) {
            return new class($entityManager, $this) extends QueryBuilder {
                public function __construct(EntityManagerInterface $entityManager, private readonly TestimonialRepositoryOpenItemsTest $test)
                {
                    parent::__construct($entityManager);
                }

                public function setParameter($key, $value, $type = null): static
                {
                    $this->test->parameter((string) $key, $value);

                    return parent::setParameter($key, $value, $type);
                }
            };
        });
        $entityManager->method('createQuery')->willReturnCallback(function (string $dql) use ($query) {
            $this->dql = $dql;

            return $query;
        });

        $registry = $this->createMock(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($entityManager);

        return new TestimonialRepository($registry, new DimensionContentQueryEnhancer());
    }

    /**
     * @internal called by the query builder of the test
     */
    public function parameter(string $key, mixed $value): void
    {
        $this->parameters[$key] = $value;
    }

    public function testOpenItemsReadTheDraftsThatAreNotLiveNewestFirst(): void
    {
        $changed = new \DateTimeImmutable('2026-12-01 10:30:00');
        $repository = $this->repository([
            ['id' => 'a', 'title' => 'Great', 'workflowPlace' => 'draft', 'changed' => $changed, 'changerId' => '4'],
            ['id' => 'b', 'title' => null, 'workflowPlace' => 'unpublished', 'changed' => $changed, 'changerId' => null],
        ]);

        $rows = $repository->findOpenItems('de', 20);

        $this->assertStringContainsString('dc.locale = :locale AND dc.stage = :stage AND dc.version = :version', (string) $this->dql);
        $this->assertStringContainsString('dc.workflowPlace IN (:places)', (string) $this->dql);
        $this->assertStringContainsString('ORDER BY dc.changed DESC', (string) $this->dql);
        $this->assertSame('draft', $this->parameters['stage']);
        $this->assertSame(0, $this->parameters['version'], 'the saved versions of the history carry a timestamp as version and must not be listed');
        $this->assertSame(['unpublished', 'draft', 'review', 'review_draft'], $this->parameters['places']);
        $this->assertSame([
            ['id' => 'a', 'title' => 'Great', 'workflowPlace' => 'draft', 'changed' => $changed, 'changerId' => 4],
            ['id' => 'b', 'title' => null, 'workflowPlace' => 'unpublished', 'changed' => $changed, 'changerId' => null],
        ], $rows);
    }
}
