import csv
import hashlib
import io
import ipaddress
import json
import re
import socket
import subprocess
import unicodedata
import zipfile
from collections import Counter, defaultdict, deque
from concurrent.futures import ThreadPoolExecutor
from functools import lru_cache
from pathlib import Path
from urllib.parse import unquote, urljoin, urlsplit, urlunsplit

import requests
from bs4 import BeautifulSoup

ROOT = Path('docs/business-import-candidates/overture-round-two')
PREVIOUS = ROOT / 'continuation-review'
SECOND = ROOT / 'second-continuation-review'
OUT = ROOT / 'final-archive-review'
COUNT = 1477
CHUNK = 296
TERMS = {'CDLA-Permissive-2.0', 'Apache-2.0', 'CC0-1.0'}
ATTRIBUTES = ['external_key','name','category','location','address','website','business_key',
              'phone','public_email','description','hours','logo','cover','image']
SOCIAL = {'facebook.com','instagram.com','tiktok.com','linkedin.com','google.com','google.ca','x.com','twitter.com',
          'youtube.com','linktr.ee','yp.ca','yellowpages.ca','yelp.ca','yelp.com','tripadvisor.com','411.ca',
          'mapquest.com','business.site','ca.indeed.com'}
CHAIN = re.compile(r'\b(?:subway|dollarama|walmart|tim hortons|starbucks|mcdonalds|kfc|dairy queen|costco|burger king|canadian tire|giant tiger|shoppers drug mart|popeyes|7 eleven|best buy|loblaws|pet valu|u haul|the home depot)\b')
EXCLUDED = re.compile(r'\b(?:atm|cash machine|library|city hall|town office|public park|cemetery|canada post|liquor mart|community centre|royal canadian legion|school division|public school|government of|public hospital|museum|ups access point)\b')
HOME = re.compile(r'\b(?:home based business|home based salon|based out of my home|private residence|my home studio|residential address|appointment at my home)\b')
CLOSED = re.compile(r'\b(?:permanently closed|business has closed|ceased operations|suspended account|domain is for sale|this domain is for sale)\b')

def csvfile(path):
    with path.open(encoding='utf-8', newline='') as handle:
        return list(csv.DictReader(handle))

def from_zip(archive, filename):
    return list(csv.DictReader(io.StringIO(archive.read(filename).decode('utf-8-sig'))))

def save_csv(path, fields, records):
    temp = path.with_suffix(path.suffix + '.tmp')
    with temp.open('w', encoding='utf-8', newline='') as handle:
        writer = csv.DictWriter(handle, fields, lineterminator='\n')
        writer.writeheader()
        writer.writerows(records)
    temp.replace(path)

def save_json(path, data):
    temp = path.with_suffix('.tmp')
    temp.write_text(json.dumps(data, ensure_ascii=False, indent=2)+'\n', encoding='utf-8')
    temp.replace(path)

def extract_queue():
    archive_sources = [
        ('source-artifact.zip','round-two-needs-verification.csv','neighbourhood-and-regional'),
        ('sparse-source.zip','round-two-sparse-followup-needs-verification.csv','sparse-followup'),
    ]
    candidates, provenance = {}, {}
    for zipname, candidate_file, stream in archive_sources:
        with zipfile.ZipFile(ROOT / zipname) as file:
            for row in from_zip(file,candidate_file):
                candidates.setdefault(row['external_key'],dict(row,stream=stream))
            for row in from_zip(file,'provenance.csv'):
                provenance.setdefault(row['external_key'],row)
    for row in csvfile(ROOT/'recovery-candidates.csv'):
        candidates.setdefault(row['external_key'],dict(row,stream='archive-recovery'))
    for row in csvfile(ROOT/'recovery-provenance.csv'):
        provenance.setdefault(row['external_key'],row)
    previously = set((ROOT/'excluded-reviewed-ids.txt').read_text().splitlines())
    completed = {row['external_key'] for row in csvfile(ROOT/'review-ledger.csv')}
    continuation = {row['external_key'] for row in csvfile(PREVIOUS/'review-ledger.csv')}
    assert len(previously)==2360 and len(completed)==1108 and len(continuation)==900
    assert not (completed & continuation) and not (previously & (completed | continuation))
    second = {row['external_key'] for row in csvfile(SECOND/'review-ledger.csv')}
    assert len(second)==1100 and not second & (previously | completed | continuation)
    excluded = previously | completed | continuation | second
    pending = [row for row in candidates.values() if row['external_key'] not in excluded]
    assert len(pending)==COUNT and set(candidates) <= set(provenance)
    return pending,provenance,excluded

def text_key(value):
    value = str(value or '').casefold().replace('’','').replace("'",'').replace('&',' and ')
    value = ''.join(c for c in unicodedata.normalize('NFKD',value) if not unicodedata.combining(c))
    return ' '.join(re.findall(r'[a-z0-9]+',value))

def business_name(value):
    return re.sub(r'\b(?:inc|ltd|limited|llp|corp|corpore|canada|manitoba|mb)\b',' ',text_key(value)).strip()

def civic_key(value):
    value=re.sub(r'\b(?:p\.?\s*o\.?\s*)?box\s+\d+\b','',str(value or ''),flags=re.I)
    value=re.sub(r'\b(\d+)(?:st|nd|rd|th)\b',r'\1',value,flags=re.I)
    key=text_key(value)
    aliases={'street':'st','avenue':'ave','road':'rd','drive':'dr','boulevard':'blvd','highway':'hwy',
             'north':'n','south':'s','east':'e','west':'w','centre':'center',
             'northeast':'ne','northwest':'nw','southeast':'se','southwest':'sw'}
    key=' '.join(aliases.get(x,x) for x in key.split())
    return re.sub(r'\b(?:unit|suite|floor)\s+(?=[0-9a-z])','',key)

def includes(haystack, value):
    return bool(value and re.search(r'(?<!\w)'+re.escape(value)+r'(?!\w)',haystack))

def phones(value):
    return {'-'.join(m.groups()) for m in re.finditer(r'(?<!\d)(?:1[ -]?)?\(?([2-9]\d\d)\)?[\s.-]*(\d{3})[\s.-]*(\d{4})(?!\d)',value)}

def host(url):
    try:
        return (urlsplit(url).hostname or '').lower().removeprefix('www.')
    except ValueError:
        return ''

def safe_url(url):
    try:
        parts=urlsplit(url)
        h=host(url)
        return bool(parts.scheme in {'https','http'} and not parts.username and not parts.password
            and parts.port in {None,80,443} and re.fullmatch(r'(?:[a-z0-9-]+\.)+[a-z]{2,}',h)
            and not any(h==s or h.endswith('.'+s) for s in SOCIAL))
    except ValueError:
        return False

@lru_cache(maxsize=4000)
def public_host(name):
    try:
        return all(ipaddress.ip_address(item[4][0]).is_global for item in socket.getaddrinfo(name,443,type=socket.SOCK_STREAM))
    except (OSError,ValueError):
        return False

def load_html(start):
    url=start
    for _ in range(4):
        if not safe_url(url) or not public_host(urlsplit(url).hostname):
            raise ValueError('non-public or unsupported operator URL')
        with requests.get(url,stream=True,timeout=(4,5),allow_redirects=False,
                          headers={'User-Agent':'CanadaMB Directory verification'}) as res:
            if res.is_redirect:
                url=urljoin(url,res.headers.get('Location',''))
                if host(url)!=host(start):
                    return url,None
                continue
            res.raise_for_status()
            if 'html' not in res.headers.get('content-type','').lower():
                raise ValueError('operator page does not serve HTML')
            data=bytearray()
            for block in res.iter_content(32768):
                data.extend(block)
                if len(data)>=1100000:
                    break
            return url,BeautifulSoup(bytes(data),'html.parser')
    raise ValueError('operator redirect limit')

def postal_items(value):
    if isinstance(value,dict):
        if isinstance(value.get('streetAddress'),str) and isinstance(value.get('addressLocality'),str):
            yield civic_key(value['streetAddress']+' '+value['addressLocality'])
        for item in value.values():
            if isinstance(item,(dict,list)):
                yield from postal_items(item)
    elif isinstance(value,list):
        for item in value:
            yield from postal_items(item)

def inspect(url, doc, candidate, parent_title=''):
    main_title=' '.join([doc.title.get_text(' ',strip=True) if doc.title else '',parent_title]
        + [node.get_text(' ',strip=True) for node in doc.select('h1')[:6]]
        + [node.get('content','') for node in doc.select('meta[property="og:site_name"],meta[property="og:title"]')])
    address=civic_key(candidate['address'])
    town=text_key(candidate['location'].replace('-',' '))
    brand=business_name(candidate['name'])
    short=re.sub(r'\b'+re.escape(town)+r'\b',' ',brand).strip()
    identity=(len(brand)>=5 and includes(business_name(main_title),brand)
              or len(short)>=8 and includes(business_name(main_title),short))
    schema=[]
    for node in doc.select('script[type="application/ld+json"]'):
        try:
            schema.extend(postal_items(json.loads(node.get_text())))
        except (TypeError,ValueError,RecursionError):
            continue
    links=[]
    for a in doc.select('a[href]'):
        target=urljoin(url,a['href'])
        label=text_key(a.get_text(' ',strip=True))
        if label in {'contact','contact us','contactez nous','contact information','find us','visit us','locations','our location','our locations','hours and location','where to find us'} and safe_url(target) and host(target)==host(url) and target.split('#')[0]!=url.split('#')[0]:
            links.append(target)
    digits=phones(' '.join(unquote(a['href'][4:]) for a in doc.select('a[href^="tel:"]')))
    for tag in doc.select('script,style,noscript,svg'):
        tag.decompose()
    plain=(doc.body or doc).get_text(' ',strip=True)
    flat=civic_key(plain)
    regional=includes(flat,town)
    digits.update(phones(plain))
    same_phone=bool(candidate['phone'] and candidate['phone'] in digits)
    same_civic=any(includes(s,address) and includes(s,town) for s in schema)
    if not same_civic:
        for match in re.finditer(r'(?<!\w)'+re.escape(address)+r'(?!\w)',flat):
            near=flat[max(0,match.start()-50):match.end()+90]
            if includes(near,town) or same_phone and regional:
                same_civic=True
                break
    if not identity:
        return None,main_title,links
    if CLOSED.search(flat):
        return ('held_operations',url,'Operator page indicates possible closure or an inactive domain.','',''),main_title,links
    if HOME.search(flat):
        return ('held_premises',url,'Operator identifies a home-based or residential business.','',''),main_title,links
    if same_civic:
        u=urlsplit(url)
        parameters=[q for q in u.query.split('&') if q and not re.match(r'^(?:utm_|fbclid=|gclid=|y_source=)',q)]
        web=urlunsplit((u.scheme,u.netloc,u.path,'&'.join(parameters),''))
        return ('verified',url,'Operator confirms the trading name and civic address.',web if len(web)<=255 else '',
                candidate['phone'] if same_phone else ''),main_title,links
    if same_phone and regional:
        return ('held_premises',url,'Operator confirms the name, community and phone. The exact civic address needs corroboration.','',''),main_title,links
    return None,main_title,links

def review(candidate):
    key=candidate['external_key']
    url=candidate['website']
    name=text_key(candidate['name'])
    address=civic_key(candidate['address'])
    if EXCLUDED.search(name) or text_key(candidate.get('basic_category')) == 'atm' or host(url) == 'localcoinatm.com':
        return key,('excluded_outside_scope','','Source identifies a cash machine, public institution or other non-directory listing.','','')
    if not re.search(r'\d',address) or len(address.split())<2:
        return key,('held_address','','Archived address is incomplete.','','')
    terms=set(json.loads(candidate['licenses_by_dataset']).values())
    if not terms or not terms<=TERMS:
        return key,('held_source_licence','','Source terms need review.','','')
    if not safe_url(url):
        return key,('held_sources','','No usable public operator URL in the archive. Local corroboration is needed.','','')
    try:
        first,doc=load_html(url)
        if doc is None:
            return key,('held_corroboration',first,'Archived URL redirects to a different domain. Branch identity needs review.','','')
        evidence,title,contact=inspect(first,doc,candidate)
        if evidence and evidence[0] in {'verified','held_operations'}:
            return key,evidence
        if contact:
            try:
                detail,doc=load_html(contact[0])
                if doc is not None:
                    item,_,_=inspect(detail,doc,candidate,title)
                    evidence=item or evidence
            except (requests.RequestException,ValueError,OSError):
                pass
        return key,evidence or ('held_corroboration',first,'Operator page did not corroborate both the trading identity and civic address.','','')
    except (requests.RequestException,ValueError,OSError):
        return key,('held_sources',url,'Archived operator page was unavailable for corroboration.','','')

def round_robin(rows):
    counts=Counter(host(c['website']) for c in rows if safe_url(c['website']))
    groups=defaultdict(list)
    for c in rows:
        locality=c['location']
        area=c.get('review_area') or locality
        operator=safe_url(c['website'])
        independent=bool(operator and counts[host(c['website'])]<=2 and not CHAIN.search(text_key(c['name'])))
        priority=(not independent,not operator,not bool(c['phone']),-float(c['confidence'] or 0),c['external_key'])
        groups[area].append((priority,c))
    priority_order={'mitchell':0,'stony-mountain':0,'la-salle':0,'oakbank':0,'lorette':0,'niverville':0,
                    'winnipeg-exchange':1,'winnipeg-downtown':1,'winnipeg-west-end':1,'winnipeg-osborne':1,
                    'winnipeg-corydon':1,'winnipeg-west-broadway':1,'winnipeg-academy':1,'winnipeg-saint-boniface':1,
                    'winnipeg-selkirk-avenue':1,'winnipeg-st-james':1}
    rotation=deque((k,deque(c for _,c in sorted(rs,key=lambda x:x[0])))
                   for k,rs in sorted(groups.items(),key=lambda item:(priority_order.get(item[0],2),item[0])))
    picked=[]
    while rotation and len(picked)<COUNT:
        area,rows=rotation.popleft()
        picked.append(rows.popleft())
        if rows:
            rotation.append((area,rows))
    return picked

def shell(command):
    subprocess.run(command,check=True)

def materialize(records, selected, provenance):
    scope={}
    for file in ('recovery-scope.json','round-two-scope.json','sparse-scope.json'):
        scope.update(json.loads((ROOT/file).read_text())['canonical_locations'])
    index={c['external_key']:c for c in selected}
    old=defaultdict(list)
    approved = [ROOT/file for file in ('businesses.csv','apache-review.csv','cc0-review.csv')]
    approved.extend([PREVIOUS/'businesses.csv', SECOND/'businesses.csv'])
    prior_attribution = [row for row in csvfile(SECOND/'separate-licences-review.csv')
                         if row['external_key'] == '4327cb54-3436-40c8-b73d-8f44a011483d']
    assert len(prior_attribution) == 1
    for c in prior_attribution:
        old[c['location']].append(c)
    for file in approved:
        for c in csvfile(file):
            old[c['location']].append(c)
    reviews,eligible,additional,source=[],[],[],[]
    for key,result in records:
        status,evidence,note,website,phone=result
        c=index[key]
        location=scope[c['location']]
        if status=='verified':
            collision=any(civic_key(c['address'])==civic_key(other['address'])
                          and (business_name(c['name'])==business_name(other['name'])
                               or phone and phone==other['phone'])
                          for other in old[location])
            if collision:
                status='held_duplicate'
                note='Same civic address and business name or verified phone as a reviewed profile.'
            else:
                line={name:c.get(name,'') for name in ATTRIBUTES}
                line.update(location=location,website=website,phone=phone,public_email='',description='',hours='',
                            business_key='',logo='',cover='',image='')
                old[location].append(line)
                licenses=set(json.loads(c['licenses_by_dataset']).values())
                if licenses=={'CDLA-Permissive-2.0'}:
                    status='owner_approval_required'
                    eligible.append(line)
                else:
                    status='verified_separate_attribution'
                    additional.append(line)
                source.append(provenance[key])
        reviews.append(dict(external_key=key,business=c['name'],community=c['location'],review_area=c.get('review_area') or c['location'],
                            outcome=status,evidence=evidence,notes=note,licences=c['licenses_by_dataset'],source_release=provenance[key]['source_release']))
    reviews.sort(key=lambda row:(row['community'],row['review_area'],row['business'].casefold(),row['external_key']))
    eligible.sort(key=lambda row:(row['location'],row['name'].casefold(),row['external_key']))
    additional.sort(key=lambda row:(row['location'],row['name'].casefold(),row['external_key']))
    source.sort(key=lambda row:row['external_key'])
    save_csv(OUT/'review-ledger.csv',list(reviews[0]),reviews)
    save_csv(OUT/'businesses.csv',ATTRIBUTES,eligible)
    save_csv(OUT/'separate-licences-review.csv',ATTRIBUTES,additional)
    save_csv(OUT/'provenance.csv',list(provenance[next(iter(provenance))]),source)
    summary=dict(reviewed=len(reviews),original_backlog=COUNT,remaining=COUNT-len(reviews),
                 standard_rows=len(eligible),separately_licensed_rows=len(additional),
                 outcome_counts=dict(Counter(row['outcome'] for row in reviews)),
                 reviewed_communities=dict(Counter(row['community'] for row in reviews)),
                 ready_communities=dict(Counter(row['community'] for row in reviews if row['outcome']=='owner_approval_required')),
                 ready_win_array=dict(Counter(row['review_area'] for row in reviews if row['outcome']=='owner_approval_required' and row['community']=='winnipeg')),
                 csv_sha256=hashlib.sha256((OUT/'businesses.csv').read_bytes()).hexdigest())
    save_json(OUT/'coverage.json',summary)
    with (OUT/'README.md').open('w',encoding='utf-8') as f:
        f.write(f'# Final Manitoba archive review\n\nReviewed {summary["reviewed"]} archived candidates. The [review ledger](review-ledger.csv) records individual outcomes and evidence. '
                f'The [standard batch](businesses.csv) contains {summary["standard_rows"]} verified CDLA-Permissive-2.0 businesses for owner approval and the production importer duplicate check. '
                f'The [separate licence review](separate-licences-review.csv) contains {summary["separately_licensed_rows"]} additional verified records. '
                f'[Coverage](coverage.json) records the remaining {summary["remaining"]} archived leads. See [per-record provenance](provenance.csv).\n')
    return summary

def run():
    OUT.mkdir(parents=True,exist_ok=True)
    candidates,provenance,prior=extract_queue()
    selected=round_robin(candidates)
    assert len(selected)==COUNT
    seen=set()
    records=[]
    shell(['git','config','user.name','github-actions[bot]'])
    shell(['git','config','user.email','41898282+github-actions[bot]@users.noreply.github.com'])
    with ThreadPoolExecutor(max_workers=22) as pool:
        for start in range(0,COUNT,CHUNK):
            for key,outcome in pool.map(review,selected[start:start+CHUNK]):
                assert key not in seen and key not in prior
                seen.add(key)
                records.append((key,outcome))
            summary=materialize(records,selected,provenance)
            print('REVIEW_PROGRESS '+json.dumps(summary),flush=True)
            shell(['git','add','--',str(OUT)])
            shell(['git','commit','-m',f'[skip ci] Record {len(records)} Manitoba archive reviews'])
            shell(['git','push','origin','HEAD:refs/heads/data/overture-places-brandon-virden'])
    assert len(records)==COUNT

if __name__=='__main__':
    run()
