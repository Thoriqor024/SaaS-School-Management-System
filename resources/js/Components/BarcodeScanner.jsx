import { BrowserMultiFormatReader } from '@zxing/browser';
import { BarcodeFormat, DecodeHintType } from '@zxing/library';
import { CameraOff, Loader2, ShieldAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const FORMATS = [
    BarcodeFormat.EAN_13,
    BarcodeFormat.EAN_8,
    BarcodeFormat.UPC_A,
    BarcodeFormat.UPC_E,
    BarcodeFormat.CODE_128,
    BarcodeFormat.CODE_39,
    BarcodeFormat.ITF,
    BarcodeFormat.QR_CODE,
];

export default function BarcodeScanner({ onDetected, onStop }) {
    const video = useRef(null);
    const controls = useRef(null);
    const stopped = useRef(false);
    const [status, setStatus] = useState('starting');
    const [message, setMessage] = useState('');

    useEffect(() => {
        if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
            setStatus('unsupported');
            setMessage('This browser has no camera API. Use a USB barcode scanner or type the code instead.');
            return undefined;
        }

        if (!window.isSecureContext) {
            setStatus('unsupported');
            setMessage('Camera access needs HTTPS or localhost. Open this page over a secure connection, or type the code below.');
            return undefined;
        }

        const hints = new Map();
        hints.set(DecodeHintType.POSSIBLE_FORMATS, FORMATS);
        hints.set(DecodeHintType.TRY_HARDER, true);

        const reader = new BrowserMultiFormatReader(hints);

        reader
            .decodeFromConstraints(
                {
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                    },
                    audio: false,
                },
                video.current,
                (result) => {
                    if (!result || stopped.current) return;

                    stopped.current = true;
                    controls.current?.stop();
                    onDetected?.(result.getText());
                }
            )
            .then((scannerControls) => {
                controls.current = scannerControls;

                if (!stopped.current) {
                    setStatus('active');
                }
            })
            .catch((error) => {
                if (stopped.current) return;

                const name = error?.name ?? '';

                if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
                    setStatus('blocked');
                    setMessage('Camera permission was blocked. Allow camera access in the address bar, then try again.');
                } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
                    setStatus('error');
                    setMessage('No camera was found on this device.');
                } else if (name === 'NotReadableError' || name === 'TrackStartError') {
                    setStatus('error');
                    setMessage('The camera is already in use by another application. Close it and try again.');
                } else {
                    setStatus('error');
                    setMessage(error?.message || 'The camera could not be started.');
                }
            });

        return () => {
            stopped.current = true;
            controls.current?.stop();
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return (
        <div className="p-4 sm:p-5">
            <div className="relative overflow-hidden rounded-xl bg-slate-900">
                <video ref={video} className="aspect-video w-full object-cover" muted playsInline />

                <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                    <div className="h-1/2 w-4/5 rounded-xl border-2 border-white/80 shadow-[0_0_0_9999px_rgba(15,23,42,0.45)]" />
                </div>

                {status === 'starting' && (
                    <div className="absolute inset-0 flex items-center justify-center gap-2 bg-slate-900/70 text-xs font-medium text-white">
                        <Loader2 className="h-4 w-4 animate-spin" /> Starting camera…
                    </div>
                )}
            </div>

            <div className="mt-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-slate-500">
                    Hold the book barcode inside the frame. ISBN (EAN-13 978/979), Code 128 labels, UPC and QR codes are supported.
                </p>
                <button type="button" onClick={onStop} className="btn-secondary btn-sm shrink-0">
                    <CameraOff className="h-3.5 w-3.5" /> Stop camera
                </button>
            </div>

            {(status === 'blocked' || status === 'unsupported' || status === 'error') && message && (
                <div className="mt-3 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2.5 text-xs text-amber-900">
                    <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0" />
                    <p>{message}</p>
                </div>
            )}
        </div>
    );
}
