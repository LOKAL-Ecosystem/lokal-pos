import { useState } from 'react';
import { SearchInput } from '@/components/data/SearchInput';
import { EmptyState } from '@/components/ui/States';
import type { BranchMenu } from '@/features/catalog/api';
import { Thumbnail } from '@/features/catalog/Thumbnail';
import { rupiah } from '@/lib/money';
import type { MenuProduct } from './ItemDialog';

export function ProductGrid({
    menu,
    onPick,
}: {
    menu: BranchMenu;
    onPick: (product: MenuProduct) => void;
}) {
    const [search, setSearch] = useState('');
    const [category, setCategory] = useState<number | null>(null);
    const needle = search.trim().toLowerCase();
    // Typing searches the whole menu, whichever category is chosen.
    const shown = menu.products.filter((p) =>
        needle
            ? p.name.toLowerCase().includes(needle)
            : category === null || p.category_id === category,
    );
    const categories = menu.categories.filter((c) =>
        menu.products.some((p) => p.category_id === c.id),
    );

    return (
        <div className="flex flex-col">
            <SearchInput label="Cari menu" onSearch={setSearch} />
            <div
                className="mb-3 flex gap-2 overflow-x-auto pb-1"
                role="group"
                aria-label="Kategori"
            >
                {[{ id: null, name: 'Semua' }, ...categories].map((c) => (
                    <button
                        key={c.id ?? 'all'}
                        type="button"
                        aria-pressed={category === c.id}
                        className={`btn min-h-11 shrink-0 ${category === c.id ? 'btn-primary' : ''}`}
                        onClick={() => setCategory(c.id)}
                    >
                        {c.name}
                    </button>
                ))}
            </div>

            {shown.length === 0 ? (
                <EmptyState title="Menu tidak ditemukan">
                    {menu.products.length === 0
                        ? 'Belum ada produk aktif.'
                        : 'Coba kata lain atau kategori lain.'}
                </EmptyState>
            ) : (
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                    {shown.map((product) => (
                        <li key={product.id}>
                            <ProductCard product={product} onPick={onPick} />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function ProductCard({
    product,
    onPick,
}: {
    product: MenuProduct;
    onPick: (product: MenuProduct) => void;
}) {
    const prices = product.variants
        .filter((v) => v.is_available)
        .map((v) => v.price);
    const lowest = [...prices].sort((a, b) => Number(a) - Number(b))[0];

    return (
        <button
            type="button"
            className="border-base-300 rounded-box hover:border-primary flex h-full w-full cursor-pointer flex-col gap-2 border p-2 text-left disabled:cursor-not-allowed disabled:opacity-60"
            disabled={lowest === undefined}
            onClick={() => onPick(product)}
        >
            <Thumbnail
                url={product.image_url}
                className="aspect-[4/3] w-full"
            />
            <span className="line-clamp-2 text-sm font-medium">
                {product.name}
            </span>
            <span className="mt-auto text-sm tabular-nums">
                {lowest === undefined
                    ? 'Tidak tersedia'
                    : `${new Set(prices).size > 1 ? 'Mulai ' : ''}${rupiah(lowest)}`}
            </span>
        </button>
    );
}
