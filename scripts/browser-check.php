<?php

declare(strict_types=1);

require __DIR__ . '/BrowserCdpConnection.php';

const ADMIN_BROWSER_WIDTHS = [1920, 1440, 1366, 1280, 1024, 768, 390, 320];

$root = dirname(__DIR__);
$runtimeRoot = $root . DIRECTORY_SEPARATOR . 'examples' . DIRECTORY_SEPARATOR . '.runtime';
$runRoot = $runtimeRoot . DIRECTORY_SEPARATOR . 'browser-' . bin2hex(random_bytes(6));
$sessionRoot = $runRoot . DIRECTORY_SEPARATOR . 'sessions';
$profileRoot = $runRoot . DIRECTORY_SEPARATOR . 'chrome';
$reportRoot = $root . DIRECTORY_SEPARATOR . 'build' . DIRECTORY_SEPARATOR . 'browser';
$server = null;
$browserProcess = null;
$connection = null;
$report = ['checks' => [], 'failures' => []];

try {
    if (!is_dir($sessionRoot) && !mkdir($sessionRoot, 0700, true) && !is_dir($sessionRoot)) {
        throw new RuntimeException('Could not create the isolated browser session directory.');
    }
    if (!is_dir($profileRoot) && !mkdir($profileRoot, 0700, true) && !is_dir($profileRoot)) {
        throw new RuntimeException('Could not create the isolated browser profile directory.');
    }
    if (!is_dir($reportRoot) && !mkdir($reportRoot, 0700, true) && !is_dir($reportRoot)) {
        throw new RuntimeException('Could not create the browser report directory.');
    }
    $database = $runRoot . DIRECTORY_SEPARATOR . 'admin.sqlite';
    $portSocket = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
    if (!is_resource($portSocket)) {
        throw new RuntimeException('Could not reserve an isolated loopback port.');
    }
    $address = stream_socket_get_name($portSocket, false);
    fclose($portSocket);
    $port = (int) substr((string) strrchr((string) $address, ':'), 1);
    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment['GOUVEATECH_ADMIN_DEMO_SESSION_PATH'] = $sessionRoot;
    $environment['GOUVEATECH_ADMIN_DEMO_DB'] = $database;
    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $server = proc_open(
        [PHP_BINARY, '-S', '127.0.0.1:' . $port, $root . DIRECTORY_SEPARATOR . 'examples/public/index.php'],
        [0 => ['file', $nullDevice, 'r'], 1 => ['file', $runRoot . DIRECTORY_SEPARATOR . 'php-server.log', 'a'], 2 => ['file', $runRoot . DIRECTORY_SEPARATOR . 'php-server.log', 'a']],
        $serverPipes,
        $root,
        $environment,
        ['bypass_shell' => true],
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Could not start the isolated Admin demo server.');
    }
    $base = 'http://127.0.0.1:' . $port;
    $ready = false;
    for ($attempt = 0; $attempt < 100; $attempt++) {
        $probe = @fsockopen('127.0.0.1', $port, $connectError, $connectMessage, 0.1);
        if (is_resource($probe)) {
            fclose($probe);
            $ready = true;
            break;
        }
        usleep(50_000);
    }
    if (!$ready) {
        throw new RuntimeException('The isolated Admin demo server did not become ready.');
    }

    $chrome = findChrome();
    fwrite(STDERR, "Browser: starting Chrome.\n");
    $browserProcess = launchChrome($chrome, $profileRoot);
    $activePortFile = $profileRoot . DIRECTORY_SEPARATOR . 'DevToolsActivePort';
    $deadline = microtime(true) + 25;
    while (!is_file($activePortFile) && microtime(true) < $deadline) {
        usleep(50_000);
    }
    $activePort = is_file($activePortFile) ? file($activePortFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
    if (!is_array($activePort) || !isset($activePort[0]) || !ctype_digit($activePort[0])) {
        $chromeLog = is_file($profileRoot . DIRECTORY_SEPARATOR . 'chrome.log')
            ? trim((string) file_get_contents($profileRoot . DIRECTORY_SEPARATOR . 'chrome.log'))
            : 'Chrome log unavailable';
        $processStatus = is_resource($browserProcess) ? proc_get_status($browserProcess) : [];
        throw new RuntimeException('Chrome did not expose its DevTools port; process=' . json_encode($processStatus) . '; log=' . substr($chromeLog, -1200));
    }
    $devtoolsPort = (int) $activePort[0];
    fwrite(STDERR, "Browser: DevTools port {$devtoolsPort} ready.\n");
    $targetsRaw = localHttpGet($devtoolsPort, '/json/list');
    $targets = is_string($targetsRaw) ? json_decode($targetsRaw, true) : null;
    $targetPath = null;
    foreach (is_array($targets) ? $targets : [] as $target) {
        if (is_array($target) && ($target['type'] ?? null) === 'page' && is_string($target['webSocketDebuggerUrl'] ?? null)) {
            $targetPath = parse_url($target['webSocketDebuggerUrl'], PHP_URL_PATH);
            break;
        }
    }
    if (!is_string($targetPath)) {
        throw new RuntimeException('Chrome did not expose a page target.');
    }
    $connection = BrowserCdpConnection::open($devtoolsPort, $targetPath);
    fwrite(STDERR, "Browser: DevTools WebSocket connected.\n");
    $connection->call('Page.enable');
    $connection->call('Runtime.enable');
    $connection->call('Network.enable');
    $connection->call('Log.enable');
    fwrite(STDERR, "Browser: protocol domains enabled.\n");
    $versionRaw = localHttpGet($devtoolsPort, '/json/version');
    $version = is_string($versionRaw) ? json_decode($versionRaw, true) : null;
    $report['browser'] = is_array($version) ? ($version['Browser'] ?? 'Chrome') : 'Chrome';
    $report['widths'] = ADMIN_BROWSER_WIDTHS;

    $loginEvents = navigate($connection, $base . '/__demo/login');
    fwrite(STDERR, "Browser: synthetic login page loaded.\n");
    checkBrowserEvents($loginEvents, '/__demo/login', $report);
    clickSelector($connection, 'button[type="submit"]');
    waitForNavigation($connection);
    $loginUrl = currentUrl($connection);
    check($loginUrl === $base . '/admin', 'Synthetic owner login did not redirect to the Admin dashboard.', $report);
    $loginBody = browserEvaluate($connection, 'document.body.innerText');
    $cookieResult = $connection->call('Network.getAllCookies')['result']['cookies'] ?? [];
    $cookieNames = [];
    foreach (is_array($cookieResult) ? $cookieResult : [] as $cookie) {
        if (is_array($cookie) && str_contains((string) ($cookie['domain'] ?? ''), '127.0.0.1')) {
            $cookieNames[] = (string) ($cookie['name'] ?? '');
        }
    }
    $report['login'] = ['url' => $loginUrl, 'bodyPrefix' => is_string($loginBody) ? substr($loginBody, 0, 180) : '', 'cookieNames' => $cookieNames];
    if ($loginUrl !== $base . '/admin' || !is_string($loginBody) || str_contains($loginBody, 'Autenticação necessária')
        || str_contains($loginBody, 'Login de demonstração recusado')
    ) {
        throw new RuntimeException('Synthetic login did not persist its server session; url=' . $loginUrl
            . '; body=' . json_encode(is_string($loginBody) ? substr($loginBody, 0, 180) : null) . '; cookie names=' . json_encode($cookieNames));
    }
    fwrite(STDERR, "Browser: synthetic owner login accepted.\n");

    // Exact viewport measurements at every official width in both system themes.
    $matrix = [];
    foreach (['light', 'dark'] as $scheme) {
        foreach (ADMIN_BROWSER_WIDTHS as $width) {
            $connection->call('Emulation.setDeviceMetricsOverride', [
                'width' => $width,
                'height' => 900,
                'deviceScaleFactor' => 1,
                'mobile' => false,
            ]);
            $connection->call('Emulation.setEmulatedMedia', [
                'media' => 'screen',
                'features' => [['name' => 'prefers-color-scheme', 'value' => $scheme]],
            ]);
            $events = navigate($connection, $base . '/admin/records');
            checkBrowserEvents($events, '/admin/records ' . $scheme . ' ' . $width, $report);
            $measurement = browserEvaluate($connection, <<<'JS'
(() => {
  const rgb = (value) => {
    const parts = value.match(/[\d.]+/g)?.slice(0, 3).map(Number) ?? [0, 0, 0];
    const linear = parts.map((part) => { const c = part / 255; return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; });
    return .2126 * linear[0] + .7152 * linear[1] + .0722 * linear[2];
  };
  const ratio = (foreground, background) => {
    const a = rgb(foreground); const b = rgb(background);
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
  };
  const body = getComputedStyle(document.body);
  const button = document.querySelector('.gt-admin-content button');
  const buttonStyle = button ? getComputedStyle(button) : null;
  const labelsMissing = [...document.querySelectorAll('input:not([type="hidden"]), select, textarea')]
    .filter((field) => !field.labels?.length && !field.getAttribute('aria-label')).length;
  return {
    viewport: window.innerWidth,
    documentClientWidth: document.documentElement.clientWidth,
    scrollWidth: Math.max(document.documentElement.scrollWidth, document.body.scrollWidth),
    stylesheets: [...document.styleSheets].filter((sheet) => sheet.href).length,
    bodyContrast: ratio(body.color, body.backgroundColor),
    buttonContrast: buttonStyle ? ratio(buttonStyle.color, buttonStyle.backgroundColor) : null,
    labelsMissing,
    recordTable: Boolean(document.querySelector('.gt-datagrid__table')),
    recordLinks: document.querySelectorAll('a.gt-admin-record-link').length,
    recordLinksOutside: [...document.querySelectorAll('a.gt-admin-record-link')].filter((link) => { const r = link.getBoundingClientRect(); return r.width > 0 && (r.left < 0 || r.right > document.documentElement.clientWidth); }).length,
    searchLabel: document.querySelector('[id^="gtg-search-"]')?.getAttribute('aria-label') ?? '',
    defaultConfirmation: document.documentElement.outerHTML.includes('Confirm this action'),
    computedColorScheme: body.colorScheme
  };
})()
JS);
            if (!is_array($measurement)) {
                throw new RuntimeException('Chrome did not return responsive measurements.');
            }
            $row = ['scheme' => $scheme, 'requestedWidth' => $width] + $measurement;
            $matrix[] = $row;
            check(($measurement['viewport'] ?? null) === $width, 'Browser CSS viewport differed from requested width: ' . json_encode($row), $report);
            check(($measurement['scrollWidth'] ?? PHP_INT_MAX) <= ($measurement['documentClientWidth'] ?? 0), 'Horizontal overflow at ' . $scheme . ' ' . $width . ': ' . json_encode($row), $report);
            check(($measurement['stylesheets'] ?? 0) >= 1, 'Admin stylesheet did not load: ' . json_encode($row), $report);
            check(($measurement['recordTable'] ?? false) === true, 'DataGrid did not render in the browser: ' . json_encode($row), $report);
            check(($measurement['searchLabel'] ?? null) === 'Search Registros', 'Legacy grid locale changed in Chrome: ' . json_encode($row), $report);
            check(($measurement['defaultConfirmation'] ?? false) === true, 'Legacy grid default confirmation was not rendered in Chrome: ' . json_encode($row), $report);
            check(($measurement['recordLinks'] ?? 0) >= 3 && ($measurement['recordLinksOutside'] ?? 1) === 0, 'Per-record grid links were missing or outside the viewport: ' . json_encode($row), $report);
            check(($measurement['labelsMissing'] ?? 1) === 0, 'A visible form control lacks an accessible label: ' . json_encode($row), $report);
            check(is_numeric($measurement['bodyContrast'] ?? null) && $measurement['bodyContrast'] >= 4.5, 'Body text contrast was below the instrumental 4.5 ratio: ' . json_encode($row), $report);
            check(is_numeric($measurement['buttonContrast'] ?? null) && $measurement['buttonContrast'] >= 4.5, 'Button text contrast was below the instrumental 4.5 ratio: ' . json_encode($row), $report);

            foreach ([
                '/admin/records-en' => ['Search Records in English', 'Confirm this action', null],
                '/admin/records-pt' => ['Buscar Registros em português', 'Confirmar esta ação', 'Confirmar somente este registro'],
            ] as $localePath => [$searchLabel, $defaultConfirmation, $customConfirmation]) {
                $localeEvents = navigate($connection, $base . $localePath);
                checkBrowserEvents($localeEvents, $localePath . ' ' . $scheme . ' ' . $width, $report);
                $localeMarkup = browserEvaluate($connection, <<<'JS'
(() => {
  const clientWidth = document.documentElement.clientWidth;
  const outside = (element) => { const r = element.getBoundingClientRect(); return r.width > 0 && (r.left < 0 || r.right > clientWidth); };
  const confirmations = [...document.querySelectorAll('input[type="checkbox"][required]')]
    .map((box) => document.querySelector('label[for="' + box.id + '"]'));
  return {
    searchLabel: document.querySelector('[id^="gtg-search-"]')?.getAttribute('aria-label') ?? '',
    markup: document.documentElement.outerHTML,
    clientWidth,
    scrollWidth: Math.max(document.documentElement.scrollWidth, document.body.scrollWidth),
    labelsMissing: [...document.querySelectorAll('input:not([type="hidden"]), select, textarea')]
      .filter((field) => !field.labels?.length && !field.getAttribute('aria-label')).length,
    confirmations: confirmations.length,
    confirmationsUnlabelled: confirmations.filter((label) => !label || label.textContent.trim() === '').length,
    confirmationsOutside: confirmations.filter((label) => label && outside(label)).length,
    recordLinksOutside: [...document.querySelectorAll('a.gt-admin-record-link')].filter(outside).length,
  };
})()
JS);
                check(is_array($localeMarkup) && ($localeMarkup['searchLabel'] ?? null) === $searchLabel,
                    'Grid search labels did not follow the definition locale in Chrome: ' . $localePath . ' ' . $scheme . ' ' . $width, $report);
                check(is_array($localeMarkup) && str_contains((string) ($localeMarkup['markup'] ?? ''), $defaultConfirmation),
                    'Grid default confirmation did not follow the definition locale in Chrome: ' . $localePath . ' ' . $scheme . ' ' . $width, $report);
                if ($customConfirmation !== null) {
                    check(is_array($localeMarkup) && str_contains((string) ($localeMarkup['markup'] ?? ''), $customConfirmation),
                        'Explicit custom confirmation was changed in Chrome: ' . $localePath . ' ' . $scheme . ' ' . $width, $report);
                }
                $localeLayout = is_array($localeMarkup) ? array_diff_key($localeMarkup, ['markup' => true]) : null;
                check(is_array($localeLayout) && ($localeLayout['scrollWidth'] ?? PHP_INT_MAX) <= ($localeLayout['clientWidth'] ?? 0),
                    'Localized grid overflowed horizontally in Chrome: ' . $localePath . ' ' . $scheme . ' ' . $width . ' ' . json_encode($localeLayout), $report);
                check(is_array($localeLayout) && ($localeLayout['labelsMissing'] ?? 1) === 0 && ($localeLayout['confirmations'] ?? 0) > 0
                    && ($localeLayout['confirmationsUnlabelled'] ?? 1) === 0 && ($localeLayout['confirmationsOutside'] ?? 1) === 0
                    && ($localeLayout['recordLinksOutside'] ?? 1) === 0,
                    'Localized grid controls were unlabelled or outside the viewport in Chrome: ' . $localePath . ' ' . $scheme . ' ' . $width . ' ' . json_encode($localeLayout), $report);
            }
        }
    }
    $report['responsiveMatrix'] = $matrix;

    $connection->call('Emulation.setDeviceMetricsOverride', ['width' => 1440, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
    $connection->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-color-scheme', 'value' => 'light']]]);
    $events = navigate($connection, $base . '/admin/records');
    checkBrowserEvents($events, '/admin/records keyboard', $report);
    pressKey($connection, 'Tab', 'Tab', 9);
    $focus = focusedElement($connection);
    check(($focus['text'] ?? '') === 'Ir para o conteúdo' && ($focus['visibleOutline'] ?? false) === true && ($focus['onScreen'] ?? false) === true,
        'The first Tab did not reach a visible skip link: ' . json_encode($focus), $report);
    pressKey($connection, 'Enter', 'Enter', 13);
    usleep(150_000);
    $afterSkip = browserEvaluate($connection, "({hash: location.hash, active: document.activeElement?.id ?? ''})");
    check(is_array($afterSkip) && ($afterSkip['active'] ?? '') === 'main-content', 'The skip link did not move focus to the main content: ' . json_encode($afterSkip), $report);
    $sequence = [];
    $reachedRecordLink = false;
    for ($step = 0; $step < 60; $step++) {
        pressKey($connection, 'Tab', 'Tab', 9);
        $focused = focusedElement($connection);
        if (($focused['tag'] ?? 'BODY') === 'BODY') {
            break;
        }
        $sequence[] = $focused;
        $reachedRecordLink = $reachedRecordLink || ($focused['recordLink'] ?? false) === true;
        check(($focused['visibleOutline'] ?? false) === true, 'A keyboard-focused control had no visible focus indicator: ' . json_encode($focused), $report);
    }
    check(count($sequence) >= 10, 'Keyboard navigation reached too few controls after the skip link: ' . count($sequence), $report);
    check($reachedRecordLink, 'Keyboard navigation did not reach the per-record grid links.', $report);
    $report['keyboardFocus'] = $focus;
    $report['keyboardSequence'] = $sequence;

    // Real browser form flow, with a server-side validation failure followed by create, edit, action and delete.
    $events = navigate($connection, $base . '/admin/records/new');
    checkBrowserEvents($events, '/admin/records/new', $report);
    setTextInput($connection, 'input[name="name"]', 'Nórdica Browser Sintética');
    setTextInput($connection, 'input[name="status"]', 'invalid');
    clickText($connection, 'button[type="submit"]', 'Criar');
    waitForNavigation($connection);
    $validation = browserEvaluate($connection, "({url:location.pathname, invalid:Boolean(document.querySelector('[aria-invalid=\"true\"]')), body:document.body.innerText})");
    check(is_array($validation) && ($validation['invalid'] ?? false) === true, 'Server-side form validation did not return an accessible error state.', $report);
    $events = $connection->takeEvents();
    checkBrowserEvents($events, '/admin/records/new invalid submission', $report);

    setTextInput($connection, 'input[name="status"]', 'open');
    browserEvaluate($connection, "document.addEventListener('submit', event => { const form=event.target; const status=form instanceof HTMLFormElement ? form.querySelector('[role=\"status\"]') : null; console.log('GT_ADMIN_PROGRESS', form instanceof HTMLFormElement ? form.getAttribute('aria-busy') : null, status?.textContent ?? null); }, {once:true})");
    $connection->call('Fetch.enable', ['patterns' => [[
        'urlPattern' => $base . '/admin/records/new',
        'requestStage' => 'Request',
    ]]]);
    clickText($connection, 'button[type="submit"]', 'Criar');
    $progressEvent = $connection->waitForEvent('Runtime.consoleAPICalled', 10);
    $paused = $connection->waitForEvent('Fetch.requestPaused', 10);
    $progressParams = $progressEvent['params'] ?? [];
    $progressArgs = is_array($progressParams) ? ($progressParams['args'] ?? []) : [];
    $progressValues = [];
    foreach (is_array($progressArgs) ? $progressArgs : [] as $argument) {
        $progressValues[] = is_array($argument) ? ($argument['value'] ?? null) : null;
    }
    $loadingEvents = $connection->takeEvents();
    $loadingEvents[] = $progressEvent;
    checkBrowserEvents($loadingEvents, '/admin/records/new pending POST', $report);
    check($progressValues === ['GT_ADMIN_PROGRESS', 'true', 'Processando…'],
        'Optional external loading module did not announce the pending POST.', $report);
    $pausedParams = $paused['params'] ?? [];
    $requestId = is_array($pausedParams) ? ($pausedParams['requestId'] ?? null) : null;
    if (!is_string($requestId)) {
        throw new RuntimeException('Chrome did not provide the paused Admin POST identifier.');
    }
    $connection->call('Fetch.continueRequest', ['requestId' => $requestId]);
    $connection->call('Fetch.disable');
    waitForNavigation($connection);
    $createdUrl = currentUrl($connection);
    $createdId = basename($createdUrl);
    check(preg_match('/\A[a-f0-9]{16}\z/', $createdId) === 1, 'Browser create did not reach the created detail record: ' . $createdUrl, $report);
    $createdBody = browserEvaluate($connection, 'document.body.innerText');
    check(is_string($createdBody) && str_contains($createdBody, 'Nórdica Browser Sintética'), 'Created record was not rendered in browser detail.', $report);
    checkBrowserEvents($connection->takeEvents(), '/admin/records/' . $createdId, $report);

    clickText($connection, 'a', 'Editar');
    waitForNavigation($connection);
    setTextInput($connection, 'input[name="name"]', 'Nórdica Atualizada');
    clickText($connection, 'button[type="submit"]', 'Salvar alterações');
    waitForNavigation($connection);
    checkBrowserEvents($connection->takeEvents(), '/admin/records/' . $createdId . '/edit', $report);
    $updatedBody = browserEvaluate($connection, 'document.body.innerText');
    check(is_string($updatedBody) && str_contains($updatedBody, 'Nórdica Atualizada'), 'Browser update did not persist.', $report);

    $events = navigate($connection, $base . '/admin/records');
    checkBrowserEvents($events, '/admin/records action', $report);
    clickSelector($connection, 'form.gt-datagrid__row-action:has(input[name="gtg_records_action"][value="close"]):has(input[name="gtg_records_record_id"][value="' . $createdId . '"]) button[type="submit"]');
    waitForNavigation($connection);
    checkBrowserEvents($connection->takeEvents(), '/admin/records custom action', $report);
    $actionBody = browserEvaluate($connection, 'document.body.innerText');
    check(is_string($actionBody) && str_contains($actionBody, 'Nórdica Atualizada') && str_contains($actionBody, 'Fechado'), 'Custom DataGrid action did not update the current tenant record.', $report);
    $report['refusedAction'] = checkRefusedActionInChrome($connection, $base, $database, $createdId, $report);

    $events = navigate($connection, $base . '/admin/records');
    checkBrowserEvents($events, '/admin/records grid link setup', $report);
    clickSelector($connection, 'a.gt-admin-record-link[href="/admin/records/' . $createdId . '"]');
    waitForNavigation($connection);
    checkBrowserEvents($connection->takeEvents(), '/admin/records/' . $createdId . ' via grid link', $report);
    check(currentUrl($connection) === $base . '/admin/records/' . $createdId, 'The grid record link did not open the record detail.', $report);
    clickText($connection, 'a', 'Excluir');
    waitForNavigation($connection);
    clickText($connection, 'button[type="submit"]', 'Confirmar exclusão');
    waitForNavigation($connection);
    checkBrowserEvents($connection->takeEvents(), '/admin/records/' . $createdId . '/delete', $report);
    $deleteUrl = currentUrl($connection);
    $deleteBody = browserEvaluate($connection, 'document.body.innerText');
    check(str_ends_with($deleteUrl, '/admin/records') && is_string($deleteBody) && !str_contains($deleteBody, 'Nórdica Atualizada'), 'POST confirmation did not delete the browser-created record.', $report);

    // A destructive pt-BR row action is held by the browser until its localized confirmation is checked; a real click
    // on the label and on the button then archives exactly the chosen tenant record.
    $statusOf = static function (string $id) use ($database): ?string {
        $statement = (new PDO('sqlite:' . $database))->prepare('SELECT status FROM demo_records WHERE id = :id');
        $statement->execute([':id' => $id]);
        $status = $statement->fetchColumn();
        return is_string($status) ? $status : null;
    };
    $events = navigate($connection, $base . '/admin/records-pt');
    checkBrowserEvents($events, '/admin/records-pt destructive action', $report);
    $candidates = browserEvaluate($connection, <<<'JS'
(() => [...document.querySelectorAll('form.gt-datagrid__row-action')]
  .filter((form) => form.querySelector('input[name="gtg_records-pt_action"]')?.value === 'archive')
  .map((form) => {
    const box = form.querySelector('input[type="checkbox"][required]');
    const label = box ? document.querySelector('label[for="' + box.id + '"]') : null;
    return {
      id: form.querySelector('input[name="gtg_records-pt_record_id"]')?.value ?? '',
      checkbox: box?.id ?? '',
      label: label?.textContent ?? '',
      validBeforeConfirmation: form.checkValidity(),
    };
  }))()
JS);
    $target = null;
    foreach (is_array($candidates) ? $candidates : [] as $candidate) {
        if (is_array($candidate) && is_string($candidate['id'] ?? null) && $statusOf($candidate['id']) === 'open') {
            $target = $candidate;
            break;
        }
    }
    $targetId = is_array($target) && is_string($target['id'] ?? null) ? $target['id'] : '';
    $targetBox = is_array($target) && is_string($target['checkbox'] ?? null) ? $target['checkbox'] : '';
    check($targetId !== '' && $targetBox !== '' && ($target['label'] ?? null) === 'Confirmar esta ação' && ($target['validBeforeConfirmation'] ?? true) === false,
        'The pt-BR destructive action did not require its localized confirmation in Chrome: ' . json_encode($target), $report);
    if ($targetId !== '' && $targetBox !== '') {
        $targetForm = 'form.gt-datagrid__row-action:has(input[name="gtg_records-pt_action"][value="archive"]):has(input[name="gtg_records-pt_record_id"][value="' . $targetId . '"])';
        clickSelector($connection, $targetForm . ' button[type="submit"]');
        usleep(600_000);
        check(currentUrl($connection) === $base . '/admin/records-pt' && $statusOf($targetId) === 'open',
            'Chrome submitted the pt-BR destructive action without its confirmation.', $report);
        clickSelector($connection, 'label[for="' . $targetBox . '"]');
        $checked = browserEvaluate($connection, '(() => document.getElementById(' . json_encode($targetBox, JSON_THROW_ON_ERROR) . ')?.checked === true)()');
        check($checked === true, 'Clicking the localized confirmation label did not check its box in Chrome.', $report);
        clickSelector($connection, $targetForm . ' button[type="submit"]');
        waitForNavigation($connection);
        checkBrowserEvents($connection->takeEvents(), '/admin/records-pt confirmed destructive action', $report);
        check(currentUrl($connection) === $base . '/admin/records-pt' && $statusOf($targetId) === 'closed',
            'The confirmed pt-BR destructive action did not archive its record in Chrome.', $report);
        $report['localizedDestructiveAction'] = ['record' => $targetId, 'label' => $target['label'] ?? null, 'blockedUntilConfirmed' => true, 'status' => $statusOf($targetId)];
    }

    // Reset browser cookies and prove the second synthetic tenant cannot list or open tenant A records.
    $connection->call('Network.clearBrowserCookies');
    $events = navigate($connection, $base . '/__demo/login');
    checkBrowserEvents($events, '/__demo/login viewer', $report);
    browserEvaluate($connection, "(() => { const s=document.querySelector('select[name=actor]'); s.value='viewer-b'; s.dispatchEvent(new Event('change',{bubbles:true})); })()");
    clickSelector($connection, 'button[type="submit"]');
    waitForNavigation($connection);
    $events = navigate($connection, $base . '/admin/records');
    checkBrowserEvents($events, '/admin/records viewer-b', $report);
    $viewerBody = browserEvaluate($connection, 'document.body.innerText');
    check(is_string($viewerBody) && str_contains($viewerBody, 'Calcedônia Técnica') && !str_contains($viewerBody, 'Ametista Dental'), 'Viewer tenant received an owner tenant record in the UI.', $report);
    $events = navigate($connection, $base . '/admin/records/record-a-1');
    checkBrowserEvents($events, '/admin/records/record-a-1 viewer-b', $report);
    $crossTenant = browserEvaluate($connection, 'document.body.innerText');
    check(is_string($crossTenant) && str_contains($crossTenant, 'Registro não encontrado') && !str_contains($crossTenant, 'Ametista Dental'), 'Cross-tenant direct detail leaked a record in the UI.', $report);

    // JavaScript-disabled rendering and native POST behavior use a fresh browser profile; it always runs.
    $report['noJavaScript'] = runNoJavaScriptFlow($base, $runRoot);
} catch (Throwable $exception) {
    $report['failures'][] = $exception->getMessage();
} finally {
    if ($connection instanceof BrowserCdpConnection) {
        try {
            $connection->call('Browser.close', [], 2);
        } catch (Throwable) {
        }
        $connection->close();
    }
    stopProcess($browserProcess);
    stopProcess($server);
    $reportPath = $reportRoot . DIRECTORY_SEPARATOR . 'report.json';
    $serverLogPath = $runRoot . DIRECTORY_SEPARATOR . 'php-server.log';
    if (($report['failures'] ?? []) !== [] && is_file($serverLogPath)) {
        $serverLog = trim((string) file_get_contents($serverLogPath));
        if ($serverLog !== '') {
            $report['phpServerLogTail'] = substr($serverLog, -3000);
        }
    }
    file_put_contents($reportPath, (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
    if (is_dir($runRoot) && getenv('GT_ADMIN_BROWSER_KEEP') !== '1') {
        removeOwnedTree($runRoot);
    }
}

fwrite(STDOUT, (string) json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
exit(($report['failures'] ?? []) === [] ? 0 : 1);

function findChrome(): string
{
    $configured = getenv('CHROME_BIN');
    if (is_string($configured) && $configured !== '' && is_file($configured)) {
        return $configured;
    }
    $candidates = PHP_OS_FAMILY === 'Windows'
        ? [getenv('PROGRAMFILES') . '\\Google\\Chrome\\Application\\chrome.exe', getenv('PROGRAMFILES(X86)') . '\\Google\\Chrome\\Application\\chrome.exe']
        : ['/usr/bin/google-chrome', '/usr/bin/google-chrome-stable', '/usr/bin/chromium', '/usr/bin/chromium-browser'];
    foreach ($candidates as $candidate) {
        if (is_string($candidate) && is_file($candidate)) {
            return $candidate;
        }
    }
    throw new RuntimeException('A real Chrome or Chromium executable was not found.');
}

function localHttpGet(int $port, string $path): ?string
{
    $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errno, $error, 3);
    if (!is_resource($socket)) {
        return null;
    }
    stream_set_timeout($socket, 3);
    $request = "GET {$path} HTTP/1.1\r\nHost: 127.0.0.1:{$port}\r\nConnection: close\r\n\r\n";
    if (fwrite($socket, $request) !== strlen($request)) {
        fclose($socket);
        return null;
    }
    $response = stream_get_contents($socket, 1_000_000);
    fclose($socket);
    if (!is_string($response) || !str_starts_with($response, 'HTTP/1.1 200') || !str_contains($response, "\r\n\r\n")) {
        return null;
    }
    $separator = strpos($response, "\r\n\r\n");
    return $separator === false ? null : substr($response, $separator + 4);
}

/** @return resource */
function launchChrome(string $chrome, string $profile): mixed
{
    $process = proc_open([
        $chrome,
        '--headless=new',
        '--no-sandbox',
        '--disable-gpu',
        '--disable-extensions',
        '--disable-crash-reporter',
        '--disable-breakpad',
        '--no-first-run',
        '--no-default-browser-check',
        '--remote-allow-origins=*',
        '--remote-debugging-port=0',
        '--user-data-dir=' . $profile,
        '--window-size=1920,1080',
        'about:blank',
    ], [0 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], 1 => ['file', $profile . DIRECTORY_SEPARATOR . 'chrome.log', 'a'], 2 => ['file', $profile . DIRECTORY_SEPARATOR . 'chrome.log', 'a']], $pipes, dirname(__DIR__), null, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start Chrome.');
    }
    return $process;
}

function browserEvaluate(BrowserCdpConnection $connection, string $expression): mixed
{
    $response = $connection->call('Runtime.evaluate', ['expression' => $expression, 'returnByValue' => true, 'awaitPromise' => true]);
    $result = $response['result']['result'] ?? null;
    if (isset($response['result']['exceptionDetails'])) {
        throw new RuntimeException('Browser evaluation failed: ' . json_encode($response['result']['exceptionDetails']));
    }
    return is_array($result) ? ($result['value'] ?? null) : null;
}

/** @return list<array<string, mixed>> */
function navigate(BrowserCdpConnection $connection, string $url): array
{
    $connection->takeEvents();
    $connection->call('Page.navigate', ['url' => $url]);
    $connection->waitForEvent('Page.loadEventFired', 20);
    usleep(100_000);
    $connection->call('Runtime.evaluate', ['expression' => 'document.readyState']);
    return $connection->takeEvents();
}

function clickSelector(BrowserCdpConnection $connection, string $selector): void
{
    $selectorLiteral = (string) json_encode($selector, JSON_THROW_ON_ERROR);
    $point = browserEvaluate($connection, "(() => { const e=document.querySelector({$selectorLiteral}); if(!e || e.disabled) return null; e.scrollIntoView({block:'center',inline:'center'}); const r=e.getBoundingClientRect(); return [r.left+r.width/2,r.top+r.height/2]; })()");
    if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
        throw new RuntimeException('Browser could not locate an enabled control: ' . $selector);
    }
    $connection->takeEvents();
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mouseMoved', 'x' => (float) $point[0], 'y' => (float) $point[1]]);
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mousePressed', 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => 1]);
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mouseReleased', 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => 1]);
}

function clickText(BrowserCdpConnection $connection, string $selector, string $text): void
{
    $selectorLiteral = (string) json_encode($selector, JSON_THROW_ON_ERROR);
    $textLiteral = (string) json_encode($text, JSON_THROW_ON_ERROR);
    $point = browserEvaluate($connection, "(() => { const e=[...document.querySelectorAll({$selectorLiteral})].find((n)=>n.textContent.trim()==={$textLiteral}); if(!e || e.disabled) return null; const r=e.getBoundingClientRect(); return [r.left+r.width/2,r.top+r.height/2]; })()");
    if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
        throw new RuntimeException('Browser could not locate control text: ' . $text);
    }
    $connection->takeEvents();
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mousePressed', 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => 1]);
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mouseReleased', 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => 1]);
}

function setTextInput(BrowserCdpConnection $connection, string $selector, string $text): void
{
    $selectorLiteral = (string) json_encode($selector, JSON_THROW_ON_ERROR);
    $point = browserEvaluate($connection, "(() => { const e=document.querySelector({$selectorLiteral}); if(!e) return null; const r=e.getBoundingClientRect(); return [r.left+r.width/2,r.top+r.height/2]; })()");
    if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
        throw new RuntimeException('Browser could not locate text input: ' . $selector);
    }
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mousePressed', 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => 1]);
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mouseReleased', 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => 1]);
    $connection->call('Input.dispatchKeyEvent', ['type' => 'keyDown', 'key' => 'a', 'code' => 'KeyA', 'modifiers' => 2, 'windowsVirtualKeyCode' => 65]);
    $connection->call('Input.dispatchKeyEvent', ['type' => 'keyUp', 'key' => 'a', 'code' => 'KeyA', 'modifiers' => 2, 'windowsVirtualKeyCode' => 65]);
    $connection->call('Input.insertText', ['text' => $text]);
}

function pressKey(BrowserCdpConnection $connection, string $key, string $code, int $virtualKey): void
{
    $text = $key === 'Enter' ? "\r" : null;
    $connection->call('Input.dispatchKeyEvent', array_filter(['type' => 'keyDown', 'key' => $key, 'code' => $code, 'windowsVirtualKeyCode' => $virtualKey, 'text' => $text], static fn (mixed $value): bool => $value !== null));
    $connection->call('Input.dispatchKeyEvent', ['type' => 'keyUp', 'key' => $key, 'code' => $code, 'windowsVirtualKeyCode' => $virtualKey]);
}

/** @return array<string, mixed> */
function focusedElement(BrowserCdpConnection $connection): array
{
    $focused = browserEvaluate($connection, <<<'JS'
(async () => {
  // Measure what is painted: wait for the next rendered frames so focus-dependent styles are applied.
  await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  const e = document.activeElement;
  if (!e || e === document.body) return {tag: 'BODY'};
  const s = getComputedStyle(e);
  const r = e.getBoundingClientRect();
  return {
    tag: e.tagName,
    text: (e.textContent || e.getAttribute('aria-label') || e.getAttribute('name') || '').trim().slice(0, 60),
    visibleOutline: s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 2,
    onScreen: r.width > 0 && r.height > 0 && r.top >= 0 && r.left >= 0 && r.bottom <= innerHeight && r.right <= innerWidth,
    recordLink: e.classList.contains('gt-admin-record-link'),
    rect: [Math.round(r.left), Math.round(r.top), Math.round(r.right), Math.round(r.bottom), innerWidth, innerHeight, Math.round(scrollY)],
    transform: s.transform,
    matches: [e.matches(':focus'), e.matches(':focus-visible'), document.hasFocus()]
  };
})()
JS);

    return is_array($focused) ? $focused : ['tag' => 'BODY'];
}

function waitForNavigation(BrowserCdpConnection $connection): void
{
    $connection->waitForEvent('Page.loadEventFired', 20);
    usleep(100_000);
    $connection->call('Runtime.evaluate', ['expression' => 'document.readyState']);
}

function currentUrl(BrowserCdpConnection $connection): string
{
    $result = $connection->call('Page.getNavigationHistory');
    $history = $result['result'] ?? null;
    $entries = is_array($history) ? ($history['entries'] ?? null) : null;
    $index = is_array($history) ? ($history['currentIndex'] ?? null) : null;
    $entry = is_array($entries) && is_int($index) ? ($entries[$index] ?? null) : null;
    $url = is_array($entry) ? ($entry['url'] ?? null) : null;
    return is_string($url) ? $url : '';
}

/** @param list<array<string, mixed>> $events
 *  @param array<string, mixed> $report
 */
function checkBrowserEvents(array $events, string $label, array &$report, ?int $expectedHttpStatus = null): void
{
    $problems = [];
    $httpStatuses = [];
    foreach ($events as $event) {
        $method = $event['method'] ?? '';
        $params = $event['params'] ?? [];
        if (!is_array($params)) {
            continue;
        }
        if ($method === 'Network.responseReceived' && ($params['type'] ?? '') === 'Document') {
            $response = $params['response'] ?? [];
            $status = is_array($response) ? ($response['status'] ?? null) : null;
            if (is_int($status) || is_float($status)) {
                $httpStatuses[] = (int) $status;
                if ($status >= 400 && !in_array((int) $status, [404, 422], true) && (int) $status !== $expectedHttpStatus) {
                    $report['failures'][] = $label . ': unexpected HTTP status ' . (int) $status . '.';
                }
            }
        }
    }
    foreach ($events as $event) {
        $method = $event['method'] ?? '';
        $params = $event['params'] ?? [];
        if (!is_array($params)) {
            continue;
        }
        if ($method === 'Runtime.exceptionThrown') {
            $details = $params['exceptionDetails'] ?? [];
            $problems[] = 'exception: ' . (is_array($details) ? ($details['text'] ?? json_encode($details)) : 'unknown');
        } elseif ($method === 'Runtime.consoleAPICalled' && ($params['type'] ?? '') === 'error') {
            $arguments = $params['args'] ?? [];
            $first = is_array($arguments) ? ($arguments[0] ?? []) : [];
            $message = is_array($first) ? ($first['value'] ?? $first['description'] ?? '') : '';
            $problems[] = 'console: ' . (is_string($message) ? $message : json_encode($message));
        } elseif ($method === 'Log.entryAdded') {
            $entry = $params['entry'] ?? [];
            if (is_array($entry) && ($entry['level'] ?? '') === 'error') {
                $text = is_string($entry['text'] ?? null) ? $entry['text'] : 'unknown';
                $expectedResponseError = str_starts_with($text, 'Failed to load resource: the server responded with a status of 404')
                    && in_array(404, $httpStatuses, true)
                    || str_starts_with($text, 'Failed to load resource: the server responded with a status of 422')
                    && in_array(422, $httpStatuses, true)
                    || $expectedHttpStatus !== null
                    && str_starts_with($text, 'Failed to load resource: the server responded with a status of ' . $expectedHttpStatus)
                    && in_array($expectedHttpStatus, $httpStatuses, true);
                if (!$expectedResponseError) {
                    $problems[] = 'browser log: ' . $text;
                }
            }
        } elseif ($method === 'Network.responseReceived' && ($params['type'] ?? '') === 'Document') {
            $response = $params['response'] ?? [];
            $headers = is_array($response) ? ($response['headers'] ?? []) : [];
            $csp = '';
            foreach (is_array($headers) ? $headers : [] as $name => $value) {
                if (is_string($name) && strtolower($name) === 'content-security-policy' && is_string($value)) {
                    $csp = $value;
                    break;
                }
            }
            if (!str_contains($csp, "default-src 'none'") || !str_contains($csp, "style-src 'self'")
                || !str_contains($csp, "script-src 'self'")
                || !str_contains($csp, "form-action 'self'")
            ) {
                $report['failures'][] = $label . ': strict CSP response header is missing or incomplete.';
            }
        }
    }
    if ($expectedHttpStatus !== null && !in_array($expectedHttpStatus, $httpStatuses, true)) {
        $report['failures'][] = $label . ': expected HTTP status ' . $expectedHttpStatus . ' was not observed.';
    }
    $report['checks'][] = ['page' => $label, 'httpStatuses' => $httpStatuses, 'browserErrors' => $problems];
    foreach ($problems as $problem) {
        $report['failures'][] = $label . ': ' . $problem;
    }
}

/** @param array<string, mixed> $report */
function check(bool $condition, string $message, array &$report): void
{
    if (!$condition) {
        $report['failures'][] = $message;
    }
}

function removeOwnedTree(string $path): void
{
    if (is_link($path)) {
        unlink($path);
        return;
    }
    if (!is_dir($path)) {
        if (is_file($path)) {
            unlink($path);
        }
        return;
    }
    $entries = scandir($path);
    foreach (is_array($entries) ? $entries : [] as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            removeOwnedTree($path . DIRECTORY_SEPARATOR . $entry);
        }
    }
    rmdir($path);
}

function stopProcess(mixed $process): void
{
    if (!is_resource($process)) {
        return;
    }
    $status = proc_get_status($process);
    if ($status['running']) {
        proc_terminate($process);
    }
    proc_close($process);
}

/**
 * Refuses an already closed record in Chrome: the 409 page is measured at every official width in both themes, a real
 * reload resubmits the same token, and a real double click on a reopened record must execute the handler once.
 *
 * @param array<string, mixed> $report
 * @return array<string, mixed>
 */
function checkRefusedActionInChrome(BrowserCdpConnection $connection, string $base, string $database, string $id, array &$report): array
{
    $pdo = new PDO('sqlite:' . $database);
    $status = static function () use ($pdo, $id): mixed {
        $statement = $pdo->prepare('SELECT status FROM demo_records WHERE id = :id');
        $statement->execute([':id' => $id]);

        return $statement->fetchColumn();
    };
    $button = 'form.gt-datagrid__row-action:has(input[name="gtg_records_action"][value="close"]):has(input[name="gtg_records_record_id"][value="' . $id . '"]) button[type="submit"]';
    checkBrowserEvents(navigate($connection, $base . '/admin/records'), '/admin/records refused action', $report);
    clickSelector($connection, $button);
    waitForNavigation($connection);
    checkBrowserEvents($connection->takeEvents(), '/admin/records refused action answer', $report, 409);

    $layouts = 0;
    foreach (['light', 'dark'] as $scheme) {
        $connection->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-color-scheme', 'value' => $scheme]]]);
        foreach (ADMIN_BROWSER_WIDTHS as $width) {
            $connection->call('Emulation.setDeviceMetricsOverride', ['width' => $width, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
            $page = browserEvaluate($connection, <<<'JS'
(() => {
  const luminance = (value) => {
    const [r, g, b] = (value.match(/[\d.]+/g) ?? [0, 0, 0]).slice(0, 3).map((part) => { const c = part / 255; return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; });
    return .2126 * r + .7152 * g + .0722 * b;
  };
  const background = (element) => {
    for (let node = element; node; node = node.parentElement) {
      const color = getComputedStyle(node).backgroundColor;
      if (color !== 'transparent' && !/, 0\)$/.test(color)) return color;
    }
    return getComputedStyle(document.documentElement).colorScheme.includes('dark') && matchMedia('(prefers-color-scheme: dark)').matches ? 'rgb(18, 18, 18)' : 'rgb(255, 255, 255)';
  };
  const message = document.querySelector('[role="status"]');
  const a = message ? luminance(getComputedStyle(message).color) : 0;
  const b = message ? luminance(background(message)) : 0;
  return {
    viewport: window.innerWidth,
    clientWidth: document.documentElement.clientWidth,
    scrollWidth: Math.max(document.documentElement.scrollWidth, document.body.scrollWidth),
    stylesheets: [...document.styleSheets].filter((sheet) => sheet.href).length,
    contrast: (Math.max(a, b) + .05) / (Math.min(a, b) + .05),
    message: message?.textContent ?? '',
  };
})()
JS);
            $label = $scheme . ' ' . $width . ': ' . json_encode($page, JSON_UNESCAPED_UNICODE);
            check(is_array($page) && ($page['viewport'] ?? null) === $width && ($page['scrollWidth'] ?? PHP_INT_MAX) <= ($page['clientWidth'] ?? 0)
                && ($page['stylesheets'] ?? 0) === 1 && ($page['contrast'] ?? 0) >= 4.5, 'The conflict page was not legible at ' . $label, $report);
            $message = is_array($page) && is_string($page['message'] ?? null) ? $page['message'] : '';
            check(str_contains($message, 'Parte dela pode ter sido aplicada') && !str_contains(strtolower($message), 'tente novamente'),
                'The conflict page did not describe a possible partial effect at ' . $label, $report);
            $layouts++;
        }
    }
    $connection->call('Emulation.setDeviceMetricsOverride', ['width' => 1440, 'height' => 900, 'deviceScaleFactor' => 1, 'mobile' => false]);
    $connection->call('Emulation.setEmulatedMedia', ['media' => 'screen', 'features' => [['name' => 'prefers-color-scheme', 'value' => 'light']]]);

    $connection->takeEvents();
    $connection->call('Page.reload');
    waitForNavigation($connection);
    checkBrowserEvents($connection->takeEvents(), '/admin/records refused action reloaded', $report, 400);
    $reloaded = browserEvaluate($connection, 'document.body.innerText');
    $reloadRefused = is_string($reloaded) && str_contains($reloaded, 'Este envio não executou a ação.') && !str_contains(strtolower($reloaded), 'tente novamente');
    check($reloadRefused,
        'Reloading the conflict page was not refused as a replay.', $report);

    // The demo handler answers false for a closed record, so a second execution would end on the 409 page.
    $pdo->prepare("UPDATE demo_records SET status = 'open' WHERE id = :id")->execute([':id' => $id]);
    checkBrowserEvents(navigate($connection, $base . '/admin/records'), '/admin/records double click', $report);
    $point = browserEvaluate($connection, '(() => { const e = document.querySelector(' . json_encode($button, JSON_THROW_ON_ERROR) . "); e.scrollIntoView({block: 'center', inline: 'center'}); const r = e.getBoundingClientRect(); return [r.left + r.width / 2, r.top + r.height / 2]; })()");
    if (!is_array($point) || !is_numeric($point[0] ?? null) || !is_numeric($point[1] ?? null)) {
        throw new RuntimeException('Browser could not locate the action to double click.');
    }
    $connection->takeEvents();
    foreach ([1, 2] as $clickCount) {
        foreach (['mousePressed', 'mouseReleased'] as $type) {
            $connection->call('Input.dispatchMouseEvent', ['type' => $type, 'x' => (float) $point[0], 'y' => (float) $point[1], 'button' => 'left', 'clickCount' => $clickCount]);
        }
    }
    waitForNavigation($connection);
    usleep(500_000);
    $afterDoubleClick = browserEvaluate($connection, 'document.body.innerText');
    $posts = 0;
    foreach ($connection->takeEvents() as $event) {
        $params = $event['params'] ?? null;
        $sent = is_array($params) ? ($params['request'] ?? null) : null;
        if (($event['method'] ?? '') === 'Network.requestWillBeSent' && is_array($sent) && ($sent['method'] ?? '') === 'POST') {
            $posts++;
        }
    }
    check($status() === 'closed' && is_string($afterDoubleClick) && !str_contains($afterDoubleClick, 'A operação não foi concluída.')
        && !str_contains(strtolower($afterDoubleClick), 'tente novamente'),
        'A double click executed the action twice or invited another execution: ' . json_encode($afterDoubleClick, JSON_UNESCAPED_UNICODE), $report);

    return [
        'layouts' => $layouts,
        'reloadRefused' => $reloadRefused,
        'doubleClickPosts' => $posts,
        'doubleClickAnswer' => is_string($afterDoubleClick) && str_contains($afterDoubleClick, 'Este envio não executou a ação.') ? 'replay refused' : 'listing',
    ];
}

/** @return array<string, mixed> */
function runNoJavaScriptFlow(string $base, string $runRoot): array
{
    $profile = $runRoot . DIRECTORY_SEPARATOR . 'chrome-nojs';
    if (!mkdir($profile, 0700) && !is_dir($profile)) {
        throw new RuntimeException('Could not create the no-JavaScript browser profile.');
    }
    $chrome = findChrome();
    $process = launchChrome($chrome, $profile);
    $activePortFile = $profile . DIRECTORY_SEPARATOR . 'DevToolsActivePort';
    $deadline = microtime(true) + 25;
    while (!is_file($activePortFile) && microtime(true) < $deadline) {
        usleep(50_000);
    }
    $activePort = is_file($activePortFile) ? file($activePortFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
    if (!is_array($activePort) || !isset($activePort[0]) || !ctype_digit($activePort[0])) {
        stopProcess($process);
        throw new RuntimeException('No-JavaScript Chrome did not expose DevTools.');
    }
    $port = (int) $activePort[0];
    $raw = localHttpGet($port, '/json/list');
    $targets = is_string($raw) ? json_decode($raw, true) : null;
    $path = null;
    foreach (is_array($targets) ? $targets : [] as $target) {
        if (is_array($target) && ($target['type'] ?? '') === 'page' && is_string($target['webSocketDebuggerUrl'] ?? null)) {
            $path = parse_url($target['webSocketDebuggerUrl'], PHP_URL_PATH);
            break;
        }
    }
    if (!is_string($path)) {
        stopProcess($process);
        throw new RuntimeException('No-JavaScript Chrome did not expose its page.');
    }
    $connection = BrowserCdpConnection::open($port, $path);
    $report = &$GLOBALS['report'];
    try {
        $connection->call('Page.enable');
        $connection->call('DOM.enable');
        $connection->call('Network.enable');
        $connection->call('Log.enable');
        $connection->call('Emulation.setScriptExecutionDisabled', ['value' => true]);
        $step = static function (string $label, ?int $expectedHttpStatus = null) use ($connection, &$report): string {
            $connection->waitForEvent('Page.loadEventFired', 20);
            usleep(100_000);
            checkBrowserEvents($connection->takeEvents(), 'no-JS ' . $label, $report, $expectedHttpStatus);
            return nativeBodyText($connection);
        };
        $connection->call('Page.navigate', ['url' => $base . '/__demo/login']);
        $step('/__demo/login');
        nativeClick($connection, 'main form button[type="submit"]');
        $step('login POST');
        $loginUrl = currentUrl($connection);
        check(str_ends_with($loginUrl, '/admin'), 'Native no-JavaScript login did not redirect to the panel.', $report);

        $connection->call('Page.navigate', ['url' => $base . '/admin/records']);
        $list = $step('/admin/records');
        domNode($connection, '.gt-datagrid__table');
        check(str_contains($list, 'Boreal Cerâmica') && !str_contains($list, 'Calcedônia'), 'No-JavaScript listing did not show only the tenant-a records.', $report);
        $readDemoStatus = static function (string $id) use ($runRoot): ?string {
            $statement = (new PDO('sqlite:' . $runRoot . DIRECTORY_SEPARATOR . 'admin.sqlite'))->prepare('SELECT status FROM demo_records WHERE id = :id');
            $statement->execute([':id' => $id]);
            $status = $statement->fetchColumn();

            return is_string($status) ? $status : null;
        };
        $statusBeforeRefusal = $readDemoStatus('record-a-3');
        nativeClick($connection, 'form.gt-datagrid__row-action:has(input[name="gtg_records_action"][value="close"]):has(input[name="gtg_records_record_id"][value="record-a-3"]) button[type="submit"]');
        $refused = $step('false action', 409);
        check(str_ends_with(currentUrl($connection), '/admin/records') && str_contains($refused, 'A operação não foi concluída.')
            && $statusBeforeRefusal === 'closed' && $readDemoStatus('record-a-3') === $statusBeforeRefusal,
            'No-JavaScript action result false was not displayed as a safe conflict response.', $report);
        check(str_contains($refused, 'Parte dela pode ter sido aplicada') && !str_contains(strtolower($refused), 'tente novamente'),
            'The no-JavaScript conflict page invited a blind retry.', $report);
        $connection->call('Page.reload');
        $resent = $step('false action resent by reload', 400);
        check(str_contains($resent, 'Este envio não executou a ação.') && !str_contains(strtolower($resent), 'tente novamente')
            && $readDemoStatus('record-a-3') === $statusBeforeRefusal,
            'Reloading the no-JavaScript conflict page was not refused as a replay.', $report);
        $connection->call('Page.navigate', ['url' => $base . '/admin/records']);
        $step('/admin/records after false action');
        nativeClick($connection, 'a.gt-admin-record-link[href="/admin/records/record-a-2"]');
        $viewed = $step('grid record link');
        check(str_ends_with(currentUrl($connection), '/admin/records/record-a-2') && str_contains($viewed, 'Boreal Cerâmica'), 'No-JavaScript grid link did not open the record detail.', $report);

        $connection->call('Page.navigate', ['url' => $base . '/admin/records']);
        $step('/admin/records before create');
        nativeClick($connection, 'a[href="/admin/records/new"]');
        $step('/admin/records/new');
        nativeText($connection, 'input[name="name"]', 'Sem JavaScript');
        nativeText($connection, 'input[name="status"]', 'invalid');
        nativeClick($connection, 'main form button[type="submit"]');
        $invalid = $step('invalid create');
        domNode($connection, '[aria-invalid="true"]');
        check(preg_match('/Corrija (?:o problema|os problemas) abaixo/u', $invalid) === 1, 'No-JavaScript validation errors were not rendered in Portuguese: ' . substr(preg_replace('/\s+/', ' ', $invalid) ?? '', 0, 400), $report);
        nativeText($connection, 'input[name="status"]', 'open', true);
        nativeClick($connection, 'main form button[type="submit"]');
        $created = $step('valid create');
        $detailUrl = currentUrl($connection);
        if (preg_match('#/admin/records/([a-f0-9]{16})\z#', $detailUrl, $matches) !== 1) {
            throw new RuntimeException('Native no-JavaScript create did not redirect to a record detail page: url=' . $detailUrl
                . '; body=' . substr($created, 0, 600));
        }
        check(str_contains($created, 'Sem JavaScript'), 'No-JavaScript create did not persist the record.', $report);
        nativeClick($connection, 'a[href$="/edit"]');
        $step('edit form');
        nativeText($connection, 'input[name="name"]', 'Sem JavaScript Editado', true);
        nativeClick($connection, 'main form button[type="submit"]');
        $edited = $step('edit POST');
        check(currentUrl($connection) === $detailUrl && str_contains($edited, 'Sem JavaScript Editado') && !str_contains($edited, 'Sem JavaScriptSem JavaScript'),
            'No-JavaScript edit did not replace and persist the record name.', $report);
        nativeClick($connection, 'a[href$="/delete"]');
        $step('delete confirmation');
        nativeClick($connection, 'main form button[type="submit"]');
        $afterDelete = $step('delete POST');
        $deletedUrl = currentUrl($connection);
        check(str_ends_with($deletedUrl, '/admin/records') && !str_contains($afterDelete, 'Sem JavaScript Editado'), 'Native no-JavaScript delete did not remove the record via its confirmation POST.', $report);
        $connection->call('Page.navigate', ['url' => $detailUrl]);
        $gone = $step('deleted record detail');
        check(str_contains($gone, 'Registro não encontrado'), 'The record deleted without JavaScript is still reachable.', $report);

        return ['login' => $loginUrl, 'detail' => $detailUrl, 'afterDelete' => $deletedUrl, 'gridLink' => true, 'invalidForm' => true, 'falseAction409' => true, 'edited' => true, 'deleted' => true];
    } finally {
        try {
            $connection->call('Browser.close', [], 2);
        } catch (Throwable) {
        }
        $connection->close();
        stopProcess($process);
    }
}

function nativeClick(BrowserCdpConnection $connection, string $selector): void
{
    $node = domNode($connection, $selector);
    $model = $connection->call('DOM.getBoxModel', ['nodeId' => $node])['result']['model']['content'] ?? null;
    if (!is_array($model) || count($model) < 8) {
        throw new RuntimeException('No-JavaScript browser could not locate control: ' . $selector);
    }
    $x = ((float) $model[0] + (float) $model[2] + (float) $model[4] + (float) $model[6]) / 4;
    $y = ((float) $model[1] + (float) $model[3] + (float) $model[5] + (float) $model[7]) / 4;
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mousePressed', 'x' => $x, 'y' => $y, 'button' => 'left', 'clickCount' => 1]);
    $connection->call('Input.dispatchMouseEvent', ['type' => 'mouseReleased', 'x' => $x, 'y' => $y, 'button' => 'left', 'clickCount' => 1]);
}

function nativeText(BrowserCdpConnection $connection, string $selector, string $text, bool $replace = false): void
{
    $node = domNode($connection, $selector);
    $connection->call('DOM.focus', ['nodeId' => $node]);
    if ($replace) {
        $connection->call('Input.dispatchKeyEvent', ['type' => 'keyDown', 'key' => 'a', 'code' => 'KeyA', 'modifiers' => 2, 'windowsVirtualKeyCode' => 65]);
        $connection->call('Input.dispatchKeyEvent', ['type' => 'keyUp', 'key' => 'a', 'code' => 'KeyA', 'modifiers' => 2, 'windowsVirtualKeyCode' => 65]);
    }
    $connection->call('Input.insertText', ['text' => $text]);
}

function nativeBodyText(BrowserCdpConnection $connection): string
{
    $body = domNode($connection, 'body');
    $html = $connection->call('DOM.getOuterHTML', ['nodeId' => $body])['result']['outerHTML'] ?? '';

    return is_string($html) ? html_entity_decode(strip_tags(str_replace('>', '> ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

function domNode(BrowserCdpConnection $connection, string $selector): int
{
    $root = $connection->call('DOM.getDocument', ['depth' => -1])['result']['root']['nodeId'] ?? null;
    if (!is_int($root)) {
        throw new RuntimeException('No-JavaScript browser DOM root is unavailable.');
    }
    $node = $connection->call('DOM.querySelector', ['nodeId' => $root, 'selector' => $selector])['result']['nodeId'] ?? null;
    if (!is_int($node) || $node < 1) {
        throw new RuntimeException('No-JavaScript browser did not find ' . $selector . '.');
    }
    return $node;
}
