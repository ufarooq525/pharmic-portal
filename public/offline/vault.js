// Store a single encrypted snapshot per portal user. Detect stale writers across tabs.
const bytes = new TextEncoder();
const random = size => crypto.getRandomValues(new Uint8Array(size));
export const deviceKey = () => Array.from(random(32), n => n.toString(16).padStart(2, '0')).join('');

function database() {
    return new Promise((resolve, reject) => {
        const open = indexedDB.open('lotvia-offline', 1);
        open.onupgradeneeded = () => open.result.createObjectStore('work');
        open.onsuccess = () => resolve(open.result);
        open.onerror = () => reject(open.error);
    });
}

async function store(user, update) {
    const db = await database();
    try {
        return await new Promise((resolve, reject) => {
            const tx = db.transaction('work', update ? 'readwrite' : 'readonly');
            const records = tx.objectStore('work');
            const read = records.get(user);
            read.onsuccess = () => {
                if (!update) return;
                if ((read.result?.revision || 0) !== update.revision - 1) {
                    reject(new Error('Another tab saved changes. Lock and unlock again to see the latest work.'));
                    tx.abort();
                    return;
                }
                records.put(update, user);
            };
            tx.oncomplete = () => resolve(read.result);
            tx.onabort = () => reject(new Error('Storage unavailable. Free space and try saving again.'));
        });
    } finally { db.close(); }
}

export const exists = async user => Boolean(await store(user));

export async function unlock(user, phrase, creating) {
    const previous = await store(user);
    if (creating === Boolean(previous)) throw Error('This browser changed. Reload and try again.');
    const salt = previous?.salt || random(16);
    const material = await crypto.subtle.importKey('raw', bytes.encode(phrase), 'PBKDF2', false, ['deriveKey']);
    const key = await crypto.subtle.deriveKey({name:'PBKDF2', salt, iterations:600000, hash:'SHA-256'}, material,
        {name:'AES-GCM', length:256}, false, ['encrypt', 'decrypt']);
    const config = (iv, revision) => ({name:'AES-GCM', iv, additionalData:bytes.encode('lotvia/' + user + '/' + revision)});
    let revision = previous?.revision || 0;
    let data;
    if (previous) {
        try {
            const plain = await crypto.subtle.decrypt(config(previous.iv, revision), key, previous.cipher);
            data = JSON.parse(new TextDecoder().decode(plain));
        } catch { throw Error('Could not unlock the saved work. Check your offline passphrase.'); }
    }
    return {
        data,
        async save(next) {
            const iv = random(12);
            const version = revision + 1;
            const cipher = await crypto.subtle.encrypt(config(iv, version), key, bytes.encode(JSON.stringify(next)));
            await store(user, {salt, iv, cipher, revision:version});
            revision = version;
            this.data = next;
        }
    };
}
