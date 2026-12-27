<?php

declare(strict_types=1);

namespace Cadence\Coaching\Infrastructure\Ai;

use Cadence\Coaching\Domain\Enum\MessageRole;
use Cadence\Coaching\Domain\Model\Message;
use Cadence\Coaching\Domain\ValueObject\CoachContext;
use Cadence\Coaching\Domain\ValueObject\FitnessSnapshot;
use Cadence\Coaching\Domain\ValueObject\PlannedDay;
use Cadence\Coaching\Infrastructure\Knowledge\CoachingKnowledge;

/** Builds the shared Messages-API payload pieces for the coach (blocking and streaming). */
final class CoachRequestBuilder
{
    public function __construct(private readonly CoachingKnowledge $knowledge)
    {
    }

    public function system(CoachContext $context): string
    {
        $sections = [
            $this->knowledge->systemFoundation(),
            "# L'athlète et l'objectif\n".$this->athleteBlock($context),
        ];

        if (trim($context->courseBrief) !== '') {
            $sections[] = "# Le parcours de la course visée — juge et propose en fonction de CE terrain (D+, montées, descentes)\n".$context->courseBrief;
        }

        if (trim($context->analysis) !== '') {
            $sections[] = "# Analyse récente (garde-la en tête, et sers toujours l'objectif)\n".$context->analysis;
        }

        $sections[] = "# Le jour discuté\n".$this->dayBlock($context->day);
        $sections[] = $this->rules();

        return implode("\n\n", $sections);
    }

    /**
     * @param list<Message> $history
     *
     * @return list<array{role:string,content:string}>
     */
    public function messages(array $history): array
    {
        $messages = [];
        foreach ($history as $message) {
            $content = $message->text;
            if ($message->role === MessageRole::COACH && $message->proposal !== null) {
                $content .= "\n[proposition envoyée : {$message->proposal->title}]";
            }
            $messages[] = [
                'role' => $message->role === MessageRole::ATHLETE ? 'user' : 'assistant',
                'content' => $content,
            ];
        }

        return $messages;
    }

    /** @return list<array<string, mixed>> */
    public function tools(): array
    {
        return [
            ['type' => 'web_search_20260209', 'name' => 'web_search', 'max_uses' => 3],
            [
                'name' => 'propose_session_change',
                'description' => 'Propose de remplacer la séance planifiée d\'un jour. À utiliser UNIQUEMENT quand un changement est justifié, après avoir expliqué pourquoi en texte.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'date' => ['type' => 'string', 'description' => 'Jour à modifier, format YYYY-MM-DD'],
                        'session_type' => ['type' => 'string', 'enum' => ['EASY', 'LONG', 'THRESHOLD', 'INTERVALS', 'RECOVERY', 'RACE_PACE', 'RACE', 'CROSS', 'REST']],
                        'title' => ['type' => 'string'],
                        'description' => ['type' => 'string', 'description' => 'Consigne précise (durée, allure, structure)'],
                        'target_distance_meters' => ['type' => ['integer', 'null']],
                        'target_duration_seconds' => ['type' => ['integer', 'null']],
                        'target_pace_seconds_per_km' => ['type' => ['integer', 'null']],
                        'rationale' => ['type' => 'string', 'description' => 'Pourquoi ce changement, 1-2 phrases'],
                    ],
                    'required' => ['date', 'session_type', 'title', 'description', 'rationale'],
                ],
            ],
        ];
    }

    private function athleteBlock(CoachContext $c): string
    {
        $lines = [
            "- Objectif : {$c->goal}",
            '- Course cible : '.($c->targetRaceName !== '' ? $c->targetRaceName : 'non précisée').($c->targetRaceDate !== null ? " (le {$c->targetRaceDate})" : ''),
            "- Performances récentes : {$c->recentSummary}",
        ];

        if ($c->fitness instanceof FitnessSnapshot) {
            $p = $c->fitness->paces;
            $lines[] = sprintf('- VDOT estimé : %.1f (d\'après %.2f km).', $c->fitness->vdot, $c->fitness->referenceDistanceMeters / 1000);
            $lines[] = sprintf('- Allures perso (s/km) : E %d, M %d, T %d, I %d, R %d.', $p->easy, $p->marathon, $p->threshold, $p->interval, $p->repetition);
            if ($c->targetVdot !== null) {
                $lines[] = sprintf('- VDOT visé par l\'objectif : %.1f (écart %+.1f).', $c->targetVdot, $c->targetVdot - $c->fitness->vdot);
            }
        } else {
            $lines[] = '- Pas encore assez de données pour estimer le VDOT et les allures.';
        }

        return implode("\n", $lines);
    }

    private function dayBlock(PlannedDay $d): string
    {
        $lines = [
            "- Date : {$d->date}",
            "- Type : {$d->type}",
            "- Séance : {$d->title} — {$d->description}",
        ];
        if ($d->targetDistanceMeters !== null) {
            $lines[] = sprintf('- Distance cible : %.2f km', $d->targetDistanceMeters / 1000);
        }
        if ($d->targetPaceSecondsPerKm !== null) {
            $lines[] = "- Allure cible : {$d->targetPaceSecondsPerKm} s/km";
        }
        if ($d->actualSummary !== null) {
            $lines[] = "- Sortie déjà réalisée ce jour : {$d->actualSummary}";
        }

        return implode("\n", $lines);
    }

    private function rules(): string
    {
        return <<<RULES
        # Comment répondre
        - Réponds en français, comme le coach personnel de cet athlète : concis, chaleureux, direct, jamais générique.
        - Appuie-toi sur SES données ci-dessus (objectif, allures perso, VDOT, analyse récente) ; n'invente jamais de chiffres ni d'allures.
        - Explique le « pourquoi » en 1-2 phrases, puis donne l'action concrète.
        - N'utilise l'outil `propose_session_change` que si un changement de séance est justifié, et seulement APRÈS ton explication en texte. Sinon, réponds uniquement en texte.
        - Sécurité (doctrine) : tout drapeau rouge (douleur vive ou localisée, qui s'aggrave à l'effort, présente au repos/la nuit, ou qui altère la foulée) → repos + avis médical, jamais « coacher à travers ».
        RULES;
    }
}
