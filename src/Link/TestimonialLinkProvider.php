<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Link;

use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkConfiguration;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkConfigurationBuilder;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkItem;
use Sulu\Bundle\MarkupBundle\Markup\Link\LinkProviderInterface;
use Sulu\Content\Application\ContentAggregator\ContentAggregatorInterface;
use Sulu\Content\Domain\Exception\ContentNotFoundException;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Manuxi\SuluTestimonialsBundle\Entity\TestimonialDimensionContent;
use Symfony\Contracts\Translation\TranslatorInterface;

class TestimonialLinkProvider implements LinkProviderInterface
{
    public function __construct(
        private readonly ContentAggregatorInterface $contentAggregator,
        private readonly TestimonialRepository $testimonialRepository,
        private readonly TranslatorInterface $translator
    ) {
    }

    /**
     * {@inheritdoc}
     */
    public function getConfigurationBuilder(): LinkConfigurationBuilder
    {
        return LinkConfigurationBuilder::create()
            ->setTitle($this->translator->trans('sulu_testimonials.testimonial', [], 'admin'))
            ->setResourceKey(Testimonial::RESOURCE_KEY)
            ->setListAdapter('table')
            ->setDisplayProperties(['title'])
            ->setOverlayTitle($this->translator->trans('sulu_testimonials.testimonial', [], 'admin'))
            ->setEmptyText($this->translator->trans('sulu_testimonials.empty_testimoniallist', [], 'admin'))
            ->setIcon('su-tag-pen');
    }

    /**
     * {@inheritdoc}
     */
    public function preload(array $hrefs, $locale, $published = true): iterable
    {
        if (0 === count($hrefs)) {
            return [];
        }

        $dimensionAttributes = [
            'locale' => $locale,
            'stage' => $published ? DimensionContentInterface::STAGE_LIVE : DimensionContentInterface::STAGE_DRAFT,
        ];

        // We can't easily rely on findByIds if not implemented in repo, but we can find by criteria
        // Assuming findBy works for basic entity loading
        $elements = $this->testimonialRepository->findBy(['id' => $hrefs]);

        $stage = $dimensionAttributes['stage'];

        foreach ($elements as $element) {
            try {
                /** @var TestimonialDimensionContent $dimensionContent */
                $dimensionContent = $this->contentAggregator->aggregate($element, $dimensionAttributes);
            } catch (ContentNotFoundException) {
                // no content in this stage and locale, e.g. never published: no link, like Sulu's providers
                continue;
            }

            if (null === $dimensionContent->getLocale()) {
                // the aggregator fell back to the unlocalized row: no content in this locale, e.g. unpublished again
                continue;
            }

            $title = $dimensionContent->getTitle() ?? '';
            $url = $dimensionContent->getRoute()?->getSlug() ?? '';
            // Sulu 3 leaves workflowPlace empty on live rows, a live row is published by itself; the draft row keeps
            // workflowPublished while a live version exists (reset on unpublish).
            $isPublished = DimensionContentInterface::STAGE_LIVE === $stage
                || null !== $dimensionContent->getWorkflowPublished();

            yield new LinkItem((string) $element->getId(), $title, $url, $isPublished);
        }
    }
}
