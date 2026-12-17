<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\DependencyInjection;

use Manuxi\SuluTestimonialsBundle\Dashboard\OpenTestimonialsProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The service file for the tile "Open drafts" of the dashboard bundle: the provider is autoconfigured (so the tile finds
 * it) and gets the repository of the testimonials and Sulu's user repository.
 */
class OpenItemsProviderServiceTest extends TestCase
{
    public function testTheProviderIsAutoconfiguredWithRepositoryAndUsers(): void
    {
        $container = new ContainerBuilder();
        (new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../../src/Resources/config')))->load('dashboard-open-items.yaml');

        $definition = $container->getDefinition(OpenTestimonialsProvider::class);

        $this->assertTrue($definition->isAutoconfigured());
        $this->assertSame(
            ['Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository', 'sulu.repository.user'],
            array_map(static fn (Reference $reference): string => (string) $reference, $definition->getArguments()),
        );
    }
}
