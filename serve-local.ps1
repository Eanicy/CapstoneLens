[CmdletBinding()]
param(
    [switch]$SkipLlm,
    [int]$LlmPort = 8081,
    [int]$LlmContextTokens = 8192,
    [string]$LlmServerPath = $env:LLAMA_SERVER_PATH,
    [string]$LlmModelPath = $env:ASSESSMENT_LLM_GGUF_PATH
)

$projectRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
$publicPath = Join-Path $projectRoot 'public'
$serverScript = Join-Path $projectRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$startedLlm = $null

function Test-LlmReady {
    param([int]$Port)

    try {
        $response = Invoke-WebRequest -UseBasicParsing -TimeoutSec 2 "http://127.0.0.1:$Port/v1/models"

        return $response.StatusCode -eq 200
    } catch {
        return $false
    }
}

function Resolve-LlamaServerPath {
    param([string]$RequestedPath)

    if ($RequestedPath -and (Test-Path -LiteralPath $RequestedPath -PathType Leaf)) {
        return (Resolve-Path -LiteralPath $RequestedPath).Path
    }

    $command = Get-Command 'llama-server.exe' -ErrorAction SilentlyContinue
    if ($command) {
        return $command.Source
    }

    $wingetPackages = Join-Path $env:LOCALAPPDATA 'Microsoft\WinGet\Packages'
    $installed = Get-ChildItem -Path $wingetPackages -Filter 'llama-server.exe' -Recurse -ErrorAction SilentlyContinue |
        Select-Object -First 1

    return $installed.FullName
}

if (-not $LlmModelPath) {
    $workspaceRoot = Split-Path -Parent $projectRoot
    $LlmModelPath = Join-Path $workspaceRoot 'models\Qwen3-1.7B-Q4_K_M.gguf'
}

try {
    if ($SkipLlm) {
        Write-Host 'Local LLM startup skipped.' -ForegroundColor Yellow
    } elseif (Test-LlmReady -Port $LlmPort) {
        Write-Host "Using the existing local LLM server on port $LlmPort." -ForegroundColor Green
    } else {
        $LlmServerPath = Resolve-LlamaServerPath -RequestedPath $LlmServerPath
        if (-not $LlmServerPath) {
            throw 'llama-server.exe was not found. Install llama.cpp or set LLAMA_SERVER_PATH, or run this script with -SkipLlm.'
        }
        if (-not (Test-Path -LiteralPath $LlmModelPath -PathType Leaf)) {
            throw "The local GGUF model was not found at $LlmModelPath. Set ASSESSMENT_LLM_GGUF_PATH or run this script with -SkipLlm."
        }

        Write-Host "Starting the local LLM server on port $LlmPort..." -ForegroundColor Cyan
        $startedLlm = Start-Process -FilePath $LlmServerPath -ArgumentList @(
            '-m', $LlmModelPath,
            '--host', '127.0.0.1',
            '--port', "$LlmPort",
            '-c', "$LlmContextTokens"
        ) -WorkingDirectory (Split-Path -Parent $LlmServerPath) -WindowStyle Hidden -PassThru

        $deadline = (Get-Date).AddSeconds(120)
        while ((Get-Date) -lt $deadline -and -not (Test-LlmReady -Port $LlmPort)) {
            if ($startedLlm.HasExited) {
                throw "The local LLM server exited before it became ready (exit code $($startedLlm.ExitCode))."
            }
            Start-Sleep -Seconds 2
        }

        if (-not (Test-LlmReady -Port $LlmPort)) {
            throw 'The local LLM server did not become ready within 120 seconds.'
        }
        Write-Host 'Local LLM server is ready.' -ForegroundColor Green
    }

    Push-Location $publicPath
    try {
        # Local similarity, transcription, and assessment models can take longer
        # than PHP's default 30-second web-request budget, particularly while a
        # model is being loaded for the first time.
        php -d upload_max_filesize=50M -d post_max_size=60M -d memory_limit=256M -d max_execution_time=1920 -S 127.0.0.1:8080 -t $publicPath $serverScript
    } finally {
        Pop-Location
    }
} finally {
    if ($startedLlm -and -not $startedLlm.HasExited) {
        Write-Host 'Stopping the local LLM server started by this launcher.' -ForegroundColor Yellow
        Stop-Process -Id $startedLlm.Id
    }
}
