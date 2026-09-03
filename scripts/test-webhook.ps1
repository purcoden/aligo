<#
.SYNOPSIS
    Menguji endpoint /webhooks/vipayment tanpa perlu order sungguhan.

.EXAMPLE
    .\scripts\test-webhook.ps1 -BaseUrl "https://xxx.trycloudflare.com"
    .\scripts\test-webhook.ps1 -BaseUrl "https://xxx.trycloudflare.com" -TrxId "VP12345678" -Status processing
#>

[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string] $BaseUrl,

    [string] $TrxId = "TEST-001",

    [ValidateSet("waiting", "processing", "success", "error")]
    [string] $Status = "success",

    [int] $Price = 25000,

    [string] $Target = "08123456789",

    [string] $ServiceName = "XL 25.000",

    # Kirim signature ngawur untuk memastikan endpoint menolak dengan 401.
    [switch] $BadSignature
)

$ErrorActionPreference = "Stop"

function Get-VipSignature {
    $envPath = Join-Path $PSScriptRoot "..\.env"

    if (-not (Test-Path $envPath)) {
        throw "File .env tidak ditemukan di $envPath"
    }

    $lines = Get-Content $envPath
    $apiId = ($lines | Where-Object { $_ -match '^\s*VIPAYMENT_API_ID\s*=' }) -replace '^\s*VIPAYMENT_API_ID\s*=\s*', ''
    $apiKey = ($lines | Where-Object { $_ -match '^\s*VIPAYMENT_API_KEY\s*=' }) -replace '^\s*VIPAYMENT_API_KEY\s*=\s*', ''

    $apiId = $apiId.Trim().Trim('"').Trim("'")
    $apiKey = $apiKey.Trim().Trim('"').Trim("'")

    if (-not $apiId -or -not $apiKey) {
        throw "VIPAYMENT_API_ID atau VIPAYMENT_API_KEY kosong di .env"
    }

    $md5 = [System.Security.Cryptography.MD5]::Create()
    $bytes = $md5.ComputeHash([System.Text.Encoding]::UTF8.GetBytes("$apiId$apiKey"))

    return ([System.BitConverter]::ToString($bytes) -replace '-', '').ToLower()
}

$signature = if ($BadSignature) { "0000000000000000deadbeef00000000" } else { Get-VipSignature }

# Bentuk payload persis seperti callback VIP Reseller: baris dibungkus "data".
$payload = @{
    data = @(
        @{
            trxid   = $TrxId
            data    = $Target
            service = $ServiceName
            status  = $Status
            note    = ""
            price   = $Price
        }
    )
} | ConvertTo-Json -Depth 5 -Compress

$uri = "$($BaseUrl.TrimEnd('/'))/webhooks/vipayment"

Write-Host "POST $uri" -ForegroundColor Cyan
Write-Host "Signature : $signature"
Write-Host "Payload   : $payload"
Write-Host ""

try {
    $response = Invoke-WebRequest -Uri $uri `
        -Method Post `
        -ContentType "application/json" `
        -Headers @{ "X-Client-Signature" = $signature } `
        -Body $payload `
        -UseBasicParsing

    Write-Host "HTTP $($response.StatusCode)" -ForegroundColor Green
    Write-Host $response.Content
}
catch {
    # PowerShell 5.1 dan 7 sama-sama melempar exception untuk status non-2xx.
    # Tipe exception-nya berbeda antar versi, jadi jangan di-catch per tipe —
    # cukup periksa apakah exception-nya membawa response HTTP.
    $webResponse = $_.Exception.Response

    if ($null -eq $webResponse) {
        Write-Host "Request gagal: $($_.Exception.Message)" -ForegroundColor Red
        exit 1
    }

    $statusCode = [int] $webResponse.StatusCode
    $body = ""

    try {
        if ($webResponse.PSObject.Properties.Name -contains 'Content') {
            $body = $webResponse.Content                       # PowerShell 7
        }
        else {
            $reader = New-Object System.IO.StreamReader($webResponse.GetResponseStream())
            $body = $reader.ReadToEnd()                        # PowerShell 5.1
            $reader.Close()
        }
    }
    catch {
        $body = "(body tidak terbaca)"
    }

    $color = if ($statusCode -eq 401 -and $BadSignature) { "Green" } else { "Yellow" }

    Write-Host "HTTP $statusCode" -ForegroundColor $color
    Write-Host $body
}