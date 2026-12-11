import { Link } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { EmptyState } from '@/components/ui/States';
import { StatusBadge } from '@/components/ui/Badge';
import { useMe } from '@/features/auth/api';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';
import { SalesDashboard } from './SalesDashboard';

// Sales figures for those who may see reports; the branch list for everyone else.
export function DashboardPage() {
    const { data: me } = useMe();
    const selected = useSelectedBranch();
    const can = useCan();
    const branches = selected ? [selected] : (me?.branches ?? []);

    if (can('reports.view') && (me?.branches.length ?? 0) > 0) {
        return (
            <>
                <PageHeader title={`Selamat datang, ${me?.name ?? ''}`} />
                <SalesDashboard />
            </>
        );
    }

    return (
        <>
            <PageHeader title={`Selamat datang, ${me?.name ?? ''}`} />
            <section className="max-w-2xl">
                <h2 className="mb-3 font-semibold">
                    {selected ? 'Cabang terpilih' : 'Cabang Anda'}
                </h2>
                <div className="border-base-300 rounded-box border">
                    {branches.length === 0 ? (
                        <EmptyState
                            title="Belum ada cabang"
                            action={
                                can('branches.create') && (
                                    <Link
                                        to="/branches/new"
                                        className="btn btn-primary btn-sm"
                                    >
                                        Tambah cabang pertama
                                    </Link>
                                )
                            }
                        >
                            {can('branches.create')
                                ? 'Cabang diperlukan sebelum menambah karyawan dan mulai berjualan.'
                                : 'Hubungi pemilik agar Anda ditugaskan ke cabang.'}
                        </EmptyState>
                    ) : (
                        <ul className="divide-base-300 divide-y">
                            {branches.map((branch) => (
                                <li
                                    key={branch.id}
                                    className="flex items-center justify-between gap-3 px-4 py-3"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">
                                            {branch.name}
                                        </p>
                                        <p className="text-sm">{branch.code}</p>
                                    </div>
                                    <StatusBadge active={branch.is_active} />
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </section>
        </>
    );
}
