# SPDX-FileCopyrightText: 2026 Thomas Vincent
# SPDX-License-Identifier: GPL-2.0-or-later
"""Combine Pest's unit coverage and CLI/browser PCOV measurements for Sonar."""
import collections
import json
import sys
import xml.etree.ElementTree as ET
from pathlib import Path

project = Path.cwd()
clover, measurements, output = map(Path, sys.argv[1:])
coverage = collections.defaultdict(dict)
for file in ET.parse(clover).iter('file'):
    path = Path(file.attrib['name']).relative_to(project).as_posix()
    for line in file.findall('line'):
        if line.get('type') == 'stmt':
            coverage[path][int(line.attrib['num'])] = int(line.attrib['count']) > 0

reports = list(measurements.glob('pcov-*'))
if not reports:
    raise SystemExit('Application tests produced no PCOV measurements')
browser_front_controller = False
for report in reports:
    for path, lines in json.loads(report.read_text()).items():
        if not lines:
            continue
        for number, count in lines.items():
            line = int(number)
            coverage[path][line] = coverage[path].get(line, False) or count > 0
        if report.name.startswith('pcov-http-') and path == 'smokeping.php' and any(count > 0 for count in lines.values()):
            browser_front_controller = True
if not browser_front_controller:
    raise SystemExit('The browser did not exercise the installed SmokePing front controller')

root = ET.Element('coverage', version='1')
for path, lines in sorted(coverage.items()):
    file = ET.SubElement(root, 'file', path=path)
    for number, covered in sorted(lines.items()):
        ET.SubElement(file, 'lineToCover', lineNumber=str(number), covered=str(covered).lower())
ET.ElementTree(root).write(output, encoding='utf-8', xml_declaration=True)
