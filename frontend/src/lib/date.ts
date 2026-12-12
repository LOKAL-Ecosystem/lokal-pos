const format = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export const dateTime = (iso: string) => format.format(new Date(iso));

const day = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' });

/** "2026-12-14" as a date, without a timezone shift. */
export const dayLabel = (isoDay: string) =>
    day.format(new Date(`${isoDay}T12:00:00`));

/** Today as "2026-12-14" in the device's calendar. */
export function today(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const date = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${date}`;
}
