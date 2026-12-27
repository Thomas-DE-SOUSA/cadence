# Feature — Trailfinder (trouver une course, en faire un objectif)

> Cadrage léger, 2026-12-26. Statut : **à valider**. Rien n'est codé tant que ce cadrage et les écrans Storybook ne sont pas validés.

## 1. Le besoin

Trouver des **courses** (trails, 10 km, semis, marathons) **autour de moi ou dans une région**, voir leur **tracé GPX** et leur profil, puis en un clic **en faire un objectif** dans Cadence (programme d'entraînement construit autour).

- Usage **perso uniquement** (un seul athlète).
- La base doit être **la plus complète possible** : une **synchro automatique chaque nuit** qui va chercher partout, plus une **synchro manuelle** à la demande.
- « Courses » = événements organisés (date, épreuves, inscription) **et** leurs tracés GPX.

## 2. Ce qui existe

### Sur le marché
| Acteur | Fort | Manque |
|---|---|---|
| Finishers | Le plus complet en France, recherche par région | Pas d'API, carte « autour de moi » faible |
| RunningMap.org | Recherche par géolocalisation | Pas d'API publiée |
| Mile Republic, Ahotu, Kikourou | Gros calendriers | Pas d'API, CGU fermées |
| FFA (athle.fr, base CALORG) | Source officielle des courses labellisées | Pas d'open data (pages web + PDF) |
| DATAtourisme | Open data (Licence Ouverte) | Peu de courses, pas de catégorie sport |
| Tracedetrail, OpenRunner | Grosses bibliothèques de GPX de trails | Pas de calendrier fiable |

**Constat :** aucune source ouverte ne couvre tout. La valeur de Trailfinder, c'est **l'agrégation + la fusion des doublons + le lien avec l'entraînement** (personne ne fait « course trouvée → plan d'entraînement »).

### Dans Cadence (à réutiliser)
- `Training` : `CreateProgram` prend déjà `targetRaceName`, `targetRaceDate`, `priority` et des objectifs (`RACE_TIME` + distance). `RaceGoalView` l'affiche dans Progression. → « En faire mon objectif » = ouvrir `ProgramForm` **pré-rempli**.
- Leaflet déjà présent (`features/activity/components/RouteLeaflet.tsx`).
- IA : `GeminiClient` (décision Cadence : Gemini, pas Claude) → réutilisé pour l'extraction depuis les pages d'organisateurs.
- **Manque** : pas de Storybook, pas de scheduler en prod (un seul conteneur FrankenPHP, `routes/console.php` vide).

## 3. Ce qu'on pourrait faire (le champ des possibles)

1. Recherche carte + liste : rayon autour de moi / d'une ville, région, département.
2. Filtres : dates, distance, D+, type (route / trail / ultra / cross), prix, inscriptions ouvertes.
3. Fiche course : éditions, épreuves (10/25/50 km…), tracé GPX sur carte, profil altimétrique, lien d'inscription, source(s).
4. « En faire mon objectif » → programme Cadence pré-rempli.
5. Synchro nocturne multi-sources + bouton « Synchroniser » + écran d'état des sources.
6. Fusion des doublons (même course vue par plusieurs sources).
7. Extraction IA : coller l'URL d'une course → fiche créée.
8. Favoris / « à surveiller » + alerte ouverture des inscriptions.
9. Suggestions : « courses de préparation » compatibles avec mon objectif (ex. un semi 6 semaines avant).
10. Mes courses passées : j'y dépose mon GPX (→ `Activity`), temps + tracé réalisé vs officiel.
11. Météo / climat moyen à la date, accès, hébergement.

## 4. Ce qu'on fait

### V1 — à valider
- **Catalogue** : courses → éditions → épreuves (distance, D+, type, GPX si dispo).
- **Sources V1** : calendrier FFA + **2 plateformes d'inscription** + **extraction IA depuis une URL** (ajout manuel) + GPX (lien sur la page orga, sinon Tracedetrail/OpenRunner).
- **Synchro** : chaque nuit + bouton manuel ; écran « Sources » (dernier passage, nb ajoutées / mises à jour / erreurs).
- **Fusion des doublons** : même date ± 1 j, départs à moins de 2 km, noms proches → une seule course, plusieurs sources.
- **Écrans** : Recherche (carte + liste), Fiche course (tracé + profil), Sources.
- **Mes courses passées** : « J'y ai participé » + dépôt de mon GPX → `Activity` liée, temps et tracé affichés sur la fiche.
- **Correction à la main** des fiches (champ corrigé = verrouillé contre la synchro).
- **Objectif** : bouton « En faire mon objectif » → `ProgramForm` pré-rempli + lien programme ↔ épreuve.

### V2 — plus tard
Favoris + alertes inscriptions, suggestions de courses de préparation, sources supplémentaires, météo.

### Hors périmètre
Inscription / paiement dans l'app, partage public, avis et notes, l'app muscu (chantier séparé, après Trailfinder).

## 5. Les sources

| Source | Apporte | Méthode | Prio |
|---|---|---|---|
| FFA (athle.fr) | Courses labellisées, officielles | Lecture des pages calendrier | V1 |
| Plateformes d'inscription (Njuko, Klikego, Protiming…) | Courses à jour, liens d'inscription | Listes publiques | V1 (2 au choix) |
| Page organisateur (URL) | Détail, prix, GPX | Extraction IA (Gemini) | V1 |
| Tracedetrail, OpenRunner | GPX | Recherche par nom + date | V1 |
| DATAtourisme | Compléments | API open data | V2 |

**Règles** : respecter `robots.txt` et les CGU, rythme lent (la nuit, une requête toutes les quelques secondes), garder la **provenance** de chaque donnée. Pas de scraping de Finishers / Kikourou / Mile Republic (leurs données sont leur fonds de commerce).

## 6. Domaine — nouveau contexte `RaceCatalog`

| Terme | Sens |
|---|---|
| **Race** | Une course dans le temps (« Trail des Templiers »). |
| **Edition** | Une année de la course : date, lieu (point de départ), lien d'inscription, statut des inscriptions. |
| **RaceEvent** | Une épreuve d'une édition : distance, D+, type (road / trail / ultra / cross), tracé. |
| **Track** | Le GPX d'une épreuve (fichier + profil calculé). |
| **SourceRecord** | Ce qu'une source a dit d'une édition (données brutes + URL + date de lecture). |
| **SyncRun** | Un passage de synchro (source, début/fin, compteurs, erreurs). |

- **Ports** : `RaceSource` (un adaptateur par source), `TrackFetcher`, `PageExtractor` (IA), `Geocoder`.
- **Invariants (à confirmer)** : une `Edition` par `(Race, date)` ; une épreuve a une distance > 0 ; une donnée saisie à la main n'est jamais écrasée par une synchro.
- **Lien avec `Training`** : événement `race-event.targeted` → `Training` crée le programme (pas d'écriture directe entre contextes, doctrine `50-domain-map.md`).

## 7. Technique

- **Dans Cadence** (Laravel, modular monolith) : `src/RaceCatalog/{Domain,Application,Infrastructure}`, TDD + agents existants.
- **Catalogue global, pas par tenant** : Cadence a 5 comptes. Les courses sont des données publiques, partagées comme la bibliothèque d'exercices (`exercises.tenant_id` nullable) ; seuls les objectifs (et plus tard les favoris) sont par tenant. L'écran « Sources » et la synchro manuelle sont réservés au propriétaire.
- **Recherche géo sur SQLite** : rectangle (bounding box) indexé sur lat/lon + distance exacte (haversine) en PHP. Suffisant pour ~30 000 éditions ; pas besoin de PostGIS.
- **GPX** : fichiers dans le volume `/data`, profil (distance, D+, altitude) calculé à l'import.
- **Synchro** : Laravel Scheduler + jobs en file d'attente. **À ajouter en prod** : un process scheduler/worker dans le conteneur (ou un 2ᵉ service dans `docker-compose.prod.yml`).
- **Storybook** : à installer dans Cadence (React + Vite) pour valider les écrans avec les vrais composants avant de coder le backend.

## 8. Écrans à maquetter dans Storybook

1. **Recherche** — recherche + « Filtrer » à gauche ; carte + liste ; la page ne défile pas, la liste a sa propre barre (10 lignes, +10). Fiches dans le même onglet.
2. **Fiche course** — en-tête (nom, date, lieu, statut inscriptions), épreuves en onglets, carte du tracé + profil altimétrique, sources, bouton « En faire mon objectif ».
3. **En faire mon objectif** — `ProgramForm` pré-rempli (course, date, distance, priorité A/B/C, objectif chrono).
4. **Sources** — liste des sources, dernier passage, compteurs, erreurs, bouton « Synchroniser ».
5. **Ajouter par URL** — coller un lien → aperçu extrait par l'IA → valider.

## 9. Réponses et questions ouvertes

Réponses (2026-12-26) :
- **Zone de synchro** : synchro nocturne sur **Île-de-France + Bretagne** (Ambon, Morbihan) ; la recherche reste possible **partout** (synchro manuelle ou ajout par URL pour le reste).
- **Rayon** : choisi librement par l'utilisateur, **autour d'une adresse** saisie (pas la position du téléphone).
- **Courses passées** : gardées pour **mon** historique (les courses que j'ai faites, avec mon GPX). Pas de liste des éditions sur la fiche (décision 2026-12-26 : sans intérêt) ; seulement « Tu l'as courue en 2026 · 28 km en 2:41:12 » quand j'ai couru une édition précédente.

- **Inscription** : l'app affiche le **lien officiel** de la course, l'inscription se fait sur le site de l'organisateur. Les plateformes d'inscription ne servent que de **sources** pour remplir le catalogue ; le choix des 2 premières est délégué (relevé de couverture IDF + Bretagne).
- **Mes courses passées** : sur une course passée, bouton « J'y ai participé » → j'y dépose **mon GPX** (importé comme `Activity`, import GPX existant) → la fiche montre mon temps, mon tracé vs le tracé officiel, et l'historique de mes participations. → passe en **V1**.
- **Correction à la main** : oui. Un champ corrigé à la main est verrouillé, la synchro ne l'écrase plus.

Plus de question ouverte : prochaine étape = Storybook + écrans.

Maquettes (2026-12-26) : **format téléphone d'abord** (iPhone 15), codes mobiles de Cocooning. Fiche course = **mise en page C « carte plein écran »** (tracé en haut, panneau en bas : titre fixe, puis actions, « Ma course », « Parcours officiel », sources). Barre du bas proposée à 5 onglets : Accueil · Programme · Courses · Progrès · Coach (à valider).

## 10. Avancement

- **2026-12-26 — tranche 1 (backend, TDD)** : contexte `src/RaceCatalog`.
  - Domaine : `Race` (agrégat global, non tenant) → `Edition` (une par année) → `RaceEvent` ; `GeoPoint` (haversine + boîte), `SourceRef`, `RaceMatcher` (même nom normalisé + < 15 km = même course), `RaceSearch`. Ultra = trail ≥ 42 km (convention ITRA).
  - Cas d'usage : `RecordListing` (ingestion d'une fiche source : découverte / nouvelle édition / révision / inchangée, fusion multi-sources) et `SearchRaces` (rayon 1–300 km, dates, distance, D+, type, inscriptions ouvertes, passées, texte).
  - Infra : tables `races` + `race_source_refs`, dépôt Eloquent avec outbox et verrou optimiste.
  - Reste : 1re source (calendrier FFA) + synchro de nuit, géocodage d'adresse, pages Inertia branchées sur les vues Storybook, « Mon objectif » → Training, « J'y ai participé », corrections verrouillées.
- **2026-12-27 — tranche 2 (sources + synchro)** :
  - **FFA écartée** : `robots.txt` d'athle.fr interdit `/competitions/` et tout `bases.athle.fr`.
  - 1re source = **DATAtourisme** (open data des offices de tourisme, Licence Ouverte, CSV régional quotidien sur data.gouv.fr) : ~37 courses Bretagne + IDF, distances rarement données (lues dans le texte quand présentes). Une édition peut donc exister sans épreuves connues ; une autre source les complète.
  - `RaceSource` (port), `SyncCatalog` (une passe par source, fiche invalide ignorée et comptée, source en panne = passe en échec sans bloquer les autres), journal `race_sync_runs`.
  - `php artisan races:sync [--source=] [--zone=*] [--manual]`, planifiée chaque nuit à 03:30 (`TRAILFINDER_SYNC_AT`), zones `TRAILFINDER_ZONES=bre,idf`. Le conteneur prod lance désormais `schedule:work` dans `docker/entrypoint.sh`.
  - Candidats suivants (robots.txt autorise les pages course) : Klikego (Bretagne), Protiming (IDF) — à valider.
- **2026-12-27 — tranche 3 (plateformes)** : sources **Klikego** (une requête de recherche par région, cartes : date, nom, ville, distances) et **Protiming** (listes running + trail paginées, filtrées sur les départements des zones, puis fiche de chaque course : épreuves, prix, disponibilité via schema.org ; 1 s entre deux requêtes, `TRAILFINDER_PAUSE_MS`). Villes positionnées par la Géoplateforme IGN (BAN), mis en cache 180 j. Règles de texte communes (`RaceText` : course ou marche, type, distances, dates FR) et zones → départements (`SyncZones`).
  - Essai réel (bre + idf) : **199 courses** (Bretagne 129, IDF 70), 16 fusionnées entre sources, 36 sans distance connue ; ~2 min 20.

### Tranche 4 — écrans branchés (2026-12-26)

- Routes (`RaceCatalogServiceProvider`, web+auth) : `GET /races` (recherche, query `lat lon place radius q from to min max dplus kinds open past`),
  `GET /races/places?q=` (suggestions Géoplateforme), `GET /races/{raceId}/{date}` (fiche d'une édition), `GET /races/sources`,
  `POST /races/sync` (réservé à `TRAILFINDER_ADMINS`).
- Synchro manuelle : le bouton pose un drapeau (cache) ; le scheduler lance `races:sync --if-requested` chaque minute (trigger MANUAL).
  Chaque passage est enregistré `RUNNING` dès le début → l'écran Sources se rafraîchit toutes les 5 s pendant la synchro.
- « Mon objectif » crée un programme Training (`POST /program`, nom + date de course, objectif RACE_TIME si chrono saisi).
  La fiche reconnaît la course ciblée par (nom, date) → « Voir mon programme ».
- Pages Inertia `pages/Races/{Search,Show,Sources}.tsx` (containers) sur les vues Storybook ; `AppLayout fullBleed` pour ces écrans.
- Barre du bas à 5 onglets : Accueil · Programme (Programmes/Allures) · Courses · Progrès (Progression/Forme) · Coach.
- Masqué tant que non fait : Corriger, J'y ai participé, Ajouter par lien, activer/désactiver une source, ajouter une région.

### Tranche 5 — D+ et tracés GPX (2026-12-27)

- **D+ automatique** (`RaceText::elevationGains`) : lu dans le texte des sources — noms d'épreuves Protiming (« 25km (550D+) »),
  description de la page d'inscription Klikego (lue pour chaque course, 1 s entre deux pages), description DATAtourisme.
  Règle : un D+ appartient à la dernière distance d'épreuve citée avant lui (ou à l'épreuve unique) ; ≤ 150 m/km, sinon ignoré.
- **Klikego `/documents/` (les GPX) est interdit par robots.txt** → jamais téléchargé. Protiming ne publie pas de GPX.
- **Tracé ajouté à la main** : `POST /races/{raceId}/{date}/tracks` (multipart `event` = distance en m, `gpx`), admins du catalogue.
  `RaceTrack` (table `race_tracks`, une trace par épreuve, remplacée si renvoyée), jamais touché par la synchro.
  Points `<trkpt>` ou `<rtept>` ; sans altitudes → altimétrie IGN (`data.geopf.fr/altimetrie`, RGE ALTI) sur ≤ 400 points.
  D+ calculé avec un seuil anti-bruit de 3 m ; profil allégé à ≤ 400 points. Le D+ du GPX remplace celui des sources à l'affichage.

### Tranche 6 — « J'y ai participé » (2026-12-27)

- `Participation` (table `race_participations`, propre à chaque compte, une par édition) : une de mes sorties (Activity) est ma course.
  Règles : édition passée, épreuve de l'édition (sauf si l'édition n'a pas d'épreuves connues), sortie à moi, datée à ±2 jours de la course.
- `POST /races/{raceId}/{date}/participation` (`event`, `activity_id` ou `gpx`) ; `DELETE` pour retirer.
  Un GPX déposé devient une sortie via `GpxActivityImporter` (extrait de l'import GPX d'Activity, réutilisé par les deux) ; le même fichier deux fois redonne la même sortie.
- Fiche : sorties du jour proposées, « Ma course » (temps, allure, D+, lien vers la sortie, retirer), mon tracé sur la carte
  (en pointillés sur le parcours officiel, ou seul s'il n'y en a pas). Recherche : `participated` sur les cartes.

## Tranche 7 — Corriger la fiche (2026-12-27)

- `PATCH /races/{raceId}/{date}` (catalogue admins only, `TRAILFINDER_ADMINS`). Only the fields sent are corrected.
- Correctable: race name, city (geocoded by the IGN API, the race moves on the map), and for the edition: date (same year), official link, registration link, events (name, distance, D+; added or removed as a whole).
- `Race::correct()` stores the corrections in `races.corrections` (JSON) and re-applies them after every source listing: the nightly sync never undoes a correction. Registration status and the fields not corrected keep following the sources.
- A corrected date carries the edition's tracks and participations along.
- The sheet shows a padlock on fields already corrected (`lockedFields`); event `RaceCorrected` + audit.

## Tranche 8 — Ajouter une course par son lien (2026-12-27)

- Catalogue admins only. "Ajouter une course" on the search screen: paste a race page, "Analyser", check the draft, "Ajouter" (or "Fusionner" when the race is already in the catalogue).
- `POST /races/link/analyse` → `AnalyseRacePageUseCase`: `RacePageReader` (`HttpRacePageReader`: robots.txt checked first with our user agent, refused hosts FFA/Finishers/Kikourou/Mile Republic, plain text + JSON-LD, 40k chars max, JavaScript-only pages rejected) → `RaceExtractor` (`AnthropicRaceExtractor`, Claude Haiku, strict JSON schema, facts from the page only) → geocoding → duplicate via `RaceMatcher`. Nothing saved; the draft is kept in the session.
- `POST /races/link` records the draft as a listing of source `LINK` (external id = the URL; shown as "Lien ajouté" in the race's sources), so it merges like any source and later syncs fill the blanks.

## Tranche 9 — Supprimer un tracé (2026-12-27)

- `DELETE /races/{raceId}/{date}/tracks/{event}` (catalogue admins only): removes the official GPX of one event, found within `RaceTrack::SAME_EVENT_TOLERANCE` (3%) of its distance, so a track still goes once a source has rounded the event. The event's D+ goes back to the sources'.
- Race page: "Supprimer le tracé" under the GPX button, with a confirmation.

## Tranche 10 — D+ par boucle (2026-12-27)

- `RaceText::elevationGains()` recognises a D+ given per lap ("127 m de D+ sur chaque tour", "par boucle", "/tour") and multiplies it by each event's laps: said right after its distance ("10 km - deux tours", "12 km (2 boucles…)"), else its distance over the lap length ("boucle de 7 km"). An event's own D+ wins over the per-lap figure; laps unknown → nothing.
- Checked on 40 real Klikego descriptions: only Rurban Noz changes (5 km 127 m, 10 km 254 m), no regression.
- A D+ already in the catalogue is kept by merges (`RaceEvent::completedBy`), so a wrong figure saved before this change must be cleared once for the sync to refill it.

## Tranche 11 — Noms de ville officiels (2026-12-27)

- The geocoder now returns the municipality's official name (IGN `properties.name`) with its centre (`Municipality`). `CityName::preferred()` takes it only when it is clearly the same town (accents, hyphens, apostrophes, "St"/"Ste", "13eme", up to 2 typos on names of 8+ letters); otherwise the source's name stays, with its case tidied when all lower/upper case.
- Klikego, Protiming, add-by-link and "Corriger la fiche" record the official name.
- `php artisan races:tidy-cities [--dry-run]` catches up the catalogue (`Race::tidyCity()`, event `race.city-renamed`); a town corrected by hand is left alone.

## Tranche 12 — Plus de D+ (2026-12-27)

- Coverage measured in prod: 420 upcoming events, 61 with a D+, 0 tracks; only 20 races have an official site, so organiser sites cannot fill the gap.
- Patterns widened: "kms", "D+ 480" without a unit (2–3 digits, not followed by a distance, time, price or %). On the 116 Klikego pages: 58 → 66 D+, none lost.
- `AiElevationGains`: when a Klikego description mentions D+ but the patterns missed some events, Claude Haiku reads it (figures written only, per lap multiplied); cached 120 days by text; any failure gives nothing.
- GPX sources checked: Tracedetrail allows robots but its terms limit use to personal, non-commercial, with "TraceDeTrail" credited, and forbid reproducing the site without consent; no API. OpenRunner refuses automated reads (403). Not used automatically.

## Tranche 13 — Tracé depuis un lien (2026-12-27)

- "Tracé depuis un lien" (admins): a Tracedetrail course page, a Tracedetrail race page (the course is picked by the length of each course's public profile, ±10 %), or a direct .gpx link that robots.txt allows. The GPX is the one Tracedetrail's "Télécharger" button gives a visitor; courses needing an account are refused with a hint to upload the file. Fetched once, on request only (Tracedetrail terms: personal, non-commercial, credited).
- `race_tracks.source_name/source_url`; the race page shows "Tracé : TraceDeTrail" with a link.
- D+ from a dense GPX (median gap < 50 m) is read every 20 m and averaged over 100 m: raw dense GPX overstated it by 25–35 %. Matches Tracedetrail's published figures within 1 % (1835/1837, 2829/2837, 3817/3851).

## Tranche 14 — Préparer la course d'après son tracé (2026-12-27)

- Training reads the target race's course through `RaceCourseProvider` (adapter `CatalogRaceCourseProvider`, read-only on `races` + `race_tracks`): the event comes from the RACE_TIME objective's distance, else the "Race — Event" goal "Mon objectif" writes, else the only event.
- `CourseReading` (pure): terrain from D+/km (<10 flat, <25 rolling, <45 hilly, else mountain), longest climb (through dips < 20 m), steepest km, D-, share of D+ in the last third, peak weekly D+ (≈ race D+), and training advice.
- The planner gets it as a "Le parcours de la course" prompt section (generate and regenerate); the program's Profil tab shows "Le parcours" with the profile and the advice.

## Tranche 15 — Relier un programme existant à une course (2026-12-27)

- `training_programs.target_race_event_meters`: the chosen event, set by "Mon objectif" and by "Choisir la course"; the course provider reads it first.
- `TrainingProgram::targetRace()` (event `program.race-targeted`; an end date that was the race day follows the race). PATCH `/program/{id}/race`.
- GET `/races/find?q=`: upcoming catalogued races by name or town, with their events (D+ of an attached GPX first).
- Program Profil tab: "Choisir la course" / "Changer de course" bottom sheet.

## Tranche 16 — Le coach connaît le parcours (2026-12-28)

- `ProgramDay`, `ProgramGoal`, `CoachContext`, `WeeklyReviewContext` carry `courseBrief` (`CourseReading::brief`), read through Training's `RaceCourseProvider`.
- The daily coach and the weekly review prompts get a "Le parcours de la course visée" section when the program targets a catalogued race.

## Tranche 17 — D+ par semaine (2026-12-28)

- `WeeklyGainPlan` (pure): weekly D+ from 50 % of the peak to the peak (held two weeks), then 60 % and 30 % race week; rounded to 50 m. Only for hilly or mountain courses (peak = `peakWeekGainMeters`).
- `ProgramGainWeeks` (Training read model): plan vs D+ run (activities, Monday-to-Sunday weeks). Program Profil tab: "D+ par semaine" chart; the weekly review gets the reviewed week's figures.

## Tranche 18 — Chercher sur Tracedetrail (2026-12-28)

- "Tracé depuis un lien" sheet: "Chercher « Race » sur Tracedetrail" opens a DuckDuckGo search limited to tracedetrail.fr (their own search is a map with no linkable address). Cadence fetches nothing itself.

## Tranche 19 — Pas de « D+ inconnu » sur route (2026-12-28)

- A road event without D+ shows "Route" (race page) or just its distance (objective and add-by-link sheets); only trail, cross and ultra events show the "—" of a missing D+ (`gainMissingMatters`, `eventFigures`).

## Tranche 20 — Suivre une course : alertes (2026-12-28)

- `RaceFollow` (tenant, edition): remembers the last registration status seen; `watch()` raises REGISTRATION_OPENED (not open → open), REGISTRATION_CLOSED (open → full/closed), RACE_SOON (once, ≤ 21 days; not when followed already that close). UNKNOWN changes nothing.
- `WatchFollowedRacesUseCase` runs at the end of every `races:sync` (and `races:watch`); follows of past or vanished editions are dropped. A corrected edition date moves follows and alerts.
- In-app only (no mail/push in Cadence): bell button on the race page, alerts strip on the search page (opening marks seen), red dot on the "Courses" tab (shared prop `raceAlerts`).
- Tables `race_follows`, `race_alerts`.

## Tranche 21 — Surveiller la synchro de nuit (2026-12-28)

- `SourceHealth` (pure): from a source's last passes — FAILING when the last passes failed, no pass ever succeeded, none succeeded for 36 h, or the last pass read 0 listings while it usually reads some; WARNING when it reads less than half its usual median (≥ 10), rejects over 20 %, or never ran.
- `SyncHealthView` feeds the sources screen (`health`, `problems` per source + a red banner), a "Synchro :" strip on the search screen for catalogue admins (`syncTroubles`), and `races:sync`'s output (`Health … FAILING: …`, in the scheduler log).

## Tranche 22 — Courses de préparation (2026-12-28)

- `PrepRaces` (pure): goal ≤ 12 km → 5 km up to the goal, 8 to 2 weeks before; ≤ 25 km → 35-75 %, 8-3 weeks; ≤ 45 km → 40-70 %, 10-4 weeks; beyond → 30-60 %, 12-4 weeks. Same terrain (road vs trail/ultra), within 80 km, the event closest to the middle of the range, 6 at most.
- `GET /races/prep?date&meters&trail&lat&lon` (JSON). Program page, Profil tab: "Courses de préparation", around the last place searched in "Courses" (localStorage); goal distance = catalogued event, else the race-time objective.
- Duplicates (V1 rule "± 1 day, < 2 km, close names") measured in prod: one likely pair out of 420 editions; a looser name rule would also merge Meudon/Clamart → kept the current rule (same name or contained, < 15 km).

## Tranche 23 — Météo (2026-12-28)

- Open-Meteo (free, no key, CC BY 4.0, credited). `GET /races/{id}/{date}/weather` (JSON, loaded after the page): forecast when the race is < 15 days away, else the normals at that date (10 past years, ± 3 days: mean max/min, share of days with ≥ 1 mm, mean max wind).
- `RaceWeather` (pure): normals for the 366 days from one history read, `forecastable`, French advice (heat ≥ 20/25 °C, cold ≤ 3 °C, rain ≥ 50 %, wind ≥ 30 km/h).
- `OpenMeteoWeather`: history read once per place (0.1°, ~7 s) then normals cached 180 days; forecasts cached 3 h; a failing service hides the block.

## Tranche 24 — Source Adeorun (2026-12-28)

- `AdeorunSource`: one calendar page per sync region (`calendrier.adeorun.com/region/{slug}`), data read from the page's embedded JSON (`__NEXT_DATA__`): place with coordinates (no geocoding), registration opening/closing, formats with distance, start time, price (fees included) and full/waitlist state. Running disciplines only (trail, urban trail, road, cross), formats ≥ 3 km.
- robots.txt: allowed without query strings, crawl-delay 10 s (respected between region pages). Its sales terms carry a generic "no reproduction" clause: kept for personal use, credited on the race page — decided by the owner on 2026-12-28.
- Coverage measured: 16 upcoming events (14 IDF, 2 Bretagne), 14 unknown to the catalogue; local run: 13 read, 12 new.

## Tranche 25 — Découverte via un agrégateur (2026-12-28)

- Decided by the owner: aggregators may be used to **discover** races, never as the source of their details. `FinishersDiscoverySource` (key FINISHERS, "Finishers (découverte)"): region page → department pages (`/ou-courir/europe/france/{region}/{department}`, allowed by robots.txt), their `__NEXT_DATA__` calendar → upcoming road/trail/cross races.
- A race the catalogue already has (same department, an edition within a day, a distinctive word in common) is skipped. Otherwise its Finishers page gives the official site (`event.links.website`, else registration), which `AnalyseRacePageUseCase` reads (robots.txt respected, AI extraction) → listing of source LINK, like "Ajouter par lien". An analysed duplicate is not re-added.
- `race_discoveries` remembers each lookup: ADDED never again; NO_WEBSITE / UNREADABLE retried after 30 days; FAILED the next night. At most `TRAILFINDER_DISCOVERIES_PER_NIGHT` (40) lookups a night, 3 s between Finishers pages.
- Sources screen (admins): "À ajouter à la main" — races spotted whose official site cannot be read (JavaScript site, no site, past edition shown), with their official link. Sync health ignores "read nothing" for this source.
