// Small helpers shared by the document request form and the "My requests" checklist.

export const MAX_BYTES = 5 * 1024 * 1024; // keep in sync with the 5 MB server rule (DocumentController::FILE_RULES)

/** Returns an error message for a bad file, or null when it is fine (or when there is no file). */
export function checkFile(file) {
    if (!file) return null;
    if (file.size > MAX_BYTES) return 'File is larger than 5 MB.';
    if (!/\.(jpe?g|png|pdf)$/i.test(file.name)) return 'Use a JPG, PNG or PDF file.';
    return null;
}

export const isIssued = (r) => r.kind === 'issued_document';
export const isCamera = (r) => r.kind === 'camera';

// Plain-language hints. Order matters: most specific keywords first.
const hints = [
    { match: 'permit', text: 'Official permit from City Hall to operate your business.' },
    { match: 'business', text: 'Barangay endorsement for starting or renewing a small business.' },
    { match: 'tax', text: 'Your cedula: an ID-style certificate used for permits and legal documents.' },
    { match: 'indigency', text: 'Certifies that your household has a low income. Used for assistance and scholarships.' },
    { match: 'residency', text: 'Confirms that you live in the barangay. Used for school, bank and ID applications.' },
    { match: 'clearance', text: 'Proof that you have no pending issues in the barangay. Often needed for jobs or permits.' },
];
export const hintFor = (t) => hints.find((h) => String(t).toLowerCase().includes(h.match))?.text ?? 'Official document.';

// What residents bring when CLAIMING an approved document (uploads in the form are what staff verify first).
const defaultBring = ['One valid government-issued ID', 'Your tracking number or the QR code shown after approval'];
const bring = [
    { match: 'permit', items: ['One valid ID', 'Your tracking number or QR code', 'Payment for the assessed fee (shown on your approved request)'] },
    { match: 'business', items: ['One valid ID', 'DTI or business name registration, if available', 'Payment for the fee, if any'] },
    { match: 'tax', items: ['One valid ID', 'Payment for the assessed fee (shown on your approved request)'] },
    { match: 'indigency', items: ['One valid ID', 'Proof of household income or a short interview with staff'] },
    { match: 'residency', items: ['One valid ID', 'Proof of address (utility bill or lease), if your ID has no address'] },
    { match: 'clearance', items: ['One valid ID with your address', 'Community tax certificate (cedula), if required', 'Payment for the fee, if any'] },
];
export const bringFor = (t) => bring.find((b) => String(t).toLowerCase().includes(b.match))?.items ?? defaultBring;