const format = new Intl.DateTimeFormat('id-ID', {
    dateStyle: 'medium',
    timeStyle: 'short',
});

export const dateTime = (iso: string) => format.format(new Date(iso));
