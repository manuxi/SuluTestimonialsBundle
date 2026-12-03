<?php
declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Sitemap;

use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Sitemap\TestimonialsSitemapProvider;
use PHPUnit\Framework\TestCase;
use Prophecy\Argument;
use Prophecy\PhpUnit\ProphecyTrait;
use Prophecy\Prophecy\ObjectProphecy;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapAlternateLink;
use Sulu\Bundle\WebsiteBundle\Sitemap\SitemapUrl;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Component\Webspace\PortalInformation;

class TestimonialsSitemapProviderTest extends TestCase
{
    use ProphecyTrait;

    /**
     * One locale per domain, like de on example.de, en on example.com and nl on example.nl.
     */
    private const HOSTS = [
        'de' => 'example.de',
        'en' => 'example.com',
        'nl' => 'example.nl',
    ];

    private ObjectProphecy $entityManager;
    private ObjectProphecy $webspaceManager;
    private ObjectProphecy $repository;
    private TestimonialsSitemapProvider $provider;

    protected function setUp(): void
    {
        $this->entityManager = $this->prophesize(EntityManagerInterface::class);
        $this->webspaceManager = $this->prophesize(WebspaceManagerInterface::class);
        $this->repository = $this->prophesize(EntityRepository::class);
        $this->entityManager->getRepository(Testimonial::class)->willReturn($this->repository->reveal());
        $this->provider = new TestimonialsSitemapProvider(
            $this->entityManager->reveal(),
            $this->webspaceManager->reveal()
        );
    }

    public function testBuildResolvesUrlsWithTheWebspaceManager(): void
    {
        $this->mockPortalInformation('example.com', 'en');
        $this->mockUrlsPerLocale();
        $this->mockQueries(
            [['id' => 'uuid-1', 'locale' => 'en', 'slug' => '/testimonials/by-anna', 'lastModified' => new DateTime()]],
            [
                ['id' => 'uuid-1', 'locale' => 'de', 'slug' => '/testimonials/von-anna'],
                ['id' => 'uuid-1', 'locale' => 'en', 'slug' => '/testimonials/by-anna'],
                ['id' => 'uuid-1', 'locale' => 'nl', 'slug' => '/door-anna'],
            ]
        );

        $result = $this->provider->build(1, 'https', 'example.com');

        $this->assertCount(1, $result);
        $this->assertInstanceOf(SitemapUrl::class, $result[0]);
        $this->assertSame('https://example.com/testimonials/by-anna', $result[0]->getLoc());
        $this->assertSame('en', $result[0]->getLocale());
        $this->assertSame(
            [
                'en' => 'https://example.com/testimonials/by-anna',
                'de' => 'https://example.de/testimonials/von-anna',
                'nl' => 'https://example.nl/door-anna',
            ],
            $this->alternatesOf($result[0])
        );
    }

    public function testBuildKeepsTheLocalePrefixOfASharedDomain(): void
    {
        $this->mockPortalInformation('example.org', 'de');
        $this->webspaceManager->findUrlByResourceLocator(Argument::type('string'), 'prod', Argument::type('string'), 'example', 'example.org', 'https')
            ->will(fn (array $args) => 'https://example.org/' . $args[2] . $args[0]);
        $this->mockQueries(
            [['id' => 'uuid-1', 'locale' => 'de', 'slug' => '/test-1', 'lastModified' => new DateTime()]],
            [['id' => 'uuid-1', 'locale' => 'en', 'slug' => '/test-1-en']]
        );

        $result = $this->provider->build(1, 'https', 'example.org');

        $this->assertSame('https://example.org/de/test-1', $result[0]->getLoc());
        $this->assertSame(
            ['de' => 'https://example.org/de/test-1', 'en' => 'https://example.org/en/test-1-en'],
            $this->alternatesOf($result[0])
        );
    }

    public function testBuildSkipsLocalesWithoutUrl(): void
    {
        $this->mockPortalInformation('example.com', 'en');
        $this->webspaceManager->findUrlByResourceLocator('/unreachable', Argument::cetera())->willReturn(null);
        $this->webspaceManager->findUrlByResourceLocator('/reachable', Argument::cetera())->willReturn('https://example.com/reachable');
        $this->webspaceManager->findUrlByResourceLocator('/no-portal', Argument::cetera())->willReturn(null);
        $this->mockQueries(
            [
                ['id' => 'uuid-1', 'locale' => 'en', 'slug' => '/unreachable', 'lastModified' => new DateTime()],
                ['id' => 'uuid-2', 'locale' => 'en', 'slug' => '/reachable', 'lastModified' => new DateTime()],
                ['id' => 'uuid-3', 'locale' => 'en', 'slug' => '', 'lastModified' => new DateTime()],
            ],
            [['id' => 'uuid-2', 'locale' => 'fr', 'slug' => '/no-portal']]
        );

        $result = $this->provider->build(1, 'https', 'example.com');

        $this->assertCount(1, $result);
        $this->assertSame('https://example.com/reachable', $result[0]->getLoc());
        $this->assertSame(['en' => 'https://example.com/reachable'], $this->alternatesOf($result[0]));
    }

    public function testBuildWithUnknownHostReturnsNothing(): void
    {
        $this->webspaceManager->findPortalInformationsByHostIncludingSubdomains('unknown.org', 'prod')->willReturn([]);
        $this->repository->createQueryBuilder(Argument::any())->shouldNotBeCalled();

        $this->assertSame([], $this->provider->build(1, 'https', 'unknown.org'));
    }

    public function testGetMaxPage(): void
    {
        $this->mockPortalInformation('example.org', 'en');
        $queryBuilder = $this->prophesize(QueryBuilder::class);
        $this->repository->createQueryBuilder('testimonial')->willReturn($queryBuilder->reveal());
        $queryBuilder->select('COUNT(DISTINCT testimonial.uuid)')->willReturn($queryBuilder->reveal());
        $queryBuilder->leftJoin(Argument::any(), Argument::any(), Argument::any(), Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->setParameter(Argument::any(), Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->setParameter('locale', 'en')->shouldBeCalled()->willReturn($queryBuilder->reveal());
        $queryBuilder->andWhere(Argument::any())->willReturn($queryBuilder->reveal());
        $query = $this->prophesize(Query::class);
        $queryBuilder->getQuery()->willReturn($query->reveal());
        $query->getSingleScalarResult()->willReturn(10); // 10 items, page size 10000 -> 1 page

        $this->assertSame(1, $this->provider->getMaxPage('https', 'example.org'));
    }

    public function testGetMaxPageWithUnknownHostIsZero(): void
    {
        $this->webspaceManager->findPortalInformationsByHostIncludingSubdomains('unknown.org', 'prod')->willReturn([]);

        $this->assertSame(0, $this->provider->getMaxPage('https', 'unknown.org'));
    }

    private function mockPortalInformation(string $host, string $locale): void
    {
        $portalInfo = $this->prophesize(PortalInformation::class);
        $portalInfo->getLocale()->willReturn($locale);
        $portalInfo->getWebspaceKey()->willReturn('example');
        $this->webspaceManager->findPortalInformationsByHostIncludingSubdomains($host, 'prod')
            ->willReturn([$portalInfo->reveal()]);
    }

    /**
     * Mirrors the webspace manager: every locale resolves to its own domain, whichever host is asking.
     */
    private function mockUrlsPerLocale(): void
    {
        foreach (self::HOSTS as $locale => $host) {
            $this->webspaceManager->findUrlByResourceLocator(Argument::type('string'), 'prod', $locale, 'example', 'example.com', 'https')
                ->will(fn (array $args) => 'https://' . $host . $args[0]);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rows          rows of the sitemap locale
     * @param array<int, array<string, mixed>> $alternateRows live rows of all locales
     */
    private function mockQueries(array $rows, array $alternateRows): void
    {
        // first call: the testimonials of the page, second call: the live routes of all locales
        $this->repository->createQueryBuilder('testimonial')->willReturn(
            $this->mockQueryBuilder($rows),
            $this->mockQueryBuilder($alternateRows)
        );
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     */
    private function mockQueryBuilder(array $rows): QueryBuilder
    {
        $queryBuilder = $this->prophesize(QueryBuilder::class);
        $queryBuilder->leftJoin(Argument::cetera())->willReturn($queryBuilder->reveal());
        $queryBuilder->setParameter(Argument::any(), Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->andWhere(Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->select(Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->orderBy(Argument::any(), Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->setFirstResult(Argument::any())->willReturn($queryBuilder->reveal());
        $queryBuilder->setMaxResults(Argument::any())->willReturn($queryBuilder->reveal());
        $query = $this->prophesize(Query::class);
        $query->getResult()->willReturn($rows);
        $queryBuilder->getQuery()->willReturn($query->reveal());

        return $queryBuilder->reveal();
    }

    /**
     * @return array<string, string> href by locale
     */
    private function alternatesOf(SitemapUrl $sitemapUrl): array
    {
        $alternates = [];
        /** @var SitemapAlternateLink $alternateLink */
        foreach ($sitemapUrl->getAlternateLinks() as $alternateLink) {
            $alternates[$alternateLink->getLocale()] = $alternateLink->getHref();
        }

        return $alternates;
    }
}
