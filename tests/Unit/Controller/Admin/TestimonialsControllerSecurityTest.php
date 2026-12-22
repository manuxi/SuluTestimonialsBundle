<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Tests\Unit\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Manuxi\SuluTestimonialsBundle\Admin\TestimonialsAdmin;
use Manuxi\SuluTestimonialsBundle\Common\DoctrineListRepresentationFactory;
use Manuxi\SuluTestimonialsBundle\Controller\Admin\TestimonialsController;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use PHPUnit\Framework\TestCase;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\SecurityBundle\EventListener\SuluSecurityListener;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Symfony\Component\HttpFoundation\Request;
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
            'copy locale' => ['copy_locale'],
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

    private function controllerWithoutConstructor(): TestimonialsController
    {
        return (new \ReflectionClass(TestimonialsController::class))->newInstanceWithoutConstructor();
    }

    private function controller(EntityManagerInterface $entityManager, SecurityCheckerInterface $securityChecker): TestimonialsController
    {
        return new TestimonialsController(
            $this->createStub(ViewHandlerInterface::class),
            $this->createStub(TokenStorageInterface::class),
            $this->createStub(FieldDescriptorFactoryInterface::class),
            $this->createStub(DoctrineListBuilderFactoryInterface::class),
            $this->createStub(RestHelperInterface::class),
            $this->createStub(ContentManagerInterface::class),
            $entityManager,
            $this->createStub(DoctrineListRepresentationFactory::class),
            $this->createStub(DomainEventCollectorInterface::class),
            $this->createStub(TrashManagerInterface::class),
            $this->createStub(ContentWorkflowInterface::class),
            $securityChecker,
        );
    }
}
