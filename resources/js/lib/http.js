/**
 * Token CSRF untuk permintaan fetch di luar Inertia.
 *
 * Cookie XSRF-TOKEN di aplikasi ini terenkripsi, jadi tidak bisa dibaca dari
 * JavaScript. Token diambil dari tag <meta> yang diperbarui setiap respons
 * Inertia, atau dari props halaman (lihat `csrfToken`).
 */
export function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

/** Simpan token terbaru supaya permintaan berikutnya tidak ditolak. */
export function setCsrfToken(token) {
    if (!token) return;

    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', token);
}

async function fetchFreshToken() {
    try {
        const response = await fetch('/csrf-token', {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) return '';

        const body = await response.json();
        const token = body.token ?? '';

        setCsrfToken(token);

        return token;
    } catch {
        return '';
    }
}

/**
 * POST JSON dengan token CSRF yang benar.
 *
 * Bila sesi ternyata sudah berganti (respons 419), satu token baru diambil
 * lalu permintaan diulang. Pengguna tidak perlu memuat ulang halaman.
 */
export async function postJson(url, payload, token = csrfToken()) {
    const send = (value) => fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': value,
        },
        body: JSON.stringify(payload),
    });

    let response = await send(token);

    if (response.status === 419) {
        const fresh = await fetchFreshToken();
        response = await send(fresh || csrfToken());
    }

    const body = await response.json().catch(() => ({}));

    if (!response.ok) {
        const firstError = body.errors ? Object.values(body.errors).flat().find(Boolean) : null;

        throw new Error(
            firstError
            ?? (response.status === 419
                ? 'Sesi Anda sudah berakhir. Muat ulang halaman ini, lalu coba lagi.'
                : body.message ?? 'Server tidak dapat memproses permintaan. Coba lagi.')
        );
    }

    return body;
}
