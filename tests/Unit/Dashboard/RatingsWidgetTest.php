<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Dashboard;

use Manuxi\SuluDashboardBundle\Widget\WidgetColumns;
use Manuxi\SuluDashboardBundle\Widget\WidgetTypes;
use Manuxi\SuluTestimonialsBundle\Dashboard\RatingsWidget;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;
use PHPUnit\Framework\TestCase;

class RatingsWidgetTest extends TestCase
{
    protected function setUp(): void
    {
        if (!interface_exists('Manuxi\SuluDashboardBundle\Widget\DashboardWidgetInterface')) {
            $this->markTestSkipped('manuxi/sulu-dashboard-bundle is not available (set SULU_DASHBOARD_BUNDLE_PATH).');
        }
    }

    public function testDescribesItselfAsBarsTileInTheSideColumn(): void
    {
        $widget = new RatingsWidget($this->createMock(TestimonialRepository::class));

        $this->assertSame('testimonials_ratings', $widget->getKey());
        $this->assertSame(WidgetTypes::BARS, $widget->getType());
        $this->assertSame(WidgetColumns::SIDE, $widget->getColumn());
        $this->assertSame(Testimonial::SECURITY_CONTEXT, $widget->getSecurityContext());
        $this->assertSame('sulu_testimonials.dashboard_ratings', $widget->getTitle());
    }

    public function testListsFiveToOneStarsAndTheUnpublishedCount(): void
    {
        $repository = $this->createMock(TestimonialRepository::class);
        $repository->expects($this->once())->method('countPublishedByRating')->with('de')->willReturn(['5' => 12, '4' => 3, '1' => 1]);
        $repository->expects($this->once())->method('countUnpublished')->with('de')->willReturn(2);

        $data = (new RatingsWidget($repository))->getData('de');

        $this->assertSame([
            ['label' => 'sulu_testimonials.rates.default.5', 'value' => 12],
            ['label' => 'sulu_testimonials.rates.default.4', 'value' => 3],
            ['label' => 'sulu_testimonials.rates.default.3', 'value' => 0],
            ['label' => 'sulu_testimonials.rates.default.2', 'value' => 0],
            ['label' => 'sulu_testimonials.rates.default.1', 'value' => 1],
            [
                'label' => 'sulu_testimonials.dashboard_unpublished',
                'value' => 2,
                'link' => ['view' => 'sulu_testimonials.testimonials.list', 'attributes' => ['locale' => 'de']],
            ],
        ], $data['items']);
    }

    public function testFollowsTheConfiguredMaximumRating(): void
    {
        $repository = $this->createMock(TestimonialRepository::class);
        $repository->method('countPublishedByRating')->willReturn([]);
        $repository->method('countUnpublished')->willReturn(0);

        $items = (new RatingsWidget($repository, 10))->getData('en')['items'];

        $this->assertCount(11, $items);
        $this->assertSame('sulu_testimonials.rates.default.10', $items[0]['label']);
    }
}
