<?php

declare(strict_types=1);

// Child process for the replay regression: it opens the shared PHP session, waits until the barrier time so both
// processes contend for the session lock, then tries to consume the same CSRF token once.

require dirname(__DIR__, 2) . '/vendor/autoload.php';

$arguments = $_SERVER['argv'] ?? [];
$arguments = is_array($arguments) ? array_values($arguments) : [];
[, $savePath, $sessionId, $token, $barrier] = $arguments + [null, null, null, null, null];
if (!is_string($savePath) || !is_string($sessionId) || !is_string($token) || !is_string($barrier) || !is_numeric($barrier)) {
    fwrite(STDERR, "usage: replay-race.php <save-path> <session-id> <token> <barrier>\n");
    exit(2);
}
ini_set('session.use_cookies', '0');
ini_set('session.use_strict_mode', '0');
session_save_path($savePath);
session_id($sessionId);
$wait = (float) $barrier - microtime(true);
if ($wait > 0) {
    usleep((int) ($wait * 1_000_000));
}
if (!session_start()) {
    exit(3);
}
usleep(200_000);
$accepted = (new GouveaTech\Admin\NativeSessionAdminPostReplayGuard())->consume($token);
session_write_close();
fwrite(STDOUT, $accepted ? 'accepted' : 'refused');
