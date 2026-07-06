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
 * Or interactively:
 *   php artisan tinker
 *   >>> require base_path('bootstrap.php');
 */

// ─────────────────────────────────────────────
// CONFIG — edit these before running
// ─────────────────────────────────────────────
$config = [
    'username' => env('SUPER_ADMIN_USERNAME', 'admin'),
    'email' => 'admin@barikipharmacy.com',
    'password' => 'JadoSoft#2026!X9rK7mP',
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

function step(string $label): void
{
    echo "\n\033[36m▶ $label\033[0m\n";
}

function ok(string $msg): void
{
    echo "  \033[32m✔ $msg\033[0m\n";
}

function note(string $msg): void
{
    echo "  \033[33m→ $msg\033[0m\n";
}

// ─────────────────────────────────────────────
// STEP 1 — Assign super_admin via Seeder
// ─────────────────────────────────────────────
step('Running SuperAdminSeeder');

// Register admin user first (may already exist — catch gracefully)
try {
    $reg = api('POST', "{$config['base_url']}/auth/register", [
        'username' => $config['username'],
        'email' => $config['email'],
        'password' => $config['password'],
        'password_confirmation' => $config['password'],
    ]);
    $token = $reg['token'];
    ok("User registered. Token: $token");
} catch (RuntimeException $e) {
    // User likely already exists — log in instead
    note('Register failed (' . $e->getMessage() . '), trying login…');
    $login = api('POST', "{$config['base_url']}/auth/login", [
        'email' => $config['email'],
        'password' => $config['password'],
    ]);
    $token = $login['token'];
    ok("Logged in. Token: $token");
}

// Run SuperAdminSeeder via Artisan
\Artisan::call('db:seed', [
    '--class' => 'Modules\\Platform\\Database\\Seeders\\SuperAdminSeeder',
    '--force' => true,
]);
ok('SuperAdminSeeder executed.');
echo \Artisan::output();

// ─────────────────────────────────────────────
// STEP 2 — Create root organisation
// ─────────────────────────────────────────────
step('Creating root organisation');
$orgRes = api('POST', "{$config['base_url']}/orgs", ['name' => $config['org_name']], $token);
$orgId = $orgRes['org']['id'];
ok("Organisation created — ID: $orgId  (status: {$orgRes['org']['status']})");

// ─────────────────────────────────────────────
// STEP 3 — Approve organisation
// ─────────────────────────────────────────────
step('Approving organisation');
$approveRes = api('POST', "{$config['base_url']}/admin/orgs/$orgId/approve", [], $token);
ok("Organisation approved — status: {$approveRes['org']['status']}");

// ─────────────────────────────────────────────
// STEP 4 — Get Owner role ID
// ─────────────────────────────────────────────
step('Fetching Owner role');
$roles = api('GET', "{$config['base_url']}/orgs/$orgId/roles", [], $token);
$ownerRole = collect($roles)->firstWhere('name', 'Owner');
if (!$ownerRole) {
    throw new RuntimeException('Owner role not found in response.');
}
$ownerRoleId = $ownerRole['id'];
ok("Owner role ID: $ownerRoleId");

// ─────────────────────────────────────────────
// STEP 5 — Collect all permission IDs
// ─────────────────────────────────────────────
step('Fetching permissions');
$permsRes = api('GET', "{$config['base_url']}/orgs/$orgId/permissions", [], $token);
$permissionIds = array_column($permsRes['data'], 'id');
$count = count($permissionIds);
ok("Found $count permissions.");

// ─────────────────────────────────────────────
// STEP 6 — Assign all permissions to Owner role
// ─────────────────────────────────────────────
step('Assigning all permissions to Owner role');
$assignRes = api(
    'POST',
    "{$config['base_url']}/orgs/$orgId/roles/$ownerRoleId/permissions",
    ['permission_ids' => $permissionIds],
    $token
);
$assigned = count($assignRes['role']['permissions'] ?? []);
ok("Permissions assigned: $assigned / $count");

// ─────────────────────────────────────────────
// STEP 7 — Disable public self-enrollment
// ─────────────────────────────────────────────
step('Disabling public self-enrollment');
$flagRes = api(
    'PATCH',
    "{$config['base_url']}/admin/flags/platform.default_org_id",
    ['value' => false],
    $token
);
ok("Flag '{$flagRes['flag']['key']}' set to: " . ($flagRes['flag']['value'] ? 'true' : 'false'));

// ─────────────────────────────────────────────
// DONE
// ─────────────────────────────────────────────
echo "\n\033[32m━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\033[0m\n";
echo "\033[32m  Bootstrap complete!\033[0m\n";
echo "\033[32m━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━\033[0m\n";
echo "  Org ID    : $orgId\n";
echo "  Role ID   : $ownerRoleId\n";
echo "  Token     : $token\n";
echo "  Login URL : http://127.0.0.1:8000\n";
echo "  Email     : {$config['email']}\n";
echo "  Password  : {$config['password']}\n\n";