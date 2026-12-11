export function StatusBadge({ active }: { active: boolean }) {
    return (
        <span
            className={`badge badge-soft whitespace-nowrap ${active ? 'badge-success' : 'badge-neutral'}`}
        >
            {active ? 'Aktif' : 'Nonaktif'}
        </span>
    );
}
