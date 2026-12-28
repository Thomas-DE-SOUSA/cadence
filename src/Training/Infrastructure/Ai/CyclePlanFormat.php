<?php

declare(strict_types=1);

namespace Cadence\Training\Infrastructure\Ai;

use Cadence\Training\Domain\ValueObject\PlannedCycle;
use Cadence\Training\Domain\ValueObject\PlannedSessionData;
use Cadence\Training\Domain\ValueObject\PlannerContext;
use Cadence\Training\Domain\ValueObject\SessionStep;

/**
 * What every cycle planner asks the AI and how its answer becomes a plan:
 * one prompt and one shape, whichever model writes it.
 */
final class CyclePlanFormat
{
    public const SYSTEM = "Tu es un coach expert en course à pied. Tu réponds UNIQUEMENT avec l'objet JSON demandé.";

    /**
     * The answer's JSON schema (structured outputs): every field present, nulls allowed where the prompt says so.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        $int = ['type' => ['integer', 'null']];
        $step = [
            'type' => 'object',
            'properties' => [
                'label' => ['type' => 'string'], 'repeat' => ['type' => 'integer'], 'distanceMeters' => $int, 'durationSeconds' => $int,
                'paceSecondsPerKm' => $int, 'recoverySeconds' => $int, 'note' => ['type' => 'string'],
            ],
            'required' => ['label', 'repeat', 'distanceMeters', 'durationSeconds', 'paceSecondsPerKm', 'recoverySeconds', 'note'],
            'additionalProperties' => false,
        ];
        $session = [
            'type' => 'object',
            'properties' => [
                'dayOffset' => ['type' => 'integer'],
                'type' => ['type' => 'string', 'enum' => ['EASY', 'LONG', 'THRESHOLD', 'INTERVALS', 'RECOVERY', 'RACE_PACE', 'CROSS', 'REST']],
                'title' => ['type' => 'string'], 'description' => ['type' => 'string'],
                'targetDistanceMeters' => $int, 'targetDurationSeconds' => $int, 'targetPaceSecondsPerKm' => $int,
                'steps' => ['type' => 'array', 'items' => $step],
            ],
            'required' => ['dayOffset', 'type', 'title', 'description', 'targetDistanceMeters', 'targetDurationSeconds', 'targetPaceSecondsPerKm', 'steps'],
            'additionalProperties' => false,
        ];

        return [
            'type' => 'object',
            'properties' => ['name' => ['type' => 'string'], 'focus' => ['type' => 'string'], 'sessions' => ['type' => 'array', 'items' => $session]],
            'required' => ['name', 'focus', 'sessions'],
            'additionalProperties' => false,
        ];
    }

    /** @param array<string, mixed> $d */
    public static function toPlannedCycle(array $d): PlannedCycle
    {
        $sessions = [];
        foreach (is_array($d['sessions'] ?? null) ? $d['sessions'] : [] as $s) {
            if (is_array($s)) {
                $sessions[] = new PlannedSessionData(
                    (int) ($s['dayOffset'] ?? 0),
                    (string) ($s['type'] ?? 'EASY'),
                    (string) ($s['title'] ?? ''),
                    (string) ($s['description'] ?? ''),
                    isset($s['targetDistanceMeters']) ? (int) $s['targetDistanceMeters'] : null,
                    isset($s['targetDurationSeconds']) ? (int) $s['targetDurationSeconds'] : null,
                    isset($s['targetPaceSecondsPerKm']) ? (int) $s['targetPaceSecondsPerKm'] : null,
                    self::toSteps($s['steps'] ?? null),
                );
            }
        }

        return new PlannedCycle(
            (string) ($d['name'] ?? 'Cycle'),
            (string) ($d['focus'] ?? ''),
            $sessions,
        );
    }

    /**
     * @param mixed $raw
     *
     * @return list<SessionStep>
     */
    private static function toSteps($raw): array
    {
        $steps = [];
        foreach (is_array($raw) ? $raw : [] as $st) {
            if (is_array($st)) {
                $steps[] = new SessionStep(
                    (string) ($st['label'] ?? ''),
                    isset($st['repeat']) ? max(1, (int) $st['repeat']) : 1,
                    isset($st['distanceMeters']) ? (int) $st['distanceMeters'] : null,
                    isset($st['durationSeconds']) ? (int) $st['durationSeconds'] : null,
                    isset($st['paceSecondsPerKm']) ? (int) $st['paceSecondsPerKm'] : null,
                    isset($st['recoverySeconds']) ? (int) $st['recoverySeconds'] : null,
                    (string) ($st['note'] ?? ''),
                );
            }
        }

        return $steps;
    }

    public static function prompt(PlannerContext $c): string
    {
        $days = $c->weeks * 7;

        $pacesLine = trim($c->athletePaces) === ''
            ? '(non renseignées — reste cohérent avec un coureur de ce niveau)'
            : $c->athletePaces;

        $base = trim($c->blueprint) === '' ? '' :
            "\n\n## Plan expert de la phase — base à adapter (garde sa NATURE, ajuste volume/intensité)\n"
            ."Phase : {$c->phaseName} — {$c->phaseFocus}\n{$c->blueprint}";

        $state = trim($c->athleteState) === '' ? '' :
            "\n\n## État actuel de l'athlète — ANALYSE à respecter pour CHAQUE séance\n{$c->athleteState}";

        $discipline = trim($c->disciplinePlaybook) === '' ? '' :
            "\n\n## Discipline & méthode — adapte TOUTE ta logique à ça\n{$c->disciplinePlaybook}";

        $course = trim($c->courseBrief) === '' ? '' :
            "\n\n## Le parcours de la course — prépare l'athlète à CE terrain (côtes, D+, descentes)\n{$c->courseBrief}";

        return <<<PROMPT
        Tu es le coach personnel de cet athlète. Conçois son PROCHAIN cycle d'entraînement, jour par jour, et réponds en JSON strict.

        ## Objectif — priorité absolue (ne le perds JAMAIS de vue)
        {$c->goal}
        Course cible : {$c->targetRaceName} (le {$c->targetRaceDate}). CHAQUE séance doit rapprocher de cet objectif.{$discipline}{$course}

        ## Cadre du cycle
        - Démarre le {$c->startDate} · {$c->weeks} semaine(s) = {$days} jours → EXACTEMENT une entrée par jour.
        - Ressenti saisi par l'athlète : {$c->ressenti}
        - Allures perso (à utiliser telles quelles, ne JAMAIS inventer) : {$pacesLine}
        - {$c->previousCycle}{$base}{$state}

        ## Format de sortie — réponds UNIQUEMENT avec cet objet JSON (aucun texte, aucune balise markdown)
        {
          "name": "nom court du cycle (ex. C2 Développement)",
          "focus": "1 phrase sur l'objectif du cycle",
          "sessions": [
            {
              "dayOffset": 0,
              "type": "EASY|LONG|THRESHOLD|INTERVALS|RECOVERY|RACE_PACE|CROSS|REST",
              "title": "titre court",
              "description": "résumé court de la séance en 1 phrase",
              "targetDistanceMeters": int|null,
              "targetDurationSeconds": int|null,
              "targetPaceSecondsPerKm": int|null,
              "steps": [
                {
                  "label": "Échauffement|Seuil|Fractionné|Bloc|Récup|Retour au calme|Lignes droites|…",
                  "repeat": 1,
                  "distanceMeters": int|null,
                  "durationSeconds": int|null,
                  "paceSecondsPerKm": int|null,
                  "recoverySeconds": int|null,
                  "note": "précision courte, ex. 'progressif'"
                }
              ]
            }
          ]
        }

        ## Règles (impératives)
        - EXACTEMENT une entrée par jour sur {$days} jours ; jour de repos = type REST avec `steps` vide.
        - Si la course cible ({$c->targetRaceDate}) tombe dans le cycle : CE jour-là est la course (type RACE_PACE, titre « Course — {$c->targetRaceName} », sa distance, plan d'allure en steps), les 7 à 10 jours d'avant sont un affûtage (volume réduit, un rappel d'allure), et tout jour APRÈS la course est REST.
        - La sortie longue la plus longue tombe 2 à 3 semaines avant la course et approche 70-80 % de sa distance ; la dernière, 6-8 jours avant, est déjà raccourcie.
        - Découpe chaque séance courue en `steps` : échauffement → corps (blocs répétés avec récup) → retour au calme. Un footing continu = 1 seul step. `repeat` pour les blocs (ex. 5×1000 m → repeat 5).
        - Allures : en ROUTE, `paceSecondsPerKm` = TOUJOURS une des allures perso ci-dessus (s/km, ex. 4:00/km = 240), jamais inventée. En TRAIL/ULTRA (voir Discipline), raisonne en DURÉE + D+ + effort : mets `paceSecondsPerKm` à null quand l'allure n'a pas de sens, et précise l'effort/le D+ dans `note`.
        - Respecte la Discipline & méthode ci-dessus (structure, leviers, terrain) — un ultra ne se planifie pas comme un 10 km.
        - Progression cohérente, alternance dur/facile, ~80 % du volume en facile et une minorité vraiment dure (polarisé, pas de zone grise).
        - Adapte volume et intensité à l'ANALYSE ci-dessus (dernières sorties, forme, reco) ; ne planifie jamais « dans le vide » et sers toujours l'objectif.
        PROMPT;
    }
}
