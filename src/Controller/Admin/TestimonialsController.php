<?php

declare(strict_types=1);

namespace Manuxi\SuluTestimonialsBundle\Controller\Admin;

use Doctrine\ORM\EntityManagerInterface;
use FOS\RestBundle\View\ViewHandlerInterface;
use Manuxi\SuluTestimonialsBundle\Common\DoctrineListRepresentationFactory;
use Manuxi\SuluTestimonialsBundle\Domain\Event\TestimonialCreatedEvent;
use Manuxi\SuluTestimonialsBundle\Domain\Event\TestimonialModifiedEvent;
use Manuxi\SuluTestimonialsBundle\Domain\Event\TestimonialPublishedEvent;
use Manuxi\SuluTestimonialsBundle\Domain\Event\TestimonialRemovedEvent;
use Manuxi\SuluTestimonialsBundle\Domain\Event\TestimonialUnpublishedEvent;
use Manuxi\SuluTestimonialsBundle\Entity\Testimonial;
use Manuxi\SuluTestimonialsBundle\Entity\TestimonialDimensionContent;
use Sulu\Bundle\ActivityBundle\Application\Collector\DomainEventCollectorInterface;
use Sulu\Bundle\TrashBundle\Application\TrashManager\TrashManagerInterface;
use Sulu\Component\Rest\AbstractRestController;
use Sulu\Component\Rest\Exception\MissingParameterException;
use Sulu\Component\Rest\Exception\RestException;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilder;
use Sulu\Component\Rest\ListBuilder\Doctrine\DoctrineListBuilderFactoryInterface;
use Sulu\Component\Rest\ListBuilder\Doctrine\FieldDescriptor\DoctrineFieldDescriptorInterface;
use Sulu\Component\Rest\ListBuilder\Metadata\FieldDescriptorFactoryInterface;
use Sulu\Component\Rest\ListBuilder\PaginatedRepresentation;
use Sulu\Component\Rest\RestHelperInterface;
use Sulu\Component\Security\Authorization\PermissionTypes;
use Sulu\Component\Security\Authorization\SecurityCheckerInterface;
use Sulu\Component\Security\Authorization\SecurityCondition;
use Sulu\Component\Security\SecuredControllerInterface;
use Sulu\Content\Application\ContentManager\ContentManagerInterface;
use Sulu\Content\Application\ContentWorkflow\ContentWorkflowInterface;
use Sulu\Content\Domain\Model\DimensionContentInterface;
use Sulu\Content\Domain\Model\WorkflowInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

#[Route('/admin/api')]
class TestimonialsController extends AbstractRestController implements SecuredControllerInterface
{
    /**
     * Permissions the request method based check of the SuluSecurityListener does not cover:
     * these actions change the live content.
     */
    private const ACTION_PERMISSIONS = [
        'publish' => PermissionTypes::LIVE,
        'unpublish' => PermissionTypes::LIVE,
        'remove_draft' => PermissionTypes::LIVE,
    ];

    public function __construct(
        ViewHandlerInterface $viewHandler,
        TokenStorageInterface $tokenStorage,
        private readonly FieldDescriptorFactoryInterface $fieldDescriptorFactory,
        private readonly DoctrineListBuilderFactoryInterface $listBuilderFactory,
        private readonly RestHelperInterface $restHelper,
        private readonly ContentManagerInterface $contentManager,
        private readonly EntityManagerInterface $entityManager,
        private readonly DoctrineListRepresentationFactory $doctrineListRepresentationFactory,
        private readonly DomainEventCollectorInterface $domainEventCollector,
        private readonly TrashManagerInterface $trashManager,
        private readonly ContentWorkflowInterface $contentWorkflow,
        private readonly SecurityCheckerInterface $securityChecker,
    ) {
        parent::__construct($viewHandler, $tokenStorage);
    }

    #[Route(
        path: '/testimonials.{_format}',
        name: 'sulu_testimonials.get_testimonials',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['GET']
    )]
    public function cgetAction(Request $request): Response
    {
        $limit = $request->query->getInt('limit', 10);
        $page = $request->query->getInt('page', 1);
        $listKey = Testimonial::LIST_KEY;

        $listRepresentation = $this->doctrineListRepresentationFactory->createDoctrineListRepresentation(
            Testimonial::RESOURCE_KEY,
            [],
            $request->query->all(),
            $listKey
        );

        return $this->handleView($this->view($listRepresentation));
    }

    #[Route(
        path: '/testimonials/{id}.{_format}',
        name: 'sulu_testimonials.get_testimonial',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['GET']
    )]
    public function getAction(Request $request, string $id): Response
    {
        /** @var Testimonial|null $testimonial */
        $testimonial = $this->entityManager->getRepository(Testimonial::class)->findById($id);

        if (!$testimonial) {
            throw new NotFoundHttpException();
        }

        $dimensionAttributes = $this->getDimensionAttributes($request);
        $dimensionContent = $this->contentManager->resolve($testimonial, $dimensionAttributes);

        return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent)));
    }

    #[Route(
        path: '/testimonials.{_format}',
        name: 'sulu_testimonials.post_testimonial',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['POST']
    )]
    public function postAction(Request $request): Response
    {
        $this->checkActionPermission($request);

        $testimonial = new Testimonial();

        $data = $this->getData($request);
        $dimensionAttributes = $this->getDimensionAttributes($request);

        $this->entityManager->persist($testimonial);

        /** @var TestimonialDimensionContent $dimensionContent */
        $dimensionContent = $this->contentManager->persist($testimonial, $data, $dimensionAttributes);

        $this->entityManager->flush();

        $this->domainEventCollector->collect(new TestimonialCreatedEvent($testimonial, $data));

        if ('publish' === $request->query->get('action')) {
            $this->contentWorkflow->apply(
                $testimonial,
                ['locale' => $dimensionAttributes['locale']],
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH
            );
            $dimensionContent = $this->contentManager->resolve($testimonial, $dimensionAttributes);
            $this->entityManager->flush();
            $this->domainEventCollector->collect(new TestimonialPublishedEvent($testimonial, $data));
        }

        return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent), 201));
    }

    #[Route(
        path: '/testimonials/{id}.{_format}',
        name: 'sulu_testimonials.post_testimonial_trigger',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['POST']
    )]
    public function postTriggerAction(string $id, Request $request): Response
    {
        $this->checkActionPermission($request);

        /** @var Testimonial|null $testimonial */
        $testimonial = $this->entityManager->getRepository(Testimonial::class)->findById($id);

        if (!$testimonial) {
            throw new NotFoundHttpException();
        }

        $dimensionAttributes = $this->getDimensionAttributes($request);
        $action = $request->query->get('action');

        switch ($action) {
            case 'copy_locale':
                // as in the Sulu 2 version: dest may list several locales, comma separated
                $srcLocale = $this->getSrcLocale($request);
                $destLocales = $this->getDestLocales($request);

                // the security listener only checks the locale of the request
                $this->securityChecker->checkPermission(
                    new SecurityCondition($this->getSecurityContext(), $srcLocale),
                    PermissionTypes::VIEW,
                );
                foreach ($destLocales as $destLocale) {
                    $this->securityChecker->checkPermission(
                        new SecurityCondition($this->getSecurityContext(), $destLocale),
                        PermissionTypes::EDIT,
                    );
                }

                $copyOptions = $this->getCopyLocaleOptions($testimonial, $srcLocale);
                foreach ($destLocales as $destLocale) {
                    $this->contentManager->copy(
                        $testimonial,
                        [
                            'stage' => DimensionContentInterface::STAGE_DRAFT,
                            'locale' => $srcLocale,
                        ],
                        $testimonial,
                        [
                            'stage' => DimensionContentInterface::STAGE_DRAFT,
                            'locale' => $destLocale,
                        ],
                        $copyOptions,
                    );
                }

                $this->entityManager->flush();
                // the locale of the request, or the source locale checked for view above when the request has none
                $dimensionContent = $this->contentManager->resolve($testimonial, [
                    'stage' => DimensionContentInterface::STAGE_DRAFT,
                    'locale' => $this->getLocale($request) ?? $srcLocale,
                ]);

                return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent)));

            case 'unpublish':
                $this->contentWorkflow->apply(
                    $testimonial,
                    ['locale' => $dimensionAttributes['locale']],
                    WorkflowInterface::WORKFLOW_TRANSITION_UNPUBLISH
                );
                $dimensionContent = $this->contentManager->resolve($testimonial, $dimensionAttributes);

                $this->entityManager->flush();
                $this->domainEventCollector->collect(new TestimonialUnpublishedEvent($testimonial, $request->query->all()));

                return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent)));

            case 'remove_draft':
                $this->contentWorkflow->apply(
                    $testimonial,
                    ['locale' => $dimensionAttributes['locale']],
                    WorkflowInterface::WORKFLOW_TRANSITION_REMOVE_DRAFT
                );
                $dimensionContent = $this->contentManager->resolve($testimonial, $dimensionAttributes);

                $this->entityManager->flush();

                return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent)));

            case 'restore':
                $version = (int) $request->query->get('version');
                $dimensionContent = $this->contentManager->copy(
                    $testimonial,
                    [
                        'stage' => $dimensionAttributes['stage'] ?? DimensionContentInterface::STAGE_DRAFT,
                        'locale' => $dimensionAttributes['locale'] ?? null,
                        'version' => $version,
                    ],
                    $testimonial,
                    [
                        'stage' => $dimensionAttributes['stage'] ?? DimensionContentInterface::STAGE_DRAFT,
                        'locale' => $dimensionAttributes['locale'] ?? null,
                        'version' => DimensionContentInterface::CURRENT_VERSION,
                    ],
                    [
                        'ignoredAttributes' => ['url'],
                    ]
                );

                $this->entityManager->flush();
                $this->domainEventCollector->collect(new TestimonialModifiedEvent($testimonial, $request->query->all()));

                return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent)));

            default:
                throw new RestException('Unrecognized action: ' . $action);
        }
    }

    #[Route(
        path: '/testimonials/{id}.{_format}',
        name: 'sulu_testimonials.put_testimonial',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['PUT']
    )]
    public function putAction(Request $request, string $id): Response
    {
        $this->checkActionPermission($request);

        /** @var Testimonial|null $testimonial */
        $testimonial = $this->entityManager->getRepository(Testimonial::class)->findById($id);

        if (!$testimonial) {
            throw new NotFoundHttpException();
        }

        $data = $this->getData($request);
        $dimensionAttributes = $this->getDimensionAttributes($request);

        /** @var TestimonialDimensionContent $dimensionContent */
        $dimensionContent = $this->contentManager->persist($testimonial, $data, $dimensionAttributes);

        if (WorkflowInterface::WORKFLOW_PLACE_PUBLISHED === $dimensionContent->getWorkflowPlace()) {
            $this->contentWorkflow->apply(
                $testimonial,
                ['locale' => $dimensionAttributes['locale']],
                WorkflowInterface::WORKFLOW_TRANSITION_CREATE_DRAFT
            );
            $dimensionContent = $this->contentManager->resolve($testimonial, $dimensionAttributes);
        }

        $this->entityManager->flush();
        $this->domainEventCollector->collect(new TestimonialModifiedEvent($testimonial, $data));

        if ('publish' === $request->query->get('action')) {
            $this->contentWorkflow->apply(
                $testimonial,
                ['locale' => $dimensionAttributes['locale']],
                WorkflowInterface::WORKFLOW_TRANSITION_PUBLISH
            );
            $dimensionContent = $this->contentManager->resolve($testimonial, $dimensionAttributes);
            $this->entityManager->flush();
            $this->domainEventCollector->collect(new TestimonialPublishedEvent($testimonial, $data));
        }

        return $this->handleView($this->view($this->normalize($testimonial, $dimensionContent)));
    }

    #[Route(
        path: '/testimonials/{id}.{_format}',
        name: 'sulu_testimonials.delete_testimonial',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['DELETE']
    )]
    public function deleteAction(Request $request, string $id): Response
    {
        /** @var Testimonial $testimonial */
        $testimonial = $this->entityManager->getRepository(Testimonial::class)->findById($id);

        if (!$testimonial) {
            throw new NotFoundHttpException();
        }

        $testimonialId = $testimonial->getId();
        $testimonialTitle = '';

        $locale = $request->query->get('locale');
        if ($locale) {
            foreach ($testimonial->getDimensionContents() as $dc) {
                if ($dc->getLocale() === $locale) {
                    $testimonialTitle = $dc->getTitle() ?? '';
                    break;
                }
            }
        }

        $this->trashManager->store(Testimonial::RESOURCE_KEY, $testimonial);

        $this->entityManager->remove($testimonial);
        $this->domainEventCollector->collect(new TestimonialRemovedEvent($testimonialId, $testimonialTitle));
        $this->entityManager->flush();

        return new Response('', 204);
    }

    #[Route(
        path: '/testimonials/{id}/versions.{_format}',
        name: 'sulu_testimonials.get_testimonial_versions',
        options: ['expose' => true],
        defaults: ['_format' => 'json'],
        methods: ['GET']
    )]
    public function getVersionsAction(Request $request, string $id): Response
    {
        $locale = $request->query->get('locale');

        /** @var DoctrineFieldDescriptorInterface[] $fieldDescriptors */
        $fieldDescriptors = $this->fieldDescriptorFactory->getFieldDescriptors('testimonials_versions');

        /** @var DoctrineListBuilder $listBuilder */
        $listBuilder = $this->listBuilderFactory->create(Testimonial::class);
        $listBuilder->setParameter('locale', $locale);
        $listBuilder->setParameter('id', $id);
        $listBuilder->setIdField($fieldDescriptors['id']);
        $listBuilder->sort($fieldDescriptors['version'], 'DESC');
        $this->restHelper->initializeListBuilder($listBuilder, $fieldDescriptors);

        $result = $listBuilder->execute();
        $listRepresentation = new PaginatedRepresentation(
            $result,
            'testimonials_versions',
            (int) $listBuilder->getCurrentPage(),
            (int) $listBuilder->getLimit(),
            $listBuilder->count(),
        );

        return $this->handleView($this->view($listRepresentation));
    }

    public function getSecurityContext(): string
    {
        return Testimonial::SECURITY_CONTEXT;
    }

    public function getLocale(Request $request): ?string
    {
        $locale = $request->query->getString('locale', $request->getLocale());

        return '' !== $locale ? $locale : null;
    }

    private function checkActionPermission(Request $request): void
    {
        $permission = self::ACTION_PERMISSIONS[$request->query->getString('action')] ?? null;

        if (null === $permission) {
            return;
        }

        $this->securityChecker->checkPermission(
            new SecurityCondition($this->getSecurityContext(), $this->getLocale($request)),
            $permission,
        );
    }

    /**
     * Sulu copies the url with the locale (CopyLocalePageMessageHandler, CopyLocaleArticleMessageHandler): the route data
     * mapper builds the route of the target locale from the parent page in that locale. A route without parent page
     * (e.g. migrated from Sulu 2) normalizes to null, and the mandatory route field would fail with "Expected a route
     * value"; an empty url (old data under Sulu 3.0) fails the same way. Then the url is left out as in Sulu's
     * CopyPageMessageHandler: the target locale keeps its own route, a new
     * locale gets a draft without url that needs one before it can be published.
     *
     * The webspaces stay with the target locale, as in Sulu's CopyLocaleArticleMessageHandler: the webspace of the source
     * locale may not have the target locale.
     *
     * @return array{ignoredAttributes: string[]}
     */
    private function getCopyLocaleOptions(Testimonial $testimonial, string $srcLocale): array
    {
        $ignoredAttributes = ['mainWebspace', 'additionalWebspaces'];

        $source = $this->contentManager->resolve($testimonial, [
            'stage' => DimensionContentInterface::STAGE_DRAFT,
            'locale' => $srcLocale,
        ]);

        $url = $this->contentManager->normalize($source)['url'] ?? null;
        if (null === $url || '' === $url) {
            $ignoredAttributes[] = 'url';
        }

        return ['ignoredAttributes' => $ignoredAttributes];
    }

    /**
     * Read from the query like Sulu's RequestParametersTrait, but without the Request::get() deprecated in Symfony 7.4.
     * Without src the locale of the request is the source, as in the Sulu 2 version (getRequestParameter with the
     * locale as default) and in Sulu's PageController and ArticleController (src ?: locale).
     */
    private function getSrcLocale(Request $request): string
    {
        $srcLocale = \trim($request->query->getString('src'));
        if ('' !== $srcLocale) {
            return $srcLocale;
        }

        $locale = $this->getLocale($request);
        if (null === $locale) {
            throw new MissingParameterException(static::class, 'locale');
        }

        return $locale;
    }

    /**
     * @return string[]
     */
    private function getDestLocales(Request $request): array
    {
        $destLocales = [];
        foreach (\explode(',', $request->query->getString('dest')) as $destLocale) {
            $destLocale = \trim($destLocale);
            if ('' !== $destLocale) {
                $destLocales[$destLocale] = $destLocale;
            }
        }

        if ([] === $destLocales) {
            throw new MissingParameterException(static::class, 'dest');
        }

        return \array_values($destLocales);
    }

    protected function getDimensionAttributes(Request $request): array
    {
        $attributes = $request->query->all();
        if (!isset($attributes['stage'])) {
            $attributes['stage'] = DimensionContentInterface::STAGE_DRAFT;
        }

        return $attributes;
    }

    protected function getData(Request $request): array
    {
        if ('application/json' === $request->headers->get('Content-Type')) {
            return $request->toArray();
        }

        return $request->request->all();
    }

    protected function normalize(Testimonial $testimonial, DimensionContentInterface $dimensionContent): array
    {
        return $this->contentManager->normalize($dimensionContent);
    }
}
