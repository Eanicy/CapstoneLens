param(
    [string]$WorkDir = (Join-Path $PSScriptRoot '.')
)

$ErrorActionPreference = 'Stop'

$scripts = Get-Content -Raw (Join-Path $WorkDir 'narration.json') | ConvertFrom-Json
$audioDir = Join-Path $WorkDir 'audio'
New-Item -ItemType Directory -Force -Path $audioDir | Out-Null

for ($i = 0; $i -lt $scripts.Count; $i++) {
    $voice = New-Object -ComObject SAPI.SpVoice
    $voice.Rate = -1
    $voice.Volume = 100
    $filename = 'narration_{0:D2}.wav' -f ($i + 1)
    $path = Join-Path $audioDir $filename
    $stream = New-Object -ComObject SAPI.SpFileStream
    $stream.Open($path, 3, $false)
    $voice.AudioOutputStream = $stream
    [void]$voice.Speak([string]$scripts[$i])
    $stream.Close()
    [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($stream)
    [void][System.Runtime.InteropServices.Marshal]::ReleaseComObject($voice)
    Write-Output $path
}
