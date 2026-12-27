import { useEffect } from 'react';
import { createPortal } from 'react-dom';
import type { ReactNode } from 'react';

interface Props {
    open: boolean;
    title: string;
    onClose?: () => void;
    /** Right button of the top bar (e.g. "Créer"). Omit for a sheet without one. */
    action?: { label: string; onClick?: () => void; disabled?: boolean };
    /** Sticky bottom area (e.g. "Effacer" + "Voir 12 courses"). */
    footer?: ReactNode;
    children: ReactNode;
}

/**
 * A sheet that slides up from the bottom of the phone — the mobile replacement
 * for a centred modal (same pattern as Cocooning's drawers): a handle, a top bar
 * "Annuler · title · action" whose title stays centred, a scrolling body, and an
 * optional sticky footer above the home indicator.
 */
export function BottomSheet({ open, title, onClose, action, footer, children }: Props) {
    useEffect(() => {
        if (!open) return;
        const onKey = (e: KeyboardEvent) => e.key === 'Escape' && onClose?.();
        document.addEventListener('keydown', onKey);
        return () => document.removeEventListener('keydown', onKey);
    }, [open, onClose]);

    if (!open) return null;

    // Portalled to <body>: inside the page's fixed content area, the sheet would sit
    // under the mobile tab bar (its own stacking context), hiding the footer's buttons.
    return createPortal(
        <div className="fixed inset-0 z-50 flex items-end justify-center">
            <div className="absolute inset-0 bg-neutral-900/40 backdrop-blur-[2px]" onClick={onClose} />
            <div
                role="dialog"
                aria-label={title}
                className="relative flex max-h-[92dvh] w-full max-w-lg animate-[sheet-up_.22s_ease-out] flex-col rounded-t-3xl bg-white shadow-2xl"
            >
                <div className="mx-auto mt-2 h-1.5 w-10 shrink-0 rounded-full bg-neutral-200" />
                <div className="grid shrink-0 grid-cols-[1fr_auto_1fr] items-center px-2 pb-2 pt-1">
                    <button onClick={onClose} className="justify-self-start rounded-lg px-3 py-2 text-[15px] text-neutral-500">
                        Annuler
                    </button>
                    <h2 className="text-center text-[17px] font-bold text-neutral-900">{title}</h2>
                    {action ? (
                        <button
                            onClick={action.onClick}
                            disabled={action.disabled}
                            className="justify-self-end rounded-lg px-3 py-2 text-[15px] font-bold text-brand-600 disabled:cursor-not-allowed disabled:text-neutral-300"
                        >
                            {action.label}
                        </button>
                    ) : (
                        <span />
                    )}
                </div>
                <div className="min-h-0 flex-1 overflow-y-auto px-5 pb-5">{children}</div>
                {footer && (
                    <div className="shrink-0 border-t border-neutral-100 px-5 pt-3" style={{ paddingBottom: 'max(12px, env(safe-area-inset-bottom))' }}>
                        {footer}
                    </div>
                )}
            </div>
        </div>,
        document.body,
    );
}
