/**
 * Key for one submit attempt. Keep the same key while a submit is retried or
 * double-clicked; rotate it after success so the next action is a new intent.
 */
export function newIdempotencyKey() {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    return `key-${Date.now()}-${Math.random().toString(16).slice(2, 10)}`;
}
