<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Common;

use Manuxi\SuluTestimonialsBundle\Common\DoctrineListRepresentationFactory;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialDimensionContentRepository;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\MediaBundle\Media\Manager\MediaManagerInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactory;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptor;
use Sulu\Component\Rest\ListBuilder\ListRestHelperInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Webspace\Manager\WebspaceManagerInterface;

/**
 * A testimonial without content in the requested locale is listed as a ghost of a locale it exists in,
 * with that locale's title, rating and contact instead of an empty row.
 */
class DoctrineListRepresentationFactoryTest extends TestCase
{
    public function testTestimonialWithoutContentInLocaleIsListedAsGhostWithItsData(): void
    {
        $list = $this->createList(
            [['id' => 'a', 'title' => null, 'rating' => null, 'contact' => '']],
            [
                $this->content('a', 'en', 'English title', '3', 'Jane', 'Doe'),
                $this->content('a', 'de', 'Deutscher Titel', '5', 'Max', 'Muster'),
            ],
        );

        $this->assertSame('de', $list[0]['ghostLocale']);
        $this->assertSame('Deutscher Titel', $list[0]['title']);
        $this->assertSame('5', $list[0]['rating']);
        $this->assertSame('Max Muster', $list[0]['contact']);
    }

    public function testTestimonialWithContentInLocaleIsNoGhost(): void
    {
        $list = $this->createList(
            [['id' => 'a', 'title' => 'Nederlandse titel', 'rating' => '4']],
            [
                $this->content('a', 'de', 'Deutscher Titel', '5'),
                $this->content('a', 'nl', 'Nederlandse titel', '4'),
            ],
        );

        $this->assertArrayNotHasKey('ghostLocale', $list[0]);
        $this->assertSame('Nederlandse titel', $list[0]['title']);
        $this->assertSame('4', $list[0]['rating']);
    }

    public function testGhostKeepsValuesTheListAlreadyResolved(): void
    {
        $list = $this->createList(
            [['id' => 'a', 'title' => 'Titel aus dem Ghost-Join', 'rating' => null]],
            [$this->content('a', 'de', 'Deutscher Titel', '5')],
        );

        $this->assertSame('de', $list[0]['ghostLocale']);
        $this->assertSame('Titel aus dem Ghost-Join', $list[0]['title']);
        $this->assertNull($list[0]['contact']);
    }

    public function testGhostFillsAdditionalRatingColumnOfAProjectList(): void
    {
        $list = $this->createList(
            [['id' => 'a', 'title' => null, 'rating2' => null]],
            [$this->content('a', 'de', 'Deutscher Titel', '4')],
            ['rating2' => new DoctrineFieldDescriptor('rating', 'rating2', 'dimensionContent')],
        );

        $this->assertSame('4', $list[0]['rating2']);
    }

    /**
     * @return array<string, mixed>
     */
    private function content(
        string $testimonial,
        string $locale,
        ?string $title,
        ?string $rating,
        ?string $firstName = null,
        ?string $lastName = null,
    ): array {
        return [
            'testimonial'      => $testimonial,
            'locale'           => $locale,
            'title'            => $title,
            'rating'           => $rating,
            'contactFirstName' => $firstName,
            'contactLastName'  => $lastName,
        ];
    }

    /**
     * @param array<array<string, mixed>> $rows
     * @param array<array<string, mixed>>         $contents
     * @param array<string, DoctrineFieldDescriptor> $fieldDescriptors
     *
     * @return array<array<string, mixed>>
     */
    private function createList(array $rows, array $contents, array $fieldDescriptors = []): array
    {
        $idDescriptor = $this->createMock(DoctrineFieldDescriptor::class);
        $idDescriptor->method('getEntityName')->willReturn('Testimonial');

        $fieldDescriptorFactory = $this->createMock(FieldDescriptorFactoryInterface::class);
        $fieldDescriptorFactory->method('getFieldDescriptors')->willReturn(['id' => $idDescriptor] + $fieldDescriptors);

        $listBuilder = $this->createMock(DoctrineListBuilder::class);
        $listBuilder->method('execute')->willReturn($rows);
        $listBuilder->method('getCurrentPage')->willReturn(1);
        $listBuilder->method('getLimit')->willReturn(10);
        $listBuilder->method('count')->willReturn(\count($rows));

        $listBuilderFactory = $this->createMock(DoctrineListBuilderFactory::class);
        $listBuilderFactory->method('create')->willReturn($listBuilder);

        $webspaceManager = $this->createMock(WebspaceManagerInterface::class);
        $webspaceManager->method('getAllLocales')->willReturn(['de', 'en', 'nl']);

        $repository = $this->createMock(TestimonialDimensionContentRepository::class);
        $repository->method('findLocalizedDraftContentsByIds')->willReturn($contents);

        $mediaManager = $this->createMock(MediaManagerInterface::class);
        $mediaManager->method('getFormatUrls')->willReturn([]);

        $factory = new DoctrineListRepresentationFactory(
            $this->createMock(RestHelperInterface::class),
            $this->createMock(ListRestHelperInterface::class),
            $listBuilderFactory,
            $fieldDescriptorFactory,
            $webspaceManager,
            $repository,
            $mediaManager,
        );

        $representation = $factory->createDoctrineListRepresentation('testimonials', [], ['locale' => 'nl'], 'testimonials');

        return $representation->getData();
    }
}
