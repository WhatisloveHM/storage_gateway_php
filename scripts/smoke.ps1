param(
    [string]$Base = "http://localhost:8011"
)

Set-Location (Join-Path $PSScriptRoot "..")

$failures = 0
$varDir = Join-Path $PSScriptRoot "..\var"
New-Item -ItemType Directory -Force -Path $varDir | Out-Null
$sample = Join-Path $varDir "sample.png"
$txt = Join-Path $varDir "sample.txt"
if (-not (Test-Path $sample)) {
    docker compose run --rm api php bin/make-sample-image.php
    if ($LASTEXITCODE -ne 0) { throw "Sample image generation failed" }
}
Set-Content -Path $txt -Value "smoke test" -Encoding ASCII

function Check([string]$Name, [bool]$Condition) {
    if ($Condition) { Write-Host "PASS $Name" }
    else { Write-Host "FAIL $Name"; $script:failures++ }
}

function Warn([string]$Name, [bool]$Condition) {
    if ($Condition) { Write-Host "PASS $Name" }
    else { Write-Host "WARN $Name" }
}

function CurlStatus([string]$Url, [string]$OutFile, [string]$HeadersFile) {
    if ($HeadersFile) {
        return (curl.exe -s -D $HeadersFile -o $OutFile -w "%{http_code}" $Url)
    }
    return (curl.exe -s -o $OutFile -w "%{http_code}" $Url)
}

$healthBody = Join-Path $varDir "health.json"
$code = CurlStatus "$Base/health" $healthBody $null
Check "health 200" ($code -eq "200")

$imageBody = Join-Path $varDir "upload-image.json"
$imageHeaders = Join-Path $varDir "upload-image.headers"
$code = (curl.exe -s -D $imageHeaders -o $imageBody -w "%{http_code}" -F "tenant_id=demo-shared" -F "category=image" -F "visibility=public" -F "generate_thumbnails=true" -F "file=@$sample" "$Base/api/v1/files")
Check "upload image 201" ($code -eq "201")
$imageJson = $null
if (Test-Path $imageBody) { try { $imageJson = Get-Content $imageBody -Raw | ConvertFrom-Json } catch {} }
$id = $null
$firstVariant = $null
if ($null -ne $imageJson) {
    $id = [string]$imageJson.id
    if ($imageJson.variants.Count -gt 0) { $firstVariant = [string]$imageJson.variants[0].variant }
}
Check "upload image variants configured" ($null -ne $imageJson -and $imageJson.variants.Count -gt 0)

$txtBody = Join-Path $varDir "upload-txt.json"
$code = (curl.exe -s -o $txtBody -w "%{http_code}" -F "tenant_id=demo-shared" -F "category=document" -F "visibility=tenant_private" -F "generate_thumbnails=true" -F "file=@$txt" "$Base/api/v1/files")
Check "upload txt 201" ($code -eq "201")
$txtJson = $null
if (Test-Path $txtBody) { try { $txtJson = Get-Content $txtBody -Raw | ConvertFrom-Json } catch {} }
Check "txt variants count 0" ($null -ne $txtJson -and $txtJson.variants.Count -eq 0)

$badBody = Join-Path $varDir "bad-category.json"
$badHeaders = Join-Path $varDir "bad-category.headers"
$code = (curl.exe -s -D $badHeaders -o $badBody -w "%{http_code}" -F "tenant_id=demo-shared" -F "category=bad" -F "visibility=public" -F "file=@$txt" "$Base/api/v1/files")
Check "invalid category 400" ($code -eq "400")
$badHeader = if (Test-Path $badHeaders) { Get-Content $badHeaders -Raw } else { "" }
Check "invalid category problem content type" ($badHeader -match "(?i)application/problem\+json")

$boolBody = Join-Path $varDir "bad-bool.json"
$code = (curl.exe -s -o $boolBody -w "%{http_code}" -F "tenant_id=demo-shared" -F "category=document" -F "visibility=public" -F "generate_thumbnails=1" -F "file=@$txt" "$Base/api/v1/files")
Check "generate_thumbnails=1 400" ($code -eq "400")

if ($null -ne $id -and $null -ne $firstVariant) {
    $urlBody = Join-Path $varDir "url-variant.json"
    $code = CurlStatus "$Base/api/v1/files/$id/url?variant=$firstVariant" $urlBody $null
    Check "GET variant URL 200" ($code -eq "200")

    $sizeBody = Join-Path $varDir "url-size.json"
    $code = CurlStatus "$Base/api/v1/files/$id/url?width=200&height=200&fit=cover&format=webp" $sizeBody $null
    Check "GET dynamic size URL 200" ($code -eq "200")

    $presignBody = Join-Path $varDir "url-presign.json"
    $code = CurlStatus "$Base/api/v1/files/$id/url?force_presign=true" $presignBody $null
    $presignJson = $null
    if (Test-Path $presignBody) { try { $presignJson = Get-Content $presignBody -Raw | ConvertFrom-Json } catch {} }
    Check "force presign kind" ($code -eq "200" -and $null -ne $presignJson -and $presignJson.kind -eq "presigned")

    $downloadBody = Join-Path $varDir "download-url.json"
    $code = CurlStatus "$Base/api/v1/files/$id/download-url" $downloadBody $null
    $downloadJson = $null
    if (Test-Path $downloadBody) { try { $downloadJson = Get-Content $downloadBody -Raw | ConvertFrom-Json } catch {} }
    Check "download URL kind presigned" ($code -eq "200" -and $null -ne $downloadJson -and $downloadJson.kind -eq "presigned")

    $downloadHeaders = Join-Path $varDir "download.headers"
    $downloadObject = Join-Path $varDir "download-object"
    $downloadCode = "0"
    if ($null -ne $downloadJson) {
        $downloadCode = (curl.exe -s -D $downloadHeaders -o $downloadObject -w "%{http_code}" "$($downloadJson.url)")
    }
    Check "fetch presigned download 200" ($downloadCode -eq "200")
    $downloadHeaderText = if (Test-Path $downloadHeaders) { Get-Content $downloadHeaders -Raw } else { "" }
    Warn "download Content-Disposition attachment" ($downloadHeaderText -match "(?i)content-disposition:.*attachment")

    $refBody = Join-Path $varDir "reference.json"
    $refJson = '{"tenantId":"demo-shared","sourceSystem":"orders","entityType":"order","entityId":"smoke-1"}'
    $refRequestFile = Join-Path $varDir "reference-request.json"
    Set-Content -Path $refRequestFile -Value $refJson -NoNewline -Encoding ASCII
    $refHeaders = Join-Path $varDir "reference.headers"
    $code = (curl.exe -s -D $refHeaders -o $refBody -w "%{http_code}" -H "Content-Type: application/json" --data-binary "@$refRequestFile" "$Base/api/v1/files/$id/references")
    Check "attach reference first 201" ($code -eq "201")
    $code = (curl.exe -s -o $refBody -w "%{http_code}" -H "Content-Type: application/json" --data-binary "@$refRequestFile" "$Base/api/v1/files/$id/references")
    Check "attach reference again 200" ($code -eq "200")

    $deleteOut = Join-Path $varDir "delete.out"
    $code = (curl.exe -s -o $deleteOut -w "%{http_code}" -X DELETE "$Base/api/v1/files/$id")
    Check "delete referenced file 409" ($code -eq "409")

    $query = "tenant_id=demo-shared&source_system=orders&entity_type=order&entity_id=smoke-1"
    $code = (curl.exe -s -o $deleteOut -w "%{http_code}" -X DELETE "$Base/api/v1/files/$id/references?$query")
    Check "detach reference 204" ($code -eq "204")

    $code = (curl.exe -s -o $deleteOut -w "%{http_code}" -X DELETE "$Base/api/v1/files/$id")
    Check "delete file 204" ($code -eq "204")

    $code = (curl.exe -s -o $deleteOut -w "%{http_code}" -X DELETE "$Base/api/v1/files/$id")
    Check "delete file again 404" ($code -eq "404")

    $code = CurlStatus "$Base/api/v1/files/$id/url" (Join-Path $varDir "url-after-delete.json") $null
    Check "GET URL after delete 404" ($code -eq "404")
}
else {
    Write-Host "FAIL upload image id/variant unavailable"
    $failures++
}

if ($failures -gt 0) { exit 1 }
exit 0
