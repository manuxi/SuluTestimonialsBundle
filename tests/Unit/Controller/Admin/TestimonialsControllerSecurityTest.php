<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Manuxi\SuluTestimonialsBundle\Admin\TestimonialsAdmin;
use Manuxi\SuluTestimonialsBundle\Common\DoctrineListRepresentationFactory;
use Manuxi\SuluTestimonialsBundle\Controller\Admin\TestimonialsController;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Entity\TestimonialDimensionContent;
use Manuxi\SuluTestimonialsBundle\Repository\TestimonialRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Component\Rest\Exception\MissingParameterException;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WebspaceInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * The admin API of testimonials is only open to roles with the testimonials permission.
 * Sulu checks it in the SuluSecurityListener, but only for controllers with the SecuredControllerInterface.
 */
class TestimonialsControllerSecurityTest extends TestCase
{
    public function testControllerIsSecured(): void
    {
        $this->assertTrue(
            is_subclass_of(TestimonialsController::class, SecuredControllerInterface::class),
            'the controller must implement the SecuredControllerInterface, otherwise Sulu checks no permissions'
        );
    }

    public function testSecurityContextIsTheOneOfTheAdmin(): void
    {
        $controller = $this->controllerWithoutConstructor();

        $this->assertSame('sulu.testimonials.testimonials', $controller->getSecurityContext());
        $this->assertArrayHasKey(
            $controller->getSecurityContext(),
            $this->adminSecurityContexts(),
            'the context must be one the role management offers'
        );
    }

    public function testAdminOffersAllPermissionsTheApiChecks(): void
    {
        $this->assertSame(
            [PermissionTypes::VIEW, PermissionTypes::ADD, PermissionTypes::EDIT, PermissionTypes::DELETE, PermissionTypes::LIVE],
            $this->adminSecurityContexts()[Testimonial::SECURITY_CONTEXT]
        );
    }

    public function testLocaleComesFromTheQueryWithTheRequestLocaleAsFallback(): void
    {
        $controller = $this->controllerWithoutConstructor();

        $this->assertSame('de', $controller->getLocale(new Request(['locale' => 'de'])));

        $request = new Request();
        $request->setLocale('fr');
        $this->assertSame('fr', $controller->getLocale($request));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function listenerProvider(): array
    {
        return [
            'list' => ['cgetAction', 'GET', PermissionTypes::VIEW],
            'read' => ['getAction', 'GET', PermissionTypes::VIEW],
            'versions' => ['getVersionsAction', 'GET', PermissionTypes::VIEW],
            'create' => ['postAction', 'POST', PermissionTypes::ADD],
            'update' => ['putAction', 'PUT', PermissionTypes::EDIT],
            'delete' => ['deleteAction', 'DELETE', PermissionTypes::DELETE],
            'trigger' => ['postTriggerAction', 'POST', PermissionTypes::EDIT],
        ];
    }

    /**
     * @dataProvider listenerProvider
     */
    public function testSuluSecurityListenerChecksTheTestimonialsContext(string $action, string $method, string $permission): void
    {
        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->once())
            ->method('checkPermission')
            ->with(
                $this->callback(static fn (SecurityCondition $condition): bool => 'sulu.testimonials.testimonials' === $condition->getSecurityContext()
                    && 'de' === $condition->getLocale()),
                $permission
            )
            ->willThrowException(new AccessDeniedException());

        $event = new ControllerEvent(
            $this->createStub(HttpKernelInterface::class),
            [$this->controllerWithoutConstructor(), $action],
            Request::create('/admin/api/testimonials?locale=de', $method),
            HttpKernelInterface::MAIN_REQUEST
        );

        $this->expectException(AccessDeniedException::class);
        (new SuluSecurityListener($securityChecker))->onKernelController($event);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function liveActionProvider(): array
    {
        return [
            'publish' => ['publish'],
            'unpublish' => ['unpublish'],
            'remove draft' => ['remove_draft'],
        ];
    }

    /**
     * @dataProvider liveActionProvider
     */
    public function testLiveActionsNeedTheLivePermission(string $action): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('getRepository');

        $this->expectException(AccessDeniedException::class);
        $this->controller($entityManager, $this->deniedLiveChecker())
            ->postTriggerAction('uuid-1', new Request(['action' => $action, 'locale' => 'de']));
    }

    public function testCreateAndPublishNeedsTheLivePermission(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('persist');
        $entityManager->expects($this->never())->method('flush');

        $this->expectException(AccessDeniedException::class);
        $this->controller($entityManager, $this->deniedLiveChecker())
            ->postAction(new Request(['action' => 'publish', 'locale' => 'de']));
    }

    public function testSaveAndPublishNeedsTheLivePermission(): void
    {
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('getRepository');
        $entityManager->expects($this->never())->method('flush');

        $this->expectException(AccessDeniedException::class);
        $this->controller($entityManager, $this->deniedLiveChecker())
            ->putAction(new Request(['action' => 'publish', 'locale' => 'de']), 'uuid-1');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherActionProvider(): array
    {
        return [
            'restore' => ['restore'],
        ];
    }

    /**
     * @dataProvider otherActionProvider
     */
    public function testOtherTriggerActionsNeedNoExtraPermission(string $action): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willThrowException(new \LogicException('reached the action'));

        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->never())->method('checkPermission');

        $this->expectExceptionMessage('reached the action');
        $this->controller($entityManager, $securityChecker)
            ->postTriggerAction('uuid-1', new Request(['action' => $action, 'locale' => 'de']));
    }

    /**
     * @return array<string, array{string, string[], mixed, array<string, string[]>}>
     */
    public static function copyLocaleProvider(): array
    {
        $urlWithParentPage = ['page' => ['uuid' => 'page-1', 'path' => '/references'], 'suffix' => '/from-example'];
        // the webspaces are never copied, as in Sulu's CopyLocaleArticleMessageHandler
        $keepWebspaces = ['ignoredAttributes' => ['mainWebspace', 'additionalWebspaces']];
        $keepWebspacesAndLeaveOutUrl = ['ignoredAttributes' => ['mainWebspace', 'additionalWebspaces', 'url']];

        return [
            'direct API call with another target locale' => ['en', ['en'], $urlWithParentPage, $keepWebspaces],
            'several target locales, comma separated' => [' en, fr,,en ', ['en', 'fr'], $urlWithParentPage, $keepWebspaces],
            'route without parent page, one target locale' => ['en', ['en'], null, $keepWebspacesAndLeaveOutUrl],
            'route without parent page, several target locales' => ['en,fr', ['en', 'fr'], null, $keepWebspacesAndLeaveOutUrl],
            'empty url from old data' => ['en', ['en'], '', $keepWebspacesAndLeaveOutUrl],
        ];
    }

    /**
     * copy_locale writes into the target locales: the listener only checks Edit in the locale of the request.
     * As in the Sulu 2 version, every target locale gets its own copy. The url is copied as in Sulu's
     * CopyLocalePageMessageHandler, unless the source route cannot be normalized (no parent page): then it is left out
     * as in Sulu's CopyPageMessageHandler, so the mandatory route does not fail. The webspaces are never copied.
     *
     * @dataProvider copyLocaleProvider
     *
     * @param string[]                $expectedLocales
     * @param array<string, string[]> $expectedOptions
     */
    public function testCopyLocaleChecksAndCopiesEveryTargetLocale(
        string $dest,
        array $expectedLocales,
        mixed $sourceUrl,
        array $expectedOptions,
    ): void {
        $checked = [];
        $securityChecker = $this->createStub(SecurityCheckerInterface::class);
        $securityChecker->method('checkPermission')->willReturnCallback(
            static function (SecurityCondition $condition, string $permission) use (&$checked): bool {
                $checked[] = [$condition->getSecurityContext(), $condition->getLocale(), $permission];

                return true;
            }
        );

        $source = $this->createStub(DimensionContentInterface::class);
        $requested = $this->createStub(DimensionContentInterface::class);
        $resolved = [];
        $copied = [];
        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->method('resolve')->willReturnCallback(
            static function (Testimonial $testimonial, array $dimensionAttributes) use (&$resolved, $source, $requested): DimensionContentInterface {
                $resolved[] = $dimensionAttributes;

                return 1 === \count($resolved) ? $source : $requested;
            }
        );
        $contentManager->method('normalize')->willReturnCallback(
            static fn (DimensionContentInterface $dimensionContent): array => $dimensionContent === $source
                ? ['title' => 'From example', 'url' => $sourceUrl]
                : ['locale' => 'de'],
        );
        $contentManager->method('copy')->willReturnCallback(
            function (Testimonial $sourceEntity, array $sourceAttributes, Testimonial $target, array $targetAttributes, array $options) use (&$copied): DimensionContentInterface {
                $copied[] = [$sourceAttributes, $targetAttributes, $options];

                return $this->createStub(DimensionContentInterface::class);
            }
        );

        $entityManager = $this->entityManagerFindingTestimonial();
        $entityManager->expects($this->once())->method('flush');

        $response = $this->controller($entityManager, $securityChecker, $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => 'de', 'src' => 'nl', 'dest' => $dest]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(
            \array_merge(
                [[Testimonial::SECURITY_CONTEXT, 'nl', PermissionTypes::VIEW]],
                \array_map(static fn (string $locale): array => [Testimonial::SECURITY_CONTEXT, $locale, PermissionTypes::EDIT], $expectedLocales),
            ),
            $checked,
        );
        $this->assertSame(
            \array_map(
                static fn (string $locale): array => [['stage' => 'draft', 'locale' => 'nl'], ['stage' => 'draft', 'locale' => $locale], $expectedOptions],
                $expectedLocales,
            ),
            $copied,
        );
        // the source draft to decide about the url, then the testimonial in the locale of the request for the response
        $this->assertSame([['stage' => 'draft', 'locale' => 'nl'], ['stage' => 'draft', 'locale' => 'de']], $resolved);
    }

    /**
     * The normalized attributes come from the getters: "mainWebspace" must match, or the webspace of the source locale
     * would be copied after all. "additionalWebspaces" only exists on Sulu's article dimension; it is ignored as in
     * Sulu's CopyLocaleArticleMessageHandler and has no effect here.
     */
    public function testTheIgnoredWebspaceAttributeMatchesTheDimensionContent(): void
    {
        $this->assertTrue(\is_subclass_of(TestimonialDimensionContent::class, WebspaceInterface::class));
        $this->assertTrue(\method_exists(TestimonialDimensionContent::class, 'getMainWebspace'));
    }

    public function testCopyLocaleCopiesNothingWithoutEditInOneTargetLocale(): void
    {
        $securityChecker = $this->createStub(SecurityCheckerInterface::class);
        $securityChecker->method('checkPermission')->willReturnCallback(
            static function (SecurityCondition $condition): bool {
                if ('fr' === $condition->getLocale()) {
                    throw new AccessDeniedException();
                }

                return true;
            }
        );

        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->expects($this->never())->method('copy');

        $this->expectException(AccessDeniedException::class);
        $this->controller($this->entityManagerFindingTestimonial(), $securityChecker, $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => 'de', 'src' => 'de', 'dest' => 'en,fr']));
    }

    public function testCopyLocaleNeedsViewInTheSourceLocale(): void
    {
        $securityChecker = $this->createStub(SecurityCheckerInterface::class);
        $securityChecker->method('checkPermission')->willReturnCallback(
            static function (SecurityCondition $condition, string $permission): bool {
                if ('nl' === $condition->getLocale() && PermissionTypes::VIEW === $permission) {
                    throw new AccessDeniedException();
                }

                return true;
            }
        );

        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->expects($this->never())->method('copy');

        $this->expectException(AccessDeniedException::class);
        $this->controller($this->entityManagerFindingTestimonial(), $securityChecker, $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => 'de', 'src' => 'nl', 'dest' => 'de']));
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function missingTargetLocaleProvider(): array
    {
        return [
            'no dest' => [['src' => 'de']],
            'empty dest' => [['src' => 'de', 'dest' => ' , ']],
        ];
    }

    /**
     * dest is required, as in the Sulu 2 version. Sulu answers a MissingParameterException with 400 (sulu_core, fos_rest
     * exception codes).
     *
     * @dataProvider missingTargetLocaleProvider
     *
     * @param array<string, string> $query
     */
    public function testCopyLocaleWithoutTargetLocaleCopiesNothing(array $query): void
    {
        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->expects($this->never())->method('copy');

        $this->expectException(MissingParameterException::class);
        $this->expectExceptionMessage('Missing parameter dest');
        $this->controller($this->entityManagerFindingTestimonial(), $this->createStub(SecurityCheckerInterface::class), $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => 'de'] + $query));
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function missingSourceLocaleProvider(): array
    {
        return [
            'no src' => [[]],
            'empty src' => [['src' => '']],
            'blank src' => [['src' => ' ']],
        ];
    }

    /**
     * Without src the locale of the request is the source, as in the Sulu 2 version and in Sulu's page and article API.
     *
     * @dataProvider missingSourceLocaleProvider
     *
     * @param array<string, string> $query
     */
    public function testCopyLocaleWithoutSourceLocaleCopiesFromTheLocaleOfTheRequest(array $query): void
    {
        $checked = [];
        $securityChecker = $this->createStub(SecurityCheckerInterface::class);
        $securityChecker->method('checkPermission')->willReturnCallback(
            static function (SecurityCondition $condition, string $permission) use (&$checked): bool {
                $checked[] = [$condition->getLocale(), $permission];

                return true;
            }
        );

        $sources = [];
        $contentManager = $this->createStub(ContentManagerInterface::class);
        $contentManager->method('resolve')->willReturn($this->createStub(DimensionContentInterface::class));
        $contentManager->method('normalize')->willReturn([]);
        $contentManager->method('copy')->willReturnCallback(
            function (Testimonial $source, array $sourceAttributes) use (&$sources): DimensionContentInterface {
                $sources[] = $sourceAttributes;

                return $this->createStub(DimensionContentInterface::class);
            }
        );

        $response = $this->controller($this->entityManagerFindingTestimonial(), $securityChecker, $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => 'de', 'dest' => 'en'] + $query));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([['de', PermissionTypes::VIEW], ['en', PermissionTypes::EDIT]], $checked);
        $this->assertSame([['stage' => 'draft', 'locale' => 'de']], $sources);
    }

    /**
     * Without src the locale of the request is the source: when that is empty too, Sulu answers 400.
     */
    public function testCopyLocaleWithoutSourceLocaleAndLocaleCopiesNothing(): void
    {
        $contentManager = $this->createMock(ContentManagerInterface::class);
        $contentManager->expects($this->never())->method('copy');

        $this->expectException(MissingParameterException::class);
        $this->expectExceptionMessage('Missing parameter locale');
        $this->controller($this->entityManagerFindingTestimonial(), $this->createStub(SecurityCheckerInterface::class), $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => '', 'dest' => 'en']));
    }

    /**
     * The response is resolved in a locale that was checked: without a locale in the request, in the source locale.
     */
    public function testCopyLocaleWithoutLocaleAnswersInTheSourceLocale(): void
    {
        $resolved = [];
        $contentManager = $this->createStub(ContentManagerInterface::class);
        $contentManager->method('resolve')->willReturnCallback(
            function (Testimonial $testimonial, array $dimensionAttributes) use (&$resolved): DimensionContentInterface {
                $resolved[] = $dimensionAttributes;

                return $this->createStub(DimensionContentInterface::class);
            }
        );
        $contentManager->method('normalize')->willReturn([]);
        $contentManager->method('copy')->willReturn($this->createStub(DimensionContentInterface::class));

        $response = $this->controller($this->entityManagerFindingTestimonial(), $this->createStub(SecurityCheckerInterface::class), $contentManager)
            ->postTriggerAction('uuid-1', new Request(['action' => 'copy_locale', 'locale' => '', 'src' => 'nl', 'dest' => 'en']));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame([['stage' => 'draft', 'locale' => 'nl'], ['stage' => 'draft', 'locale' => 'nl']], $resolved);
    }

    public function testSavingWithoutPublishNeedsNoExtraPermission(): void
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willThrowException(new \LogicException('reached the action'));

        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->never())->method('checkPermission');

        $this->expectExceptionMessage('reached the action');
        $this->controller($entityManager, $securityChecker)
            ->putAction(new Request(['locale' => 'de']), 'uuid-1');
    }

    private function deniedLiveChecker(): SecurityCheckerInterface
    {
        $securityChecker = $this->createMock(SecurityCheckerInterface::class);
        $securityChecker->expects($this->once())
            ->method('checkPermission')
            ->with(
                $this->callback(static fn (SecurityCondition $condition): bool => 'sulu.testimonials.testimonials' === $condition->getSecurityContext()
                    && 'de' === $condition->getLocale()),
                PermissionTypes::LIVE
            )
            ->willThrowException(new AccessDeniedException());

        return $securityChecker;
    }

    /**
     * @return array<string, string[]>
     */
    private function adminSecurityContexts(): array
    {
        /** @var TestimonialsAdmin $admin */
        $admin = (new \ReflectionClass(TestimonialsAdmin::class))->newInstanceWithoutConstructor();
        $contexts = $admin->getSecurityContexts();

        return $contexts[TestimonialsAdmin::SULU_ADMIN_SECURITY_SYSTEM]['Testimonials'];
    }

    /**
     * @return EntityManagerInterface&MockObject
     */
    private function entityManagerFindingTestimonial(): EntityManagerInterface
    {
        $repository = $this->createStub(TestimonialRepository::class);
        $repository->method('findById')->willReturn(new Testimonial('uuid-1'));

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return $entityManager;
    }

    private function controllerWithoutConstructor(): TestimonialsController
    {
        return (new \ReflectionClass(TestimonialsController::class))->newInstanceWithoutConstructor();
    }

    private function controller(
        EntityManagerInterface $entityManager,
        SecurityCheckerInterface $securityChecker,
        ?ContentManagerInterface $contentManager = null,
    ): TestimonialsController {
        $viewHandler = $this->createStub(ViewHandlerInterface::class);
        $viewHandler->method('handle')->willReturn(new Response());

        return new TestimonialsController(
            $viewHandler,
            $this->createStub(TokenStorageInterface::class),
            $this->createStub(FieldDescriptorFactoryInterface::class),
            $this->createStub(DoctrineListBuilderFactoryInterface::class),
            $this->createStub(RestHelperInterface::class),
            $contentManager ?? $this->createStub(ContentManagerInterface::class),
            $entityManager,
            $this->createStub(DoctrineListRepresentationFactory::class),
            $this->createStub(DomainEventCollectorInterface::class),
            $this->createStub(TrashManagerInterface::class),
            $this->createStub(ContentWorkflowInterface::class),
            $securityChecker,
        );
    }
}
