import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import { useMe } from '@/features/auth/api';

type BranchState = {
    /** null means all branches the user can access. */
    branchId: number | null;
    selectBranch: (id: number | null) => void;
};

export const useBranchStore = create<BranchState>()(
    persist(
        (set) => ({
            branchId: null,
            selectBranch: (branchId) => set({ branchId }),
        }),
        { name: 'lokal-branch' },
    ),
);

/**
 * The selection, checked against what this user may access: a stored id from
 * another account or a removed assignment is ignored.
 */
export function useSelectedBranch() {
    const { data: me } = useMe();
    const branchId = useBranchStore((s) => s.branchId);
    const branches = me?.branches ?? [];

    if (branches.length === 1) {
        return branches[0] ?? null;
    }

    return branches.find((branch) => branch.id === branchId) ?? null;
}
