import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';

export async function verifyAdministration(client, password, subscribe, drain, until) {
    async function login(email, secret) {
        const http = client();
        await http('/sanctum/csrf-cookie', 'GET', undefined, 204);
        await http('/api/auth/login', 'POST', { email, password: secret });
        return http;
    }
    const admin = await login('admin@drill.invalid', password);
    const lead = await login('lead@drill.invalid', password);
    await lead('/api/admin/users', 'GET', undefined, 403);
    const base = '/api/admin/';
    const department = (await admin(base + 'departments', 'POST', { name: 'Temporary support', code: 'TEMP' }, 201)).data;
    const d = department.id;
    await admin(base + 'departments/' + d, 'PATCH', { accepts_tickets: false });
    const category = (await admin(base + 'categories', 'POST', { department_id: d, name: 'General', code: 'GEN' }, 201)).data;
    await admin(base + 'categories/' + category.id, 'PATCH', { default_priority: 'HIGH' });
    await admin(base + 'categories/' + category.id, 'PATCH', { parent_id: category.id }, 422);
    const secret = randomBytes(24).toString('hex');
    const email = 'operator@drill.invalid';
    const user = (await admin(base + 'users', 'POST', { name: 'Operator', role: 'USER', department_id: d, email, password: secret }, 201)).data;
    assert.equal('password' in user, false);
    const operator = await login(email, secret);
    const socket = await subscribe(operator);
    const unrelated = await subscribe(lead);
    const membership = { department_id: d, user_id: user.id, role: 'AGENT' };
    const member = (await admin(base + 'memberships', 'POST', membership, 201)).data;
    await admin(base + 'memberships', 'POST', membership, 422);
    await admin(base + 'memberships/' + member.id, 'PATCH', { role: 'LEAD' });
    drain();
    await until(() => socket.events().length >= 2, 'private administrative refresh');
    assert.deepEqual(JSON.parse(socket.events().at(-1).data), { scope: 'workspace', recheck_access: true });
    assert.equal(unrelated.events().length, 0);
    assert.equal((await admin(base + 'memberships?user_id=' + user.id)).data.length, 1);
    await admin(base + 'users/' + user.id, 'PATCH', { department_id: null });
    await admin(base + 'users/' + user.id + '/password', 'POST', { password: randomBytes(24).toString('hex') });
    const before = socket.events().length;
    drain();
    assert.equal(socket.events().length, before);
    assert.equal(unrelated.events().length, 0);
    await operator('/api/auth/me', 'GET', undefined, 401);
    await admin(base + 'users/' + user.id, 'DELETE', undefined, 405);
    console.log('Restricted APP HTTP verified administrative catalog writes, validation, password reset and session revocation.');
}
