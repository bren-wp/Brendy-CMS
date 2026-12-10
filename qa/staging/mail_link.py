"""Parse a single captured test email; never print its reset token."""
import email, email.policy, re
from urllib.parse import urlsplit, parse_qs

def recovery_link(raw, base, user):
    if not isinstance(raw, bytes) or len(raw)>1048576: raise ValueError('Invalid mail size')
    message=email.message_from_bytes(raw, policy=email.policy.default)
    body=message.get_body(preferencelist=('plain',))
    if body is None: raise ValueError('No plain text recovery email')
    origin=urlsplit(base)
    valid=[]
    for link in re.findall(r'https?://[^\s<>"\']+',body.get_content()):
        url=urlsplit(link.rstrip('.,)'))
        if url.scheme!=origin.scheme or url.netloc!=origin.netloc or url.username or url.password or url.fragment: continue
        if url.path!=origin.path.rstrip('/')+'/login': continue
        query=parse_qs(url.query,keep_blank_values=True)
        if query.get('login')!=[user] or query.get('action') not in (['rp'],['resetpass']): continue
        key=query.get('key',[])
        if len(key)!=1 or not re.fullmatch(r'[A-Za-z0-9]{10,128}',key[0]): continue
        valid.append(link.rstrip('.,)'))
    if len(set(valid))!=1: raise ValueError('No unique neutral same-origin recovery URL')
    return valid[0]


def sender_branded(raw):
    if not isinstance(raw,bytes) or len(raw)>1048576: return False
    message=email.message_from_bytes(raw,policy=email.policy.default)
    try:
        addresses=message['From'].addresses
        return len(addresses)==1 and addresses[0].display_name=='Brendy:CMS by Brendigo' and addresses[0].username.lower()=='brendy' and bool(addresses[0].domain)
    except (AttributeError,ValueError): return False
