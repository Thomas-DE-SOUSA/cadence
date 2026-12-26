import { Database, ExternalLink, Lock } from 'lucide-react';
import { Section } from '@/components/ui/Section';
import type { SourceRef } from '../domain/types';

/** Where the race data comes from (provenance) and what was corrected by hand. */
export function SourcesList({ sources, lockedFields }: { sources: SourceRef[]; lockedFields: string[] }) {
    return (
        <Section title="Sources" icon={Database}>
            <ul className="space-y-1.5 text-sm">
                {sources.map((s) => (
                    <li key={`${s.name}${s.url}`} className="flex items-center gap-2">
                        {s.url ? (
                            <a
                                href={s.url}
                                target="_blank"
                                rel="noreferrer"
                                className="inline-flex cursor-pointer items-center gap-1 font-medium text-neutral-700 hover:text-brand-600"
                            >
                                {s.name} <ExternalLink size={12} />
                            </a>
                        ) : (
                            <span className="font-medium text-neutral-700">{s.name}</span>
                        )}
                        {s.readAt && (
                            <span className="text-xs text-neutral-400">
                                lu le{' '}
                                {new Date(s.readAt).toLocaleDateString('fr-FR', {
                                    day: 'numeric',
                                    month: 'short',
                                })}
                            </span>
                        )}
                    </li>
                ))}
            </ul>
            {lockedFields.length > 0 && (
                <p className="mt-3 flex items-start gap-1.5 rounded-lg bg-neutral-50 px-3 py-2 text-xs text-neutral-500">
                    <Lock size={13} className="mt-0.5 shrink-0" />
                    <span>
                        Corrigé à la main, la synchro n'y touche plus : <span className="font-medium text-neutral-700">{lockedFields.join(', ')}</span>
                    </span>
                </p>
            )}
        </Section>
    );
}
