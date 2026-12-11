import { Coffee } from 'lucide-react';
import type { ReactNode } from 'react';

export function AuthLayout({
    title,
    children,
}: {
    title: string;
    children: ReactNode;
}) {
    return (
        <main className="bg-base-200 flex min-h-dvh items-center justify-center p-4">
            <div className="card card-border bg-base-100 w-full max-w-sm">
                <div className="card-body gap-4">
                    <div className="text-primary flex items-center gap-2 font-semibold">
                        <Coffee className="size-6" aria-hidden />
                        Lokal POS
                    </div>
                    <h1 className="text-2xl font-semibold">{title}</h1>
                    {children}
                </div>
            </div>
        </main>
    );
}
