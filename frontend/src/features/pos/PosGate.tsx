import type { ReactNode } from 'react';
import { EmptyState } from '@/components/ui/States';
import { useCan } from '@/lib/permissions';
import { useSelectedBranch } from '@/stores/branch';

/** Selling happens in one branch, so these screens need one chosen. */
export function PosGate({
    children,
}: {
    children: (branch: { id: number; name: string }) => ReactNode;
}) {
    const branch = useSelectedBranch();
    const can = useCan();

    if (!can('sales.operate')) {
        return (
            <EmptyState title="Anda tidak punya akses">
                Akun ini tidak dipakai untuk berjualan.
            </EmptyState>
        );
    }

    if (!branch) {
        return (
            <EmptyState title="Pilih satu cabang">
                Penjualan dicatat per cabang. Pilih cabang di bagian atas
                halaman.
            </EmptyState>
        );
    }

    // Keyed so that switching branch drops anything half done.
    return (
        <div key={branch.id} className="contents">
            {children(branch)}
        </div>
    );
}
