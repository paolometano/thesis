from pathlib import Path
from docx import Document
from docx.shared import Inches, Pt
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
source = root / "Papers" / "THESIS_PAPER.md"
output = root / "Papers" / "A_Rule_Based_Decision_Support_System_for_Student_Academic_Advising_Corrected.docx"
fence = chr(96) * 3

def plain(s):
    s = s.replace("<br>", "\n").replace("<br/>", "\n").replace("<br />", "\n")
    s = s.replace("**", "").replace("*", "").replace(chr(96), "")
    return s.strip()

def shade(cell):
    pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:fill"), "D9E2F3")
    pr.append(shd)

def page_field(p):
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run()
    fld = OxmlElement("w:fldSimple")
    fld.set(qn("w:instr"), "PAGE")
    r._r.addnext(fld)

def add_table(doc, source_rows):
    rows = []
    for line in source_rows:
        cells = [x.strip() for x in line.strip().strip("|").split("|")]
        if cells and all(set(x.replace(":", "").replace(" ", "")) <= {"-"} for x in cells):
            continue
        rows.append(cells)
    if not rows:
        return
    cols = max(len(x) for x in rows)
    table = doc.add_table(rows=1, cols=cols)
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    for ri, row in enumerate(rows):
        cells = table.rows[0].cells if ri == 0 else table.add_row().cells
        for ci in range(cols):
            cells[ci].text = plain(row[ci]) if ci < len(row) else ""
            for p in cells[ci].paragraphs:
                p.paragraph_format.space_after = Pt(2)
                for run in p.runs:
                    run.font.name = "Times New Roman"
                    run.font.size = Pt(9)
                    if ri == 0:
                        run.bold = True
            if ri == 0:
                shade(cells[ci])
    doc.add_paragraph()

def main():
    lines = source.read_text(encoding="utf-8").splitlines()
    doc = Document()
    sec = doc.sections[0]
    sec.top_margin = Inches(1)
    sec.bottom_margin = Inches(1)
    sec.left_margin = Inches(1.25)
    sec.right_margin = Inches(1)
    normal = doc.styles["Normal"]
    normal.font.name = "Times New Roman"
    normal.font.size = Pt(12)
    normal.paragraph_format.line_spacing = 1.5
    normal.paragraph_format.space_after = Pt(6)
    for name, size in [("Heading 1", 16), ("Heading 2", 14), ("Heading 3", 12)]:
        style = doc.styles[name]
        style.font.name = "Times New Roman"
        style.font.size = Pt(size)
        style.font.bold = True
        style.paragraph_format.keep_with_next = True
    page_field(sec.footer.paragraphs[0])

    first = next((i for i, line in enumerate(lines) if line.startswith("# Chapter I:")), len(lines))
    title = "A Rule-Based Decision Support System for Student Academic Advising"
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_before = Pt(100)
    run = p.add_run(title)
    run.bold = True
    run.font.name = "Times New Roman"
    run.font.size = Pt(18)
    for line in lines[:first]:
        s = line.strip()
        if not s or s == title or s == "---" or s.startswith("#"):
            continue
        p = doc.add_paragraph(plain(s))
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        p.paragraph_format.space_after = Pt(5)
    doc.add_page_break()

    i = first
    in_code = False
    in_mermaid = False
    code = []
    while i < len(lines):
        s = lines[i].strip()
        if s.startswith(f"{fence}mermaid"):
            in_code = True
            in_mermaid = True
            code = []
            i += 1
            continue
        if s.startswith(fence):
            if not in_code:
                in_code = True
                code = []
            else:
                if in_mermaid:
                    with tempfile.TemporaryDirectory() as tmp:
                        mermaid_file = Path(tmp) / "diagram.mmd"
                        image_file = Path(tmp) / "diagram.png"
                        puppeteer_file = Path(tmp) / "puppeteer-config.json"
                        mermaid_file.write_text("\n".join(code), encoding="utf-8")
                        puppeteer_file.write_text(
                            '{"args":["--no-sandbox","--disable-setuid-sandbox"]}',
                            encoding="utf-8",
                        )
                        try:
                            subprocess.run(
                                [
                                    "npx", "--yes", "@mermaid-js/mermaid-cli",
                                    "-i", str(mermaid_file),
                                    "-o", str(image_file),
                                    "-p", str(puppeteer_file),
                                    "-b", "transparent",
                                    "-s", "2",
                                ],
                                check=True,
                                stdout=subprocess.DEVNULL,
                                stderr=subprocess.DEVNULL,
                            )
                            p = doc.add_paragraph()
                            p.alignment = WD_ALIGN_PARAGRAPH.CENTER
                            p.add_run().add_picture(str(image_file), width=Inches(6.3))
                        except (subprocess.CalledProcessError, FileNotFoundError):
                            p = doc.add_paragraph()
                            p.paragraph_format.left_indent = Inches(.25)
                            for n, item in enumerate(code):
                                if n:
                                    p.add_run().add_break()
                                r = p.add_run(item)
                                r.font.name = "Consolas"
                                r.font.size = Pt(9)
                else:
                    p = doc.add_paragraph()
                    p.paragraph_format.left_indent = Inches(.25)
                    for n, item in enumerate(code):
                        if n:
                            p.add_run().add_break()
                        r = p.add_run(item)
                        r.font.name = "Consolas"
                        r.font.size = Pt(9)
                in_code = False
                in_mermaid = False
            i += 1
            continue
        if in_code:
            code.append(lines[i])
            i += 1
            continue
        if not s or s == "---":
            i += 1
            continue
        if s.startswith("|"):
            table_rows = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                table_rows.append(lines[i])
                i += 1
            add_table(doc, table_rows)
            continue
        if s.startswith("# Chapter "):
            doc.add_page_break()
            p = doc.add_paragraph(plain(s[2:]), style="Heading 1")
            p.alignment = WD_ALIGN_PARAGRAPH.CENTER
            i += 1
            continue
        if s.startswith("### "):
            doc.add_paragraph(plain(s[4:]), style="Heading 3")
            i += 1
            continue
        if s.startswith("## "):
            doc.add_paragraph(plain(s[3:]), style="Heading 2")
            i += 1
            continue
        if s.startswith("# "):
            doc.add_paragraph(plain(s[2:]), style="Heading 1")
            i += 1
            continue
        if s.startswith("- ") or s.startswith("* "):
            p = doc.add_paragraph(plain(s[2:]), style="List Bullet")
            p.paragraph_format.left_indent = Inches(.35)
            i += 1
            continue
        if len(s) > 2 and s[0].isdigit() and s[1:3] == ". ":
            p = doc.add_paragraph(plain(s[3:]), style="List Number")
            p.paragraph_format.left_indent = Inches(.35)
            i += 1
            continue
        paragraph = [s]
        i += 1
        while i < len(lines):
            nxt = lines[i].strip()
            if not nxt or nxt == "---" or nxt.startswith("#") or nxt.startswith("|") or nxt.startswith(fence) or nxt.startswith("- ") or nxt.startswith("* "):
                break
            paragraph.append(nxt)
            i += 1
        p = doc.add_paragraph(plain(" ".join(paragraph)))
        p.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY

    doc.core_properties.title = title
    doc.core_properties.subject = "Corrected manuscript synchronized from the repository Markdown source"
    doc.core_properties.author = "Guevarra, Eliezer; Metano, Paolo; Ostan, Ma. Evenelyn"
    doc.save(output)
    print("Created " + str(output))

if __name__ == "__main__":
    main()
