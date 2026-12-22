<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\DependencyInjection;

use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Entity\TestimonialDimensionContent;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialDimensionContentRepository;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{

    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('sulu_testimonials');
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->arrayNode('rating')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('max_value')
                            ->defaultValue(5)
                            ->info('Maximum rating value: 5 or 10')
                            ->validate()
                                ->ifNotInArray([5, 10])
                                ->thenInvalid('max_value must be either 5 or 10')
                            ->end()
                        ->end()
                        ->integerNode('default_value')
                            ->defaultValue(3)
                            ->info('Default rating value')
                        ->end()
                        ->booleanNode('use_star_symbols')
                            ->defaultValue(false)
                            ->info('Use star symbols (★⯪☆) in dropdown')
                        ->end()
                        // There is no star widget: the option never had an effect. It is only accepted so existing
                        // configurations keep working, and will be removed in the next major version.
                        ->booleanNode('use_star_widget')
                            ->defaultValue(false)
                            ->info('Deprecated, has no effect')
                            ->setDeprecated('manuxi/sulu-testimonials-bundle', '1.11.1', 'The "%path%.%node%" option has no effect and will be removed, use "use_star_symbols" for stars in the rating dropdown.')
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('objects')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->arrayNode('testimonial')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('model')->defaultValue(Testimonial::class)->end()
                                ->scalarNode('repository')->defaultValue(TestimonialRepository::class)->end()
                            ->end()
                        ->end()
                        ->arrayNode('testimonial_dimension_content')
                            ->addDefaultsIfNotSet()
                            ->children()
                                ->scalarNode('model')->defaultValue(TestimonialDimensionContent::class)->end()
                                ->scalarNode('repository')->defaultValue(TestimonialDimensionContentRepository::class)->end()
                            ->end()
                        ->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
