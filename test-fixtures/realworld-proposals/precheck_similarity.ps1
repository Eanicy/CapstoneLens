$ErrorActionPreference = 'Stop'
$baseUrl = 'http://127.0.0.1:8080'
$state = Join-Path $PSScriptRoot 'similarity-precheck-state'
New-Item -ItemType Directory -Force $state | Out-Null
$cookie = Join-Path $state 'cookies.txt'
$reference = Join-Path (Split-Path (Split-Path $PSScriptRoot -Parent) -Parent) 'storage\app\private\manuscripts\2608.22036v1.pdf'

$html = curl.exe --max-time 30 -sS -c $cookie -b $cookie "$baseUrl/submit-idea" | Out-String
$match = [regex]::Match($html, 'name="_token"\s+value="([^"]+)"')
if (-not $match.Success) { throw 'Could not find CSRF token.' }
$token = $match.Groups[1].Value

$upload = & curl.exe --max-time 120 -sS -c $cookie -b $cookie -F "_token=$token" -F "document=@$reference" "$baseUrl/similarity/upload" | Out-String
if ($upload -notmatch '"uploaded"\s*:\s*true') { throw "Similarity upload failed: $upload" }

$analysis = & curl.exe --max-time 900 -sS -c $cookie -b $cookie -H 'Accept: application/json' -H 'X-Requested-With: XMLHttpRequest' --form-string "_token=$token" --form-string 'title=Research assistant for the imported manuscript topic' --form-string 'problem=Researchers need a searchable and explainable way to inspect the problem described in the reference manuscript.' --form-string 'objectives=Extract the main concepts, compare related work, and evaluate retrieval quality.' --form-string 'target_users=Student researchers and faculty reviewers' --form-string 'technologies=Laravel, Python, semantic search, SQLite' --form-string 'solution=Build an evidence-linked repository review tool.' "$baseUrl/similarity/analyze" | Out-String
Set-Content -LiteralPath (Join-Path $state 'analysis.json') -Value $analysis
$result = $analysis | ConvertFrom-Json
[pscustomobject]@{ Score = $result.score; PapersAnalyzed = $result.papers_analyzed; TopMatch = $result.matches[0].title; TopMatchScore = $result.matches[0].score; FeatureSimilarity = $result.matches[0].feature_similarity } | Format-List
if ([double]$result.matches[0].score -le 0) { throw 'Pre-check failed: top repository similarity was zero.' }
