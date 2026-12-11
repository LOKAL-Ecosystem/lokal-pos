import type { UseFormRegisterReturn } from 'react-hook-form';
import { useMe } from '@/features/auth/api';

/** Offers only branches the signed-in user can access. */
export function BranchChecklist({
    registration,
    error,
}: {
    registration: UseFormRegisterReturn;
    error?: string;
}) {
    const { data: me } = useMe();

    return (
        <fieldset className="flex flex-col gap-1">
            <legend className="mb-1 text-sm font-medium">Cabang</legend>
            {me?.branches.length === 0 && (
                <p className="text-sm">Belum ada cabang.</p>
            )}
            {me?.branches.map((branch) => (
                <label
                    key={branch.id}
                    className="flex min-h-11 cursor-pointer items-center gap-3"
                >
                    <input
                        type="checkbox"
                        className="checkbox checkbox-primary"
                        value={String(branch.id)}
                        {...registration}
                    />
                    {branch.name}
                </label>
            ))}
            {error && <p className="text-error text-sm">{error}</p>}
        </fieldset>
    );
}
