// Run only against the disposable CI database, with the legacy key still configured.
import assert from 'node:assert/strict';
const {RQ_TEST_URL:base,RQ_TEST_ORIGIN:origin,RQ_TEST_KEY:key} = process.env;
const get = (path,headers={}) => fetch(base+path,{headers,redirect:'manual'});
assert.equal((await get('/health',{'x-ride-key':key})).status,401);
assert.equal((await get('/login?game=https://other.invalid')).status,403);
const login=await get('/login?game='+encodeURIComponent(origin));
assert.equal(login.status,302);
const url=new URL(login.headers.get('location'));
assert.equal(url.origin,'https://auth.bainer.ca');
assert.equal(url.searchParams.get('client_id'),'test');
assert.equal(url.searchParams.get('redirect_uri'),base+'/callback');
assert.equal(url.searchParams.get('scope'),'openid');
assert.equal(url.searchParams.has('code_verifier'),false);
assert.equal(url.searchParams.get('code_challenge_method'),'S256');
assert.match(url.searchParams.get('code_challenge'),/^[A-Za-z0-9_-]{43}$/);
assert.equal(url.searchParams.has('client_secret'),false);
const cookie=login.headers.getSetCookie().at(-1).split(';')[0];
assert.equal((await get('/callback?code=test&state=wrong',{cookie})).status,400);
const headers={'x-ghost-session':'a'.repeat(64),origin};
assert.equal((await get('/health',headers)).status,200);
const ride = {v:1,net:'test',course:'canal',name:'Test',hero:'bike',side:'right',
  sec:60,route:[['road',1]],pts:[[0,0,0],[60,0,1]],hr:123};
for (const race of [false,true]) {
  const payload = race ? {...ride,race:{laps:1,time:60}} : ride;
  const result=await fetch(base+'/ghosts',{method:'POST',headers:{...headers,'content-type':'application/json'},body:JSON.stringify(payload)});
  assert.equal(result.status,201);
  const saved=await result.json();
  const path=race ? '/races?laps=1&near=60' : '/ghosts?dir=right';
  const {ghosts}=await (await get(path+'&net=test&course=canal',headers)).json();
  assert.equal(ghosts[0].id,saved.id);
  assert.ok(!('hr' in ghosts[0]));
  const endpoint=base+'/ghosts/'+saved.id;
  assert.equal((await fetch(endpoint,{method:'DELETE',headers})).status,403);
  assert.equal((await fetch(endpoint,{method:'DELETE',headers:{...headers,'x-delete-key':saved.key}})).status,204);
}
assert.equal((await fetch(base+'/logout',{method:'POST',headers})).status,204);
assert.equal((await get('/health',headers)).status,401);
