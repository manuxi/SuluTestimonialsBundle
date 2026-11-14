<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Dashboard;

use Manuxi\SuluDashboardBundle\Widget\DashboardWidgetInterface;
use Manuxi\SuluDashboardBundle\Widget\WidgetColumns;
use Manuxi\SuluDashboardBundle\Widget\WidgetTypes;
use Manuxi\SuluTestimonialsBundle\Admin\TestimonialsAdmin;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;

/**
 * Tile for the dashboard of manuxi/sulu-dashboard-bundle: published testimonials per star rating, plus the number
 * of unpublished ones.
 *
 * This class is only loaded when the dashboard bundle is installed (see SuluTestimonialsExtension), so the
 * dashboard stays an optional dependency ("suggest").
 */
final class RatingsWidget implements DashboardWidgetInterface
{
    public const KEY = 'testimonials_ratings';

    public function __construct(
        private readonly TestimonialRepository $repository,
        private readonly int $maxRating = 5,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getTitle(): string
    {
        return 'sulu_testimonials.dashboard_ratings';
    }

    public function getType(): string
    {
        return WidgetTypes::BARS;
    }

    public function getSecurityContext(): string
    {
        return Testimonial::SECURITY_CONTEXT;
    }

    public function getColumn(): string
    {
        return WidgetColumns::SIDE;
    }

    public function getPriority(): int
    {
        return 20;
    }

    public function getData(string $locale): array
    {
        $counts = $this->repository->countPublishedByRating($locale);

        $items = [];
        for ($rating = $this->maxRating; $rating >= 1; --$rating) {
            $items[] = [
                'label' => 'sulu_testimonials.rates.default.' . $rating,
                'value' => $counts[(string) $rating] ?? 0,
            ];
        }

        $items[] = [
            'label' => 'sulu_testimonials.dashboard_unpublished',
            'value' => $this->repository->countUnpublished($locale),
            'link' => [
                'view' => TestimonialsAdmin::LIST_VIEW,
                'attributes' => ['locale' => $locale],
            ],
        ];

        return ['items' => $items];
    }
}
