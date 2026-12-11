export type Paginated<T> = {
    data: T[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
    };
};

export function queryString(params: Record<string, string | number | null>) {
    const search = new URLSearchParams();

    for (const [key, value] of Object.entries(params)) {
        if (value !== null && value !== '') {
            search.set(key, String(value));
        }
    }

    const text = search.toString();

    return text ? `?${text}` : '';
}
