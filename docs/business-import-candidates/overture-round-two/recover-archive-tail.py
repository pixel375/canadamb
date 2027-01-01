import csv
import json
from pathlib import Path

scope = Path(__file__).parent
archive = set((scope / 'archive-ids.txt').read_text().splitlines())
assert len(archive) == 1500
folder = Path('overture-review')
count = 0
for name in ['remaining-communities-needs-verification.csv', 'remaining-communities-review-ready.csv', 'provenance.csv']:
    path = folder / name
    with path.open(newline='') as source:
        reader = csv.DictReader(source)
        fields = reader.fieldnames
        entries = list(reader)
    if name == 'provenance.csv':
        assert len(entries) == 1588
        assert archive <= {record['external_key'] for record in entries}
    recovered = [record for record in entries if record['external_key'] not in archive]
    with path.open('w', newline='') as output:
        writer = csv.DictWriter(output, fieldnames=fields, lineterminator='\n')
        writer.writeheader()
        writer.writerows(recovered)
    if name == 'provenance.csv':
        assert len(recovered) == 88
        count = len(recovered)
(folder / 'recovery.json').write_text(json.dumps({'previously_archived':len(archive), 'recovered':count},indent=2)+'\n')
print(f'Recovered {count} eligible source IDs from the pinned 1,588-record extraction.')
