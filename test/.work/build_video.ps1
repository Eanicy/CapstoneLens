param(
    [string]$WorkDir = (Join-Path $PSScriptRoot '.'),
    [string]$OutputPath = (Join-Path (Split-Path $PSScriptRoot -Parent) 'CapstoneLens_Sample_Video_Pitch.mp4'),
    [string]$Ffmpeg = 'D:\CapstoneLens\tools\python\Lib\site-packages\imageio_ffmpeg\binaries\ffmpeg-win-x86_64-v7.1.exe'
)

$ErrorActionPreference = 'Stop'
$segmentDir = Join-Path $WorkDir 'segments'
New-Item -ItemType Directory -Force -Path $segmentDir | Out-Null

for ($i = 1; $i -le 7; $i++) {
    $n = '{0:D2}' -f $i
    $slide = Join-Path $WorkDir "slides\slide_$n.png"
    $audio = Join-Path $WorkDir "audio\narration_$n.wav"
    $segment = Join-Path $segmentDir "segment_$n.mp4"
    & $Ffmpeg -y -hide_banner -loglevel error `
        -loop 1 -framerate 30 -i $slide -i $audio `
        -vf "scale=1280:720:flags=lanczos,format=yuv420p" `
        -c:v libx264 -preset medium -crf 20 -r 30 `
        -c:a aac -b:a 160k -ar 48000 -ac 2 `
        -shortest -movflags +faststart $segment
    if ($LASTEXITCODE -ne 0) { throw "FFmpeg failed while creating segment $n" }
}

$concatFile = Join-Path $segmentDir 'concat.txt'
$concatLines = 1..7 | ForEach-Object {
    $n = '{0:D2}' -f $_
    $path = (Resolve-Path (Join-Path $segmentDir "segment_$n.mp4")).Path.Replace("\\", "/").Replace("'", "''")
    "file '$path'"
}
Set-Content -Path $concatFile -Value $concatLines -Encoding ascii

& $Ffmpeg -y -hide_banner -loglevel error -f concat -safe 0 -i $concatFile `
    -c copy -movflags +faststart $OutputPath
if ($LASTEXITCODE -ne 0) { throw 'FFmpeg failed while concatenating the pitch video' }

Write-Output $OutputPath
