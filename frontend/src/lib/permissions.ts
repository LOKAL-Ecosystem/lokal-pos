import { useMe } from '@/features/auth/api';

// Hiding controls is a convenience; the API authorizes every request.
export function useCan() {
    const { data: me } = useMe();

    return (...anyOf: string[]) =>
        anyOf.some((permission) => me?.permissions.includes(permission));
}
