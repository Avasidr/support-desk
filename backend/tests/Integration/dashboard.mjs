import assert from 'node:assert/strict';

export async function verifyDashboard(client, source, target, password) {
    const people = {};
    for (const who of ['requester', 'lead', 'next', 'reader', 'admin']) {
        const http = client();
        await http('/sanctum/csrf-cookie', 'GET', undefined, 204);
        await http('/api/auth/login', 'POST', { email: who + '@drill.invalid', password });
        people[who] = http;
    }
    const { requester, lead, next, reader, admin } = people;
    const created = await requester('/api/tickets', 'POST', { subject: 'Analytics fixture', description: 'Disposable',
        destination_department_id: source[0], category_id: source[1], visibility: 'PRIVATE' }, 201);
    const ticket = '/api/tickets/' + created.data.public_id;
    await lead(ticket + '/messages', 'POST', { body: 'Public response' }, 201);
    await lead(ticket + '/close', 'POST', { resolution: 'First closure' }, 204);
    await requester(ticket + '/reopen', 'POST', { reason: 'Second cycle' }, 204);
    await lead(ticket + '/transfer', 'POST', { destination_department_id: target[0], category_id: target[1] }, 204);
    await next(ticket + '/close', 'POST', { resolution: 'Second closure' }, 204);

    for (const [view, field] of [['summary', 'total'], ['history', 'created']]) {
        const path = scope => '/api/dashboard/' + scope + '/' + view;
        assert.equal((await requester(path('personal'))).data[field], 1);
        assert.equal((await reader(path('personal'))).data[field], 0);
        await reader(path('department'), 'GET', undefined, 403);
        await lead(path('global'), 'GET', undefined, 403);
        assert.equal((await lead(path('department'))).data[field], 0);
        assert.equal((await next(path('department'))).data[field], 1);
        assert.equal((await admin(path('global') + '?department_id=' + source[0])).data[field], 0);
        assert.equal((await admin(path('global') + '?department_id=' + target[0])).data[field], 1);
    }
    const history = (await admin('/api/dashboard/global/history')).data;
    assert.deepEqual([history.closed, history.reopened_tickets, history.resolution_samples], [2, 1, 2]);
    const summary = (await admin('/api/dashboard/global/summary')).data;
    assert.deepEqual([summary.closed, summary.first_response_samples, summary.workload.length], [1, 1, 0]);
    console.log('Restricted APP HTTP verified: personal, department and global summary/history, transfer, two closures and one reopening.');
}
