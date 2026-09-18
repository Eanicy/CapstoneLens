from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER
from reportlab.lib.pagesizes import letter
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.units import inch
from reportlab.platypus import Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle


OUTPUT = Path(__file__).resolve().parent.parent / "test-fixtures" / "realworld-proposals"

CASES = [
    {
        "slug": "01_openmrs_clinic_followup",
        "title": "Offline First Clinic Follow Up for OpenMRS",
        "reference": "OpenMRS is an open source electronic medical record platform used to support patient care and sensitive health information.",
        "source": "https://openmrs.org/ and https://openmrs.org/product/",
        "problem": "Rural clinics may lose connectivity after a patient visit, making it difficult for community health workers to see follow up tasks and record outreach safely.",
        "existing": "OpenMRS provides configurable electronic medical record workflows and integrations, while clinics commonly use paper lists or spreadsheets for outreach when connectivity is unreliable.",
        "gaps": "A small clinic needs a focused offline queue that synchronizes only assigned follow up tasks, clearly reports conflicts, and avoids exposing unrelated patient records.",
        "solution": "Build a role based offline follow up module that caches a minimal task set, supports encrypted local storage, records synchronization conflicts, and provides an audit trail.",
        "objectives": "Design the task model; implement offline cache and retry queue; add conflict review; test synchronization under intermittent connectivity; measure task completion and sync reliability.",
        "users": "Community health workers, clinic nurses, and clinic supervisors",
        "tech": "Laravel, PostgreSQL, PWA service worker, REST API, automated tests",
        "method": "Iterative prototyping with a simulated clinic dataset, threat modeling, offline network tests, and usability evaluation with scripted scenarios.",
        "weeks": 14,
        "members": [("Mia Santos", "Backend and security", "Laravel, APIs, testing"), ("Noah Reyes", "Frontend and QA", "JavaScript, PWA, usability")],
    },
    {
        "slug": "02_ushahidi_crisis_triage",
        "title": "Community Report Triage for Ushahidi Style Crisis Mapping",
        "reference": "Ushahidi is known for crisis and emergency response mapping that collects and visualizes reports from affected communities.",
        "source": "https://www.ushahidi.com/ and https://wiki.ushahidi.com/wiki.ushahidi.com/download/temp/pdfexport-20190424-240419-1300-1361/WIKI-CrisisandEmergencyResponse-240419-1300-1362f1f7.pdf",
        "problem": "During a typhoon response, volunteer coordinators can receive duplicate, incomplete, or conflicting reports faster than a small team can verify them.",
        "existing": "Crisis mapping platforms collect reports, place them on maps, and allow responders to review submissions. Messaging apps and spreadsheets are also used for coordination.",
        "gaps": "Responders need transparent triage cues that prioritize reports without pretending that an algorithm has verified the event or replaced human review.",
        "solution": "Create a triage dashboard that clusters likely duplicate reports, scores completeness, highlights geographic concentration, and requires a human verification decision before publication.",
        "objectives": "Define a transparent triage rubric; implement duplicate clustering; build map and queue views; log reviewer decisions; evaluate precision and reviewer time on a labeled test set.",
        "users": "Emergency coordinators, verified volunteers, and municipal response teams",
        "tech": "Laravel, Python, SQLite, Leaflet, geospatial indexing, PHPUnit",
        "method": "Use an anonymized synthetic event log modeled on crisis reports, compare rule based clustering with a baseline, and conduct a task based usability test.",
        "weeks": 12,
        "members": [("Ava Lim", "Data and backend", "Python, Laravel, data modeling"), ("Ethan Cruz", "Mapping and research", "GIS, UX research, visualization")],
    },
    {
        "slug": "03_ckan_data_quality",
        "title": "Data Quality Assistant for CKAN Public Portals",
        "reference": "CKAN is an open source data management system for publishing, sharing, and accessing data through data hubs and portals.",
        "source": "https://ckan.org/faq/essential/ and https://docs.ckan.org/en/2.9/user-guide.html",
        "problem": "Public datasets can be technically downloadable but still hard to reuse when column names, units, missing values, and update dates are inconsistent.",
        "existing": "CKAN catalogs datasets and metadata. Portal administrators often use manual checklists, spreadsheet reviews, or custom scripts to inspect data quality.",
        "gaps": "A practical student project can add explainable checks for schema consistency and metadata completeness without attempting to certify the truth of the underlying data.",
        "solution": "Build a data quality assistant that profiles uploaded CSV files, detects common schema issues, generates a human readable report, and suggests metadata improvements before publication.",
        "objectives": "Implement CSV profiling; detect missingness, duplicate rows, inconsistent types, and unit hints; create a quality scorecard; export remediation recommendations; benchmark on public sample datasets.",
        "users": "Open data officers, researchers, journalists, and civic technology teams",
        "tech": "Laravel, Python pandas, PostgreSQL, CKAN API, Docker, PHPUnit",
        "method": "Define a rubric from open data publishing guidance, implement deterministic checks, compare results with an analyst checklist, and document false positives.",
        "weeks": 10,
        "members": [("Lucas Tan", "Data engineering", "Python, pandas, APIs"), ("Sofia Ong", "Product and evaluation", "Laravel, documentation, QA")],
    },
    {
        "slug": "04_openfoodfacts_allergen",
        "title": "Allergen and Ingredient Search for Open Food Facts Data",
        "reference": "Open Food Facts is a collaborative public database of food information that supports reuse of product and ingredient data.",
        "source": "Open Food Facts 2024 Activity Report, wiki.openfoodfacts.org",
        "problem": "People managing food allergies may need to compare ingredient text across products, but product records can be incomplete, multilingual, or inconsistently formatted.",
        "existing": "Open food databases expose product and ingredient information, while shoppers commonly rely on manual label reading or simple keyword searches.",
        "gaps": "Keyword matching can miss spelling variants and language differences, and a student system must present uncertainty rather than give medical clearance.",
        "solution": "Develop a search and explanation tool that normalizes ingredient terms, flags possible allergens, shows the source text, and labels records with missing or uncertain evidence.",
        "objectives": "Create a controlled allergen vocabulary; implement normalization and multilingual matching; show evidence snippets; measure recall on a labeled sample; add safety disclaimers and audit logs.",
        "users": "Consumers, caregivers, nutrition educators, and food data researchers",
        "tech": "Laravel, Python, SQLite, REST ingestion, full text search, PHPUnit",
        "method": "Use a small openly licensed sample, create gold labels with documented rules, evaluate precision and recall, and run a usability review focused on false reassurance.",
        "weeks": 13,
        "members": [("Kai Villanueva", "NLP and backend", "Python, NLP, Laravel"), ("Isla Mendoza", "UX and testing", "UX, accessibility, QA")],
    },
    {
        "slug": "05_common_voice_language",
        "title": "Low Resource Language Speech Dataset Review Tool",
        "reference": "Mozilla Common Voice is a free open source platform for community led creation and curation of text and speech datasets.",
        "source": "https://commonvoice.mozilla.org/en/datasets and https://commonvoice.mozilla.org/cv/faq",
        "problem": "Researchers working with low resource languages need to inspect speech dataset coverage and validation metadata before training or comparing speech recognition models.",
        "existing": "Common Voice publishes speech datasets with audio and metadata. Analysts often write one off scripts to count speakers, durations, validation labels, and language splits.",
        "gaps": "A reusable review tool should make dataset limitations visible, prevent leakage between splits, and avoid inferring sensitive demographic conclusions from sparse metadata.",
        "solution": "Build a dataset review dashboard that validates metadata schemas, summarizes coverage, detects split overlap, and produces a reproducible research readiness report.",
        "objectives": "Validate TSV and audio references; compute duration and speaker coverage summaries; detect duplicate hashes and split overlap; export a report; test on multiple language subsets.",
        "users": "Student researchers, speech engineers, language advocates, and dataset curators",
        "tech": "Laravel, Python, pandas, ffprobe, SQLite, charting library",
        "method": "Use openly available Common Voice dataset metadata, build deterministic validators, compare summaries against independent scripts, and document privacy and licensing boundaries.",
        "weeks": 11,
        "members": [("Rina Chua", "Data and ML", "Python, data validation, ML"), ("Owen Garcia", "Web and documentation", "Laravel, charts, technical writing")],
    },
]


def make_pdf(case):
    path = OUTPUT / f"{case['slug']}.pdf"
    doc = SimpleDocTemplate(str(path), pagesize=letter, rightMargin=0.7 * inch, leftMargin=0.7 * inch, topMargin=0.65 * inch, bottomMargin=0.65 * inch)
    styles = getSampleStyleSheet()
    styles.add(ParagraphStyle(name="CaseTitle", parent=styles["Title"], alignment=TA_CENTER, fontSize=18, leading=22, textColor=colors.HexColor("#17324D"), spaceAfter=14))
    styles.add(ParagraphStyle(name="Section", parent=styles["Heading2"], fontSize=11, leading=14, textColor=colors.HexColor("#17324D"), spaceBefore=9, spaceAfter=5))
    styles.add(ParagraphStyle(name="BodySmall", parent=styles["BodyText"], fontSize=9.5, leading=13, spaceAfter=5))
    styles.add(ParagraphStyle(name="Meta", parent=styles["BodyText"], fontSize=8.5, leading=11, textColor=colors.HexColor("#4B5563"), spaceAfter=4))
    story = [Paragraph(case["title"], styles["CaseTitle"]), Paragraph("Supporting document for CapstoneLens submission test", styles["Meta"]), Paragraph(case["reference"], styles["BodySmall"]), Paragraph(f"Reference source: {case['source']}", styles["Meta"])]
    for heading, key in [("Problem", "problem"), ("Existing Solutions", "existing"), ("Research Gaps", "gaps"), ("Proposed Solution", "solution"), ("Objectives", "objectives")]:
        story.extend([Paragraph(heading, styles["Section"]), Paragraph(case[key], styles["BodySmall"])])
    story.append(Paragraph("Users, Technology, and Method", styles["Section"]))
    data = [["Target users", case["users"]], ["Technology", case["tech"]], ["Method", case["method"]], ["Expected duration", f"{case['weeks']} weeks"]]
    table = Table([[Paragraph(str(a), styles["BodySmall"]), Paragraph(str(b), styles["BodySmall"])] for a, b in data], colWidths=[1.35 * inch, 5.9 * inch])
    table.setStyle(TableStyle([("BACKGROUND", (0, 0), (0, -1), colors.HexColor("#EAF1F7")), ("GRID", (0, 0), (-1, -1), 0.4, colors.HexColor("#B8C5D1")), ("VALIGN", (0, 0), (-1, -1), "TOP"), ("LEFTPADDING", (0, 0), (-1, -1), 7), ("RIGHTPADDING", (0, 0), (-1, -1), 7), ("TOPPADDING", (0, 0), (-1, -1), 5), ("BOTTOMPADDING", (0, 0), (-1, -1), 5)]))
    story.extend([table, Paragraph("Team", styles["Section"])])
    team_table = Table([[Paragraph("Member", styles["BodySmall"]), Paragraph("Role", styles["BodySmall"]), Paragraph("Skills", styles["BodySmall"])] ] + [[Paragraph(a, styles["BodySmall"]), Paragraph(b, styles["BodySmall"]), Paragraph(c, styles["BodySmall"])] for a, b, c in case["members"]], colWidths=[1.5 * inch, 1.7 * inch, 4.05 * inch])
    team_table.setStyle(TableStyle([("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#17324D")), ("TEXTCOLOR", (0, 0), (-1, 0), colors.white), ("GRID", (0, 0), (-1, -1), 0.4, colors.HexColor("#B8C5D1")), ("VALIGN", (0, 0), (-1, -1), "TOP"), ("LEFTPADDING", (0, 0), (-1, -1), 7), ("RIGHTPADDING", (0, 0), (-1, -1), 7), ("TOPPADDING", (0, 0), (-1, -1), 5), ("BOTTOMPADDING", (0, 0), (-1, -1), 5)]))
    story.append(team_table)
    doc.build(story)


OUTPUT.mkdir(parents=True, exist_ok=True)
for item in CASES:
    make_pdf(item)
print(f"Created {len(CASES)} supporting PDFs in {OUTPUT}")
