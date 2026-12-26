<?php

declare(strict_types=1);

namespace GouveaTech\Admin;

use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use GouveaTech\Ui\Render\RenderScope;
use GouveaTech\Ui\Theme\ThemeMode;
use GouveaTech\Ui\Ui;

/** Semantic PHP-rendered shell. It emits no inline script or style and is safe under a strict CSP. */
final class AdminLayout
{
    public function __construct(
        private readonly Ui $ui,
        private readonly AdminAuthorization $authorization,
    ) {
    }

    /**
     * @param list<array{label: string, href: ?string}> $breadcrumbs
     */
    public function render(
        AdminPanelDefinition $panel,
        ResourceRegistry $resources,
        AdminRequestContext $context,
        string $currentPath,
        string $pageTitle,
        TrustedHtml $content,
        array $breadcrumbs = [],
    ): TrustedHtml {
        $scope = $this->ui->scope($panel->theme);
        $visibleGroups = [];
        foreach ($panel->navigation as $group) {
            $items = [];
            foreach ($group->items as $item) {
                if (!$this->itemAllowed($panel, $resources, $context, $item)) {
                    continue;
                }
                $attributes = ['href' => $item->href];
                if ($this->samePath($currentPath, $item->href)) {
                    $attributes['aria-current'] = 'page';
                }
                $items[] = Element::render(
                    'li',
                    Attributes::of([])->withClass('gt-admin-nav__item'),
                    Element::render('a', Attributes::of($attributes)->withClass('gt-admin-nav__link'), $item->label),
                );
            }
            if ($items !== []) {
                $visibleGroups[] = Element::render(
                    'section',
                    Attributes::of([])->withClass('gt-admin-nav__group'),
                    TrustedHtml::join(
                        Element::render('h2', Attributes::of([])->withClass('gt-admin-nav__heading'), $group->label),
                        Element::render('ul', Attributes::of([])->withClass('gt-admin-nav__list'), TrustedHtml::join(...$items)),
                    ),
                );
            }
        }
        $beforeNavigation = $panel->components?->render('sidebar.before-navigation', $context) ?? TrustedHtml::fromTrustedSource('');
        $afterNavigation = $panel->components?->render('sidebar.after-navigation', $context) ?? TrustedHtml::fromTrustedSource('');
        $search = $panel->searchProvider !== null && $panel->searchPermission !== null
            && $this->authorization->allows($context, $panel->searchPermission, 'admin.search', 'global')
            ? $this->searchForm(AdminUrl::join($panel->basePath, 'search'))
            : TrustedHtml::fromTrustedSource('');
        $profile = $context->profileUrl === null
            ? Element::render('span', Attributes::of(['class' => 'gt-admin-user__name']), $context->displayName)
            : Element::render('a', Attributes::of(['class' => 'gt-admin-user__name', 'href' => $context->profileUrl]), $context->displayName);
        $breadcrumbHtml = $this->breadcrumbs($breadcrumbs, $scope);
        $skipLink = Element::render('a', Attributes::of(['href' => '#main-content'])->withClass('gt-admin-skip-link'), 'Ir para o conteúdo');
        $body = Element::render('div', Attributes::of([])->withClass('gt-admin-shell'), TrustedHtml::join(
            Element::render(
                'aside',
                Attributes::of(['aria-label' => 'Navegação principal'])->withClass('gt-admin-sidebar'),
                TrustedHtml::join(
                    Element::render('a', Attributes::of(['href' => $panel->basePath])->withClass('gt-admin-brand'), $panel->brand),
                    $beforeNavigation,
                    Element::render('nav', Attributes::of([])->withClass('gt-admin-nav'), TrustedHtml::join(...$visibleGroups)),
                    $afterNavigation,
                ),
            ),
            Element::render('div', Attributes::of([])->withClass('gt-admin-main'), TrustedHtml::join(
                Element::render(
                    'header',
                    Attributes::of([])->withClass('gt-admin-header'),
                    TrustedHtml::join(
                        Element::render('a', Attributes::of(['href' => $panel->basePath])->withClass('gt-admin-header__brand'), $panel->brand),
                        $search,
                        Element::render('div', Attributes::of([])->withClass('gt-admin-user'), $profile),
                        $panel->components?->render('header.after-user', $context) ?? TrustedHtml::fromTrustedSource(''),
                    ),
                ),
                Element::render('main', Attributes::of(['id' => 'main-content', 'class' => 'gt-admin-content', 'tabindex' => '-1']), TrustedHtml::join(
                    $breadcrumbHtml,
                    $panel->components?->render('content.before', $context) ?? TrustedHtml::fromTrustedSource(''),
                    Element::render('h1', Attributes::of([])->withClass('gt-admin-page-title'), $pageTitle),
                    $content,
                    $panel->components?->render('content.after', $context) ?? TrustedHtml::fromTrustedSource(''),
                )),
            )),
        ));
        $head = TrustedHtml::join(
            $this->voidTag('meta', Attributes::of(['charset' => 'utf-8'])),
            $this->voidTag('meta', Attributes::of(['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1'])),
            $scope->colorSchemeMeta(),
            TrustedHtml::join(
                TrustedHtml::fromTrustedSource('<title>'),
                TrustedHtml::text($pageTitle . ' · ' . $panel->title),
                TrustedHtml::fromTrustedSource('</title>'),
            ),
            $this->voidTag('link', Attributes::of(['rel' => 'stylesheet', 'href' => $panel->stylesheetHref])),
            $panel->progressiveScriptHref === null ? TrustedHtml::fromTrustedSource('') : $this->scriptTag($panel->progressiveScriptHref),
        );

        return Element::render('html', $scope->rootAttributes()->with('lang', 'pt-BR'), TrustedHtml::join(
            Element::render('head', Attributes::of([]), $head),
            Element::render('body', Attributes::of([]), TrustedHtml::join($skipLink, $body)),
        ));
    }

    private function itemAllowed(
        AdminPanelDefinition $panel,
        ResourceRegistry $resources,
        AdminRequestContext $context,
        NavigationItem $item,
    ): bool {
        if ($item->permission !== null && !$this->authorization->allows($context, $item->permission, 'admin.navigation', $item->id)) {
            return false;
        }
        if ($item->resourceId === null) {
            return true;
        }
        $resource = $resources->get($item->resourceId);
        $permission = $resource?->permission(AdminOperation::INDEX);
        return $resource !== null && $permission !== null
            && $this->authorization->allowsResource($context, $resource, $permission, $resource->id);
    }

    private function searchForm(string $action): TrustedHtml
    {
        return Element::render('form', Attributes::of(['action' => $action, 'method' => 'get', 'role' => 'search'])->withClass('gt-admin-search'), TrustedHtml::join(
            Element::render('label', Attributes::of(['for' => 'gt-admin-search-query']), 'Busca global'),
            Element::render('input', Attributes::of([
                'id' => 'gt-admin-search-query',
                'type' => 'search',
                'name' => 'q',
                'maxlength' => '200',
                'autocomplete' => 'off',
            ])),
            Element::render('button', Attributes::of(['type' => 'submit']), 'Buscar'),
        ));
    }

    /** @param list<array{label: string, href: ?string}> $breadcrumbs */
    private function breadcrumbs(array $breadcrumbs, RenderScope $scope): TrustedHtml
    {
        if ($breadcrumbs === []) {
            return TrustedHtml::fromTrustedSource('');
        }
        $items = [];
        foreach ($breadcrumbs as $index => $crumb) {
            $label = Element::render('span', Attributes::of([]), $crumb['label']);
            $node = $crumb['href'] === null
                ? $label
                : Element::render('a', Attributes::of(['href' => $crumb['href']]), $crumb['label']);
            $items[] = Element::render(
                'li',
                Attributes::of(['aria-current' => $index === array_key_last($breadcrumbs) ? 'page' : null]),
                $node,
            );
        }

        return Element::render(
            'nav',
            Attributes::of(['aria-label' => 'Trilha de navegação'])->withClass('gt-admin-breadcrumbs'),
            Element::render('ol', Attributes::of([]), TrustedHtml::join(...$items)),
        );
    }

    private function samePath(string $left, string $right): bool
    {
        return rtrim($left, '/') === rtrim($right, '/') || ($left === '/' && $right === '/');
    }

    private function voidTag(string $tag, Attributes $attributes): TrustedHtml
    {
        return TrustedHtml::fromTrustedSource('<' . $tag . $attributes->render() . '>');
    }

    private function scriptTag(string $href): TrustedHtml
    {
        return TrustedHtml::fromTrustedSource('<script' . Attributes::of([
            'type' => 'module',
            'src' => $href,
        ])->render() . '></script>');
    }
}
