// QR helpers for the counter: pull the tracking number out of whatever a QR code holds, and decode QR codes
// from camera frames. Browsers with a built-in detector use it; the rest use the small jsQR library,
// which is only downloaded when it is needed.

// A resident's QR opens a verification page whose address contains the tracking number (NS-2026-R49GDUP2).
// Used to tidy typed text and to show a short number in the search box. Links themselves are sent to the
// server untouched, because it verifies their signature.
export const TRACKING = /\bNS-\d{4}-[A-Z0-9]{4,}\b/i;

/** The tracking number inside `text`, upper-cased, or null when there is none. */
export function trackingFrom(text) {
    const m = String(text ?? '').match(TRACKING);
    return m ? m[0].toUpperCase() : null;
}

export const hasNativeDetector = () =>
    typeof window !== 'undefined' && 'BarcodeDetector' in window;

/** Decode a QR code from ImageData ({ data, width, height }); resolves to its text or null. */
export async function decodeImageData(imageData, { both = false } = {}) {
    const { default: jsQR } = await import('jsqr');
    const hit = jsQR(imageData.data, imageData.width, imageData.height, {
        inversionAttempts: both ? 'attemptBoth' : 'dontInvert',
    });
    return hit?.data || null;
}