$ErrorActionPreference = 'Stop'
$baseUrl = 'http://127.0.0.1:8080'
$state = Join-Path $PSScriptRoot 'phase8-acceptance-state'
New-Item -ItemType Directory -Force $state | Out-Null
$cookie = Join-Path $state 'cookies.txt'
$reference = Join-Path (Split-Path (Split-Path $PSScriptRoot -Parent) -Parent) 'storage\app\private\manuscripts\2608.22081v1.pdf'
$pitch = Join-Path $state 'english-pitch.wav'

if (-not (Test-Path -LiteralPath $pitch)) {
    Add-Type -AssemblyName System.Speech
    $speaker = New-Object System.Speech.Synthesis.SpeechSynthesizer
    try {
        $speaker.SetOutputToWaveFile($pitch)
        $speaker.Speak('Our capstone proposes source aware retrieval augmented generation for local policy documents. It balances evidence across policies, regulations, and technical guidance, then reports citation coverage so reviewers can audit every generated draft.')
    } finally {
        $speaker.Dispose()
    }
}

$html = curl.exe --max-time 30 -sS -c $cookie "$baseUrl/submit-idea" | Out-String
$match = [regex]::Match($html, 'name="_token"\s+value="([^"]+)"')
if (-not $match.Success) { throw 'Could not find CSRF token.' }
$token = $match.Groups[1].Value

$upload = curl.exe --max-time 120 -sS -c $cookie -b $cookie `
    --form-string "_token=$token" `
    -F "document=@$reference" `
    --write-out 'HTTP_STATUS=%{http_code}' `
    "$baseUrl/similarity/upload" | Out-String
Set-Content -LiteralPath (Join-Path $state 'upload-response.txt') -Value $upload
if ($upload -notmatch 'HTTP_STATUS=200') { throw "Primary document staging failed: $upload" }

$form = @(
    '--form-string', "_token=$token",
    '--form-string', 'title=Source Aware RAG for Local Policy Document Generation',
    '--form-string', 'problem=Organizations need grounded drafts from policies, regulations, and technical documents without letting one source type dominate the result.',
    '--form-string', 'existing_solutions=Standard RAG systems retrieve documents with a global similarity ranking, while enterprise teams also rely on manual policy review and document templates.',
    '--form-string', 'research_gaps=Global ranking can over-represent one knowledge base and leave important evidence types uncovered when policies, regulations, and technical guidance must be used together.',
    '--form-string', 'proposed_solution=Build a bounded source-aware retrieval demonstrator with ontology-guided source grouping, local ranking within each knowledge base, source-level weighting, and evidence coverage reporting.',
    '--form-string', 'objectives=Define source categories; implement per-source retrieval; compare global and weighted ranking; measure evidence coverage and factual support; provide an auditable citation view for generated drafts.',
    '--form-string', 'target_users=Compliance officers, policy analysts, technical writers, and graduate researchers',
    '--form-string', 'technologies=Laravel, Python, PyTorch, transformers, vector search, SQLite, PHPUnit',
    '--form-string', 'methodology=Build a controlled multi-source corpus, define labeled queries, benchmark global versus source-aware retrieval, evaluate coverage and precision, and conduct a human review of generated evidence links.',
    '--form-string', 'expected_duration_weeks=16',
    '--form-string', 'members[0][name]=Nadia Chen',
    '--form-string', 'members[0][role]=RAG and evaluation',
    '--form-string', 'members[0][skills_text]=Python, PyTorch, NLP, information retrieval, evaluation',
    '--form-string', 'members[1][name]=Julian Park',
    '--form-string', 'members[1][role]=Web and data integration',
    '--form-string', 'members[1][skills_text]=Laravel, JavaScript, SQL, testing, documentation',
    '-F', "pitch=@$pitch;type=audio/wav",
    '-H', 'Accept: application/json',
    '--max-time', '2000', '-sS', '-c', $cookie, '-b', $cookie, '--write-out', 'HTTP_STATUS=%{http_code}', "$baseUrl/submit-idea/submit"
)

$output = & curl.exe @form 2>&1 | Out-String
Set-Content -LiteralPath (Join-Path $state 'response.txt') -Value $output
Write-Output $output
if ($output -notmatch 'HTTP_STATUS=200' -or $output -notmatch 'assessment-result') { exit 1 }
