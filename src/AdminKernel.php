<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Admin\Exception\AccessDeniedException;
use GouveaTech\DataGrid\Exception\InvalidGridStateException;
use GouveaTech\Dashboards\Dashboard;
use GouveaTech\Dashboards\DashboardRenderer;
use GouveaTech\FormBuilder\Definition\FormDefinition;
use GouveaTech\FormBuilder\Http\Input;
use GouveaTech\FormBuilder\Render\FormRenderer;
use GouveaTech\FormBuilder\Render\RenderOptions;
use GouveaTech\FormBuilder\Submission\FormProcessor;
use GouveaTech\FormBuilder\Submission\FormState;
use GouveaTech\FormBuilder\Submission\ProcessOptions;
use GouveaTech\FormBuilder\Support\Names;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Ui;
use InvalidArgumentException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

/**
 * Small PSR-7 request handler for the Admin routes. Applications may mount it through their router or adapt its
 * definitions to another router; identity, CSRF storage and persistence are application-owned.
 */
final class AdminKernel
{
    public const LOCALE = 'pt_BR';
    private const SEARCH_SEGMENT = 'search';
    private const NEW_SEGMENT = 'new';
    private const MAX_SEARCH_CHARACTERS = 200;

    private readonly Ui $ui;
    private readonly AdminLayout $layout;
    private readonly AdminGridFactory $grids;
    private readonly FormRenderer $forms;
    private readonly AdminPostReplayGuardInterface $postReplayGuard;

    public function __construct(
        private readonly AdminPanelDefinition $panel,
        private readonly ResourceRegistry $resources,
        private readonly AdminContextResolverInterface $contexts,
        private readonly AdminAuthorization $authorization,
        private readonly CsrfProtector $csrf,
        private readonly ResponseFactoryInterface $responses,
        ?Ui $ui = null,
        ?AdminPostReplayGuardInterface $postReplayGuard = null,
    ) {
        foreach ($resources->all() as $resource) {
            if (self::definitionSegments($resource->route)[0] === self::SEARCH_SEGMENT) {
                throw new InvalidArgumentException('A resource route cannot shadow the reserved global search route.');
            }
            $resolved = $resource->path($panel->basePath);
            foreach ($resources->all() as $other) {
                if ($resource->id !== $other->id) {
                    $otherPath = $other->path($panel->basePath);
                    if (str_starts_with($resolved . '/', $otherPath . '/') || str_starts_with($otherPath . '/', $resolved . '/')) {
                        throw new InvalidArgumentException('Nested resource routes are ambiguous and are not allowed.');
                    }
                }
            }
        }
        foreach ($panel->navigation as $group) {
            foreach ($group->items as $item) {
                if ($item->resourceId !== null && $resources->get($item->resourceId) === null) {
                    throw new InvalidArgumentException('An Admin navigation item references a resource that is not registered.');
                }
            }
        }
        $this->ui = $ui ?? Ui::create();
        $this->layout = new AdminLayout($this->ui, $authorization);
        $this->grids = new AdminGridFactory($authorization);
        $this->forms = new FormRenderer();
        $this->postReplayGuard = $postReplayGuard ?? new NativeSessionAdminPostReplayGuard(csrf: $csrf);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $rawPath = $request->getUri()->getPath();
            $segments = self::requestSegments($rawPath);
            $rest = self::withoutPrefix($segments, self::definitionSegments($this->panel->basePath));
            if ($rest === null) {
                return $this->response(404, 'text/plain; charset=utf-8', 'Not found');
            }
            $path = rtrim($rawPath, '/');
            $context = $this->contexts->resolve($request);
            if ($context === null) {
                return $this->error($path, 401, 'Autenticação necessária', 'Entre com uma conta autorizada para abrir este painel.');
            }

            $method = strtoupper($request->getMethod());
            if ($rest === []) {
                return $this->dashboard($context, $this->panel->basePath);
            }
            if ($rest === [self::SEARCH_SEGMENT]) {
                return $this->search($request, $context, AdminUrl::join($this->panel->basePath, self::SEARCH_SEGMENT), $method);
            }
            foreach ($this->resources->all() as $resource) {
                $tail = self::withoutPrefix($rest, self::definitionSegments($resource->route));
                if ($tail !== null) {
                    return $this->resourceRequest($request, $context, $resource, $resource->path($this->panel->basePath), $tail, $method);
                }
            }

            return $this->error($path, 404, 'Página não encontrada', 'A página solicitada não existe neste painel.');
        } catch (AccessDeniedException) {
            return $this->error('/', 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        } catch (InvalidGridStateException|InvalidArgumentException) {
            return $this->error('/', 400, 'Requisição inválida', self::isSafeMethod($request)
                ? 'Revise os dados enviados e tente novamente.'
                : 'Revise os dados enviados e confira o estado atual dos registros antes de qualquer novo envio.');
        } catch (Throwable) {
            return $this->error('/', 500, 'Não foi possível concluir a operação', self::isSafeMethod($request)
                ? 'Tente novamente. Se o problema continuar, fale com o suporte da aplicação.'
                : 'Parte da operação pode ter sido aplicada. Confira o estado atual dos registros antes de qualquer novo envio. Se o problema continuar, fale com o suporte da aplicação.');
        }
    }

    private function dashboard(AdminRequestContext $context, string $path): ResponseInterface
    {
        if (!$this->authorization->allows($context, $this->panel->dashboardPermission, 'admin.dashboard', 'overview')) {
            return $this->error($path, 403, 'Acesso negado', 'Sua conta não pode abrir o painel inicial.');
        }
        try {
            $dashboard = $this->panel->dashboardProvider?->dashboard($context) ?? new Dashboard('Visão geral');
        } catch (Throwable) {
            return $this->error($path, 503, 'Painel temporariamente indisponível', 'Os dados do painel não puderam ser carregados.');
        }
        $content = (new DashboardRenderer())->render($dashboard, $this->ui->scope($this->panel->theme, null, 'gtadmindashboard'));

        return $this->page(200, $path, $context, 'Visão geral', $content, [['label' => 'Início', 'href' => null]]);
    }

    private function search(ServerRequestInterface $request, AdminRequestContext $context, string $path, string $method): ResponseInterface
    {
        if ($method !== 'GET') {
            return $this->methodNotAllowed($path, 'GET');
        }
        $provider = $this->panel->searchProvider;
        $permission = $this->panel->searchPermission;
        if ($provider === null || $permission === null
            || !$this->authorization->allows($context, $permission, 'admin.search', 'global')
        ) {
            return $this->error($path, 404, 'Busca indisponível', 'A busca global não está habilitada para esta conta.');
        }
        $query = $request->getQueryParams()['q'] ?? '';
        // Count characters, not bytes, so the server accepts what the input's maxlength accepts; `u` refuses invalid UTF-8.
        if (!is_string($query) || preg_match('/\A[^\x00-\x1f\x7f]{0,' . self::MAX_SEARCH_CHARACTERS . '}\z/u', $query) !== 1) {
            return $this->error($path, 400, 'Busca inválida', 'O texto da busca não é válido.');
        }
        $results = $provider->search($context, trim($query));
        if (count($results) > 50) {
            return $this->error($path, 503, 'Busca temporariamente indisponível', 'A busca retornou mais resultados do que o limite permitido.');
        }
        $items = [];
        foreach ($results as $result) {
            if (!$this->isSearchResult($result) || !$this->searchResultAllowed($context, $result)) {
                continue;
            }
            $summary = $result->summary === null ? null : Element::render('p', Attributes::of([])->withClass('gt-admin-search-result__summary'), $result->summary);
            $parts = [Element::render('a', Attributes::of(['href' => $result->href]), $result->label)];
            if ($summary !== null) {
                $parts[] = $summary;
            }
            $items[] = Element::render('li', Attributes::of([])->withClass('gt-admin-search-result'), TrustedHtml::join(...$parts));
        }
        $body = $items === []
            ? Element::render('p', Attributes::of(['role' => 'status']), 'Nenhum resultado disponível.')
            : Element::render('ul', Attributes::of([])->withClass('gt-admin-search-results'), TrustedHtml::join(...$items));

        return $this->page(200, $path, $context, 'Resultados da busca', $body, [['label' => 'Início', 'href' => $this->panel->basePath], ['label' => 'Busca', 'href' => null]]);
    }

    /** @param list<string> $segments decoded route segments after the resource route */
    private function resourceRequest(
        ServerRequestInterface $request,
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        array $segments,
        string $method,
    ): ResponseInterface {
        if ($segments === []) {
            return $this->resourceIndex($request, $context, $resource, $resourcePath, $method);
        }
        if ($segments === [self::NEW_SEGMENT]) {
            return $this->createRecord($request, $context, $resource, $resourcePath, AdminUrl::join($resourcePath, self::NEW_SEGMENT), $method);
        }
        if (count($segments) === 2 && in_array($segments[1], ['edit', 'delete'], true)) {
            $id = $this->recordId($segments[0]);
            $recordPath = self::recordPath($resourcePath, $id);
            return $segments[1] === 'edit'
                ? $this->editRecord($request, $context, $resource, $resourcePath, $recordPath, $id, $method)
                : $this->deleteRecord($request, $context, $resource, $resourcePath, $recordPath, $id, $method);
        }
        if (count($segments) === 1) {
            $id = $this->recordId($segments[0]);
            return $this->showRecord($context, $resource, $resourcePath, self::recordPath($resourcePath, $id), $id, $method);
        }

        return $this->error($resourcePath, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
    }

    private function resourceIndex(
        ServerRequestInterface $request,
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $path,
        string $method,
    ): ResponseInterface {
        if (!$this->resourceAllowed($context, $resource, AdminOperation::INDEX, $resource->id)) {
            return $this->error($path, 403, 'Acesso negado', 'Sua conta não pode listar este recurso.');
        }
        $grid = $this->grids->create($resource, $context, $path);
        if ($method === 'POST') {
            try {
                $body = $request->getParsedBody();
                if (!is_array($body)) {
                    return $this->error($path, 400, 'Requisição inválida', 'O corpo enviado não é válido.');
                }
                $actionResult = $grid->handleAction(
                    $body,
                    $method,
                    new AdminCsrfVerifier($this->csrf, $this->postReplayGuard),
                    new AdminGridRecordAuthorizer($resource, $context, $this->authorization),
                );
                if ($actionResult->value === false) {
                    return $this->error($path, 409, 'Ação não concluída', 'A operação não foi concluída. Parte dela pode ter sido aplicada: abra a lista novamente e confira o estado atual dos registros antes de qualquer novo envio.');
                }
            } catch (InvalidGridStateException|InvalidArgumentException) {
                // Only refusals raised before the handler reach this point; AdminGridFactory keeps handler failures apart.
                // A replay lands here too, so the page must not suggest that the action never ran.
                return $this->error($path, 400, 'Ação recusada', 'Este envio não executou a ação. Se ela já havia sido enviada, pode ter sido aplicada: abra a lista novamente e confira o estado atual dos registros antes de qualquer novo envio.');
            }

            return $this->redirect($path);
        }
        if ($method !== 'GET') {
            return $this->methodNotAllowed($path, 'GET, POST');
        }
        $content = $grid->render($request->getQueryParams(), [
            'baseUrl' => $path,
            'csrfToken' => $this->csrf->issueToken(),
        ]);
        $heading = 'Listar ' . strtolower($resource->plural);
        $content = TrustedHtml::join(
            $this->can($context, $resource, AdminOperation::CREATE, $resource->id)
                ? Element::render('p', Attributes::of([])->withClass('gt-admin-resource-create'), Element::render('a', Attributes::of(['href' => AdminUrl::join($path, 'new')]), 'Novo ' . strtolower($resource->singular)))
                : TrustedHtml::fromTrustedSource(''),
            $content,
        );

        return $this->page(200, $path, $context, $heading, $content, [['label' => 'Início', 'href' => $this->panel->basePath], ['label' => $resource->plural, 'href' => null]]);
    }

    private function createRecord(
        ServerRequestInterface $request,
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        string $path,
        string $method,
    ): ResponseInterface {
        if (!$this->resourceAllowed($context, $resource, AdminOperation::CREATE, $resource->id)) {
            return $this->error($path, 403, 'Acesso negado', 'Sua conta não pode criar registros neste recurso.');
        }
        $title = 'Novo ' . strtolower($resource->singular);
        if ($method === 'GET') {
            return $this->formPage($context, $resource, $resourcePath, $path, $title, $resource->createForm, FormState::empty(), 200);
        }
        if ($method !== 'POST') {
            return $this->methodNotAllowed($path, 'GET, POST');
        }
        $result = (new FormProcessor($this->csrf))->process($resource->createForm, Input::fromServerRequest($request), self::processOptions());
        if (!$result->isValid()) {
            $status = $result->rejection() === null ? 422 : 400;
            return $this->formPage($context, $resource, $resourcePath, $path, $title, $resource->createForm, $result->state(), $status);
        }
        if (!$this->consumeFormPostToken($request)) {
            return $this->error($path, 409, 'Envio repetido', 'Este envio já foi processado ou não pôde ser validado. Reabra o formulário para continuar.');
        }
        $record = $resource->repository->create($resource, $context, $result->data());
        if (!$this->authorization->ownsRecord($context, $resource, $record)) {
            throw new AccessDeniedException('The repository created a record outside the trusted scope.');
        }

        return $this->redirect(self::recordPath($resourcePath, $record->id));
    }

    private function editRecord(
        ServerRequestInterface $request,
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        string $path,
        string $id,
        string $method,
    ): ResponseInterface {
        if (!$this->resourceAllowed($context, $resource, AdminOperation::UPDATE, $id)) {
            return $this->error($path, 403, 'Acesso negado', 'Sua conta não pode editar este registro.');
        }
        $record = $this->findRecord($context, $resource, $id);
        if ($record === null) {
            return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        }
        if ($method === 'GET') {
            return $this->formPage(
                $context,
                $resource,
                $resourcePath,
                $path . '/edit',
                'Editar ' . strtolower($resource->singular),
                $resource->editForm,
                FormState::fromData($resource->editForm, $record->values),
                200,
            );
        }
        if ($method !== 'POST') {
            return $this->methodNotAllowed($path, 'GET, POST');
        }
        $result = (new FormProcessor($this->csrf))->process(
            $resource->editForm,
            Input::fromServerRequest($request),
            self::processOptions()->withInitialData($record->values),
        );
        if (!$result->isValid()) {
            $status = $result->rejection() === null ? 422 : 400;
            return $this->formPage($context, $resource, $resourcePath, $path . '/edit', 'Editar ' . strtolower($resource->singular), $resource->editForm, $result->state(), $status);
        }
        if (!$this->consumeFormPostToken($request)) {
            return $this->error($path, 409, 'Envio repetido', 'Este envio já foi processado ou não pôde ser validado. Reabra o formulário para continuar.');
        }
        $updated = $resource->repository->update($resource, $context, $id, $result->data());
        if ($updated === null || !$this->authorization->ownsRecord($context, $resource, $updated) || $updated->id !== $id) {
            return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        }

        return $this->redirect($path);
    }

    private function showRecord(
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        string $path,
        string $id,
        string $method,
    ): ResponseInterface {
        if ($method !== 'GET') {
            return $this->methodNotAllowed($path, 'GET');
        }
        if (!$this->resourceAllowed($context, $resource, AdminOperation::VIEW, $id)) {
            return $this->error($path, 403, 'Acesso negado', 'Sua conta não pode visualizar este registro.');
        }
        $record = $this->findRecord($context, $resource, $id);
        if ($record === null) {
            return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        }
        $items = [];
        foreach ($resource->detailFields as $field) {
            $value = $record->values[$field] ?? null;
            $display = is_scalar($value) ? (is_bool($value) ? ($value ? 'Sim' : 'Não') : (string) $value) : '';
            $items[] = Element::render('dt', Attributes::of([]), $field);
            $items[] = Element::render('dd', Attributes::of([]), $display);
        }
        $content = Element::render('dl', Attributes::of([])->withClass('gt-admin-record-details'), TrustedHtml::join(...$items));
        $actions = [];
        if ($this->can($context, $resource, AdminOperation::UPDATE, $id)) {
            $actions[] = Element::render('a', Attributes::of(['href' => $path . '/edit']), 'Editar');
        }
        if ($this->can($context, $resource, AdminOperation::DELETE, $id)) {
            $actions[] = Element::render('a', Attributes::of(['href' => $path . '/delete']), 'Excluir');
        }
        if ($actions !== []) {
            $content = TrustedHtml::join(Element::render('nav', Attributes::of(['aria-label' => 'Ações do registro']), TrustedHtml::join(...$actions)), $content);
        }

        return $this->page(200, $path, $context, $resource->singular, $content, [
            ['label' => 'Início', 'href' => $this->panel->basePath],
            ['label' => $resource->plural, 'href' => $resourcePath],
            ['label' => $resource->singular, 'href' => null],
        ]);
    }

    private function deleteRecord(
        ServerRequestInterface $request,
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        string $path,
        string $id,
        string $method,
    ): ResponseInterface {
        if (!$this->resourceAllowed($context, $resource, AdminOperation::DELETE, $id)) {
            return $this->error($path, 403, 'Acesso negado', 'Sua conta não pode excluir este registro.');
        }
        $record = $this->findRecord($context, $resource, $id);
        if ($record === null) {
            return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        }
        if ($method === 'GET') {
            $requestForm = TrustedHtml::join(
                Element::render('p', Attributes::of([]), 'Confirme a exclusão deste registro. Esta ação não pode ser desfeita.'),
                Element::render('form', Attributes::of(['method' => 'post', 'action' => $path . '/delete']), TrustedHtml::join(
                    Element::render('input', Attributes::of(['type' => 'hidden', 'name' => 'csrf_token', 'value' => $this->csrf->issueToken()])),
                    Element::render('input', Attributes::of(['type' => 'hidden', 'name' => 'confirmed', 'value' => '1'])),
                    Element::render('button', Attributes::of(['type' => 'submit']), 'Confirmar exclusão'),
                )),
                Element::render('a', Attributes::of(['href' => $path]), 'Cancelar'),
            );

            return $this->page(200, $path . '/delete', $context, 'Confirmar exclusão', $requestForm, [
                ['label' => 'Início', 'href' => $this->panel->basePath],
                ['label' => $resource->plural, 'href' => $resourcePath],
                ['label' => 'Confirmar exclusão', 'href' => null],
            ]);
        }
        if ($method !== 'POST') {
            return $this->methodNotAllowed($path, 'GET, POST');
        }
        $body = $request->getParsedBody();
        $csrfToken = is_array($body) ? ($body['csrf_token'] ?? null) : null;
        if (!is_array($body) || ($body['confirmed'] ?? null) !== '1' || !$this->csrf->verify($csrfToken)) {
            return $this->error($path, 400, 'Exclusão recusada', 'A confirmação ou o token de segurança não é válido.');
        }
        if (!is_string($csrfToken) || !$this->postReplayGuard->consume($csrfToken)) {
            return $this->error($path, 409, 'Envio repetido', 'Este envio já foi processado ou não pôde ser validado. Reabra o formulário para continuar.');
        }
        if (!$resource->repository->delete($resource, $context, $id)) {
            return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        }

        return $this->redirect($resourcePath);
    }

    private function formPage(
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        string $path,
        string $title,
        FormDefinition $form,
        FormState $state,
        int $status,
    ): ResponseInterface {
        $options = RenderOptions::defaults()->withLocale(self::LOCALE)->withCsrfToken($this->csrf->issueToken())->withHeadingLevel(2);
        $content = $this->forms->render($form, $this->ui->scope($this->panel->theme, null, 'gtadminform'), $state, $options);

        return $this->page($status, $path, $context, $title, $content, [
            ['label' => 'Início', 'href' => $this->panel->basePath],
            ['label' => $resource->plural, 'href' => $resourcePath],
            ['label' => $title, 'href' => null],
        ]);
    }

    private function resourceAllowed(
        AdminRequestContext $context,
        ResourceDefinition $resource,
        AdminOperation $operation,
        string $id,
    ): bool {
        $permission = $resource->permission($operation);
        return $permission !== null && $this->authorization->allowsResource(
            $context,
            $resource,
            $permission,
            $id,
            $resource->scope->value === 'tenant_scoped' ? $context->authorization->tenant : null,
        );
    }

    private function can(AdminRequestContext $context, ResourceDefinition $resource, AdminOperation $operation, string $id): bool
    {
        return $this->resourceAllowed($context, $resource, $operation, $id);
    }

    private function findRecord(AdminRequestContext $context, ResourceDefinition $resource, string $id): ?AdminRecord
    {
        $record = $resource->repository->find($resource, $context, $id);
        if ($record !== null && (!$this->authorization->ownsRecord($context, $resource, $record) || $record->id !== $id)) {
            throw new AccessDeniedException('The repository returned a record outside the trusted scope.');
        }

        return $record;
    }

    private function isSearchResult(mixed $result): bool
    {
        return $result instanceof AdminSearchResult;
    }

    private function consumeFormPostToken(ServerRequestInterface $request): bool
    {
        $body = $request->getParsedBody();
        $token = is_array($body) ? ($body[Names::TOKEN_FIELD] ?? null) : null;

        return is_string($token) && $this->postReplayGuard->consume($token);
    }

    private function searchResultAllowed(AdminRequestContext $context, AdminSearchResult $result): bool
    {
        if ($result->tenant !== null) {
            return $this->authorization->allows(
                $context,
                $result->permission,
                'admin.search.result',
                $result->href,
                \GouveaTech\Authorization\Request\AuthorizationResourceScope::TENANT_SCOPED,
                $result->tenant,
            );
        }

        return $this->authorization->allows($context, $result->permission, 'admin.search.result', $result->href);
    }

    /** @param list<array{label: string, href: ?string}> $breadcrumbs */
    private function page(
        int $status,
        string $path,
        AdminRequestContext $context,
        string $title,
        TrustedHtml $content,
        array $breadcrumbs = [],
    ): ResponseInterface {
        $html = $this->layout->render($this->panel, $this->resources, $context, $path, $title, $content, $breadcrumbs);

        return $this->response($status, 'text/html; charset=utf-8', (string) $html);
    }

    private function error(string $path, int $status, string $title, string $message): ResponseInterface
    {
        $content = Element::render('p', Attributes::of(['role' => $status >= 500 ? 'alert' : 'status']), $message);
        try {
            $html = Element::render('html', Attributes::of(['lang' => 'pt-BR']), TrustedHtml::join(
                Element::render('head', Attributes::of([]), TrustedHtml::join(
                    TrustedHtml::fromTrustedSource('<meta' . Attributes::of(['charset' => 'utf-8'])->render() . '>'),
                    TrustedHtml::fromTrustedSource('<meta' . Attributes::of(['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1'])->render() . '>'),
                    TrustedHtml::join(
                        TrustedHtml::fromTrustedSource('<title>'),
                        TrustedHtml::text($title . ' · ' . $this->panel->title),
                        TrustedHtml::fromTrustedSource('</title>'),
                    ),
                    TrustedHtml::fromTrustedSource('<link' . Attributes::of(['rel' => 'stylesheet', 'href' => $this->panel->stylesheetHref])->render() . '>'),
                )),
                Element::render('body', Attributes::of([]), Element::render('main', Attributes::of(['id' => 'main-content']), TrustedHtml::join(
                    Element::render('h1', Attributes::of([]), $title),
                    $content,
                ))),
            ));
            return $this->response($status, 'text/html; charset=utf-8', (string) $html);
        } catch (Throwable) {
            return $this->response($status, 'text/plain; charset=utf-8', $message);
        }
    }

    private function methodNotAllowed(string $path, string $allow): ResponseInterface
    {
        return $this->error($path, 405, 'Método não permitido', 'Esta operação aceita apenas os métodos HTTP documentados.')
            ->withHeader('Allow', $allow);
    }

    private function redirect(string $path): ResponseInterface
    {
        AdminUrl::assertInternalPath($path);
        return $this->responses->createResponse(303)->withHeader('Location', $path)->withHeader('Cache-Control', 'no-store');
    }

    private function response(int $status, string $contentType, string $body): ResponseInterface
    {
        $response = $this->responses->createResponse($status)
            ->withHeader('Content-Type', $contentType)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Referrer-Policy', 'same-origin');
        $response->getBody()->write($body);

        return $response;
    }

    /** Only a request that cannot have changed data may be answered with a plain invitation to retry. */
    private static function isSafeMethod(ServerRequestInterface $request): bool
    {
        return in_array(strtoupper($request->getMethod()), ['GET', 'HEAD'], true);
    }

    private static function processOptions(): ProcessOptions
    {
        return ProcessOptions::defaults()->withLocale(self::LOCALE);
    }

    private static function recordPath(string $resourcePath, string $id): string
    {
        return AdminUrl::join($resourcePath, rawurlencode($id));
    }

    /**
     * Splits the raw request path and percent-decodes each segment exactly once, so an encoded record id can never
     * be decoded a second time into a different record.
     *
     * @return list<string>
     */
    private static function requestSegments(string $rawPath): array
    {
        if (!AdminUrl::isInternalPath($rawPath)) {
            throw new InvalidArgumentException('Request path is invalid.');
        }

        return self::segments($rawPath);
    }

    /** @return list<string> */
    private static function definitionSegments(string $path): array
    {
        return self::segments($path);
    }

    /** @return list<string> */
    private static function segments(string $path): array
    {
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return [];
        }
        $segments = [];
        foreach (explode('/', $trimmed) as $segment) {
            $decoded = rawurldecode($segment);
            if ($decoded === '' || preg_match('/[\x00-\x1f\x7f\/\\\\]/', $decoded) === 1) {
                throw new InvalidArgumentException('Request path is invalid.');
            }
            $segments[] = $decoded;
        }

        return $segments;
    }

    /**
     * @param list<string> $segments
     * @param list<string> $prefix
     * @return list<string>|null
     */
    private static function withoutPrefix(array $segments, array $prefix): ?array
    {
        if (count($segments) < count($prefix) || array_slice($segments, 0, count($prefix)) !== $prefix) {
            return null;
        }

        return array_slice($segments, count($prefix));
    }

    private function recordId(string $decoded): string
    {
        if (!AdminRecord::isValidId($decoded)) {
            throw new InvalidArgumentException('Record id is invalid.');
        }

        return $decoded;
    }
}
