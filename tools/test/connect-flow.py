"""The signed connection flow of both relays, over HTTP.

    python tools/test/connect-flow.py amazon http://localhost:8081/spapi
    python tools/test/connect-flow.py ebay   http://localhost:8081/ebay

Needs a local relay whose marketplace answers any code with a dummy token (the
penetration test package has one). Never run it against production. Set
CONNECT_KEY to the relay's plain client secret to test expiry as well.
"""
import base64, hashlib, hmac, html, http.cookiejar, json, os, re, sys, time
import urllib.error, urllib.parse as up, urllib.request as ur

KIND, BASE = sys.argv[1], sys.argv[2].rstrip('/')
MOD = KIND + 'marketplacepro'
CODE = 'spapi_oauth_code' if KIND == 'amazon' else 'code'
bad = 0


def ok(name, cond, info=''):
    global bad
    bad += not cond
    print(('ok   ' if cond else 'FAIL ') + name + ('' if cond else '  ' + str(info)[:300]))


class Stay(ur.HTTPRedirectHandler):
    def redirect_request(self, *a):
        return None


def browser():
    return ur.build_opener(ur.HTTPCookieProcessor(http.cookiejar.CookieJar()), Stay)


def call(b, path, data=None):
    try:
        r = b.open(BASE + '/' + path, up.urlencode(data).encode() if data is not None else None)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.read().decode(), r.headers


def b64(x):
    return base64.urlsafe_b64encode(x).decode().rstrip('=')


def old_state(host='shop.example', scheme='https'):
    return b64(json.dumps({'r': '%s://%s/module/%s/oauth' % (scheme, host, MOD), 'n': '1.abc', 's': 0}).encode())


def start(b, **over):
    p = {'state': old_state()}
    p.update({'app': 'amzn1.sp.solution.0000-test', 'sc': 'sellercentral-europe.amazon.com', 'beta': 1} if KIND == 'amazon'
             else {'scope': 'https://api.ebay.com/oauth/api_scope https://api.ebay.com/oauth/api_scope/sell.inventory', 'locale': 'de-DE'})
    p.update(over)
    return call(b, 'start.php?' + up.urlencode(p))


def field(page, name):
    m = re.search(r'name="%s" value="([^"]*)"' % name, page)
    return html.unescape(m.group(1)) if m else ''


def consent(b, **over):
    """Confirm on the start page; returns the marketplace URL's parameters."""
    s, h, hd = call(b, 'start.php', {'request': field(start(b, **over)[1], 'request')})
    loc = hd.get('Location', '')
    return s, loc, dict(up.parse_qsl(up.urlparse(loc).query))


def back(b, state, **extra):
    return call(b, 'callback.php?' + up.urlencode(dict({CODE: 'TEST', 'selling_partner_id': 'A0TEST', 'state': state}, **extra)))


# The normal way through
b = browser()
s, page, hd = start(b)
ok('start page names the shop', s == 200 and '>shop.example<' in page)
ok('start page shows the full address', 'https://shop.example/module/%s/oauth' % MOD in page)
ok('start page form stays on the relay', 'action="start.php"' in page)
c = hd.get('Set-Cookie', '')
ok('cookie is HttpOnly and SameSite=Lax', 'HttpOnly' in c and 'SameSite=Lax' in c, c)
s, loc, q = consent(b)
host = 'https://sellercentral-europe.amazon.com/apps/authorize/consent?' if KIND == 'amazon' else 'https://auth.ebay.com/oauth2/authorize?'
ok('confirming leads to the marketplace', s == 303 and loc.startswith(host), (s, loc))
ok('with the expected parameters', (q.get('application_id') == 'amzn1.sp.solution.0000-test' and q.get('version') == 'beta')
   if KIND == 'amazon' else (q.get('prompt') == 'login' and q.get('locale') == 'de-DE' and q.get('client_id')), q)
s, page, _ = back(b, q['state'])
ok('callback asks before sending the token', s == 200 and field(page, 'refresh_token') != '' and field(page, 'nonce') == '1.abc', page)
ok('callback posts to the shop and shows its address', 'action="https://shop.example/module/%s/oauth"' % MOD in page and 'Full address' in page)
s, page, _ = back(b, q['state'])
ok('a second use is refused', s == 400 and 'already used' in page and 'refresh_token' not in page, page)

# Two shops in two tabs of one browser
q1, q2 = consent(b)[2], consent(b, state=old_state('second.example'))[2]
ok('two connections at once', 'shop.example' in back(b, q1['state'])[1] and '>second.example<' in back(b, q2['state'])[1])

# Cancelled on the marketplace
q = consent(b)[2]
s, page, _ = call(b, 'callback.php?' + up.urlencode({'state': q['state'], 'error': 'access_denied'}))
ok('cancelling returns to the shop without a token', s == 200 and field(page, 'mkpro_oauth_error') == 'access_denied' and 'refresh_token' not in page, page)

# The penetration tester's attack, and the ways around a signature
s, page, _ = back(browser(), old_state('attacker-shop.example'))
ok('forged unsigned state is refused', s == 400 and 'update the module' in page and 'refresh_token' not in page, page)
attacker = browser()
q = consent(attacker, state=old_state('attacker-shop.example'))[2]
s, page, _ = back(browser(), q['state'])
ok("attacker's signed link fails in another browser", s == 400 and 'not started in this browser' in page and 'refresh_token' not in page, page)
victim = browser()
start(victim)
s, page, _ = back(victim, q['state'])
ok('also when that browser has its own cookie', s == 400 and 'not started in this browser' in page, page)
req = field(start(attacker, state=old_state('attacker-shop.example'))[1], 'request')
s, page, hd = call(victim, 'start.php', {'request': req})
ok("attacker's form is refused in another browser", s == 400 and not hd.get('Location'), page)
ok('the confirm step is not accepted as a consent', back(attacker, req)[0] == 400)
ok('the consent step is not accepted as a confirm', call(attacker, 'start.php', {'request': q['state']})[0] == 400)
body, sig = q['state'].split('.')
d = json.loads(base64.urlsafe_b64decode(body + '=' * (-len(body) % 4)))
d['r'] = d['r'].replace('attacker-shop', 'other')
for name, st in (('changed address', b64(json.dumps(d).encode()) + '.' + sig), ('empty signature', body + '.'),
                 ('extra part', q['state'] + '.x'), ('no state', ''), ('array', '%%%')):
    s, page, _ = back(attacker, st)
    ok('refused: ' + name, s == 400 and 'refresh_token' not in page, page)
ok('refused: state sent as an array', call(attacker, 'callback.php?state[]=x&%s=T' % CODE)[0] == 400)

# What start.php accepts
for name, over in (('address that is not the module page', {'state': b64(b'{"r":"https://evil.example/x","n":"1"}')}),
                   ('http shop', {'state': old_state(scheme='http')}), ('signed state as request', {'state': q['state']}),
                   ('foreign host', {'sc': 'evil.example'} if KIND == 'amazon' else {'locale': 'de-DE&x=1'}),
                   ('host with a path', {'sc': 'sellercentral.amazon.com/evil'} if KIND == 'amazon' else {'scope': 'https://evil.example/x'}),
                   ('lookalike host', {'sc': 'sellercentral.amazon.com.evil.example'} if KIND == 'amazon' else {'scope': ''})):
    s, page, _ = start(browser(), **over)
    ok('start refuses: ' + name, s == 400 and '<form' not in page, page)

if os.environ.get('CONNECT_KEY'):
    key = hmac.new(os.environ['CONNECT_KEY'].encode(), b'ipresta-connect-state-v1', hashlib.sha256).digest()
    q = consent(b)[2]
    body = q['state'].split('.')[0]
    d = json.loads(base64.urlsafe_b64decode(body + '=' * (-len(body) % 4)))
    ok('a state lives ten minutes', 590 <= d['exp'] - time.time() <= 601, d)
    d['exp'] = int(time.time()) - 1
    body = b64(json.dumps(d).encode())
    s, page, _ = back(b, body + '.' + b64(hmac.new(key, body.encode(), hashlib.sha256).digest()))
    ok('an expired state is refused', s == 400 and 'expired' in page, page)

ok('connect-state.php is not served', call(b, 'connect-state.php')[0] == 403)
here = os.path.dirname(os.path.abspath(__file__))
a, e = (os.path.join(here, '..', '..', *p, 'relay-server', 'connect-state.php') for p in ((), ('..', 'ebaymarketplacepro')))
if os.path.exists(e):
    ok('both relays have the same connect-state.php', open(a, 'rb').read() == open(e, 'rb').read())
print('\n%s' % ('%d FAILED' % bad if bad else 'all passed'))
sys.exit(1 if bad else 0)
