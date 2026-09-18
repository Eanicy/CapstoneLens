$ErrorActionPreference = 'Stop'
$baseUrl = 'http://127.0.0.1:8080'
$state = Join-Path $PSScriptRoot 'sarclip-verified-state'
New-Item -ItemType Directory -Force $state | Out-Null
$cookie = Join-Path $state 'cookies.txt'
$reference = Join-Path (Split-Path (Split-Path $PSScriptRoot -Parent) -Parent) 'storage\app\private\manuscripts\2608.22036v1.pdf'

$html = curl.exe --max-time 30 -sS -c $cookie -b $cookie "$baseUrl/submit-idea" | Out-String
$match = [regex]::Match($html, 'name="_token"\s+value="([^"]+)"')
if (-not $match.Success) { throw 'Could not find CSRF token.' }
$token = $match.Groups[1].Value

$form = @(
    '--form-string', "_token=$token",
    '--form-string', 'title=SARCLIP Historical Manuscript Retrieval and Annotation',
    '--form-string', 'problem=Seventeenth-century Spanish American notary records are difficult to search because handwriting, archaic spelling, and missing transcriptions make standard text search unreliable at archive scale.',
    '--form-string', 'existing_solutions=OCR-first retrieval and knowledge-graph approaches provide useful baselines, while CLIP-style visual-language retrieval has shown promise on smaller manuscript subsets.',
    '--form-string', 'research_gaps=Prior prototypes were evaluated on limited rollos and did not provide a complete search, visual browsing, annotation, and retraining workflow over a near-complete archive corpus.',
    '--form-string', 'proposed_solution=Build a student-scale historical document retrieval demonstrator using visual-language embeddings, approximate nearest-neighbor search, relevance feedback, and a human annotation loop over a controlled manuscript subset.',
    '--form-string', 'objectives=Implement image-patch ingestion; compare embedding retrieval with an OCR baseline; add top-k relevance feedback; provide visual browsing and annotation; evaluate mean average precision on an expert-labeled holdout set.',
    '--form-string', 'target_users=Historians, paleographers, digital humanities researchers, and archive curators',
    '--form-string', 'technologies=Python, PyTorch, CLIP embeddings, FAISS, Laravel, SQLite, PHPUnit',
    '--form-string', 'methodology=Reproduce a bounded subset experiment, define an expert-labeled evaluation set, benchmark retrieval metrics, conduct usability testing, and document ethical and licensing constraints.',
    '--form-string', 'expected_duration_weeks=16',
    '--form-string', 'members[0][name]=Elena Cruz',
    '--form-string', 'members[0][role]=Machine learning and retrieval',
    '--form-string', 'members[0][skills_text]=Python, PyTorch, machine learning, information retrieval',
    '--form-string', 'members[1][name]=Mateo Rivera',
    '--form-string', 'members[1][role]=Web interface and evaluation',
    '--form-string', 'members[1][skills_text]=Laravel, JavaScript, testing, research',
    '-F', "documents[]=@$reference",
    '--max-time', '900', '-sS', '-c', $cookie, '-b', $cookie, '--write-out', 'HTTP_STATUS=%{http_code}', "$baseUrl/submit-idea/submit"
)

$output = & curl.exe @form 2>&1 | Out-String
Set-Content -LiteralPath (Join-Path $state 'response.txt') -Value $output
Write-Output $output
if ($output -notmatch 'HTTP_STATUS=302') { exit 1 }
