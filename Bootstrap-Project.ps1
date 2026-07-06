###############################################################################
# Bootstrap-Project.ps1
# Bootstraps a fresh project with a platform admin and an org owner.
# All IDs are resolved dynamically — nothing is hardcoded.
###############################################################################

# ── Configuration ─────────────────────────────────────────────────────────────
$config = @{
    base_url = "http://127.0.0.1:8000/api/v1"
    org_name = "Bariki Pharmacy"

    platform_admin = @{
        username = "platform_admin"
        email    = "admin@jadosoft.com"
        password = "Platform@123456"
    }

    org_owner = @{
        username = "bariki_admin"
        email    = "admin@barikipharmacy.com"
        password = "Bariki@123456"
    }
}
# ──────────────────────────────────────────────────────────────────────────────

Set-StrictMode -Version Latest
$ErrorActionPreference = "Stop"

# ── Helpers ───────────────────────────────────────────────────────────────────

function Invoke-Api {
    param(
        [string]$Uri,
        [string]$Method = "GET",
        [hashtable]$Headers = @{},
        [string]$Body = $null
    )

    $params = @{
        Uri     = $Uri
        Method  = $Method
        Headers = $Headers
    }

    if ($Body) {
        $params["ContentType"] = "application/json"
        $params["Body"]        = $Body
    }

    # Use RawContentStream to avoid BOM / encoding issues
    $response = Invoke-WebRequest @params
    $stream   = $response.RawContentStream
    $bytes    = New-Object byte[] $stream.Length
    $stream.Read($bytes, 0, $bytes.Length) | Out-Null
    $json = [System.Text.Encoding]::UTF8.GetString($bytes).TrimStart([char]0xFEFF).Trim()
    return $json | ConvertFrom-Json
}

function Auth-Headers([string]$token) {
    return @{ Authorization = "Bearer $token" }
}

function Step([string]$msg) {
    Write-Host "`n==> $msg" -ForegroundColor Cyan
}

function Ok([string]$msg) {
    Write-Host "    OK: $msg" -ForegroundColor Green
}

# ── Step 1: Register platform_admin ──────────────────────────────────────────
Step "Registering platform_admin ($($config.platform_admin.username))"

$adminReg = Invoke-Api `
    -Uri    "$($config.base_url)/auth/register" `
    -Method POST `
    -Body   (@{
        username              = $config.platform_admin.username
        email                 = $config.platform_admin.email
        password              = $config.platform_admin.password
        password_confirmation = $config.platform_admin.password
    } | ConvertTo-Json -Compress)

$adminToken  = $adminReg.token
$adminUserId = $adminReg.user.id
Ok "platform_admin id=$adminUserId"

# ── Step 2: Seed super_admin role via Artisan ─────────────────────────────────
Step "Seeding SuperAdmin platform role"
php artisan db:seed --class="Modules\Platform\Database\Seeders\SuperAdminSeeder"
Ok "SuperAdmin seeded"

# ── Step 3: Register org_owner ────────────────────────────────────────────────
Step "Registering org_owner ($($config.org_owner.username))"

$ownerReg = Invoke-Api `
    -Uri    "$($config.base_url)/auth/register" `
    -Method POST `
    -Body   (@{
        username              = $config.org_owner.username
        email                 = $config.org_owner.email
        password              = $config.org_owner.password
        password_confirmation = $config.org_owner.password
    } | ConvertTo-Json -Compress)

$ownerToken  = $ownerReg.token
$ownerUserId = $ownerReg.user.id
Ok "org_owner id=$ownerUserId"

# ── Step 4: Create the root organisation (as org_owner) ──────────────────────
Step "Creating organisation '$($config.org_name)'"

$orgResponse = Invoke-Api `
    -Uri     "$($config.base_url)/orgs" `
    -Method  POST `
    -Headers (Auth-Headers $ownerToken) `
    -Body    (@{ name = $config.org_name } | ConvertTo-Json -Compress)

$orgId = $orgResponse.org.id
Ok "org id=$orgId  status=$($orgResponse.org.status)"

# ── Step 5: Approve the organisation (as platform_admin) ─────────────────────
Step "Approving organisation"

$approveResponse = Invoke-Api `
    -Uri     "$($config.base_url)/admin/orgs/$orgId/approve" `
    -Method  POST `
    -Headers (Auth-Headers $adminToken)

Ok "org status=$($approveResponse.org.status)"

# ── Step 6: Resolve Owner role ID ─────────────────────────────────────────────
Step "Resolving Owner role ID"

$roles       = Invoke-Api -Uri "$($config.base_url)/orgs/$orgId/roles" -Headers (Auth-Headers $ownerToken)
$ownerRoleId = ($roles | Where-Object { $_.slug -eq "owner" }).id

if (-not $ownerRoleId) { throw "Owner role not found in org $orgId" }
Ok "Owner role id=$ownerRoleId"

# ── Step 7: Fetch all permission IDs ──────────────────────────────────────────
Step "Fetching all permissions"

$permsResponse = Invoke-Api -Uri "$($config.base_url)/orgs/$orgId/permissions" -Headers (Auth-Headers $ownerToken)
$permissionIds = $permsResponse.data.id
Ok "Found $($permissionIds.Count) permissions"

# ── Step 8: Assign all permissions to Owner role ──────────────────────────────
Step "Assigning all permissions to Owner role"

$assignResult = Invoke-Api `
    -Uri     "$($config.base_url)/orgs/$orgId/roles/$ownerRoleId/permissions" `
    -Method  POST `
    -Headers (Auth-Headers $ownerToken) `
    -Body    (@{ permission_ids = $permissionIds } | ConvertTo-Json -Depth 5 -Compress)

Ok "Permissions assigned"

# ── Summary ───────────────────────────────────────────────────────────────────
Write-Host "`n############################################################" -ForegroundColor Yellow
Write-Host "  Bootstrap complete!" -ForegroundColor Yellow
Write-Host "############################################################" -ForegroundColor Yellow
Write-Host ""
Write-Host "  platform_admin"
Write-Host "    user id  : $adminUserId"
Write-Host "    token    : $adminToken"
Write-Host ""
Write-Host "  org_owner ($($config.org_owner.username))"
Write-Host "    user id  : $ownerUserId"
Write-Host "    token    : $ownerToken"
Write-Host ""
Write-Host "  organisation"
Write-Host "    id       : $orgId"
Write-Host "    owner role id : $ownerRoleId"
Write-Host "    permissions   : $($permissionIds.Count) assigned"
Write-Host ""