<?php

declare(strict_types=1);

use GouveaTech\Admin\Demo\DemoKernelFactory;
use GouveaTech\Admin\AdminStylesheet;
use GouveaTech\Security\Csrf\CsrfProtector;
use GouveaTech\Security\Csrf\NativeSessionCsrfTokenStore;
use GouveaTech\Ui\Html\Attributes;
use GouveaTech\Ui\Html\Element;
use GouveaTech\Ui\Html\TrustedHtml;
use Nyholm\Psr7\Factory\Psr17Factory;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

ini_set('session.use_strict_mode', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Strict');
// XAMPP may set a development-wide .localhost cookie domain, which does not match 127.0.0.1.
ini_set('session.cookie_domain', '');
$sessionPath = getenv('GOUVEATECH_ADMIN_DEMO_SESSION_PATH')
    ?: dirname(__DIR__) . DIRECTORY_SEPARATOR . '.runtime' . DIRECTORY_SEPARATOR . 'sessions';
if (!is_dir($sessionPath) && !mkdir($sessionPath, 0700, true) && !is_dir($sessionPath)) {
    http_response_code(503);
    exit('The local demonstration session directory is unavailable.');
}
session_save_path($sessionPath);
session_start();

$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$method = is_string($requestMethod) ? strtoupper($requestMethod) : 'GET';
$requestUri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
$path = parse_url($requestUri, PHP_URL_PATH);
$path = is_string($path) ? $path : '/';
$factory = new Psr17Factory();
$csrf = new CsrfProtector(new NativeSessionCsrfTokenStore('admin_demo_csrf'));

if ($path === '/__demo/login' && $method === 'GET') {
    $html = Element::render('html', Attributes::of(['lang' => 'pt-BR']), TrustedHtml::join(
        Element::render('head', Attributes::of([]), TrustedHtml::join(
            TrustedHtml::fromTrustedSource('<meta' . Attributes::of(['charset' => 'utf-8'])->render() . '>'),
            TrustedHtml::fromTrustedSource('<meta' . Attributes::of(['name' => 'viewport', 'content' => 'width=device-width, initial-scale=1'])->render() . '>'),
            TrustedHtml::join(TrustedHtml::fromTrustedSource('<title>'), 'Entrar · Admin Demo', TrustedHtml::fromTrustedSource('</title>')),
            TrustedHtml::fromTrustedSource('<link' . Attributes::of(['rel' => 'stylesheet', 'href' => '/assets/gouveatech/admin/admin.css'])->render() . '>'),
        )),
        Element::render('body', Attributes::of([]), Element::render('main', Attributes::of(['class' => 'gt-admin-content']), TrustedHtml::join(
            Element::render('h1', Attributes::of([]), 'Contas sintéticas'),
            Element::render('p', Attributes::of([]), 'Demonstração local sem usuários ou dados reais. A conta selecionada é resolvida para uma identidade e tenant fixos no servidor.'),
            Element::render('form', Attributes::of(['method' => 'post', 'action' => '/__demo/login']), TrustedHtml::join(
                Element::render('input', Attributes::of(['type' => 'hidden', 'name' => 'csrf_token', 'value' => $csrf->issueToken()])),
                Element::render('label', Attributes::of(['for' => 'actor']), 'Conta'),
                Element::render('select', Attributes::of(['id' => 'actor', 'name' => 'actor']), TrustedHtml::join(
                    Element::render('option', Attributes::of(['value' => 'owner-a']), 'Owner A · tenant-a · CRUD completo'),
                    Element::render('option', Attributes::of(['value' => 'editor-a']), 'Editor A · tenant-a · sem exclusão'),
                    Element::render('option', Attributes::of(['value' => 'viewer-b']), 'Viewer B · tenant-b · somente leitura'),
                )),
                Element::render('button', Attributes::of(['type' => 'submit']), 'Entrar na demonstração'),
            )),
        ))),
    ));
    $response = $factory->createResponse(200)->withHeader('Content-Type', 'text/html; charset=utf-8');
    $response->getBody()->write((string) $html);
} elseif ($path === '/__demo/login' && $method === 'POST') {
    $actor = $_POST['actor'] ?? null;
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($actor) || !in_array($actor, ['owner-a', 'editor-a', 'viewer-b'], true) || !$csrf->verify($token)) {
        $response = $factory->createResponse(400)->withHeader('Content-Type', 'text/plain; charset=utf-8');
        $response->getBody()->write('Login de demonstração recusado.');
    } else {
        session_regenerate_id(true);
        $_SESSION['admin_demo_actor'] = $actor;
        $response = $factory->createResponse(303)->withHeader('Location', '/admin');
    }
} elseif ($path === '/__demo/logout' && $method === 'POST') {
    if (!$csrf->verify($_POST['csrf_token'] ?? null)) {
        $response = $factory->createResponse(400)->withHeader('Content-Type', 'text/plain; charset=utf-8');
        $response->getBody()->write('Logout de demonstração recusado.');
    } else {
        unset($_SESSION['admin_demo_actor']);
        $csrf->invalidate();
        $response = $factory->createResponse(303)->withHeader('Location', '/__demo/login');
    }
} elseif ($path === '/assets/gouveatech/admin/admin.css' && $method === 'GET') {
    $response = $factory->createResponse(200)->withHeader('Content-Type', 'text/css; charset=utf-8');
    $response->getBody()->write(AdminStylesheet::contents());
} elseif ($path === '/assets/gouveatech/admin/admin-loading.mjs' && $method === 'GET') {
    $response = $factory->createResponse(200)->withHeader('Content-Type', 'text/javascript; charset=utf-8');
    $response->getBody()->write(\GouveaTech\Admin\AdminLoadingModule::contents());
} else {
    $databasePath = getenv('GOUVEATECH_ADMIN_DEMO_DB') ?: (sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'gouveatech-admin-demo.sqlite');
    $serverRequest = $factory->createServerRequest($method, 'http://127.0.0.1' . $requestUri, $_SERVER)
        ->withQueryParams($_GET)
        ->withParsedBody($_POST);
    $response = DemoKernelFactory::create($databasePath)->handle($serverRequest);
}

$response = $response
    ->withHeader('Content-Security-Policy', "default-src 'none'; style-src 'self'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'; object-src 'none'")
    ->withHeader('X-Frame-Options', 'DENY')
    ->withHeader('X-Content-Type-Options', 'nosniff');
http_response_code($response->getStatusCode());
foreach ($response->getHeaders() as $name => $values) {
    header($name . ': ' . implode(', ', $values), false);
}
echo (string) $response->getBody();
