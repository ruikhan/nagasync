// The "filing cabinet" model for the Activity page: every request is a folder, filed in a drawer by progress.

export const ACTIVE_STATUSES = ['pending', 'processing', 'needs_resubmission'];

// Drawer order is the order shown. A status that is not listed falls back to "In progress".
export const DRAWERS = [
    { key: 'active', label: 'In progress', hint: 'Staff are working on it', statuses: ACTIVE_STATUSES },
    { key: 'ready', label: 'Ready to claim', hint: 'Approved, collect it', statuses: ['approved'] },
    { key: 'issued', label: 'Issued', hint: 'Valid documents', statuses: ['released'] },
    { key: 'closed', label: 'Closed', hint: 'Rejected or revoked', statuses: ['rejected', 'revoked'] },
];

export const drawerOf = (status) => DRAWERS.find((d) => d.statuses.includes(status))?.key ?? 'active';

/** True when the resident has something to do: staff sent it back, or a paper was rejected / is no longer valid. */
export const needsAction = (doc) => ACTIVE_STATUSES.includes(doc.status)
    && (doc.status === 'needs_resubmission'
        || (doc.attachments ?? []).some((a) => a.review_status === 'rejected' || (a.linked && !a.linked.valid)));

export const requestDate = (d) => d.created_at ?? d.updated_at ?? null;

export const fmtDate = (v) => {
    if (!v) return '';
    const d = new Date(v);
    return Number.isNaN(d.getTime()) ? '' : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
};

/** { key: '2026-10', label: 'November 2026' } for grouping folders by month, newest first as given. */
export function monthOf(v) {
    const d = v ? new Date(v) : null;
    if (!d || Number.isNaN(d.getTime())) return { key: 'earlier', label: 'Earlier' };
    return {
        key: `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`,
        label: d.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' }),
    };
}