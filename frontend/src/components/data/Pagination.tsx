import { ChevronLeft, ChevronRight } from 'lucide-react';
import type { Paginated } from '@/lib/query';

export function Pagination({
    meta,
    onPage,
}: {
    meta: Paginated<unknown>['meta'] | undefined;
    onPage: (page: number) => void;
}) {
    if (!meta || meta.last_page <= 1) {
        return null;
    }

    return (
        <nav
            className="mt-4 flex items-center justify-between gap-3 text-sm"
            aria-label="Halaman"
        >
            <span>
                Halaman {meta.current_page} dari {meta.last_page} ({meta.total}{' '}
                data)
            </span>
            <div className="join">
                <button
                    type="button"
                    className="btn btn-sm join-item"
                    disabled={meta.current_page <= 1}
                    onClick={() => onPage(meta.current_page - 1)}
                >
                    <ChevronLeft className="size-4" aria-hidden />
                    Sebelumnya
                </button>
                <button
                    type="button"
                    className="btn btn-sm join-item"
                    disabled={meta.current_page >= meta.last_page}
                    onClick={() => onPage(meta.current_page + 1)}
                >
                    Berikutnya
                    <ChevronRight className="size-4" aria-hidden />
                </button>
            </div>
        </nav>
    );
}
