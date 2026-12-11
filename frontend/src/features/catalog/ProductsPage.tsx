import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Link } from 'react-router';
import { DataTable } from '@/components/data/DataTable';
import { Pagination } from '@/components/data/Pagination';
import { SearchInput } from '@/components/data/SearchInput';
import { useListState } from '@/components/data/useListState';
import { StatusBadge } from '@/components/ui/Badge';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { rupiah } from '@/lib/money';
import { type Product, useCategories, useProducts } from './api';
import { CatalogTabs } from './CatalogTabs';
import { Thumbnail } from './Thumbnail';

function priceRange({ variants }: Product) {
    const prices = variants.map((v) => v.price);
    prices.sort((a, b) => Number(a) - Number(b));
    const low = prices[0] ?? '0';
    const high = prices.at(-1) ?? '0';

    return low === high ? rupiah(low) : `${rupiah(low)} – ${rupiah(high)}`;
}

export default function ProductsPage() {
    const [categoryId, setCategoryId] = useState<number | null>(null);
    const list = useListState(categoryId);
    const categories = useCategories();
    const query = useProducts({
        search: list.search,
        page: list.page,
        category_id: categoryId,
    });
    const filtered = list.search !== '' || categoryId !== null;

    const add = (
        <Link to="/products/new" className="btn btn-primary">
            <Plus className="size-4" aria-hidden />
            Tambah produk
        </Link>
    );

    return (
        <>
            <PageHeader title="Produk" actions={add} />
            <CatalogTabs />
            <div className="flex flex-wrap items-start gap-x-3">
                <SearchInput
                    label="Cari nama, kode, atau SKU"
                    onSearch={list.setSearch}
                />
                <select
                    className="select mb-4 w-full sm:w-56"
                    aria-label="Saring kategori"
                    value={categoryId ?? ''}
                    onChange={(e) =>
                        setCategoryId(Number(e.target.value) || null)
                    }
                >
                    <option value="">Semua kategori</option>
                    {categories.data?.map((category) => (
                        <option key={category.id} value={category.id}>
                            {category.name}
                        </option>
                    ))}
                </select>
            </div>
            <DataTable
                rows={query.data?.data}
                rowKey={(product) => product.id}
                error={query.error}
                onRetry={() => query.refetch()}
                empty={
                    <EmptyState
                        title={
                            filtered
                                ? 'Tidak ada produk yang cocok'
                                : 'Belum ada produk'
                        }
                        action={!filtered && add}
                    />
                }
                columns={[
                    {
                        header: 'Produk',
                        cell: (p) => (
                            <div className="flex items-center gap-3">
                                <Thumbnail url={p.image_url} />
                                <div>
                                    <Link
                                        to={`/products/${p.id}`}
                                        className="link link-hover font-medium"
                                    >
                                        {p.name}
                                    </Link>
                                    <div className="text-sm">
                                        {p.variants.length > 1
                                            ? `${p.variants.length} varian`
                                            : p.code}
                                    </div>
                                </div>
                            </div>
                        ),
                    },
                    {
                        header: 'Kategori',
                        className: 'hidden md:table-cell',
                        cell: (p) => p.category.name,
                    },
                    {
                        header: 'Harga pusat',
                        className: 'whitespace-nowrap tabular-nums',
                        cell: priceRange,
                    },
                    {
                        header: 'Status',
                        className: 'hidden sm:table-cell',
                        cell: (p) => <StatusBadge active={p.is_active} />,
                    },
                ]}
            />
            <Pagination meta={query.data?.meta} onPage={list.setPage} />
        </>
    );
}
