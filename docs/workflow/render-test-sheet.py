from pathlib import Path
import re
from xml.sax.saxutils import escape
from reportlab.platypus import SimpleDocTemplate, Paragraph, Spacer, Table, TableStyle, KeepTogether
from reportlab.lib import colors
from reportlab.lib.styles import getSampleStyleSheet, ParagraphStyle
from reportlab.lib.enums import TA_LEFT
from reportlab.lib.pagesizes import A4

root = Path(__file__).resolve().parents[1]
source = root / 'WORKFLOW-ROLE-TEST-SHEET.md'
output = root / 'ALU-ADAMS-Workflow-Test-Sheet.pdf'
styles = getSampleStyleSheet()
styles.add(ParagraphStyle(name='Body', fontName='Helvetica', fontSize=9, leading=13, spaceAfter=7))
styles.add(ParagraphStyle(name='Cell', fontName='Helvetica', fontSize=7.2, leading=10, spaceAfter=0))
styles['Title'].fontSize = 21
styles['Title'].leading = 26
styles['Title'].textColor = colors.HexColor('#a52c3b')
styles['Heading1'].fontSize = 15
styles['Heading1'].leading = 19
styles['Heading1'].spaceBefore = 16
styles['Heading2'].fontSize = 11
styles['Heading2'].leading = 15
styles['Heading2'].spaceBefore = 12
styles['Heading2'].textColor = colors.HexColor('#a52c3b')

def inline(text):
    text = re.sub(r'\[([^\]]+)\]\(([^)]+)\)', lambda m: m.group(1), text)
    text = escape(text)
    text = re.sub(r'\*\*(.*?)\*\*', r'<b>\1</b>', text)
    text = re.sub(r'`([^`]+)`', r'<font name="Courier">\1</font>', text)
    return text.replace('→', ' &gt; ').replace('−', '-')

story = []
lines = source.read_text().splitlines()
i = 0
while i < len(lines):
    line = lines[i].strip()
    if not line:
        i += 1
        continue
    if line.startswith('|'):
        rows = []
        while i < len(lines) and lines[i].strip().startswith('|'):
            raw = [x.strip() for x in lines[i].strip().strip('|').split('|')]
            if not all(re.fullmatch(r'[-: ]+', x) for x in raw):
                rows.append([Paragraph(inline(x), styles['Cell']) for x in raw])
            i += 1
        table = Table(rows, colWidths=[126, 94, 160, 103], repeatRows=1, hAlign='LEFT')
        table.setStyle(TableStyle([
            ('BACKGROUND', (0, 0), (-1, 0), colors.HexColor('#eee5e6')),
            ('VALIGN', (0, 0), (-1, -1), 'TOP'),
            ('GRID', (0, 0), (-1, -1), .35, colors.HexColor('#d1d1d1')),
            ('LEFTPADDING', (0, 0), (-1, -1), 5),
            ('RIGHTPADDING', (0, 0), (-1, -1), 5),
            ('TOPPADDING', (0, 0), (-1, -1), 6),
            ('BOTTOMPADDING', (0, 0), (-1, -1), 6),
        ]))
        story.extend([table, Spacer(1, 10)])
        continue
    if line.startswith('# '):
        story.append(Paragraph(inline(line[2:]), styles['Title']))
    elif line.startswith('## '):
        story.append(Paragraph(inline(line[3:]), styles['Heading1']))
    elif line.startswith('### '):
        story.append(Paragraph(inline(line[4:]), styles['Heading2']))
    elif line.startswith('- '):
        story.append(Paragraph(inline(line[2:]), styles['Body'], bulletText='•'))
    else:
        story.append(Paragraph(inline(line), styles['Body']))
    i += 1

def footer(canvas, doc):
    canvas.saveState()
    canvas.setStrokeColor(colors.HexColor('#a52c3b'))
    canvas.line(56, 43, A4[0] - 56, 43)
    canvas.setFont('Helvetica', 8)
    canvas.setFillColor(colors.HexColor('#555555'))
    canvas.drawString(56, 30, 'ALU ADAMS | Workflow role test sheet | 10 October 2026')
    canvas.drawRightString(A4[0] - 56, 30, str(doc.page))
    canvas.restoreState()

doc = SimpleDocTemplate(str(output), pagesize=A4, rightMargin=56, leftMargin=56,
                        topMargin=48, bottomMargin=58, title='ALU ADAMS — Workflow Role Test Sheet',
                        author='ALU ADAMS system review')
doc.build(story, onFirstPage=footer, onLaterPages=footer)
print(output)

# Preserve the supplied chart verbatim as the final page.
import sys
from pypdf import PdfReader, PdfWriter
original = Path(sys.argv[1]) if len(sys.argv) > 1 else Path('/Users/abanoubraafat/Downloads/ALU ADAMS_Workflow (2).pdf')
writer = PdfWriter()
for pdf in [output, original]:
    for page in PdfReader(pdf).pages:
        writer.add_page(page)
writer.add_metadata({'/Title': 'ALU ADAMS — Workflow Test Sheet', '/Author': 'ALU ADAMS'})
with output.open('wb') as target:
    writer.write(target)
print('Included original chart:', original)
