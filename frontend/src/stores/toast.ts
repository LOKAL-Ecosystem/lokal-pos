import { create } from 'zustand';

type Toast = { id: number; message: string; tone: 'success' | 'error' };

type ToastState = {
    toasts: Toast[];
    push: (message: string, tone: Toast['tone']) => void;
    dismiss: (id: number) => void;
};

let nextId = 0;

export const useToastStore = create<ToastState>()((set, get) => ({
    toasts: [],
    push: (message, tone) => {
        const id = ++nextId;
        set((s) => ({ toasts: [...s.toasts, { id, message, tone }] }));
        setTimeout(() => get().dismiss(id), tone === 'error' ? 8000 : 4000);
    },
    dismiss: (id) =>
        set((s) => ({ toasts: s.toasts.filter((t) => t.id !== id) })),
}));

export const toast = {
    success: (message: string) =>
        useToastStore.getState().push(message, 'success'),
    error: (message: string) => useToastStore.getState().push(message, 'error'),
};
