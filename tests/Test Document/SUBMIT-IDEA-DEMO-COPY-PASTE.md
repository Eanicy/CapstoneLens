# Submit Idea — Live Demonstration Copy/Paste Sheet

Open <http://127.0.0.1:8080/submit-idea>.

Copy only the text inside each code block into the matching field. Complete the fields from top to bottom.

## 1. Project Title

```text
Source Aware RAG for Local Policy Document Generation
```

## 2. Problem Statement

```text
Organizations need grounded drafts from policies, regulations, and technical documents without allowing one source type to dominate the generated result. Manual review is slow, and missing evidence can make policy drafts unreliable.
```

## 3. Existing Solutions

```text
Standard retrieval-augmented generation systems rank all documents globally. Organizations also use manual policy review, document templates, keyword search, and general-purpose semantic retrieval tools.
```

## 4. Research Gaps

```text
Global ranking can over-represent one knowledge base and leave important evidence types uncovered. Existing tools rarely measure whether policies, regulations, and technical guidance are all represented, and they do not always provide an auditable explanation for every generated claim.
```

## 5. Proposed Solution

```text
Develop a source-aware retrieval-augmented generation prototype that groups documents by source type, ranks evidence within each group, applies configurable source weights, generates grounded policy drafts, and reports citation and evidence coverage for reviewer auditing.
```

## 6. Objectives

```text
Define policy-document source categories; implement source-aware semantic retrieval; compare global ranking with weighted per-source ranking; measure retrieval precision, evidence coverage, and factual support; generate drafts with traceable citations; and evaluate the prototype with representative policy-review tasks.
```

## 7. Target Users

```text
Compliance officers, policy analysts, technical writers, faculty reviewers, and graduate researchers
```

## 8. Technologies

```text
Laravel, PHP, Python, PyTorch, Hugging Face Transformers, vector search, SQLite, JavaScript, PHPUnit
```

## 9. Methodology

```text
Build a controlled multi-source document corpus and a labeled set of policy questions. Implement global and source-aware retrieval baselines, compare precision and evidence coverage, evaluate generated drafts for factual support and citation correctness, conduct a small reviewer usability study, and document errors, limitations, and ethical risks.
```

## 10. Expected Duration in Weeks

```text
16
```

## 11. Team Member 1

### Name

```text
Nadia Chen
```

### Role

```text
RAG development and evaluation
```

### Skills

```text
Python, PyTorch, NLP, information retrieval, machine learning, evaluation
```

## 12. Team Member 2

Select **Add another member**, then paste these values.

### Name

```text
Julian Park
```

### Role

```text
Web application and data integration
```

### Skills

```text
Laravel, PHP, JavaScript, SQL, testing, documentation
```

## 13. Upload the Pitch

Select this file from the current folder:

```text
01_source_aware_rag_pitch.wav
```

Expected duration: approximately 17 seconds. Whisper should produce an English transcript.

## 14. Upload Supporting Documents

Select this repository-backed PDF from the current folder:

```text
01_source_aware_rag.pdf
```

The PDF is deliberately related to an imported repository manuscript so the Similarity Review will not be empty.

## 15. Submit

Select **Submit for AI Evaluation** and keep the page open. A full CPU-based run can take approximately 7–10 minutes.

## Demonstration Checklist

On **Assessment Result**, verify:

- The overall score and decision are displayed.
- Novelty, development beyond CRUD, duration, and team capacity are scored.
- Every criterion includes a **Why this score** explanation.
- Strengths, risks, and recommendations are visible.

On **Similarity Review**, verify:

- The similarity score is not zero.
- Top Similar Projects contains repository matches.
- The closest result includes supporting excerpts and shared concepts.
- The Comparative Feature Matrix is visible.

On **Report History**, verify:

- The new report is listed.
- **View Report** reopens the saved result.
