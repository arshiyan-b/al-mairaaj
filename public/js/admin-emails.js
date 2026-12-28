// "Email students" and "Email teachers": pick people, then send a few at a time.
(function () {
    const $ = (id) => document.getElementById(id);
    const form = $('emailForm');
    const rows = Array.from(document.querySelectorAll('#people .mail-person')).map((el) => ({
        el, box: el.querySelector('input'), result: el.querySelector('[data-result]'),
    }));
    const byId = new Map(rows.map((row) => [Number(row.box.value), row]));
    const perRequest = Number(form.dataset.perRequest);
    const people = (n) => `${n} ${n === 1 ? form.dataset.one : form.dataset.many}`;
    let sending = false;
    let stopped = false;

    const picked = () => rows.filter((row) => row.box.checked);
    const shown = () => rows.filter((row) => !row.el.hidden && !row.box.disabled);

    function count() {
        const total = picked().length;
        const visible = shown();
        const ticked = visible.filter((row) => row.box.checked).length;
        $('pickedCount').textContent = `${total} selected`;
        $('shownCount').textContent = visible.length;
        $('pickAll').checked = visible.length > 0 && ticked === visible.length;
        $('pickAll').indeterminate = ticked > 0 && ticked < visible.length;
        $('pickAll').disabled = visible.length === 0;
        if (!sending) {
            $('sendButton').disabled = total === 0;
            $('sendButton').textContent = total ? `Send to ${people(total)}` : 'Send email';
        }
    }

    function filter() {
        const words = $('search').value.toLowerCase().split(/\s+/).filter(Boolean);
        const show = $('show').value;
        rows.forEach((row) => {
            const inGroup = show === 'all' || (show === 'picked' ? row.box.checked : row.el.dataset.group === show);
            row.el.hidden = !inGroup || !words.every((word) => row.el.dataset.find.includes(word));
        });
        $('nobody').hidden = rows.some((row) => !row.el.hidden);
        count();
    }

    function mark(row, text, kind) {
        row.result.textContent = text;
        row.result.className = `result badge bg-${kind}`;
    }

    function outcome(text, kind) {
        $('outcome').textContent = text;
        $('outcome').className = `alert alert-${kind}`;
        $('outcome').hidden = false;
    }

    function setSending(on) {
        sending = on;
        $('picker').disabled = $('writer').disabled = $('sendButton').disabled = on;
        $('stopButton').hidden = $('progress').hidden = !on;
        $('stopButton').disabled = false;
        $('stopButton').textContent = 'Stop';
    }

    // Returns { sent, failed }, or throws an error whose `unsure` says that
    // the emails may have gone out although no answer came back.
    async function sendTo(ids, subject, message) {
        const error = (text, unsure) => Object.assign(new Error(text), { unsure });
        let response;
        try {
            response = await fetch(form.action, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': form.elements._token.value },
                body: JSON.stringify({ subject, message, ids }),
            });
        } catch (e) {
            throw error('The connection was lost.', true);
        }
        if (response.status === 401 || response.status === 419) {
            throw error('You have been logged out. Copy your message, then log in again.', false);
        }
        if (response.status === 422) {
            throw error((await response.json()).message, false);
        }
        if (!response.ok) {
            throw error('The server had a problem.', response.status >= 500);
        }
        try {
            return await response.json();
        } catch (e) {
            throw error('The server gave an answer that could not be read.', true);
        }
    }

    async function sendAll(queue, subject, message) {
        let sent = 0;
        let failed = 0;
        let unsure = 0;
        let failedInARow = 0;
        let problem = '';
        const bar = $('progress').querySelector('.progress-bar');

        for (let i = 0; i < queue.length && !stopped && !problem; i += perRequest) {
            const group = queue.slice(i, i + perRequest);
            $('sendButton').textContent = `Sending ${i} of ${queue.length}`;
            bar.style.width = `${(i / queue.length) * 100}%`;
            try {
                const result = await sendTo(group, subject, message);
                result.sent.forEach((id) => {
                    mark(byId.get(id), 'Sent', 'success');
                    byId.get(id).box.checked = false;
                });
                result.failed.forEach((id) => mark(byId.get(id), 'Not sent', 'danger'));
                sent += result.sent.length;
                failed += result.failed.length;
                failedInARow = result.sent.length ? 0 : failedInARow + 1;
                if (failedInARow === 2 && i + perRequest < queue.length) {
                    problem = 'Several emails in a row failed, so sending was stopped. The mail server may be down or its sending limit reached.';
                }
            } catch (e) {
                problem = e.message;
                if (e.unsure) {
                    unsure = group.length;
                    group.forEach((id) => {
                        mark(byId.get(id), 'Maybe sent', 'warning');
                        byId.get(id).box.checked = false;
                    });
                }
            }
            count();
        }

        const left = queue.length - sent - failed - unsure;
        const parts = [problem, `Sent to ${people(sent)}.`];
        if (failed) parts.push(`${failed} could not be sent.`);
        if (unsure) parts.push(`${unsure} may or may not have been sent; they are marked "Maybe sent" and no longer ticked.`);
        if (left) parts.push(`${left} not tried yet.`);
        if (failed || left) parts.push('Those not sent are still ticked, so you can send again.');
        outcome(parts.filter(Boolean).join(' '), problem ? 'danger' : failed || left ? 'warning' : 'success');
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();
        const queue = picked().map((row) => Number(row.box.value));
        const subject = $('subject').value.trim();
        const message = $('message').value.trim();
        if (sending || !queue.length) return;
        if (!subject || !message) {
            outcome('Write a subject and a message first.', 'danger');
            return;
        }
        if (!confirm(`Send "${subject}" to ${people(queue.length)}?`)) return;

        stopped = false;
        $('outcome').hidden = true;
        rows.forEach((row) => { row.result.textContent = ''; row.result.className = 'result'; });
        setSending(true);
        try {
            await sendAll(queue, subject, message);
        } finally {
            setSending(false);
            filter();
        }
    });

    $('stopButton').addEventListener('click', function () {
        stopped = true;
        this.disabled = true;
        this.textContent = 'Stopping';
    });
    $('pickAll').addEventListener('change', function () {
        shown().forEach((row) => { row.box.checked = this.checked; });
        count();
    });
    $('people').addEventListener('change', count);
    $('search').addEventListener('input', filter);
    // Enter in the search box must not send the email.
    $('search').addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    $('show').addEventListener('change', filter);
    window.addEventListener('beforeunload', (e) => { if (sending) e.preventDefault(); });

    filter();
})();
