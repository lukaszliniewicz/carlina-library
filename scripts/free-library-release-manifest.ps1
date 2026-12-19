# Shared, neutral manifest helpers for exact Free Library artifact promotion.

function Get-FreeLibraryReleaseManifestPath {
    param(
        [Parameter(Mandatory = $true)][string] $ArtifactPath
    )

    return "$ArtifactPath.release.json"
}

function Get-FreeLibrarySourceCommit {
    try {
        $gitStatus = (& git status --porcelain --untracked-files=all 2>$null | Out-String).Trim()
        if ($LASTEXITCODE -ne 0 -or -not [string]::IsNullOrWhiteSpace($gitStatus)) {
            return 'unknown'
        }

        $commit = (& git rev-parse --verify HEAD 2>$null | Out-String).Trim()
        if ($LASTEXITCODE -ne 0 -or $commit -notmatch '^[0-9a-f]{40}$') {
            return 'unknown'
        }

        return $commit.ToLowerInvariant()
    } catch {
        return 'unknown'
    }
}

function Get-FreeLibraryVersion {
    param(
        [Parameter(Mandatory = $true)][string] $Root
    )

    $mainFile = Join-Path $Root 'free-library.php'
    if (-not (Test-Path -LiteralPath $mainFile -PathType Leaf)) {
        throw "Plugin entrypoint is missing: $mainFile"
    }
    $source = Get-Content -LiteralPath $mainFile -Raw
    $headerMatch = [regex]::Match($source, '(?mi)^\s*\*\s*Version:\s*([^\s]+)\s*$')
    $constantMatch = [regex]::Match($source, "(?m)^define\(\s*'FREE_LIBRARY_VERSION'\s*,\s*'([^']+)'\s*\);")
    if (-not $headerMatch.Success -or -not $constantMatch.Success) {
        throw 'Could not determine the Free Library version from free-library.php.'
    }
    if ($headerMatch.Groups[1].Value -cne $constantMatch.Groups[1].Value) {
        throw 'The Free Library plugin header and FREE_LIBRARY_VERSION constant disagree.'
    }

    return $headerMatch.Groups[1].Value
}

function Write-FreeLibraryReleaseManifest {
    param(
        [Parameter(Mandatory = $true)][string] $ManifestPath,
        [Parameter(Mandatory = $true)][string] $ArtifactPath,
        [Parameter(Mandatory = $true)][string] $Version,
        [Parameter(Mandatory = $true)][string] $Sha256,
        [Parameter(Mandatory = $true)][string] $DeployedAt,
        [string] $SourceCommit = 'unknown'
    )

    $manifest = [ordered]@{
        schema_version = 1
        component = 'free-library'
        environment = 'dev'
        artifact = [System.IO.Path]::GetFileName($ArtifactPath)
        version = $Version
        sha256 = $Sha256.ToLowerInvariant()
        source_commit = $SourceCommit
        deployed_at = $DeployedAt
    }
    $json = $manifest | ConvertTo-Json -Depth 4
    [System.IO.File]::WriteAllText(
        [System.IO.Path]::GetFullPath($ManifestPath),
        $json + [Environment]::NewLine,
        [System.Text.UTF8Encoding]::new($false)
    )

    return $manifest
}

function Read-FreeLibraryReleaseManifest {
    param(
        [Parameter(Mandatory = $true)][string] $ManifestPath
    )

    $resolved = [System.IO.Path]::GetFullPath($ManifestPath)
    if (-not (Test-Path -LiteralPath $resolved -PathType Leaf)) {
        throw "Release manifest not found: $resolved"
    }

    try {
        return (Get-Content -LiteralPath $resolved -Raw | ConvertFrom-Json)
    } catch {
        throw "Release manifest is not valid JSON: $resolved"
    }
}

function Assert-FreeLibraryReleaseManifest {
    param(
        [Parameter(Mandatory = $true)] $Manifest,
        [Parameter(Mandatory = $true)][string] $ArtifactPath,
        [Parameter(Mandatory = $true)][string] $Version,
        [Parameter(Mandatory = $true)][string] $Sha256
    )

    if ([int]$Manifest.schema_version -ne 1) {
        throw 'Release manifest schema_version must be 1.'
    }
    if ([string]$Manifest.component -cne 'free-library') {
        throw 'Release manifest component must be free-library.'
    }
    if ([string]$Manifest.environment -cne 'dev') {
        throw 'Release manifest environment must be dev.'
    }
    $sourceCommit = [string]$Manifest.source_commit
    if ($sourceCommit -cne 'unknown' -and $sourceCommit -cnotmatch '^[0-9a-f]{40}$') {
        throw 'Release manifest source_commit must be lowercase 40-hex or unknown.'
    }
    if ([string]$Manifest.artifact -cne [System.IO.Path]::GetFileName($ArtifactPath)) {
        throw 'Release manifest artifact name does not match the candidate package.'
    }
    if ([string]$Manifest.version -cne $Version) {
        throw 'Release manifest version does not match the candidate package.'
    }
    if ([string]$Manifest.sha256 -notmatch '^[0-9a-fA-F]{64}$' -or [string]$Manifest.sha256 -cne $Sha256.ToLowerInvariant()) {
        throw 'Release manifest checksum does not match the candidate package.'
    }
    $deploymentValue = $Manifest.deployed_at
    $deploymentText = if ($deploymentValue -is [DateTime] -or $deploymentValue -is [DateTimeOffset]) {
        ([DateTimeOffset]$deploymentValue).ToUniversalTime().ToString('o')
    } else {
        [string]$deploymentValue
    }
    if ([string]::IsNullOrWhiteSpace($deploymentText)) {
        throw 'Release manifest deployed_at is required.'
    }
    if ($deploymentText -notmatch '^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,7})?(Z|[+-]\d{2}:\d{2})$') {
        throw 'Release manifest deployed_at must be an ISO-8601 timestamp.'
    }
    $parsedDeploymentTime = [DateTimeOffset]::MinValue
    if (-not [DateTimeOffset]::TryParse(
        $deploymentText,
        [Globalization.CultureInfo]::InvariantCulture,
        [Globalization.DateTimeStyles]::RoundtripKind,
        [ref]$parsedDeploymentTime
    )) {
        throw 'Release manifest deployed_at must be an ISO-8601 timestamp.'
    }

    return $Manifest
}
