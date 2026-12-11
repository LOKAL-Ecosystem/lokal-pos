import { useParams } from 'react-router';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { useSession } from './api';
import { CashGate } from './CashLayout';
import { SessionView } from './SessionView';

export default function SessionPage() {
    const id = Number(useParams().id);

    return (
        <CashGate title="Sesi kas">
            {(branch) => <Detail key={id} branchId={branch.id} id={id} />}
        </CashGate>
    );
}

function Detail({ branchId, id }: { branchId: number; id: number }) {
    const query = useSession(branchId, id);

    return (
        <>
            <PageHeader
                title="Sesi kas"
                back={{ to: '/cash/sessions', label: 'Riwayat kas' }}
            />
            {query.data ? (
                <SessionView branchId={branchId} session={query.data} />
            ) : query.error ? (
                <ErrorState error={query.error} onRetry={() => query.refetch()} />
            ) : (
                <FormSkeleton />
            )}
        </>
    );
}
