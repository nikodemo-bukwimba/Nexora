<?php

/**
 * Nexora / Jadosoft — One-shot bootstrap script
 *
 * Run AFTER:
 *   1. Database + schemas created in PostgreSQL
 *   2. php artisan migrate:fresh --force
 *   3. php artisan db:seed
 *
 * Usage:
 *   php artisan tinker --execute="require base_path('bootstrap.php');"
 *
 * Two accounts are created:
 *
 *   [1] Platform Super Admin — operates the SaaS platform
 *       • Has super_admin platform role
 *       • Approves orgs, manages flags, sees all tenants
 *       • NOT a member of any organisation
 *
 *   [2] Org Owner — operates Bariki Pharmacy tenant
 *       • Has Owner org role with all 78 permissions
 *       • No platform-level access
 *       • This is who staff log in as day-to-day
 */

// ─────────────────────────────────────────────
// CONFIG — edit before running
// ─────────────────────────────────────────────
$config = [

    // Platform-level super admin (SaaS operator)
    'platform_admin' => [
        'username' => env('SUPER_ADMIN_USERNAME', 'admin'),
        'email' => 'admin@jadosoft.com',
        'password' => 'JadoSoft#2026!X9rK7mP',
    ],

    // Organisation owner (Bariki Pharmacy tenant admin)
    'org_owner' => [
        'username' => 'bariki_admin',
        'email' => 'admin@barikipharmacy.com',
        'password' => 'Bariki@Admin12@#',
    ],

    'org_name' => 'Bariki Pharmacy',
    'base_url' => 'https://jadosoft.online/api/v1',
];

// ─────────────────────────────────────────────
// HELPERS
// ─────────────────────────────────────────────
function api(string $method, string $url, array $payload = [], string $token = ''): array
{
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json', 'Accept: application/json'];
    if ($token) {
        $headers[] = "Authorization: Bearer $token";
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
    ]);
    if (!empty($payload)) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Strip UTF-8 BOM if present
    $raw = ltrim($raw, "\xEF\xBB\xBF");

    $decoded = json_decode($raw, true);
    if ($decoded === null) {
        throw new RuntimeException("[$status] Non-JSON response: $raw");
    }
    if ($status >= 400) {
        $msg = $decoded['message'] ?? $raw;
        throw new RuntimeException("[$status] $msg");
    }
    return $decoded;
}

function registerOrLogin(array $user, string $baseUrl): string
{
    try {
        $res = api('POST', "$baseUrl/auth/register", [
            'username' => $user['username'],
            'email' => $user['email'],
            'password' => $user['password'],
            'password_confirmation' => $user['password'],
        ]);
        ok("Registered '{$user['username']}'.");
        return $res['token'];
    } catch (RuntimeException $e) {
        note("Register failed ({$e->getMessage()}), trying login…");
        $res = api('POST', "$baseUrl/auth/login", [
            'email' => $user['email'],
            'password' => $user['password'],
        ]);
        ok("Logged in as '{$user['username']}'.");
        return $res['token'];
    }
}

function step(string $label): void
{
    echo "\n\033[36m▶ $label\033[0m\n";
}

function ok(string $msg): void
{
    echo "  \033[32m✔ $msg\033[0m\n";
}

function note(string $msg): void   // was: function info(string $msg): void
{
    echo "  \033[33m→ $msg\033[0m\n";
}

function divider(): void
{
    echo "\n\033[90m" . str_repeat('─', 48) . "\033[0m\n";
}

// ═════════════════════════════════════════════
// PART A — PLATFORM SUPER ADMIN
// ═════════════════════════════════════════════
divider();
echo "\033[35m  PART A — Platform Super Admin\033[0m\n";
divider();

// A1 — Register platform admin
step("Registering platform admin ({$config['platform_admin']['email']})");
$platformToken = registerOrLogin($config['platform_admin'], $config['base_url']);

// A2 — Assign super_admin role via seeder
step('Assigning super_admin platform role');
\Artisan::call('db:seed', [
    '--class' => 'Modules\\Platform\\Database\\Seeders\\SuperAdminSeeder',
    '--force' => true,
]);
ok('SuperAdminSeeder executed.');
echo \Artisan::output();

// ═════════════════════════════════════════════
// PART B — ORG OWNER
// ═════════════════════════════════════════════
divider();
echo "\033[35m  PART B — Organisation Owner\033[0m\n";
divider();

// B1 — Register org owner
step("Registering org owner ({$config['org_owner']['email']})");
$orgOwnerToken = registerOrLogin($config['org_owner'], $config['base_url']);

// B2 — Create root organisation (org owner is auto-added as Owner)
step("Creating organisation '{$config['org_name']}'");
$orgRes = api('POST', "{$config['base_url']}/orgs", ['name' => $config['org_name']], $orgOwnerToken);
$orgId = $orgRes['org']['id'];
ok("Organisation created — ID: $orgId  (status: {$orgRes['org']['status']})");

// B3 — Approve organisation (requires platform admin token)
step('Approving organisation (as platform admin)');
$approveRes = api('POST', "{$config['base_url']}/admin/orgs/$orgId/approve", [], $platformToken);
ok("Organisation approved — status: {$approveRes['org']['status']}");

// B4 — Get Owner role ID (scoped to org owner's token)
step('Fetching Owner role');
$roles = api('GET', "{$config['base_url']}/orgs/$orgId/roles", [], $orgOwnerToken);
$ownerRole = collect($roles)->firstWhere('name', 'Owner');
if (!$ownerRole) {
    throw new RuntimeException('Owner role not found.');
}
$ownerRoleId = $ownerRole['id'];
ok("Owner role ID: $ownerRoleId");

// B5 — Collect all permission IDs
step('Fetching all available permissions');
$permsRes = api('GET', "{$config['base_url']}/orgs/$orgId/permissions", [], $orgOwnerToken);
$permissionIds = array_column($permsRes['data'], 'id');
$count = count($permissionIds);
ok("Found $count permissions.");

// B6 — Assign all permissions to Owner role
step('Assigning all permissions to Owner role');
$assignRes = api(
    'POST',
    "{$config['base_url']}/orgs/$orgId/roles/$ownerRoleId/permissions",
    ['permission_ids' => $permissionIds],
    $orgOwnerToken
);
$assigned = count($assignRes['role']['permissions'] ?? []);
ok("Permissions assigned: $assigned / $count");

// ═════════════════════════════════════════════
// PART C — LOCK DOWN PLATFORM
// ═════════════════════════════════════════════
divider();
echo "\033[35m  PART C — Lock Down\033[0m\n";
divider();

// C1 — Disable public self-enrollment
step('Disabling public self-enrollment');
$flagRes = api(
    'PATCH',
    "{$config['base_url']}/admin/flags/platform.default_org_id",
    ['value' => false],
    $platformToken
);
ok("Flag '{$flagRes['flag']['key']}' set to: " . ($flagRes['flag']['value'] ? 'true' : 'false'));

// ═════════════════════════════════════════════
// SUMMARY
// ═════════════════════════════════════════════
echo "\n\033[32m" . str_repeat('━', 48) . "\033[0m\n";
echo "\033[32m  Bootstrap complete!\033[0m\n";
echo "\033[32m" . str_repeat('━', 48) . "\033[0m\n";

echo "\n\033[35m  Platform Super Admin\033[0m\n";
echo "  Email    : {$config['platform_admin']['email']}\n";
echo "  Password : {$config['platform_admin']['password']}\n";
echo "  Role     : super_admin (platform-wide)\n";
echo "  Token    : $platformToken\n";

echo "\n\033[35m  Organisation Owner — {$config['org_name']}\033[0m\n";
echo "  Email    : {$config['org_owner']['email']}\n";
echo "  Password : {$config['org_owner']['password']}\n";
echo "  Role     : Owner (all $assigned org permissions)\n";
echo "  Org ID   : $orgId\n";
echo "  Token    : $orgOwnerToken\n";

echo "\n  Login URL : https://jadosoft.online/api/v1";
