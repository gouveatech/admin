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
        $resolvedUi = $ui ?? Ui::create();
        $this->layout = new AdminLayout($resolvedUi, $authorization);
        $this->grids = new AdminGridFactory($authorization);
        $this->forms = new FormRenderer();
        $this->postReplayGuard = $postReplayGuard ?? new NativeSessionAdminPostReplayGuard();
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $path = $this->normalizedPath($request->getUri()->getPath());
            if (!$this->isInPanel($path)) {
                return $this->response(404, 'text/plain; charset=utf-8', 'Not found');
            }
            $context = $this->contexts->resolve($request);
            if ($context === null) {
                return $this->error($path, 401, 'Autenticação necessária', 'Entre com uma conta autorizada para abrir este painel.');
            }

            $method = strtoupper($request->getMethod());
            if ($path === $this->panel->basePath || $path === $this->panel->basePath . '/') {
                return $this->dashboard($context, $path);
            }
            if ($path === AdminUrl::join($this->panel->basePath, 'search')) {
                return $this->search($request, $context, $path, $method);
            }
            foreach ($this->resources->all() as $resource) {
                $resourcePath = $resource->path($this->panel->basePath);
                if ($path === $resourcePath || str_starts_with($path, $resourcePath . '/')) {
                    return $this->resourceRequest($request, $context, $resource, $resourcePath, $path, $method);
                }
            }

            return $this->error($path, 404, 'Página não encontrada', 'A página solicitada não existe neste painel.');
        } catch (AccessDeniedException) {
            return $this->error('/', 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        } catch (InvalidGridStateException|InvalidArgumentException) {
            return $this->error('/', 400, 'Requisição inválida', 'Revise os dados enviados e tente novamente.');
        } catch (Throwable) {
            return $this->error('/', 500, 'Não foi possível concluir a operação', 'Tente novamente. Se o problema continuar, fale com o suporte da aplicação.');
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
        $content = (new DashboardRenderer())->render($dashboard, (new Ui())->scope($this->panel->theme, null, 'gtadmindashboard'));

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
        if (!is_string($query) || strlen($query) > 200 || preg_match('/[\x00-\x1f\x7f]/', $query) === 1) {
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

    private function resourceRequest(
        ServerRequestInterface $request,
        AdminRequestContext $context,
        ResourceDefinition $resource,
        string $resourcePath,
        string $path,
        string $method,
    ): ResponseInterface {
        $tail = $path === $resourcePath ? '' : substr($path, strlen($resourcePath) + 1);
        if ($tail === '') {
            return $this->resourceIndex($request, $context, $resource, $resourcePath, $method);
        }
        $segments = explode('/', $tail);
        if (count($segments) === 1 && $segments[0] === 'new') {
            return $this->createRecord($request, $context, $resource, $resourcePath, $path, $method);
        }
        if (count($segments) === 2 && in_array($segments[1], ['edit', 'delete'], true)) {
            $id = $this->decodeId($segments[0]);
            return $segments[1] === 'edit'
                ? $this->editRecord($request, $context, $resource, $resourcePath, $path, $id, $method)
                : $this->deleteRecord($request, $context, $resource, $resourcePath, $path, $id, $method);
        }
        if (count($segments) === 1) {
            return $this->showRecord($context, $resource, $resourcePath, $path, $this->decodeId($segments[0]), $method);
        }

        return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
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
                $grid->handleAction(
                    $body,
                    $method,
                    new AdminCsrfVerifier($this->csrf, $this->postReplayGuard),
                    new AdminGridRecordAuthorizer($resource, $context, $this->authorization),
                );
            } catch (InvalidGridStateException|InvalidArgumentException) {
                return $this->error($path, 400, 'Ação recusada', 'A ação não pôde ser validada. Atualize a página e tente novamente.');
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
        if ($method === 'GET') {
            return $this->formPage($context, $resource, $resourcePath, $path, $resource->singular, $resource->createForm, FormState::empty(), 200);
        }
        if ($method !== 'POST') {
            return $this->methodNotAllowed($path, 'GET, POST');
        }
        $result = (new FormProcessor($this->csrf))->process($resource->createForm, Input::fromServerRequest($request));
        if (!$result->isValid()) {
            $status = $result->rejection() === null ? 422 : 400;
            return $this->formPage($context, $resource, $resourcePath, $path, 'Novo ' . strtolower($resource->singular), $resource->createForm, $result->state(), $status);
        }
        if (!$this->consumeFormPostToken($request)) {
            return $this->error($path, 409, 'Envio repetido', 'Este envio já foi processado ou não pôde ser validado. Reabra o formulário para continuar.');
        }
        $record = $resource->repository->create($resource, $context, $result->data());
        if (!$this->authorization->ownsRecord($context, $resource, $record)) {
            throw new AccessDeniedException('The repository created a record outside the trusted scope.');
        }

        return $this->redirect($resourcePath . '/' . rawurlencode($record->id));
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
                $path,
                'Editar ' . strtolower($resource->singular),
                $resource->editForm,
                FormState::fromData($resource->editForm, $record->values),
                200,
            );
        }
        if ($method !== 'POST') {
            return $this->methodNotAllowed($path, 'GET, POST');
        }
        $result = (new FormProcessor($this->csrf))->process($resource->editForm, Input::fromServerRequest($request));
        if (!$result->isValid()) {
            $status = $result->rejection() === null ? 422 : 400;
            return $this->formPage($context, $resource, $resourcePath, $path, 'Editar ' . strtolower($resource->singular), $resource->editForm, $result->state(), $status);
        }
        if (!$this->consumeFormPostToken($request)) {
            return $this->error($path, 409, 'Envio repetido', 'Este envio já foi processado ou não pôde ser validado. Reabra o formulário para continuar.');
        }
        $updated = $resource->repository->update($resource, $context, $id, $result->data());
        if ($updated === null || !$this->authorization->ownsRecord($context, $resource, $updated) || $updated->id !== $id) {
            return $this->error($path, 404, 'Registro não encontrado', 'O registro solicitado não está disponível neste contexto.');
        }

        return $this->redirect($resourcePath . '/' . rawurlencode($id));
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
                Element::render('form', Attributes::of(['method' => 'post', 'action' => $path]), TrustedHtml::join(
                    Element::render('input', Attributes::of(['type' => 'hidden', 'name' => 'csrf_token', 'value' => $this->csrf->issueToken()])),
                    Element::render('input', Attributes::of(['type' => 'hidden', 'name' => 'confirmed', 'value' => '1'])),
                    Element::render('button', Attributes::of(['type' => 'submit']), 'Confirmar exclusão'),
                )),
                Element::render('a', Attributes::of(['href' => $resourcePath . '/' . rawurlencode($id)]), 'Cancelar'),
            );

            return $this->page(200, $path, $context, 'Confirmar exclusão', $requestForm, [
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
        $options = RenderOptions::defaults()->withCsrfToken($this->csrf->issueToken())->withHeadingLevel(2);
        $content = $this->forms->render($form, (new Ui())->scope($this->panel->theme, null, 'gtadminform'), $state, $options);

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

    private function isInPanel(string $path): bool
    {
        return $path === $this->panel->basePath || $path === $this->panel->basePath . '/'
            || str_starts_with($path, $this->panel->basePath . '/');
    }

    private function normalizedPath(string $path): string
    {
        if (!AdminUrl::isInternalPath($path)) {
            throw new InvalidArgumentException('Request path is invalid.');
        }
        $decoded = rawurldecode($path);
        if (!AdminUrl::isInternalPath($decoded)) {
            throw new InvalidArgumentException('Request path is invalid.');
        }

        return rtrim($decoded, '/') === '' ? '/' : rtrim($decoded, '/');
    }

    private function decodeId(string $encoded): string
    {
        $id = rawurldecode($encoded);
        if ($id === '' || $id === '.' || $id === '..' || strlen($id) > 128
            || preg_match('/[\x00-\x20\x7f\/\\\\]/', $id) === 1
        ) {
            throw new InvalidArgumentException('Record id is invalid.');
        }

        return $id;
    }
}
