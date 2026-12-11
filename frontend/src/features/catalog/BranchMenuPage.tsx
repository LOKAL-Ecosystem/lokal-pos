import { useState } from 'react';
import { SearchInput } from '@/components/data/SearchInput';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState, ErrorState, FormSkeleton } from '@/components/ui/States';
import { ApiError } from '@/lib/api';
import {
    amountMessage,
    amountPattern,
    rupiah,
    toInput,
} from '@/lib/money';
import { useSelectedBranch } from '@/stores/branch';
import { toast } from '@/stores/toast';
import { type MenuVariant, useBranchMenu, useSetBranchVariant } from './api';
import { Thumbnail } from './Thumbnail';

export default function BranchMenuPage() {
    const branch = useSelectedBranch();
    const query = useBranchMenu(branch?.id ?? null);
    const [search, setSearch] = useState('');

    if (!branch) {
        return (
            <>
                <PageHeader title="Menu cabang" />
                <EmptyState title="Pilih satu cabang">
                    Harga dan ketersediaan diatur per cabang. Pilih cabang di
                    bagian atas halaman.
                </EmptyState>
            </>
        );
    }

    const term = search.toLowerCase();
    const products =
        query.data?.products.filter((p) =>
            p.name.toLowerCase().includes(term),
        ) ?? [];

    return (
        <>
            <PageHeader title={`Menu ${branch.name}`} />
            <SearchInput label="Cari produk" onSearch={setSearch} />
            {!query.data ? (
                query.error ? (
                    <ErrorState
                        error={query.error}
                        onRetry={() => query.refetch()}
                    />
                ) : (
                    <FormSkeleton />
                )
            ) : products.length === 0 ? (
                <EmptyState
                    title={
                        term
                            ? 'Tidak ada produk yang cocok'
                            : 'Belum ada produk aktif'
                    }
                />
            ) : (
                query.data.categories.map((category) => {
                    const items = products.filter(
                        (p) => p.category_id === category.id,
                    );

                    return items.length === 0 ? null : (
                        <section key={category.id} className="mb-8">
                            <h2 className="mb-2 font-semibold">
                                {category.name}
                            </h2>
                            <ul className="border-base-300 rounded-box bg-base-100 divide-base-300 divide-y border">
                                {items.map((product) => (
                                    <li key={product.id} className="p-4">
                                        <div className="mb-2 flex items-center gap-3">
                                            <Thumbnail url={product.image_url} />
                                            <span className="font-medium">
                                                {product.name}
                                            </span>
                                        </div>
                                        {product.variants.map((variant) => (
                                            <VariantRow
                                                // Refilled after each save.
                                                key={`${branch.id}-${variant.id}-${variant.branch_price}`}
                                                branchId={branch.id}
                                                label={`${product.name} ${variant.name}`}
                                                variant={variant}
                                            />
                                        ))}
                                    </li>
                                ))}
                            </ul>
                        </section>
                    );
                })
            )}
        </>
    );
}

function VariantRow({
    branchId,
    label,
    variant,
}: {
    branchId: number;
    label: string;
    variant: MenuVariant;
}) {
    const set = useSetBranchVariant(branchId);
    const saved = toInput(variant.branch_price);
    const [price, setPrice] = useState(saved);
    const value = price.trim();
    const invalid = value !== '' && !amountPattern.test(value);
    const serverError =
        set.error instanceof ApiError ? set.error.errors.price?.[0] : undefined;
    const error = invalid ? amountMessage : serverError;

    const save = (nextPrice: string, available: boolean, message: string) => {
        set.mutate(
            {
                variantId: variant.id,
                price: nextPrice || null,
                is_available: available,
            },
            { onSuccess: () => toast.success(message) },
        );
    };

    return (
        <form
            className="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-2 py-2 sm:grid-cols-[1fr_16rem_8rem]"
            onSubmit={(event) => {
                event.preventDefault();

                if (!invalid && value !== saved) {
                    save(value, variant.is_available, 'Harga cabang disimpan.');
                }
            }}
            noValidate
        >
            <div className="text-sm">
                <div>{variant.name}</div>
                <div className="tabular-nums">
                    Pusat {rupiah(variant.central_price)}
                </div>
            </div>
            <div className="order-3 col-span-2 sm:order-none sm:col-span-1">
                <div className="flex gap-2">
                    <input
                        className={`input w-full ${error ? 'input-error' : ''}`}
                        inputMode="decimal"
                        aria-label={`Harga cabang untuk ${label}`}
                        placeholder="Ikut harga pusat"
                        value={price}
                        onChange={(event) => setPrice(event.target.value)}
                    />
                    {value !== saved && (
                        <button
                            type="submit"
                            className="btn btn-primary"
                            disabled={invalid || set.isPending}
                        >
                            Simpan
                        </button>
                    )}
                </div>
                {error && <p className="text-error mt-1 text-sm">{error}</p>}
            </div>
            <label className="flex min-h-11 cursor-pointer items-center justify-end gap-2 text-sm">
                {variant.is_available ? 'Tersedia' : 'Habis'}
                <input
                    type="checkbox"
                    className="toggle toggle-primary"
                    aria-label={`${label} tersedia`}
                    checked={variant.is_available}
                    disabled={set.isPending}
                    // Availability keeps the saved price, not an unsaved draft.
                    onChange={(event) =>
                        save(
                            saved,
                            event.target.checked,
                            event.target.checked
                                ? 'Ditandai tersedia.'
                                : 'Ditandai habis.',
                        )
                    }
                />
            </label>
        </form>
    );
}
