import assert from 'node:assert/strict';
const {RQ_TEST_URL:base,RQ_TEST_ORIGIN:origin,RQ_TEST_KEY:key} = process.env;
assert.equal((await fetch(base+'/health')).status,401);
assert.equal((await fetch(base+'/health',{headers:{origin,'x-ride-key':key}})).status,200);
