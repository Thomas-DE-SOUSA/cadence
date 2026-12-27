import { ExternalLink, Link2 } from 'lucide-react';
import { BottomSheet } from '@/components/ui/BottomSheet';

export interface TrackLinkDialogProps {
    open: boolean;
    /** "21 km" — the event the course is for. */
    eventLabel: string;
    url: string;
    /** A web search for this race's courses on Tracedetrail. */
    searchUrl?: string;
    /** "Trail de Lorette" — for the search link's label. */
    raceName?: string;
    sending?: boolean;
    onUrlChange?: (url: string) => void;
    onClose?: () => void;
    onSubmit?: () => void;
}

/** "Tracé depuis un lien": a Tracedetrail course or race page, or a direct .gpx link. */
export function TrackLinkDialog(p: TrackLinkDialogProps) {
    return (
        <BottomSheet
            open={p.open}
            onClose={p.onClose}
            title={`Tracé du ${p.eventLabel}`}
            action={{ label: p.sending ? 'Récupération…' : 'Ajouter', onClick: p.onSubmit, disabled: !p.url.trim() || p.sending }}
        >
            <div className="space-y-3">
                <div className="relative">
                    <Link2 size={15} className="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-neutral-400" />
                    <input
                        value={p.url}
                        onChange={(e) => p.onUrlChange?.(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && p.url.trim() && p.onSubmit?.()}
                        type="url"
                        inputMode="url"
                        placeholder="https://tracedetrail.fr/fr/trace/…"
                        className="h-11 w-full rounded-xl border border-neutral-200 bg-white pl-8 pr-3 text-base outline-none focus:border-brand-500/60"
                    />
                </div>
                <p className="text-xs text-neutral-500">
                    Colle la page du parcours ou de la course sur Tracedetrail (le bon parcours est choisi d'après la distance), ou un lien direct vers un
                    fichier .gpx. Le tracé est crédité à sa source.
                </p>
                {p.searchUrl && (
                    <a
                        href={p.searchUrl}
                        target="_blank"
                        rel="noreferrer"
                        className="flex cursor-pointer items-center gap-1.5 text-sm font-medium text-brand-600 hover:underline"
                    >
                        <ExternalLink size={14} /> Chercher {p.raceName ? `« ${p.raceName} »` : 'la course'} sur Tracedetrail
                    </a>
                )}
            </div>
        </BottomSheet>
    );
}
