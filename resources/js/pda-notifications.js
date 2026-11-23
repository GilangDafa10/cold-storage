// Notifications describe work; reading them never changes claims, stock or the offline queue.
export function overduePutawayTasks(snapshot, events, now) {
    const minutes = Number(snapshot?.transit_warning_minutes);
    if (snapshot?.forklift_zone === 'dock' || !Number.isFinite(now) || !(minutes > 0)) return [];
    const queued = new Set(events.filter(item => item.event.kind === 'putaway').map(item => item.cage_id));
    return (snapshot?.putaway_tasks || []).filter(task => !queued.has(task.id)
        && Date.parse(task.transit_started_at) < now - minutes * 60000);
}

export function createPdaNotifications(storage = () => globalThis.localStorage) {
    let owner = null, read = new Set(), locks = [];
    const persist = () => {
        if (owner == null) return;
        try { storage()?.setItem('kent-pda-notifications-v1-' + owner, JSON.stringify({read:[...read], locks})); } catch {}
    };
    return {
        owner(value) {
            if (value === owner) return;
            owner = value; read = new Set(); locks = [];
            if (owner == null) return;
            try {
                const saved = JSON.parse(storage()?.getItem('kent-pda-notifications-v1-' + owner) || '{}');
                read = new Set(Array.isArray(saved.read) ? saved.read.filter(key => typeof key === 'string') : []);
                locks = Array.isArray(saved.locks) ? saved.locks.filter(item => typeof item.key === 'string' && ['tasks','putaway'].includes(item.pane)) : [];
            } catch {}
        },
        read(keys) { for (const key of keys) read.add(key); persist(); },
        lockChanged(kind, task) {
            if (owner == null) return;
            const key = 'lock:' + kind + ':' + task.id;
            if (locks.some(item => item.key === key)) return;
            locks.push({key, type:'action', title:'Kunci tugas ' + task.code + ' berubah',
                detail:'Perbarui data sebelum melanjutkan. Konfirmasi ini tidak melepas tugas atau menghapus antrean.',
                pane:kind === 'putaway' ? 'putaway' : 'tasks', confirm:true});
            persist();
        },
        acknowledge(key) { locks = locks.filter(item => item.key !== key); persist(); },
        messages(snapshot, events, now) {
            if (owner == null || snapshot?.user_id !== owner) return [];
            const messages = [], queuedPicks = new Set(events.map(item => item.pick_id)), queuedCages = new Set(events.filter(item => item.event.kind === 'putaway').map(item => item.cage_id));
            const tasks = (snapshot.tasks || []).filter(task => !queuedPicks.has(task.id));
            const putaway = snapshot.forklift_zone === 'dock' ? [] : (snapshot.putaway_tasks || []).filter(task => !queuedCages.has(task.id));
            const available = task => !task.block_reason && (task.own || !task.claimed);
            const waiting = task => (task.dependencies || []).some(id => !queuedCages.has(id));
            const groups = [
                ['pick', 'pengambilan', 'tasks', tasks.filter(task => task.finalization !== 'dock_exit' && available(task))],
                ['load', 'pemuatan', 'tasks', tasks.filter(task => task.finalization === 'dock_exit' && available(task))],
                ['putaway', 'peletakan', 'putaway', putaway.filter(task => !task.returning && available(task) && !waiting(task))],
                ['return', 'pengembalian sisa', 'putaway', putaway.filter(task => task.returning && available(task) && !waiting(task))],
            ];
            const activeKeys = new Set();
            for (const [kind, label, pane, rows] of groups) {
                const entries = rows.map(task => ({task, key:kind + ':' + task.id + ':' + (task.transit_started_at || '')}));
                for (const entry of entries) activeKeys.add(entry.key);
                const unread = entries.filter(entry => !read.has(entry.key));
                if (unread.length) messages.push({key:kind, type:'info', readKeys:unread.map(entry => entry.key),
                    title:unread.length + ' tugas ' + label + ' tersedia', detail:unread.map(entry => entry.task.code).join(', '), pane});
            }
            // Keep read state only for current work, so returning work can notify again.
            const retained = new Set([...read].filter(key => activeKeys.has(key)));
            if (retained.size !== read.size) { read = retained; persist(); }
            const overdue = overduePutawayTasks(snapshot, events, now);
            if (overdue.length) messages.push({key:'transit', type:'action', title:overdue.length + ' cage terlalu lama di transit',
                detail:'Lebih dari ' + snapshot.transit_warning_minutes + ' menit: ' + overdue.map(task => task.code).join(', ') + '. Dahulukan antrean terlama.', pane:'putaway'});
            const blocked = tasks.filter(task => task.block_reason);
            if (blocked.length) messages.push({key:'blocked', type:'action', title:blocked.length + ' tugas terkendala',
                detail:blocked.map(task => task.code + ': ' + task.block_reason).join(' · '), summary:blockedSummary(blocked), pane:'tasks'});
            const waitingPlacements = putaway.filter(task => task.block_reason || waiting(task));
            if (waitingPlacements.length) messages.push({key:'putaway-blocked', type:'action', title:waitingPlacements.length + ' peletakan terkendala',
                detail:waitingPlacements.map(task => task.code + ': ' + (task.block_reason || 'Dahulukan peletakan petak belakang.')).join(' · '), pane:'putaway'});
            if (events.length) messages.push({key:'queue', type:'action', title:events.length + ' hasil belum dikonfirmasi server',
                detail:events.some(item => item.error) ? 'Sinkronisasi gagal. Periksa pesan pada Antrean; hasil tetap tersimpan.' : 'Hasil tetap tersimpan di perangkat sampai diterima server.', pane:'queue'});
            return [...locks, ...messages.filter(item => item.type === 'action'), ...messages.filter(item => item.type === 'info')];
        },
    };
}

export function pdaConnectionStatus(activity, failed = 0) {
    if (activity.sessionExpired) return {status:'attention', message:'Sesi login berakhir. Login kembali dengan akun yang sama; antrean tetap tersimpan.'};
    if (activity.deviceConflict) return {status:'attention', message:'Akun terikat pada PDA lain. Periksa Pengaturan operator; antrean tetap tersimpan.'};
    if (!activity.online) return {status:'offline', message:'Offline · gunakan tugas yang sudah disiapkan. Hasil tetap tersimpan di perangkat.'};
    if (activity.syncing) return {status:'sending', message:activity.sendingId ? 'Mengirim antrean…' : 'Memperbarui data…'};
    if (failed) return {status:'attention', message:'Kiriman perlu perhatian. Periksa Antrean sinkronisasi.'};
    return activity.connected ? {status:'online', message:'Terhubung ke server'} : {status:'checking', message:'Belum tersambung ke server. Periksa koneksi; antrean tetap tersimpan.'};
}

// Presentation only: keep task identity, read state and operational warnings intact.
function blockedSummary(tasks) {
    const admin = tasks.filter(task => /menunggu penanganan Admin/i.test(task.block_reason)).length;
    const access = tasks.filter(task => !/menunggu penanganan Admin/i.test(task.block_reason) && /terhalang|tertimbun/i.test(task.block_reason)).length;
    const other = tasks.length - admin - access;
    return [access && `${access} terhalang`, admin && `${admin} menunggu Admin`, other && `${other} kendala lain`].filter(Boolean).join(' · ');
}

export function notificationPresentation(message) {
    const labels = {pick:'Lihat pengambilan', load:'Lihat pemuatan', putaway:'Lihat peletakan', return:'Lihat pengembalian',
        transit:'Lihat peletakan', blocked:'Lihat kendala', 'putaway-blocked':'Lihat kendala', queue:'Lihat antrean'};
    const summary = message.key === 'transit' ? message.detail.split(':')[0].replace('Lebih dari ', 'Di transit lebih dari ')+'.'
        : message.key === 'blocked' ? message.summary || 'Periksa kendala pada daftar tugas.'
        : message.key === 'putaway-blocked' ? 'Periksa akses dan urutan peletakan.'
        : message.type === 'info' ? 'Tersedia untuk dikerjakan.' : message.detail;
    return {title:message.key === 'transit' ? message.title.replace('terlalu lama di transit', 'menunggu lama') : message.title.replace(/ tersedia$/, ''),
        summary, action:labels[message.key] || (message.pane === 'putaway' ? 'Lihat peletakan' : 'Lihat pengambilan'),
        icon:message.key === 'transit' ? 'clock' : message.type === 'action' ? 'alert' : 'box'};
}
