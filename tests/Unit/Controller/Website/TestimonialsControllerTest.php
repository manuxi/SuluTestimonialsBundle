<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Controller\Website;

use Doctrine\ORM\EntityManagerInterface;
use Manuxi\SuluTestimonialsBundle\Controller\Website\TestimonialsController;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Entity\TestimonialDimensionContent;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\WebsiteBundle\Resolver\TemplateAttributeResolverInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Route\Domain\Model\Route;
use Sulu\Route\Domain\Repository\RouteRepositoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Environment;

class TestimonialsControllerTest extends TestCase
{
    public function testLocalizationsContainOnlyPublishedLocales(): void
    {
        self::assertSame(
            [
                'de' => ['locale' => 'de', 'url' => 'https://example.de/testimonials/von-anna'],
                'en' => ['locale' => 'en', 'url' => 'https://example.com/testimonials/by-anna'],
            ],
            $this->getLocalizations()
        );
    }

    public function testPreviewLocalizationsContainTheDrafts(): void
    {
        self::assertSame(
            [
                'de' => ['locale' => 'de', 'url' => 'https://example.de/testimonials/von-anna'],
                'en' => ['locale' => 'en', 'url' => 'https://example.com/testimonials/by-anna'],
                'nl' => ['locale' => 'nl', 'url' => 'https://example.nl/door-anna'],
            ],
            $this->getLocalizations(DimensionContentInterface::STAGE_DRAFT)
        );
    }

    /**
     * de and en are published, nl is a draft only, fr only exists in an older version.
     *
     * @return array<string, array{locale: string, url: string|null}>
     */
    private function getLocalizations(?string $stage = null): array
    {
        $testimonial = new Testimonial();
        $this->addDimensionContent($testimonial, null, DimensionContentInterface::STAGE_LIVE);
        $this->addDimensionContent($testimonial, 'de', DimensionContentInterface::STAGE_DRAFT);
        $this->addDimensionContent($testimonial, 'de', DimensionContentInterface::STAGE_LIVE);
        $this->addDimensionContent($testimonial, 'en', DimensionContentInterface::STAGE_DRAFT);
        $this->addDimensionContent($testimonial, 'en', DimensionContentInterface::STAGE_LIVE);
        $this->addDimensionContent($testimonial, 'nl', DimensionContentInterface::STAGE_DRAFT);
        $this->addDimensionContent($testimonial, 'fr', DimensionContentInterface::STAGE_LIVE, 1);

        $routeRepository = $this->createMock(RouteRepositoryInterface::class);
        $routeRepository->method('findBy')
            ->with(['resourceKey' => Testimonial::RESOURCE_KEY, 'resourceId' => $testimonial->getId()])
            ->willReturn([
                new Route(Testimonial::RESOURCE_KEY, $testimonial->getId(), 'de', '/testimonials/von-anna'),
                new Route(Testimonial::RESOURCE_KEY, $testimonial->getId(), 'en', '/testimonials/by-anna'),
                new Route(Testimonial::RESOURCE_KEY, $testimonial->getId(), 'nl', '/door-anna'),
                new Route(Testimonial::RESOURCE_KEY, $testimonial->getId(), 'fr', '/par-anna'),
            ]);

        $hosts = ['de' => 'example.de', 'en' => 'example.com', 'nl' => 'example.nl', 'fr' => 'example.fr'];
        $webspaceManager = $this->createMock(WebspaceManagerInterface::class);
        $webspaceManager->method('findUrlByResourceLocator')
            ->willReturnCallback(static fn (string $slug, ?string $environment, string $locale): string => 'https://' . $hosts[$locale] . $slug);

        $controller = new TestimonialsController(
            $this->createMock(Environment::class),
            $this->createMock(TemplateAttributeResolverInterface::class),
            $routeRepository,
            $webspaceManager,
            new RequestStack(),
            $this->createMock(ContentAggregatorInterface::class),
            $this->createMock(EntityManagerInterface::class),
        );

        $method = new \ReflectionMethod($controller, 'getLocalizationsArrayForEntity');

        return null === $stage ? $method->invoke($controller, $testimonial) : $method->invoke($controller, $testimonial, $stage);
    }

    private function addDimensionContent(Testimonial $testimonial, ?string $locale, string $stage, int $version = DimensionContentInterface::CURRENT_VERSION): void
    {
        $dimensionContent = new TestimonialDimensionContent($testimonial);
        $dimensionContent->setLocale($locale);
        $dimensionContent->setStage($stage);
        $dimensionContent->setVersion($version);
        $testimonial->addDimensionContent($dimensionContent);
    }
}
