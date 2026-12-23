// Exercise the shipped PHP against simulated FS32 V3.0b64-s1 interfaces in an isolated filesystem.
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { loadNodeRuntime } from '@php-wasm/node';
import { PHP } from '@php-wasm/universal';

const src = new URL('../alarmdb/', import.meta.url);
const base = '/cpt';
const dir = base + '/plugins/alarmdb';
const db = dir + '/alarm.db';
const files = readdirSync(src);
assert(!files.some(name => /\.(db|sqlite)/i.test(name)));
const php = new PHP(await loadNodeRuntime('8.5', { emscriptenOptions: { processId: 1 } }));
php.mkdir(dir);
php.mkdir(base + '/app');
function deploy() {
    for (const name of files.filter(name => name.endsWith('.php'))) {
        php.writeFile(dir + '/' + name, readFileSync(new URL(name, src)));
    }
}
deploy();

// Minimal test doubles for the controller entry points. No firmware or real credentials.
php.writeFile(base + '/app/base_controller.php', `<?php
class FeatureControl {
    static function instance() { return new self(); }
    function isEnabled($name) { return $name === 'AuthKey' && !$GLOBALS['case']['disabled']; }
}
class AuthKeys {
    private $fields;
    function find($key) {
        $dates = ['date'=>'2099-12-01', 'time'=>'2099-12-01 10:00:00',
            'invalid'=>'2099-02-31', 'past'=>'2000-01-01', 'today'=>gmdate('Y-m-d')];
        if (!isset($dates[$key])) return false;
        $this->fields = ['key'=>$key, 'expired_at'=>$dates[$key]];
        return true;
    }
    function attr($name) { return $this->fields[$name]; }
    function isExpired() {
        $t = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $this->attr('expired_at'));
        return !$t || $t->getTimestamp() <= time();
    }
}
class TestAccount {
    function isAdmin() { return $GLOBALS['case']['role'] === 'admin'; }
    function attr($field) { return 'Operator'; }
}
class FeatureAccessControl {
    function canUserAccess($id, $feature) {
        return $feature === 'alarmdb' && $GLOBALS['case']['role'] === 'operator';
    }
}
class BaseController {
    function echoPageTitle($name) { echo $name . ' - controller.test'; }
    function utilityUrl() { return '/controller/'; }
    function utilityLabel() { return 'Main'; }
    function run() {
        if (!$this->sameHostAuthFree() && !$this->isSignedin()) {
            if (!$this->handleAuthKey()) http_response_code(401);
            return;
        }
        $this->handleRequest();
    }
    protected function sameHostAuthFree() { return false; }
    protected function handleAuthKey() { return false; }
    protected function handleRequest() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->csrfProtected() && !$this->sameHostAuthFree() &&
                ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '') !== $this->getCsrfToken()) {
                http_response_code(403);
                return;
            }
            $this->doPost();
        } else {
            $this->doGet();
        }
    }
    protected function doGet() {}
    function isLocalRequest() { return $_SERVER['REMOTE_ADDR'] === $_SERVER['SERVER_ADDR']; }
    function curUser() { return $this->isSignedin() ? new TestAccount() : null; }
    function isSignedin() { return isset($_SESSION['user_id']); }
    function isSessionExpired() { return false; }
    function getCsrfToken() { return 'fixture'; }
}
`);

async function run(code) {
    const result = await php.run({ code: "<?php error_reporting(E_ALL); date_default_timezone_set('UTC'); " + code });
    assert.equal(result.errors, '');
    assert.doesNotMatch(result.text, /Warning:|Deprecated:|Fatal error:|Notice:/);
    return result;
}

async function request(command, { post=false, local=false, role='', query={}, form={},
    csrf=true, disabled=false, status=200 } = {}) {
    const input = { role, query, form, disabled };
    input[post ? 'form' : 'query'] = Object.assign({}, post ? form : query, {'www-command':'alarmdb-' + command});
    const encoded = Buffer.from(JSON.stringify(input)).toString('base64');
    const result = await run(`
        $case=json_decode(base64_decode('${encoded}'),true);
        $_GET=$case['query']; $_POST=$case['form']; $_SESSION=[]; $_COOKIE=[];
        if ($case['role']) { $_SESSION['user_id']=5; $_COOKIE['fixture']='session'; }
        $_SERVER['REQUEST_METHOD']='${post?'POST':'GET'}';
        $_SERVER['SERVER_ADDR']='${local?'127.0.0.1':'192.0.2.1'}';
        $_SERVER['REMOTE_ADDR']='${local?'127.0.0.1':'192.0.2.2'}';
        if (${csrf} && $case['role']) $_SERVER['HTTP_X_CSRF_TOKEN']='fixture';
        require '${dir}/alarmdb_exporter.php';`);
    assert.equal(result.httpStatusCode, status, command + ' ' + result.text.slice(0,120));
    if (form.format === 'csv') return result.text;
    return result.text ? JSON.parse(result.text) : {};
}

const key = auth_key => ({auth_key});
const alarm = {date:'2026-01-15 09:00:00', priority:'250', value:'0', text:'OFF', tags:'sample'};
const local = {local:true};
const web = {role:'operator'};
const bytes = () => Buffer.from(php.readFileAsBuffer(db));

async function test() {
    console.log('PHP', (await run('echo PHP_VERSION;')).text);
    const page = await run(`$_SESSION=['user_id'=>5]; $case=['role'=>'admin'];
        $_SERVER['REQUEST_METHOD']='GET'; require '${dir}/index.php';`);
    assert.match(page.text, /<title>AlarmDB - controller\.test<\/title>/);
    assert.match(page.text, /id="home_nav_btn" class="brand" href="\/controller\/">Main<\/a>/);
    assert.match(page.text, /data-account="Operator"/);
    assert.doesNotMatch(page.text, /FS32 V3\.0b64-s1/);
    await request('add', {post:true, form:alarm, status:401});
    for (const value of ['invalid','unknown','past','today','']) {
        for (const local of [false,true]) {
            await request('ping', {local, query:key(value), status:403});
            await request('add', {local, post:true, query:key(value), form:{...alarm,...key(value)}, status:403});
        }
    }
    await request('ping', {query:key('date'), disabled:true, status:403});
    await request('add', {post:true, query:key('date'), form:{...alarm,...key('time')}, status:403});
    await request('delete', {post:true, form:{id:'1',...key('date')}, status:403});
    await request('get', {query:{id:'1',...key('date')}, status:403});
    assert(!php.fileExists(db));
    assert.equal((await request('ping', local)).ping, 'ok');
    assert(php.fileExists(db));
    const permissions = await run(`
        $file = stat('${db}'); $folder = stat('${dir}');
        echo json_encode([$file['uid'] === $folder['uid'], $file['gid'] === $folder['gid'], $file['mode'] & 0777]);`);
    assert.deepEqual(JSON.parse(permissions.text), [true, true, 0o660]);
    assert((await request('add', {...local, post:true, form:{...alarm, text:'ON', value:'1', priority:'1'}})).success);
    for (const local of [true,false]) {
        for (const value of ['date','time']) {
            const query = key(value);
            assert.equal((await request('ping', {local, query})).ping, 'ok');
            assert((await request('add', {local, post:true, query, form:{...alarm,...query}})).success);
        }
    }
    const form = {id:'1', adate:'2026-01-15 09:02:00', text:'Checked', ackn_user:'Ignored'};
    for (const cmd of ['ackn','noteadd']) {
        await request(cmd, {...web, post:true, form, csrf:false, status:403});
        await request(cmd, {...web, post:true, form});
    }
    await request('delete', {post:true, form, status:401});
    await request('delete', {role:'denied', post:true, form, status:403});
    await request('delete', {...web, post:true, form, csrf:false, status:403});
    await request('uiall', {role:'denied', status:403});
    await run(`chmod('${db}', 0600);`);
    const snapshot = bytes();
    deploy();
    const rows = (await request('get', {...web, query:{id:'1,2,3,4,5'}})).alarms;
    assert.equal(rows.length,5);
    assert.equal(rows.filter(row => row.value === '0').length,4);
    assert.equal(rows[0].ackn_user,'Operator');
    assert.match(JSON.stringify(rows[0].notes), /Checked/);
    assert.match(JSON.stringify(rows[0].notes), /Operator/);
    const csv = await request('get',{...web, post:true, form:{id:'1,2',format:'csv'}});
    assert(csv.includes('Operator') && csv.includes('OFF'));
    assert.deepEqual(bytes(), snapshot);
    assert.equal((await run(`echo decoct(fileperms('${db}') & 0777);`)).text, '600');
    assert((await request('delete', {...web, post:true, form:{id:'1'}})).success);
    const remaining = await run(`
        $check = new PDO('sqlite:${db}');
        echo json_encode([
            $check->query('SELECT id FROM alarms ORDER BY id')->fetchAll(PDO::FETCH_COLUMN),
            $check->query('SELECT COUNT(*) FROM notes WHERE alarm_id=1')->fetchColumn()
        ], JSON_NUMERIC_CHECK);`);
    assert.deepEqual(JSON.parse(remaining.text), [[2,3,4,5], 0]);
    const mixed = await request('get', {...web, query:{id:'1,2'}});
    assert.deepEqual(mixed.ids, ['1']);
    assert.deepEqual(mixed.alarms.map(row => Number(row.id)), [2]);
    const missing = await request('get', {...web, query:{id:'1,999'}});
    assert(missing.warning);
    assert.deepEqual(missing.ids, ['1','999']);
    assert.deepEqual(missing.alarms, []);
    php.writeFile(db,'damaged sample');
    await request('uiall', {...web,status:503});
    assert.equal(bytes().toString(),'damaged sample');
    console.log('PASS AuthKey, SQLite, zero values, permissions, ACK, notes, operator delete, CSV and upgrade');
}
try { await test(); process.exit(0); }
catch (error) { console.error(error); process.exit(1); }
