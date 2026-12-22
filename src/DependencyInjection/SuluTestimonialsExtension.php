<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\DependencyInjection;

use Manuxi\SuluTestimonialsBundle\Admin\TestimonialsAdmin;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialDimensionContentRepository;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;
use Sulu\Bundle\PersistenceBundle\DependencyInjection\PersistenceExtensionTrait;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;
use Symfony\Component\Yaml\Yaml;

class SuluTestimonialsExtension extends Extension implements PrependExtensionInterface
{
    use PersistenceExtensionTrait;

    /**
     * @throws \Exception
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        // Set rating parameters
        $container->setParameter('sulu_testimonials.rating.max_value', $config['rating']['max_value']);
        $container->setParameter('sulu_testimonials.rating.default_value', $config['rating']['default_value']);
        $container->setParameter('sulu_testimonials.rating.use_star_symbols', $config['rating']['use_star_symbols']);
        $container->setParameter('sulu_testimonials.rating.use_star_widget', $config['rating']['use_star_widget']);

        $yamlLoader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $yamlLoader->load('services.yaml');
        $yamlLoader->load('controller.yaml');

        // tools for the Sulu MCP server, only if sulu/mcp-bundle is installed
        if (class_exists(\Mcp\Capability\Attribute\McpTool::class) && class_exists(\Sulu\Mcp\Domain\Security\RequiresPermission::class)) {
            $yamlLoader->load('services-mcp.yaml');
        }

        // scheduled publish/unpublish tasks, only if sulu/automation-bundle is installed
        if (interface_exists(\Sulu\Bundle\AutomationBundle\TaskHandler\AutomationTaskHandlerInterface::class)) {
            $yamlLoader->load('services-automation.yaml');
        }

        // dashboard tile, only if manuxi/sulu-dashboard-bundle is installed (optional, see composer "suggest")
        if (ContainerBuilder::willBeAvailable('manuxi/sulu-dashboard-bundle', 'Manuxi\SuluDashboardBundle\Widget\DashboardWidgetInterface', ['manuxi/sulu-testimonials-bundle'])) {
            $yamlLoader->load('dashboard.yaml');
        }

        // testimonials in the tile "Open drafts", only with a dashboard bundle that has the extension point (1.8 and later)
        if (ContainerBuilder::willBeAvailable('manuxi/sulu-dashboard-bundle', 'Manuxi\SuluDashboardBundle\Widget\OpenItemsProviderInterface', ['manuxi/sulu-testimonials-bundle'])) {
            $yamlLoader->load('dashboard-open-items.yaml');
        }

        $this->configurePersistence($config['objects'], $container);

        // PersistenceExtensionTrait creates EntityManager/ClassMetadata repositories,
        // whereas these repositories are Doctrine repository services and require a
        // ManagerRegistry. Keep Sulu's conventional service ids as aliases to the
        // tagged ServiceEntityRepository services.
        $container->setAlias('sulu.repository.testimonial', TestimonialRepository::class)->setPublic(true);
        $container->setAlias('sulu.repository.testimonial_dimension_content', TestimonialDimensionContentRepository::class)->setPublic(true);
    }

    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('doctrine')) {
            $container->prependExtensionConfig(
                'doctrine',
                [
                    'orm' => [
                        'mappings' => [
                            'SuluTestimonialsBundle' => [
                                'type' => 'xml',
                                'dir' => __DIR__ . '/../Resources/config/doctrine',
                                'prefix' => 'Manuxi\SuluTestimonialsBundle\Entity',
                                'alias' => 'SuluTestimonialsBundle',
                            ],
                        ],
                    ],
                ]
            );
        }

        // Load bundle default configuration if project hasn't defined rating config
        if ($container->hasExtension('sulu_testimonials')) {
            $configs = $container->getExtensionConfig('sulu_testimonials');

            $hasProjectConfig = false;
            foreach ($configs as $config) {
                if (isset($config['rating'])) {
                    $hasProjectConfig = true;
                    break;
                }
            }

            if (!$hasProjectConfig) {
                $defaultConfigFile = __DIR__ . '/../Resources/config/packages/sulu_testimonials.yaml';
                if (file_exists($defaultConfigFile)) {
                    $defaultConfig = Yaml::parseFile($defaultConfigFile);

                    if (isset($defaultConfig['sulu_testimonials'])) {
                        $container->prependExtensionConfig('sulu_testimonials', $defaultConfig['sulu_testimonials']);
                    }
                }
            }
        }

        if ($container->hasExtension('sulu_search')) {
            $container->prependExtensionConfig(
                'sulu_search',
                [
                    'admin' => [
                        'resources' => [
                            Testimonial::RESOURCE_KEY => [
                                'name' => 'sulu_testimonials.testimonials',
                                'icon' => 'su-comment',
                                'route' => [
                                    'name' => TestimonialsAdmin::EDIT_FORM_VIEW,
                                    'resultToRoute' => [
                                        'resourceId' => 'id',
                                        'locale' => 'locale',
                                    ],
                                ],
                                'securityContext' => Testimonial::SECURITY_CONTEXT,
                            ],
                        ],
                    ],
                ],
            );
        }

        if ($container->hasExtension('sulu_seo')) {
            $container->prependExtensionConfig(
                'sulu_seo',
                [
                    'content' => [
                        'types' => [
                            Testimonial::TEMPLATE_TYPE => [
                                'template_driver' => true,
                            ],
                        ],
                    ],
                ]
            );
        }

        if ($container->hasExtension('sulu_excerpt')) {
            $container->prependExtensionConfig(
                'sulu_excerpt',
                [
                    'content' => [
                        'types' => [
                            Testimonial::TEMPLATE_TYPE => [
                                'template_driver' => true,
                            ],
                        ],
                    ],
                ]
            );
        }

        if ($container->hasExtension('sulu_admin')) {
            $container->prependExtensionConfig(
                'sulu_admin',
                [
                    'lists' => [
                        'directories' => [
                            __DIR__ . '/../Resources/config/lists',
                        ],
                    ],
                    'forms' => [
                        'directories' => [
                            __DIR__ . '/../Resources/config/forms',
                        ],
                    ],
                    'templates' => [
                        Testimonial::TEMPLATE_TYPE => [
                            'default_type' => Testimonial::TEMPLATE_TYPE,
                            'directories' => [
                                __DIR__ . '/../Resources/config/templates/testimonials',
                            ],
                        ],
                    ],
                    'resources' => [
                        'testimonials' => [
                            'routes' => [
                                'list' => 'sulu_testimonials.get_testimonials',
                                'detail' => 'sulu_testimonials.get_testimonial',
                            ],
                        ],
                        'testimonials_versions' => [
                            'routes' => [
                                'list' => 'sulu_testimonials.get_testimonial_versions',
                                'detail' => 'sulu_testimonials.get_testimonial',
                            ],
                        ],
                        'testimonials-settings' => [
                            'routes' => [
                                'detail' => 'sulu_testimonials.get_testimonials-settings',
                            ],
                        ],
                    ],
                    'field_type_options' => [
                        'selection' => [
                            'testimonial_selection' => [
                                'default_type' => 'list_overlay',
                                'resource_key' => Testimonial::RESOURCE_KEY,
                                'view' => [
                                    'name' => TestimonialsAdmin::EDIT_FORM_VIEW,
                                    'result_to_view' => [
                                        'id' => 'id',
                                    ],
                                ],
                                'types' => [
                                    'list_overlay' => [
                                        'adapter' => 'table',
                                        'list_key' => Testimonial::LIST_KEY_PUBLISHED,
                                        'display_properties' => [
                                            'title',
                                        ],
                                        'icon' => 'su-filter',
                                        'label' => 'sulu_testimonials.testimonials_selection_label',
                                        'overlay_title' => 'sulu_testimonials.select_testimonials',
                                    ],
                                ],
                            ],
                        ],
                        'single_selection' => [
                            'single_testimonial_selection' => [
                                'default_type' => 'list_overlay',
                                'resource_key' => Testimonial::RESOURCE_KEY,
                                'view' => [
                                    'name' => TestimonialsAdmin::EDIT_FORM_VIEW,
                                    'result_to_view' => [
                                        'id' => 'id',
                                    ],
                                ],
                                'types' => [
                                    'list_overlay' => [
                                        'adapter' => 'table',
                                        'list_key' => Testimonial::LIST_KEY_PUBLISHED,
                                        'display_properties' => [
                                            'title',
                                        ],
                                        'icon' => 'su-filter',
                                        'empty_text' => 'sulu_testimonials.no_testimonial_selected',
                                        'overlay_title' => 'sulu_testimonials.select_testimonials',
                                    ],
                                    'auto_complete' => [
                                        'display_property' => 'title',
                                        'search_properties' => [
                                            'name',
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]
            );
        }

        // Prepend, so the project's own framework config (default_locale, translator) keeps winning.
        $container->prependExtensionConfig('framework', [
            'translator' => ['paths' => [__DIR__ . '/../Resources/config/translations/']],
        ]);
    }
}