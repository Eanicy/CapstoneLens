from pathlib import Path
import json
import textwrap

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_ALIGN_VERTICAL, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor
from PIL import Image, ImageDraw, ImageFont


ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / "test"
WORK = OUT / ".work"
SLIDES = WORK / "slides"
OUT.mkdir(parents=True, exist_ok=True)
SLIDES.mkdir(parents=True, exist_ok=True)

BLUE = "0059BB"
BRIGHT = "0070EA"
PALE = "EAF2FF"
INK = "191C1D"
MUTED = "414754"
GRID = "D9D9D9"


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def set_cell_margins(cell, top=110, start=130, bottom=110, end=130):
    tc = cell._tc
    tc_pr = tc.get_or_add_tcPr()
    tc_mar = tc_pr.first_child_found_in("w:tcMar")
    if tc_mar is None:
        tc_mar = OxmlElement("w:tcMar")
        tc_pr.append(tc_mar)
    for margin, value in (("top", top), ("start", start), ("bottom", bottom), ("end", end)):
        node = tc_mar.find(qn(f"w:{margin}"))
        if node is None:
            node = OxmlElement(f"w:{margin}")
            tc_mar.append(node)
        node.set(qn("w:w"), str(value))
        node.set(qn("w:type"), "dxa")


def set_table_borders(table):
    tbl_pr = table._tbl.tblPr
    borders = tbl_pr.first_child_found_in("w:tblBorders")
    if borders is None:
        borders = OxmlElement("w:tblBorders")
        tbl_pr.append(borders)
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        tag = f"w:{edge}"
        node = borders.find(qn(tag))
        if node is None:
            node = OxmlElement(tag)
            borders.append(node)
        node.set(qn("w:val"), "single")
        node.set(qn("w:sz"), "6")
        node.set(qn("w:color"), GRID)


def keep_with_next(paragraph):
    paragraph.paragraph_format.keep_with_next = True


def add_heading(doc, text, level=1):
    p = doc.add_paragraph(text, style=f"Heading {level}")
    keep_with_next(p)
    return p


def add_bullets(doc, items):
    for item in items:
        p = doc.add_paragraph(style="List Bullet")
        p.add_run(item)


def add_table(doc, headers, rows, widths=None):
    table = doc.add_table(rows=1, cols=len(headers))
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    set_table_borders(table)
    header = table.rows[0].cells
    for i, label in enumerate(headers):
        header[i].text = label
        set_cell_shading(header[i], BLUE)
        set_cell_margins(header[i])
        header[i].vertical_alignment = WD_ALIGN_VERTICAL.CENTER
        for p in header[i].paragraphs:
            p.alignment = WD_ALIGN_PARAGRAPH.CENTER
            for run in p.runs:
                run.font.bold = True
                run.font.color.rgb = RGBColor(255, 255, 255)
                run.font.size = Pt(9.5)
    for ri, row in enumerate(rows):
        cells = table.add_row().cells
        for i, value in enumerate(row):
            cells[i].text = str(value)
            set_cell_margins(cells[i])
            cells[i].vertical_alignment = WD_ALIGN_VERTICAL.CENTER
            if ri % 2:
                set_cell_shading(cells[i], "F5F8FC")
            for p in cells[i].paragraphs:
                p.paragraph_format.space_after = Pt(0)
                p.paragraph_format.line_spacing = 1.05
                if i == 0 and len(headers) > 2:
                    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
                for run in p.runs:
                    run.font.size = Pt(9.2)
    if widths:
        for row in table.rows:
            for i, width in enumerate(widths):
                row.cells[i].width = Inches(width)
    doc.add_paragraph().paragraph_format.space_after = Pt(0)
    return table


def build_docx():
    doc = Document()
    section = doc.sections[0]
    section.top_margin = Inches(0.72)
    section.bottom_margin = Inches(0.68)
    section.left_margin = Inches(0.78)
    section.right_margin = Inches(0.78)

    styles = doc.styles
    normal = styles["Normal"]
    normal.font.name = "Aptos"
    normal._element.rPr.rFonts.set(qn("w:ascii"), "Aptos")
    normal._element.rPr.rFonts.set(qn("w:hAnsi"), "Aptos")
    normal.font.size = Pt(10.3)
    normal.font.color.rgb = RGBColor.from_string(INK)
    normal.paragraph_format.space_after = Pt(6)
    normal.paragraph_format.line_spacing = 1.08

    title_style = styles["Title"]
    title_style.font.name = "Aptos Display"
    title_style._element.rPr.rFonts.set(qn("w:ascii"), "Aptos Display")
    title_style._element.rPr.rFonts.set(qn("w:hAnsi"), "Aptos Display")
    title_style.font.size = Pt(30)
    title_style.font.bold = True
    title_style.font.color.rgb = RGBColor(0, 0, 0)

    for name, size in (("Heading 1", 16), ("Heading 2", 12)):
        style = styles[name]
        style.font.name = "Aptos Display"
        style._element.rPr.rFonts.set(qn("w:ascii"), "Aptos Display")
        style._element.rPr.rFonts.set(qn("w:hAnsi"), "Aptos Display")
        style.font.size = Pt(size)
        style.font.bold = True
        style.font.color.rgb = RGBColor(0, 0, 0)
        style.paragraph_format.space_before = Pt(11 if name == "Heading 1" else 8)
        style.paragraph_format.space_after = Pt(4)

    # Cover
    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(56)
    p.paragraph_format.space_after = Pt(10)
    p.alignment = WD_ALIGN_PARAGRAPH.LEFT
    r = p.add_run("SAMPLE CAPSTONE PROJECT PROPOSAL")
    r.font.name = "Aptos"
    r.font.size = Pt(10)
    r.font.bold = True
    r.font.color.rgb = RGBColor.from_string(BLUE)

    title = doc.add_paragraph(style="Title")
    title.add_run("CapstoneLens")
    title.paragraph_format.space_after = Pt(8)
    subtitle = doc.add_paragraph()
    subtitle.add_run("Evidence grounded proposal assessment and protected manuscript repository")
    subtitle.runs[0].font.size = Pt(17)
    subtitle.runs[0].font.color.rgb = RGBColor.from_string(MUTED)
    subtitle.paragraph_format.space_after = Pt(28)

    intro = doc.add_paragraph()
    intro.add_run("Purpose. ").bold = True
    intro.add_run(
        "This proposal requests approval to develop and evaluate CapstoneLens as a privacy-conscious platform "
        "for structured capstone submission, qualitative assessment, faculty review, and reuse of approved manuscripts as local evidence."
    )
    intro.paragraph_format.space_after = Pt(20)

    meta = add_table(doc, ["Proposal field", "Sample entry"], [
        ("Project type", "Web application with local AI-assisted analysis"),
        ("Primary users", "Students, faculty reviewers, and academic administrators"),
        ("Proposed duration", "16 weeks"),
        ("Submission package", "Structured proposal fields and a video pitch of up to three minutes"),
        ("Sample status", "Ready for adaptation to a specific institution and team"),
    ], widths=[1.7, 5.15])
    for row in meta.rows[1:]:
        row.cells[0].paragraphs[0].alignment = WD_ALIGN_PARAGRAPH.LEFT

    p = doc.add_paragraph()
    p.paragraph_format.space_before = Pt(18)
    p.add_run("Prepared for academic project review").bold = True
    p = doc.add_paragraph("September 2026")
    p.runs[0].font.color.rgb = RGBColor.from_string(MUTED)

    doc.add_page_break()

    add_heading(doc, "Executive Summary")
    doc.add_paragraph(
        "CapstoneLens addresses a recurring academic workflow problem: proposal details, short pitches, faculty judgment, "
        "research evidence, and completed manuscripts often live in separate tools. This separation makes reviews slower, "
        "harder to audit, and less consistent across cohorts. The proposed system brings these activities into one controlled workflow."
    )
    doc.add_paragraph(
        "Students submit a structured proposal and a short video pitch. The platform verifies the pitch duration, extracts transcript evidence, "
        "retrieves a bounded set of related academic works and published local manuscripts, then produces a qualitative assessment. "
        "Faculty retain decision authority. The intended result is clearer early feedback without reducing project quality to a single score."
    )

    add_heading(doc, "Problem and Context")
    doc.add_paragraph(
        "Capstone review involves more than collecting a title and document. Reviewers must judge novelty, the amount of development beyond basic CRUD, "
        "whether the work fits the semester, and whether the team can deliver it. When evidence is gathered manually, reviewers may search different sources, "
        "miss prior local projects, or spend time reconstructing information already stated in the pitch."
    )
    add_bullets(doc, [
        "Submission information is fragmented across forms, files, email, and presentation sessions.",
        "Online research evidence and the institution's own manuscript history are rarely compared in one review.",
        "Numerical similarity or originality scores can imply certainty that the available evidence does not support.",
        "Cloud-only analysis may expose sensitive proposal details or become unavailable during demonstrations.",
        "Published manuscripts need access control, traceability, and a clear intake workflow before they can become reusable evidence.",
    ])

    add_heading(doc, "Existing Approaches and Research Gap")
    add_table(doc, ["Approach", "Useful capability", "Remaining gap"], [
        ("Learning management systems", "Collect forms and files", "Limited evidence-grounded novelty review and manuscript reuse"),
        ("Similarity or plagiarism tools", "Detect textual overlap", "Do not establish novelty, feasibility, or team capacity"),
        ("General cloud AI assistants", "Summarize and generate feedback", "Privacy, reproducibility, and source separation can be unclear"),
        ("Institutional repositories", "Preserve completed work", "Often disconnected from the proposal review workflow"),
    ], widths=[1.6, 2.0, 3.25])
    doc.add_paragraph(
        "The project gap is therefore operational and analytical: a single, role-aware workflow is needed to combine structured proposal data, pitch evidence, "
        "bounded research retrieval, local manuscript comparison, qualitative assessment, and protected repository management."
    )

    add_heading(doc, "Proposed Solution")
    doc.add_paragraph(
        "CapstoneLens will provide a Laravel-based platform with five connected capabilities. The design separates evidence from judgment so that faculty can see "
        "what the system found, where it came from, and how it informed each qualitative finding."
    )
    add_table(doc, ["Capability", "Description"], [
        ("Structured submission", "Captures the problem, existing solutions, gaps, proposed solution, objectives, users, technologies, method, duration, and team skills."),
        ("Pitch processing", "Accepts MP4, WebM, or MOV; verifies a maximum duration of three minutes; transcribes speech; and labels pitch-derived evidence separately."),
        ("Evidence retrieval", "Searches OpenAlex with concise technical terms and searches only approved published manuscripts in the local collection."),
        ("Qualitative assessment", "Reports an overall recommendation plus findings on novelty, development depth, scope, and team capacity without scores or percentages."),
        ("Governed repository", "Uses role-based access, review assignments, audit logs, protected manuscript viewing, and controlled final-manuscript intake."),
    ], widths=[1.65, 5.2])

    add_heading(doc, "Project Objectives")
    add_bullets(doc, [
        "Create a complete draft-to-submission workflow for students, including reusable verified pitch uploads.",
        "Generate evidence-grounded qualitative findings that keep online sources, local manuscripts, and pitch statements distinguishable.",
        "Support faculty review decisions and administrator-controlled reviewer assignment, user management, roles, and audit access.",
        "Protect manuscript files through authorization-checked delivery and publish only approved records into the searchable local evidence set.",
        "Demonstrate reliable operation on a modest laptop using a persistent local llama.cpp-compatible model server and deterministic fallbacks.",
    ])

    add_heading(doc, "Target Users and Value")
    add_table(doc, ["User", "Primary need", "Value provided"], [
        ("Students", "Clear early feedback", "One submission path and transparent findings tied to evidence"),
        ("Faculty reviewers", "Efficient, consistent review", "Comparable proposal context, sources, and reviewer-controlled decisions"),
        ("Administrators", "Governed academic workflow", "Roles, assignments, audit records, and controlled repository intake"),
    ], widths=[1.35, 2.25, 3.25])

    add_heading(doc, "Scope")
    add_heading(doc, "Included", level=2)
    add_bullets(doc, [
        "Authentication, active-account enforcement, role and permission management, and audit logging.",
        "Proposal drafts, final submission, pitch validation and transcription, research retrieval, assessment, and faculty review.",
        "Final manuscript intake, metadata verification, protected viewing, and use of published manuscripts as local evidence.",
    ])
    add_heading(doc, "Excluded", level=2)
    add_bullets(doc, [
        "Automated approval or replacement of faculty judgment.",
        "Evaluation of appearance, accent, confidence, voice quality, or video production quality.",
        "Claims that missing search results prove originality or that a similarity score proves plagiarism.",
        "Public distribution of private proposals, pitch files, transcripts, or unpublished manuscripts.",
    ])

    add_heading(doc, "Technical Approach")
    add_table(doc, ["Layer", "Technology", "Purpose"], [
        ("Application", "Laravel and PHP", "Authentication, authorization, workflows, validation, persistence, and protected file delivery"),
        ("Interface", "Blade, CSS, Vite, JavaScript", "Accessible role-specific screens and submission feedback"),
        ("Data", "SQLite", "Portable local deployment for users, proposals, reviews, assessments, and manuscript metadata"),
        ("Media", "FFmpeg and Python", "Pitch duration verification, audio extraction, and transcription orchestration"),
        ("Assessment", "llama.cpp-compatible local model", "Private qualitative generation with schema validation and deterministic fallback"),
        ("Evidence", "OpenAlex and local published corpus", "Separate online research context and institution-specific prior work"),
        ("Documents", "Poppler", "Server-side rendering for authorization-checked manuscript viewing"),
    ], widths=[1.0, 2.0, 3.85])

    add_heading(doc, "Methodology and Schedule")
    doc.add_paragraph(
        "The team will use an iterative delivery approach with weekly demonstrations, version-controlled changes, automated tests at service boundaries, and faculty feedback at the end of each phase."
    )
    add_table(doc, ["Weeks", "Phase", "Planned output"], [
        ("1 to 2", "Discovery", "Validated users, submission fields, review criteria, risks, and acceptance tests"),
        ("3 to 5", "Workflow foundation", "Authentication, roles, proposal drafts, pitch validation, and private storage"),
        ("6 to 9", "Evidence and assessment", "Pitch transcript, OpenAlex retrieval, local retrieval, qualitative schema, and fallback behavior"),
        ("10 to 12", "Review and repository", "Faculty decisions, assignments, final-manuscript intake, protected viewer, and audit events"),
        ("13 to 14", "Hardening", "Security review, accessibility fixes, performance tuning, and error-state testing"),
        ("15 to 16", "Evaluation", "User task study, reviewer comparison, final report, deployment guide, and demonstration"),
    ], widths=[1.0, 1.65, 4.2])

    add_heading(doc, "Evaluation Plan")
    add_table(doc, ["Question", "Method", "Success indicator"], [
        ("Does the workflow function end to end?", "Automated feature tests and scripted demonstrations", "All critical submission, review, and repository paths complete without data leakage"),
        ("Are assessments useful to reviewers?", "Blind comparison of system findings with faculty review notes", "Faculty identify the findings as relevant, traceable, and appropriate for follow-up"),
        ("Is evidence handled responsibly?", "Source-label audit and failure-scenario tests", "Online, local, and pitch evidence remain separate; outages produce explicit partial results"),
        ("Can the target laptop run the system?", "Timed end-to-end benchmark", "A complete assessment finishes within the agreed demonstration window without exhausting memory"),
        ("Is access control effective?", "Role matrix and negative authorization tests", "Unauthorized users cannot retrieve proposal, pitch, assessment, or manuscript content"),
    ], widths=[1.7, 2.15, 3.0])

    add_heading(doc, "Team Plan")
    add_table(doc, ["Member", "Role", "Core skills", "Primary ownership"], [
        ("Member A", "Product and research lead", "Requirements, literature review, facilitation", "Research gap, evaluation protocol, stakeholder feedback"),
        ("Member B", "Backend lead", "PHP, Laravel, SQL, testing", "Authorization, proposal workflow, persistence, audit events"),
        ("Member C", "AI and retrieval lead", "Python, APIs, local inference", "Transcription, OpenAlex, local retrieval, assessment schema"),
        ("Member D", "Frontend and QA lead", "HTML, CSS, JavaScript, accessibility", "Role-specific interface, usability, test scenarios, documentation"),
    ], widths=[0.85, 1.35, 2.0, 2.65])

    add_heading(doc, "Risks and Mitigations")
    add_table(doc, ["Risk", "Likelihood", "Impact", "Mitigation"], [
        ("Local model is slow or unavailable", "Medium", "High", "Keep one persistent server, bound context and output, queue generation, and return deterministic qualitative fallback text."),
        ("Online evidence provider is unavailable", "Medium", "Medium", "Cache bounded results and label the assessment partial instead of inferring novelty from missing results."),
        ("Pitch cannot be processed", "Low", "Medium", "Validate format, size, and duration before storage; show a specific replacement instruction."),
        ("Private content is exposed", "Low", "High", "Use private storage, policy checks, signed viewer routes, least-privilege roles, and negative authorization tests."),
        ("Scope exceeds the semester", "Medium", "High", "Prioritize the end-to-end path, freeze optional features after week 12, and evaluate against the agreed acceptance tests."),
    ], widths=[1.65, 0.8, 0.75, 3.65])

    add_heading(doc, "Expected Deliverables")
    add_bullets(doc, [
        "A working CapstoneLens web application and reproducible local setup instructions.",
        "A tested qualitative assessment pipeline with clear evidence provenance and failure handling.",
        "A protected manuscript repository workflow with role-based access and audit records.",
        "Automated test results, a usability and reviewer-feedback summary, and target-device performance measurements.",
        "A final manuscript, demonstration script, and short video pitch suitable for academic evaluation.",
    ])

    add_heading(doc, "Form Ready Submission Summary")
    add_table(doc, ["Field", "Recommended entry"], [
        ("Title", "CapstoneLens Evidence Grounded Proposal Assessment and Protected Manuscript Repository"),
        ("Problem", "Capstone review evidence, pitch information, faculty judgment, and prior manuscripts are fragmented across separate tools, slowing review and weakening traceability."),
        ("Existing solutions", "Learning management systems collect files, similarity tools detect overlap, general AI tools summarize, and repositories preserve manuscripts, but these functions remain disconnected."),
        ("Research gaps", "There is a need for a role-aware workflow that separates online, local, and pitch evidence and produces bounded qualitative findings without misleading numerical originality scores."),
        ("Proposed solution", "A Laravel platform for structured submission, short pitch processing, bounded OpenAlex and local retrieval, local AI-assisted qualitative assessment, faculty review, and governed manuscript publishing."),
        ("Objectives", "Deliver the end-to-end workflow, protect private content, keep evidence traceable, support modest local hardware, and evaluate usefulness with faculty reviewers."),
        ("Target users", "Students, faculty reviewers, and academic administrators"),
        ("Technologies", "Laravel, PHP, SQLite, Blade, Vite, FFmpeg, Python, llama.cpp, OpenAlex, and Poppler"),
        ("Methodology", "Sixteen-week iterative build with weekly demonstrations, automated feature tests, security checks, reviewer comparison, usability tasks, and target-device benchmarking."),
        ("Expected duration", "16 weeks"),
    ], widths=[1.55, 5.3])

    for section in doc.sections:
        footer = section.footer
        p = footer.paragraphs[0]
        p.text = "CapstoneLens sample proposal  |  September 2026"
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        for run in p.runs:
            run.font.name = "Aptos"
            run.font.size = Pt(8)
            run.font.color.rgb = RGBColor.from_string(MUTED)

    props = doc.core_properties
    props.title = "CapstoneLens Sample Project Proposal"
    props.subject = "Sample capstone proposal for the CapstoneLens application"
    props.author = "CapstoneLens Project Team"
    props.keywords = "capstone, proposal, qualitative assessment, repository, local AI"
    doc.save(OUT / "CapstoneLens_Sample_Proposal.docx")


W, H = 1280, 720
BG = "#F8F9FA"
NAVY = "#17345F"
BLUE_HEX = "#0059BB"
BRIGHT_HEX = "#0070EA"
PALE_HEX = "#D8E2FF"
TEXT = "#191C1D"
MUTED_HEX = "#414754"
WHITE = "#FFFFFF"
FONT_DIR = Path("C:/Windows/Fonts")


def font(size, bold=False):
    choices = [
        FONT_DIR / ("segoeuib.ttf" if bold else "segoeui.ttf"),
        FONT_DIR / ("arialbd.ttf" if bold else "arial.ttf"),
    ]
    for choice in choices:
        if choice.exists():
            return ImageFont.truetype(str(choice), size)
    return ImageFont.load_default()


def rounded(draw, xy, radius, fill, outline=None, width=1):
    draw.rounded_rectangle(xy, radius=radius, fill=fill, outline=outline, width=width)


def wrapped_lines(text, font_obj, max_width):
    words = text.split()
    lines, line = [], ""
    for word in words:
        trial = word if not line else f"{line} {word}"
        if font_obj.getlength(trial) <= max_width:
            line = trial
        else:
            if line:
                lines.append(line)
            line = word
    if line:
        lines.append(line)
    return lines


def draw_text_block(draw, text, xy, font_obj, fill, max_width, line_gap=8):
    x, y = xy
    for line in wrapped_lines(text, font_obj, max_width):
        draw.text((x, y), line, font=font_obj, fill=fill)
        bbox = draw.textbbox((x, y), line, font=font_obj)
        y = bbox[3] + line_gap
    return y


def base_slide(kicker, title, number):
    img = Image.new("RGB", (W, H), BG)
    d = ImageDraw.Draw(img)
    d.ellipse((1020, -190, 1450, 240), fill="#EAF2FF")
    d.ellipse((1120, -80, 1370, 170), outline=PALE_HEX, width=7)
    d.rounded_rectangle((0, 0, 22, H), radius=0, fill=BRIGHT_HEX)
    d.text((72, 46), kicker.upper(), font=font(18, True), fill=BLUE_HEX)
    d.text((72, 87), title, font=font(46, True), fill=TEXT)
    d.text((1120, 662), f"{number:02d} / 07", font=font(16, True), fill=MUTED_HEX)
    d.text((72, 661), "CAPSTONELENS", font=font(16, True), fill=NAVY)
    return img, d


def save_slide(index, kicker, title, items, accent=None):
    img, d = base_slide(kicker, title, index)
    y = 190
    if accent:
        rounded(d, (72, y, 1208, y + 82), 18, NAVY)
        d.text((98, y + 22), accent, font=font(27, True), fill=WHITE)
        y += 116
    for n, item in enumerate(items, 1):
        rounded(d, (72, y, 1208, y + 84), 16, WHITE, "#E5E7EB", 2)
        rounded(d, (92, y + 18, 142, y + 68), 12, PALE_HEX)
        d.text((108, y + 28), str(n), font=font(20, True), fill=BLUE_HEX)
        draw_text_block(d, item, (166, y + 20), font(24, False), TEXT, 1004, 5)
        y += 101
    img.save(SLIDES / f"slide_{index:02d}.png", quality=95)


def build_slides_and_script():
    img = Image.new("RGB", (W, H), NAVY)
    d = ImageDraw.Draw(img)
    d.ellipse((880, -240, 1480, 360), fill=BLUE_HEX)
    d.ellipse((980, -130, 1350, 240), outline=PALE_HEX, width=9)
    d.rounded_rectangle((72, 70, 286, 112), radius=21, fill=PALE_HEX)
    d.text((97, 80), "VIDEO PITCH", font=font(18, True), fill=NAVY)
    d.text((72, 205), "CapstoneLens", font=font(68, True), fill=WHITE)
    draw_text_block(d, "Evidence grounded capstone review from proposal to published manuscript", (72, 300), font(34, False), "#EAF2FF", 850, 10)
    rounded(d, (72, 534, 815, 620), 18, WHITE)
    d.text((102, 557), "Structured evidence  |  Local AI  |  Faculty control", font=font(23, True), fill=NAVY)
    d.text((1080, 665), "01 / 07", font=font(16, True), fill="#EAF2FF")
    img.save(SLIDES / "slide_01.png", quality=95)

    save_slide(2, "The problem", "Capstone review is fragmented", [
        "Proposal fields, pitch evidence, research searches, and reviewer notes live in separate places.",
        "Reviewers repeat work and can miss related projects already completed inside the institution.",
        "Single similarity scores can suggest certainty without explaining novelty, scope, or team readiness.",
    ], "A review should be traceable, consistent, and still owned by faculty.")
    save_slide(3, "The solution", "One governed workflow", [
        "Students submit structured proposal fields and a video pitch of no more than three minutes.",
        "CapstoneLens transcribes the pitch and retrieves a small evidence set from OpenAlex and published local manuscripts.",
        "The system returns qualitative findings for novelty, development depth, scope, and team capacity.",
    ], "Evidence is separated by source. Decisions remain human.")
    save_slide(4, "How it works", "From idea to actionable review", [
        "Validate the submission, team profile, file type, and pitch duration before private storage.",
        "Run sequential pitch processing, online research retrieval, and local manuscript retrieval.",
        "Generate schema-checked findings, label partial evidence, and present sources beside the assessment.",
        "Route the proposal to assigned faculty for an approve, revise, or reject decision.",
    ])
    save_slide(5, "What is different", "Designed beyond basic CRUD", [
        "A local llama.cpp-compatible model supports private, laptop-friendly qualitative generation.",
        "Online works and institutional manuscripts are compared separately, never blended into an opaque score.",
        "Protected viewing, role policies, audit logs, and controlled publishing govern the manuscript lifecycle.",
    ], "The platform explains evidence instead of pretending to prove originality.")
    save_slide(6, "Delivery plan", "A focused sixteen week build", [
        "Weeks 1 to 5: validate requirements and complete the secure proposal and pitch workflow.",
        "Weeks 6 to 12: integrate retrieval, qualitative assessment, faculty review, and repository intake.",
        "Weeks 13 to 16: harden security and accessibility, benchmark the target laptop, and evaluate with reviewers.",
    ], "Success means an end-to-end workflow that reviewers find useful and traceable.")

    img = Image.new("RGB", (W, H), BRIGHT_HEX)
    d = ImageDraw.Draw(img)
    d.ellipse((-180, 390, 410, 980), fill=BLUE_HEX)
    d.ellipse((950, -240, 1500, 310), outline=PALE_HEX, width=10)
    d.text((72, 76), "THE ASK", font=font(18, True), fill=PALE_HEX)
    draw_text_block(d, "Approve CapstoneLens for implementation and faculty evaluation", (72, 150), font(52, True), WHITE, 980, 12)
    rounded(d, (72, 390, 1080, 530), 20, WHITE)
    draw_text_block(d, "A practical capstone platform that makes proposal evidence visible, keeps private data controlled, and helps faculty focus on the decisions that require judgment.", (104, 420), font(27, False), NAVY, 930, 7)
    d.text((72, 625), "CAPSTONELENS  |  SAMPLE VIDEO PITCH", font=font(18, True), fill=WHITE)
    d.text((1110, 665), "07 / 07", font=font(16, True), fill=PALE_HEX)
    img.save(SLIDES / "slide_07.png", quality=95)

    scripts = [
        "CapstoneLens is an evidence grounded proposal assessment and protected manuscript repository. It connects the capstone journey from an early idea, to a faculty decision, and finally to a reusable published manuscript.",
        "Today, capstone review is fragmented. Proposal fields may be in one form, pitch evidence in a video, research searches in a browser, and reviewer notes somewhere else. Faculty repeat work, local prior projects are easy to miss, and a single similarity score cannot explain whether an idea is novel, feasible, or appropriate for the team.",
        "CapstoneLens brings that work into one governed workflow. Students submit structured proposal details and a pitch of no more than three minutes. The platform verifies and transcribes the pitch, retrieves a bounded set of related academic works and published local manuscripts, and produces qualitative findings on novelty, development depth, project scope, and team capacity. Faculty still make the decision.",
        "The workflow is designed for traceability. First, CapstoneLens validates the proposal, team skills, media type, and pitch duration. Next, it runs pitch processing, online retrieval, and local retrieval in sequence. It labels each source and clearly reports partial evidence if a provider is unavailable. The assessment is checked against a strict schema, then routed with its supporting evidence to an assigned faculty reviewer.",
        "The project goes beyond basic CRUD in three ways. It runs a compact local model through a llama dot C P P compatible server for privacy and reliable demonstrations. It compares online literature and institutional work separately instead of blending them into an opaque score. And it governs the manuscript lifecycle with authorization policies, private files, protected page rendering, review assignments, and audit logs.",
        "We propose a focused sixteen week implementation. The first five weeks validate requirements and complete the secure submission flow. Weeks six through twelve deliver retrieval, assessment, faculty review, and repository intake. The final four weeks harden security and accessibility, benchmark the target laptop, and compare system findings with faculty review notes. Success means a complete workflow that reviewers find useful, traceable, and safe.",
        "We are asking for approval to implement and evaluate CapstoneLens. The outcome will be a practical capstone platform that makes evidence visible, keeps private data controlled, and helps faculty spend their time on the decisions that require human judgment."
    ]
    (WORK / "narration.json").write_text(json.dumps(scripts, indent=2), encoding="utf-8")


if __name__ == "__main__":
    build_docx()
    build_slides_and_script()
    print(OUT / "CapstoneLens_Sample_Proposal.docx")
    print(SLIDES)
