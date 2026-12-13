import { Store } from 'lucide-react';
import { useMe } from '@/features/auth/api';
import { useBranchStore, useSelectedBranch } from '@/stores/branch';

export function BranchSelector() {
    const { data: me } = useMe();
    const selected = useSelectedBranch();
    const select = useBranchStore((s) => s.selectBranch);
    const branches = me?.branches ?? [];

    if (branches.length <= 1) {
        return (
            <span className="flex min-w-0 items-center gap-2 text-sm font-medium">
                <Store className="size-4 shrink-0" aria-hidden />
                <span className="truncate">
                    {branches[0]?.name ?? 'Belum ada cabang'}
                </span>
            </span>
        );
    }

    return (
        <label className="select w-full max-w-64">
            {/* Above the select, whose own box reaches back over this icon. */}
            <Store
                className="pointer-events-none relative z-10 size-4 shrink-0"
                aria-hidden
            />
            <select
                aria-label="Pilih cabang"
                value={selected?.id ?? ''}
                onChange={(event) =>
                    select(
                        event.target.value ? Number(event.target.value) : null,
                    )
                }
            >
                <option value="">Semua cabang</option>
                {branches.map((branch) => (
                    <option key={branch.id} value={branch.id}>
                        {branch.name}
                        {branch.is_active ? '' : ' (nonaktif)'}
                    </option>
                ))}
            </select>
        </label>
    );
}
