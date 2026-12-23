<?php

declare(strict_types=1);

/**
 * Waitlist signups are capped per IP and per address. Shop managers are
 * exempt; a customer's own account address gets a per-account cap.
 *
 * Run: php tests/signup-throttle-check.php
 */

define('ABSPATH', __DIR__ . '/');
define('HOUR_IN_SECONDS', 3600);
define('DAY_IN_SECONDS', 86400);

$GLOBALS['transients'] = [];

function get_transient(string $key)
{
    return $GLOBALS['transients'][$key] ?? false;
}

function set_transient(string $key, $value, int $ttl): bool
{
    $GLOBALS['transients'][$key] = $value;
    return true;
}

function sanitize_text_field(string $value): string
{
    return trim($value);
}

function wp_unslash($value)
{
    return $value;
}

$GLOBALS['current_user'] = null;
$GLOBALS['can_manage'] = false;

function is_user_logged_in(): bool
{
    return $GLOBALS['current_user'] !== null;
}

function get_current_user_id(): int
{
    return isset($GLOBALS['current_user']) ? 7 : 0;
}

function wp_get_current_user(): object
{
    return $GLOBALS['current_user'] ?? (object) ['user_email' => ''];
}

function current_user_can(string $cap): bool
{
    return $cap === 'manage_woocommerce' && $GLOBALS['can_manage'];
}

require_once __DIR__ . '/../lib/storefront-kit/Waitlist/WaitlistRepository.php';
require_once __DIR__ . '/../lib/storefront-kit/Waitlist/WaitlistEngine.php';

use Waitlist\Vendor\StorefrontKit\Waitlist\WaitlistEngine;

$repository = new class implements Waitlist\Vendor\StorefrontKit\Waitlist\WaitlistRepository {
    public function subscribe(int $productId, string $email, ?int $userId): int { return 0; }
    public function findPendingByProduct(int $productId): iterable { return []; }
    public function findPendingBatch(int $productId, int $limit, string $afterCreatedAt = '', int $afterId = 0): iterable { return []; }
    public function markNotified(int $id): void {}
};

$engine = new WaitlistEngine(
    repository: $repository,
    ajaxAction: 'restock_waitlist_subscribe',
    nonceAction: 'restock_waitlist',
    scriptObjectName: 'restockWaitlist',
    assetHandle: 'restock-waitlist',
    styleUrl: '',
    scriptUrl: '',
    version: '0',
    templateName: 'single-product/waitlist-form',
    defaultMessages: [],
    isEnabled: static fn (): bool => true,
    settings: static fn (): array => [],
    renderTemplate: static function (string $template, array $data): void {
    },
);

$throttled = \Closure::bind(fn (string $email): bool => $this->signupThrottled($email), $engine, WaitlistEngine::class);
$failures = 0;
$check = static function (string $label, bool $ok) use (&$failures): void {
    $failures += $ok ? 0 : 1;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $label . "\n";
};

$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
$results = [];
for ($i = 0; $i < 6; $i++) {
    $results[] = $throttled('Victim@example.com');
}
$check('same address: 5 signups pass', $results === [false, false, false, false, false, true]);
$check('address cap ignores case', $throttled('victim@EXAMPLE.com'));

$GLOBALS['transients'] = [];
$results = [];
for ($i = 0; $i < 11; $i++) {
    $results[] = $throttled("user{$i}@example.com");
}
$check('same IP: 10 signups pass, 11th is capped', ! in_array(true, array_slice($results, 0, 10), true) && $results[10] === true);

$GLOBALS['transients'] = [];
for ($i = 0; $i < 10; $i++) {
    $_SERVER['REMOTE_ADDR'] = "2001:db8:1:2::{$i}";
    $throttled("v6user{$i}@example.com");
}
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::1';
$check('IPv6 addresses in one /64 share the cap', $throttled('another@example.com'));
$_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::1';
$check('a different /64 has its own cap', ! $throttled('third@example.com'));

$GLOBALS['transients'] = [];
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$GLOBALS['current_user'] = (object) ['user_email' => 'Me@example.com'];
$results = [];
for ($i = 0; $i < 11; $i++) {
    $results[] = $throttled("victim{$i}@example.com");
}
$check('logged-in customer: third-party addresses are capped', $results[10] === true);
$own = [];
for ($i = 0; $i < 31; $i++) {
    $own[] = $throttled('me@EXAMPLE.com');
}
$check('logged-in customer: own address passes 30 a day', ! in_array(true, array_slice($own, 0, 30), true));
$check('logged-in customer: own address is capped after 30', $own[30] === true);
$GLOBALS['can_manage'] = true;
$check('shop manager is never capped', ! $throttled('anyone@example.com'));

exit($failures > 0 ? 1 : 0);
