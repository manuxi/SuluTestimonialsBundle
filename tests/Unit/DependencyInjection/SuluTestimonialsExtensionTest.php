<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\DependencyInjection;

use Manuxi\SuluTestimonialsBundle\DependencyInjection\Configuration;
use Manuxi\SuluTestimonialsBundle\DependencyInjection\SuluTestimonialsExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\Yaml\Yaml;

class SuluTestimonialsExtensionTest extends TestCase
{
    public function testPrependKeepsTheDefaultLocaleOfTheProject(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extensionStub('framework'));
        // the project's config/packages are loaded before the bundles prepend theirs
        $container->loadFromExtension('framework', ['default_locale' => 'de']);

        (new SuluTestimonialsExtension())->prepend($container);

        $configs = $container->getExtensionConfig('framework');
        $projectConfig = \array_pop($configs);

        $this->assertSame(['default_locale' => 'de'], $projectConfig, 'the project config comes last and wins');

        $paths = [];
        foreach ($configs as $config) {
            $this->assertArrayNotHasKey('default_locale', $config, 'the bundle must not set the default locale');
            foreach ($config['translator']['paths'] ?? [] as $path) {
                $paths[] = \realpath($path);
            }
        }
        $this->assertContains(
            \realpath(\dirname(__DIR__, 3) . '/src/Resources/config/translations'),
            $paths,
            'the bundle still adds its translations'
        );
    }

    public function testUseStarWidgetIsStillAcceptedButDeprecated(): void
    {
        $deprecations = $this->collectDeprecations(function (): void {
            $config = (new Processor())->processConfiguration(
                new Configuration(),
                [['rating' => ['use_star_widget' => true]]]
            );

            $this->assertTrue($config['rating']['use_star_widget']);
        });

        $this->assertCount(1, $deprecations);
        $this->assertStringContainsString('use_star_widget', $deprecations[0]);
        $this->assertStringContainsString('no effect', $deprecations[0]);
    }

    public function testDefaultConfigTriggersNoDeprecation(): void
    {
        $defaultConfig = Yaml::parseFile(\dirname(__DIR__, 3) . '/src/Resources/config/packages/sulu_testimonials.yaml');

        $this->assertArrayNotHasKey('use_star_widget', $defaultConfig['sulu_testimonials']['rating']);

        $deprecations = $this->collectDeprecations(static function () use ($defaultConfig): void {
            (new Processor())->processConfiguration(new Configuration(), [$defaultConfig['sulu_testimonials']]);
            (new Processor())->processConfiguration(new Configuration(), []);
        });

        $this->assertSame([], $deprecations);
    }

    /**
     * @return string[]
     */
    private function collectDeprecations(callable $callback): array
    {
        $deprecations = [];
        \set_error_handler(static function (int $type, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, \E_USER_DEPRECATED);

        try {
            $callback();
        } finally {
            \restore_error_handler();
        }

        return $deprecations;
    }

    private function extensionStub(string $alias): Extension
    {
        return new class($alias) extends Extension {
            public function __construct(private readonly string $alias)
            {
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }

            public function getAlias(): string
            {
                return $this->alias;
            }
        };
    }
}
