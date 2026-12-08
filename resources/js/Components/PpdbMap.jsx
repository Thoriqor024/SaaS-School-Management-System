import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { useEffect, useRef } from 'react';

const COLORS = {
    visited: '#059669',
    out_of_range: '#d97706',
    pending: '#dc2626',
};

const LABELS = {
    visited: 'Visited (verified)',
    out_of_range: 'Check-in outside radius',
    pending: 'Not visited yet',
};

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;',
    }[character]));
}

export default function PpdbMap({ points = [], height = 360 }) {
    const container = useRef(null);
    const mapRef = useRef(null);
    const layerRef = useRef(null);

    const located = points.filter((point) => point.latitude !== null && point.latitude !== undefined
        && point.longitude !== null && point.longitude !== undefined);

    useEffect(() => {
        if (!container.current || mapRef.current) return undefined;

        const map = L.map(container.current, { scrollWheelZoom: false }).setView([-2.5, 118], 5);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; OpenStreetMap contributors',
            maxZoom: 19,
        }).addTo(map);

        mapRef.current = map;
        layerRef.current = L.layerGroup().addTo(map);

        return () => {
            map.remove();
            mapRef.current = null;
            layerRef.current = null;
        };
    }, []);

    useEffect(() => {
        const map = mapRef.current;
        const layer = layerRef.current;

        if (!map || !layer) return;

        layer.clearLayers();

        located.forEach((point) => {
            L.circleMarker([point.latitude, point.longitude], {
                radius: 8,
                color: '#ffffff',
                weight: 2,
                fillColor: COLORS[point.state] ?? COLORS.pending,
                fillOpacity: 1,
            })
                .bindPopup(
                    `<strong>${escapeHtml(point.name)}</strong><br>`
                    + `${escapeHtml(point.district ?? '')}<br>`
                    + `${escapeHtml(LABELS[point.state] ?? point.state)}<br>`
                    + `${escapeHtml(point.applicants ?? 0)} applicants`
                )
                .addTo(layer);
        });

        if (located.length > 0) {
            map.fitBounds(
                L.latLngBounds(located.map((point) => [point.latitude, point.longitude])).pad(0.2),
                { maxZoom: 13 }
            );
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [JSON.stringify(located.map((point) => [point.id, point.state, point.applicants]))]);

    return (
        <div>
            <div ref={container} style={{ height }} className="z-0 w-full rounded-xl" />
            <div className="mt-2 flex flex-wrap gap-3 text-[11px] text-slate-600">
                {Object.entries(LABELS).map(([state, label]) => (
                    <span key={state} className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded-full" style={{ backgroundColor: COLORS[state] }} />
                        {label}
                    </span>
                ))}
                {located.length === 0 && (
                    <span className="text-slate-500">No target school has coordinates yet.</span>
                )}
            </div>
        </div>
    );
}
