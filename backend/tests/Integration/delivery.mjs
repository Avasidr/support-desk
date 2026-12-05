// Run from backend with Node 24+, Docker, PHP and installed Composer dependencies.
import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { spawn, spawnSync } from 'node:child_process';
import { mkdtempDisposableSync, readdirSync, readFileSync, realpathSync } from 'node:fs';
import { createServer } from 'node:net';
import { dirname, join, resolve } from 'node:path';
import { tmpdir } from 'node:os';
import { setTimeout as delay } from 'node:timers/promises';
import { verifyDashboard } from './dashboard.mjs';
import { verifyAdministration } from './administration.mjs';

const token = () => randomBytes(24).toString('hex');
const name = 'desk-drill-' + randomBytes(8).toString('hex');
const storage = mkdtempDisposableSync(join(realpathSync(tmpdir()), name + '-'));
assert.equal(dirname(realpathSync(storage.path)), realpathSync(tmpdir()));
const admin = token(), owner = token(), app = token(), password = token();
const children = [], containers = [], sockets = [];
const origin = 'http://127.0.0.1:5173';
const run = (binary, args, env = process.env, input, cwd = process.cwd()) => {
    const result = spawnSync(binary, args, { env, input, cwd, encoding: 'utf8', windowsHide: true, timeout: 90000 });
    if (result.status !== 0) throw new Error(binary + ' failed: ' + (result.stderr || result.stdout || result.error).toString().slice(-1800));
    return result.stdout.trim();
};
const docker = (...args) => run('docker', args);
function container(suffix, args, env = process.env) {
    const id = run('docker', ['run', '--detach', '--rm', '--name', name + suffix, ...args], env);
    assert.match(id, /^[a-f0-9]{64}$/);
    containers.push(id);
    return id;
}
function port(id, internal) {
    const address = docker('port', id, internal + '/tcp');
    assert.match(address, /^127\.0\.0\.1:\d+$/);
    return Number(address.split(':')[1]);
}
async function freePort() {
    const server = createServer();
    await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
    const selected = server.address().port;
    await new Promise(resolve => server.close(resolve));
    return selected;
}
async function until(check, description) {
    for (let i = 0; i < 120; i++) {
        if (await check()) return;
        await delay(100);
    }
    throw new Error('Timed out waiting for ' + description);
}
function service(args, env, cwd = process.cwd(), binary = 'php', stdio = 'ignore') {
    const child = spawn(binary, args, { cwd, env, stdio, windowsHide: true });
    children.push(child);
    return child;
}
function client(base) {
    const cookies = new Map();
    return async (path, method = 'GET', body, status = 200, headers = {}) => {
        const res = await fetch(base + path, { method, headers: {
            Accept: 'application/json', Origin: origin, ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }),
            Cookie: [...cookies].map(([key, value]) => key + '=' + value).join('; '),
            'X-XSRF-TOKEN': decodeURIComponent(cookies.get('XSRF-TOKEN') || ''),
            ...headers,
        }, body: body instanceof FormData ? body : JSON.stringify(body) });
        for (const cookie of res.headers.getSetCookie()) {
            const pair = cookie.split(';')[0], separator = pair.indexOf('=');
            cookies.set(pair.slice(0, separator), pair.slice(separator + 1));
        }
        assert.equal(res.status, status, method + ' ' + path + ' returned ' + res.status);
        return status === 204 ? null : res.json();
    };
}
async function subscribe(http, wsUrl) {
    const channel = (await http('/api/realtime/channel')).data.channel;
    const ws = new WebSocket(wsUrl, { headers: { Origin: origin } });
    sockets.push(ws);
    const messages = [];
    ws.onmessage = ({ data }) => {
        const event = JSON.parse(data);
        messages.push(event);
        if (event.event === 'pusher:ping') ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
    };
    await until(() => messages.some(x => x.event === 'pusher:connection_established'), 'WebSocket connection');
    const socket_id = JSON.parse(messages[0].data).socket_id;
    const channel_name = 'private-' + channel;
    const { auth } = await http('/api/broadcasting/auth', 'POST', { socket_id, channel_name });
    ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { channel: channel_name, auth } }));
    await until(() => messages.some(x => x.event === 'pusher_internal:subscription_succeeded'), 'private subscription');
    return { socket_id, channel_name, events: () => messages.filter(x => x.event === 'desk.refresh') };
}

async function runDrill() {
    const administration = process.argv[2] === '--administration';
    const dashboard = process.argv[2] === '--dashboard';
    const browser = process.argv[2] === '--frontend';
    const spaPort = browser ? await freePort() : 5173;
    const spaOrigin = 'http://127.0.0.1:' + spaPort;
    const pg = container('-pg', ['--tmpfs', '/var/lib/postgresql/data', '-p', '127.0.0.1::5432',
        '--mount', 'type=bind,src=' + resolve('../docker/postgres') + ',dst=/provision,readonly',
        '-e', 'POSTGRES_DB=postgres', '-e', 'POSTGRES_USER=support_desk_admin', '-e', 'POSTGRES_PASSWORD', 'postgres:17'],
        { ...process.env, POSTGRES_PASSWORD: admin });
    const smtp = dashboard ? null : container('-mail', ['-p', '127.0.0.1::1025', '-p', '127.0.0.1::8025', 'axllent/mailpit:v1.34.1']);
    await until(() => spawnSync('docker', ['exec', pg, 'pg_isready', '-h', '127.0.0.1', '-U', 'support_desk_admin'], { windowsHide: true }).status === 0, 'PostgreSQL');
    const sql = (db, args, input) => run('docker', ['exec', '-i', pg, 'psql', '-X', '-v', 'ON_ERROR_STOP=1', '-U', 'support_desk_admin', '-d', db, ...args], process.env, input);
    for (const file of ['01-roles.sql', '02-databases.sql']) sql('postgres', ['-f', '/provision/' + file]);
    sql('postgres', [], "COMMENT ON DATABASE support_desk IS '" + name + "';\n" +
        "ALTER ROLE support_desk_owner PASSWORD '" + owner + "';\nALTER ROLE support_desk_app PASSWORD '" + app + "';");
    const dbPort = port(pg, 5432), webPort = await freePort(), wsPort = await freePort();
    assert.notEqual(dbPort, 5432);
    const base = 'http://127.0.0.1:' + webPort;
    const ui = smtp ? 'http://127.0.0.1:' + port(smtp, 8025) : null;
    const env = { ...process.env, APP_ENV: 'local', APP_DEBUG: 'false', APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_URL: base, DB_URL: '', DB_CONNECTION: 'pgsql', DB_HOST: '127.0.0.1', DB_PORT: String(dbPort),
        DB_DATABASE: 'support_desk', DB_USERNAME: 'support_desk_app', DB_PASSWORD: app, DESK_DRILL: name,
        CACHE_STORE: 'database', SESSION_DRIVER: 'database', SESSION_COOKIE: name, SESSION_DOMAIN: 'null', SESSION_SECURE_COOKIE: 'false',
        SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:' + spaPort, FRONTEND_URL: spaOrigin,
        REVERB_APP_ID: name, REVERB_APP_KEY: token(), REVERB_APP_SECRET: token(), REVERB_HOST: '127.0.0.1',
        REVERB_SERVER_HOST: '127.0.0.1', REVERB_SCHEME: 'http', REVERB_PORT: String(wsPort), REVERB_SERVER_PORT: String(wsPort),
        BROADCAST_CONNECTION: dashboard ? 'null' : 'reverb', TICKET_MAIL_ENABLED: dashboard ? 'false' : 'true',
        TICKET_MAILPIT_PORT: smtp ? String(port(smtp, 1025)) : '1025',
        MAIL_FROM_ADDRESS: 'desk@drill.invalid', MAIL_FROM_NAME: 'Support Desk', QUEUE_FAILED_DRIVER: 'database-uuids',
        ATTACHMENTS_ROOT: storage.path, LOG_CHANNEL: 'stderr', DRILL_USER_PASSWORD: password };
    const ownerEnv = { ...env, DB_USERNAME: 'support_desk_owner', DB_PASSWORD: owner };
    const fixture = (mode, e = env) => run('php', ['tests/Integration/delivery-fixture.php', mode], e);
    assert.equal(fixture('preflight', ownerEnv), 'support_desk_owner');
    assert.equal(fixture('preflight'), 'support_desk_app');
    const migrations = readdirSync('database/migrations').filter(p => p.startsWith('0001_'));
    assert.equal(migrations.length, 11);
    run('php', ['artisan', 'migrate', '--force', ...migrations.map(p => '--path=database/migrations/' + p)], ownerEnv);
    sql('support_desk', ['-f', '/provision/03-runtime.sql']);
    run('php', ['artisan', 'migrate', '--force'], ownerEnv);
    sql('support_desk', ['-f', '/provision/04-verify.sql']);
    const { source, target } = JSON.parse(fixture('fixtures', ownerEnv));
    const reverb = dashboard ? null : service(['artisan', 'reverb:start'], env);
    const ini = readFileSync('../docker/php/attachments.ini', 'utf8').split(/\r?\n/).map(line => line.trim())
        .filter(line => line && !line.startsWith(';')).flatMap(line => ['-d', line.replace(/\s*=\s*/, '=')]);
    service([...ini, '-S', '127.0.0.1:' + webPort,
        resolve('vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php')], env, resolve('public'));
    await until(async () => fetch(base + '/up').then(r => r.ok).catch(() => false), 'HTTP server');
    if (browser) {
        fixture('dashboard-admin', ownerEnv);
        const childCategory = fixture('frontend-fixtures', ownerEnv);
        await until(async () => fetch('http://127.0.0.1:' + wsPort + '/up').then(r => r.ok).catch(() => false), 'Reverb');
        const frontend = resolve('../frontend');
        const viteCli = 'node_modules/vite/bin/vite.js';
        const outDir = join(storage.path, 'spa');
        const frontendEnv = { ...process.env, VITE_API_URL: base, VITE_REVERB_APP_KEY: env.REVERB_APP_KEY,
            VITE_REVERB_HOST: '127.0.0.1', VITE_REVERB_PORT: String(wsPort), VITE_REVERB_SCHEME: 'http',
            DESK_E2E_ORIGIN: spaOrigin, DESK_E2E_PASSWORD: password,
            DESK_E2E_SOURCE: JSON.stringify(source), DESK_E2E_TARGET: JSON.stringify(target),
            DESK_E2E_CHILD_CATEGORY: childCategory, DESK_E2E_DRILL: name };
        run(process.execPath, [viteCli, 'build', '--outDir', outDir], frontendEnv, undefined, frontend);
        const vite = service([viteCli, 'preview', '--outDir', outDir, '--port', String(spaPort), '--host', '127.0.0.1', '--strictPort'],
            frontendEnv, frontend, process.execPath, 'inherit');
        service(['artisan', 'queue:work', 'ticket-delivery', '--sleep=1'], env);
        await until(async () => {
            if (vite.exitCode !== null) throw new Error('The isolated Vite process exited with status ' + vite.exitCode);
            return fetch(spaOrigin).then(r => r.ok).catch(() => false);
        }, 'isolated Vue SPA');
        const result = await new Promise((resolveResult, reject) => {
            const child = spawn(process.execPath, ['node_modules/@playwright/test/cli.js', 'test'], {
                cwd: frontend, env: frontendEnv, stdio: 'inherit', windowsHide: true,
            });
            child.once('error', reject);
            child.once('exit', resolveResult);
        });
        assert.equal(result, 0, 'Playwright failed');
        const delivery = JSON.parse(fixture('counters'));
        assert.deepEqual(delivery.failed, []);
        return;
    }
    if (dashboard || administration) {
        fixture('dashboard-admin', ownerEnv);
        if (administration) {
            const wsUrl = 'ws://127.0.0.1:' + wsPort + '/app/' + env.REVERB_APP_KEY + '?protocol=7';
            await verifyAdministration(() => client(base), password, http => subscribe(http, wsUrl),
                () => run('php', ['artisan', 'queue:work', 'ticket-delivery', '--stop-when-empty', '--sleep=0'], env), until);
            return;
        }
        await verifyDashboard(() => client(base), source, target, password);
        return;
    }
    const queue = (overrides = {}) => run('php', ['artisan', 'queue:work', 'ticket-delivery', '--stop-when-empty', '--sleep=0'], { ...env, ...overrides });
    const counts = () => JSON.parse(fixture('counters'));
    const mailCount = async () => (await (await fetch(ui + '/api/v1/messages')).json()).total;
    const people = {};
    for (const who of ['requester', 'lead', 'next', 'reader']) {
        const http = client(base);
        await http('/sanctum/csrf-cookie', 'GET', undefined, 204);
        await http('/api/auth/login', 'POST', { email: who + '@drill.invalid', password });
        const socket = await subscribe(http, 'ws://127.0.0.1:' + wsPort + '/app/' + env.REVERB_APP_KEY + '?protocol=7');
        people[who] = { http, socket };
    }
    const { requester, lead, next, reader } = people;
    await lead.http('/api/broadcasting/auth', 'POST', { socket_id: lead.socket.socket_id,
        channel_name: lead.socket.channel_name }, 419, { 'X-XSRF-TOKEN': '' });
    const wsUrl = 'ws://127.0.0.1:' + wsPort + '/app/' + env.REVERB_APP_KEY + '?protocol=7';
    const actorTab = await subscribe(requester.http, wsUrl);
    const readerTab = await subscribe(reader.http, wsUrl);
    assert.equal(actorTab.channel_name, requester.socket.channel_name);
    assert.equal(readerTab.channel_name, reader.socket.channel_name);
    const secondLogin = client(base);
    await secondLogin('/sanctum/csrf-cookie', 'GET', undefined, 204);
    await secondLogin('/api/auth/login', 'POST', { email: 'reader@drill.invalid', password });
    const otherSession = await subscribe(secondLogin, wsUrl);
    assert.notEqual(otherSession.channel_name, reader.socket.channel_name);
    await secondLogin('/api/broadcasting/auth', 'POST', { socket_id: otherSession.socket_id, channel_name: reader.socket.channel_name }, 403);
    await reader.http('/api/broadcasting/auth', 'POST', { socket_id: reader.socket.socket_id, channel_name: lead.socket.channel_name }, 403);
    fixture('atomic');
    await delay(200);
    assert.equal(await mailCount(), 0);
    for (const { socket } of Object.values(people)) assert.equal(socket.events().length, 0);
    console.log('APP writer rollback removed SMTP and broadcast jobs. Independent worker, sink and sockets verified.');
    const created = await requester.http('/api/tickets', 'POST', { subject: 'Drill subject', description: 'Unpublished details',
        destination_department_id: source[0], category_id: source[1], visibility: 'ORGANIZATION' }, 201);
    const ticket = '/api/tickets/' + created.data.public_id;
    assert.equal(await mailCount(), 0);
    assert.equal(lead.socket.events().length, 0);
    // Exhaust both transports on the isolated queue, then recover the very same jobs.
    const closedPort = String(await freePort());
    for (let attempt = 1; attempt <= 4; attempt++) {
        queue({ TICKET_MAILPIT_PORT: closedPort, REVERB_PORT: closedPort });
        fixture('advance-retries');
    }
    const failed = counts();
    assert.equal(failed.tickets, 1);
    assert.equal(failed.notices, 1);
    assert.equal(failed.failed.length, 5);
    assert.equal(failed.jobs, 0);
    assert.equal(fixture('failure-diagnostics'), 'redacted');
    assert.equal(await mailCount(), 0);
    run('php', ['artisan', 'queue:retry', ...failed.failed], env);
    queue();
    await until(() => reader.socket.events().length === 1, 'public invalidation');
    await until(() => [actorTab, requester.socket, readerTab, otherSession].every(s => s.events().length === 1), 'actor tabs and independent sessions');
    assert.equal((await requester.http('/api/notifications/unread-count')).data.unread_count, 0);
    assert.equal(await mailCount(), 1);
    const mailList = await (await fetch(ui + '/api/v1/messages')).json();
    assert.equal(mailList.messages[0].To[0].Address, 'lead@drill.invalid');
    const mail = await (await fetch(ui + '/api/v1/message/' + mailList.messages[0].ID)).json();
    assert.ok(mail.HTML.includes('/tickets/' + created.data.public_id));
    assert.ok(!mail.HTML.includes('Unpublished details'));
    assert.deepEqual(JSON.parse(reader.socket.events()[0].data), { scope: 'workspace' });
    console.log('Real SMTP, Reverb, four Sanctum sessions, retry exhaustion and recovery verified.');
    await lead.http(ticket + '/messages', 'POST', { type: 'INTERNAL', body: 'Support only' }, 201);
    queue();
    await until(() => lead.socket.events().length === 2, 'support-only refresh');
    assert.equal(reader.socket.events().length, 1);
    assert.equal(requester.socket.events().length, 1);
    assert.equal(await mailCount(), 1);
    // Both an internal broadcast and a public mail job are pending when the old team loses duty.
    await lead.http(ticket + '/messages', 'POST', { type: 'INTERNAL', body: 'Queued before transfer' }, 201);
    await requester.http(ticket + '/messages', 'POST', { body: 'Pending before transfer' }, 201);
    await lead.http(ticket + '/transfer', 'POST', { destination_department_id: target[0], category_id: target[1] }, 204);
    queue();
    await until(() => next.socket.events().length === 3 && lead.socket.events().length === 4, 'public change and revocation');
    assert.equal(await mailCount(), 3); // create + requester and new team transfer
    assert.equal((await lead.http('/api/notifications/unread-count')).data.unread_count, 0);
    const before = lead.socket.events().length;
    const note = await next.http(ticket + '/messages', 'POST', { type: 'INTERNAL', body: 'New team only' }, 201);
    const form = new FormData();
    form.set('message_id', String(note.data.id));
    form.set('file', new Blob(['Internal evidence for this disposable test only.']), 'evidence.txt');
    const uploaded = await next.http(ticket + '/attachments', 'POST', form, 201);
    queue();
    await until(() => next.socket.events().length === 5, 'new team note and attachment refresh');
    await delay(200);
    assert.equal(lead.socket.events().length, before);
    assert.equal((await lead.http(ticket + '/messages')).meta.total, 1);
    assert.equal((await lead.http(ticket + '/attachments')).meta.total, 0);
    assert.match(uploaded.data.id, /^[a-f0-9-]{36}$/);
    assert.equal(uploaded.data.visibility, 'SUPPORT');
    await lead.http(ticket + '/attachments/' + uploaded.data.id + '/download', 'GET', undefined, 404);
    const readerCount = reader.socket.events().length;
    await next.http(ticket + '/messages', 'POST', { body: 'Visible reply' }, 201);
    await reader.http('/api/auth/logout', 'POST', undefined, 204);
    queue();
    await until(() => next.socket.events().length === 6, 'public refresh after logout');
    await delay(200);
    assert.equal(reader.socket.events().length, readerCount);
    assert.equal(readerTab.events().length, readerCount);
    assert.equal(otherSession.events().length, readerCount + 1);
    const beforeDeactivation = await mailCount();
    const requesterCount = requester.socket.events().length;
    await requester.http(ticket + '/messages', 'POST', { body: 'Waiting for support' }, 201);
    fixture('expire-reader');
    fixture('deactivate-next', ownerEnv);
    queue();
    await until(() => requester.socket.events().length > requesterCount, 'active session refresh');
    await delay(200);
    assert.equal(next.socket.events().length, 6);
    assert.equal(otherSession.events().length, readerCount + 1);
    assert.equal(await mailCount(), beforeDeactivation);
    await next.http('/api/realtime/channel', 'GET', undefined, 403);
    assert.equal(counts().jobs, 0);
    assert.equal(counts().failed.length, 0);
    assert.equal(reverb.exitCode, null);
    const requesterTabCount = actorTab.events().length;
    await requester.http('/api/notifications/read-all', 'PATCH', {}, 204);
    queue();
    await until(() => actorTab.events().length === requesterTabCount + 1, 'inbox refresh on another tab');
    assert.deepEqual(JSON.parse(actorTab.events().at(-1).data), { scope: 'inbox' });
    console.log('Shared-session tabs, actor refresh, separate logins, scoped logout, expiry and inbox signals verified.');
    console.log('Transfer, internal silence, logout and deactivation on open sockets, and empty queues verified.');
}

try {
    await runDrill();
} finally {
    for (const socket of sockets) socket.close();
    for (const child of children.reverse()) child.kill();
    for (const id of containers.reverse()) docker('stop', '--time', '2', id);
    storage.remove();
}
