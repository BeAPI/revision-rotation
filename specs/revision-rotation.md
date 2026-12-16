# Revision Rotation : plan de la v0.1

> Plan de branche (`beapi-feature-plan`). Il ne doit pas atteindre `main` : supprimer ce
> fichier dans le dernier commit de la branche, après relecture. Le contenu durable
> (modèle de rétention, configuration, commandes) est repris dans le `README.md`.

## 1. Contexte

WordPress ne sait que limiter le **nombre** de révisions (`WP_POST_REVISIONS`, filtre
`wp_revisions_to_keep`), par contenu. Sur les gros sites, on subit deux défauts :

- sans limite, `wp_posts` grossit sans fin (des centaines de révisions par page) ;
- avec une limite basse, on perd l'historique ancien, utile pour retrouver un état d'il y a 6 mois.

Le besoin : une rétention par paliers comme une rotation de sauvegardes (GFS) : tout garder
sur les N derniers jours, puis une révision par jour, semaine, mois, année. Et des réglages par
type de contenu.

Concurrence relevée : WP Revisions Control (nombre max par type), Revision Retention d'Acato
(N dernières + âge max, WP-CLI, aperçu), Time-based Revision Cleanup (durée unique). Aucun ne
propose de paliers.

## 2. Modèle de rétention

Une **politique** est un ensemble de règles cumulatives. Une révision est supprimée si
**aucune** règle ne la garde. La sémantique est celle de `restic forget`, documentée et éprouvée :

| Règle | Effet |
| --- | --- |
| `keep_last` | Les N révisions les plus récentes. Minimum 1 : la plus récente reflète le contenu courant. |
| `keep_within_days` | Toutes les révisions de moins de N jours. |
| `keep_daily` | Pour les N jours les plus récents **qui ont des révisions**, la plus récente de chaque jour. |
| `keep_weekly` | Idem par semaine ISO (lundi). |
| `keep_monthly` | Idem par mois calendaire. |
| `keep_yearly` | Idem par année. |

Choix structurants :

- **Compter les seaux qui ont des révisions** plutôt que des périodes calendaires glissantes. Un contenu
  modifié une fois en 2019 garde cette révision. C'est le comportement attendu d'un historique, et cela
  évite des suppressions massives sur les contenus peu modifiés.
- **Seaux en fuseau du site** (`wp_timezone()`), pour que « un par jour » corresponde au jour de l'éditeur.
- **La plus récente du seau** est gardée. Une révision gardée par le palier mensuel l'était déjà par le
  palier quotidien : la rotation ne fait pas « sauter » les révisions d'un palier à l'autre.
- Le mode « nombre seul » (équivalent WP Revisions Control) = `keep_last` sans autre règle.

Exemple de la demande initiale : `keep_last: 5, keep_within_days: 30, keep_monthly: 12, keep_yearly: 5`.

## 3. Exigences (EARS)

- **E1.** LE SYSTÈME DOIT résoudre une politique par type de contenu : entrée du type, sinon `default`,
  sinon aucune.
- **E2.** TANT QU'aucune politique ne s'applique à un type, LE SYSTÈME DOIT laisser WordPress gérer ses
  révisions sans rien modifier. Activer le plugin sans configuration ne supprime rien.
- **E3.** SI la configuration d'un type est invalide (règle inconnue, valeur négative, `keep_last` < 1),
  ALORS LE SYSTÈME DOIT ignorer la politique, signaler l'erreur (`_doing_it_wrong`) et ne rien supprimer.
- **E4.** QUAND une politique s'applique à un type, LE SYSTÈME DOIT lever la limite native
  (`wp_revisions_to_keep` = -1) pour que le cœur ne supprime pas ce que la politique garde.
- **E5.** SI les révisions sont désactivées (`wp_revisions_to_keep` = 0), ALORS LE SYSTÈME NE DOIT PAS les
  réactiver.
- **E6.** QUAND une révision est enregistrée, LE SYSTÈME DOIT appliquer la politique aux révisions du
  contenu parent.
- **E7.** LE SYSTÈME NE DOIT JAMAIS supprimer ni compter une sauvegarde automatique (autosave).
- **E8.** LE SYSTÈME DOIT supprimer via `wp_delete_post_revision()` (hooks, méta, cache).
- **E9.** QUAND `wp revision-rotation prune` est lancé, LE SYSTÈME DOIT traiter les contenus par lots à
  curseur d'ID (`--batch-size`), filtrables par `--post_type` / `--post_id`, et rendre un récapitulatif
  par type (`--format`).
- **E10.** QUAND `--dry-run` est passé, LE SYSTÈME DOIT produire le même récapitulatif sans rien supprimer.
- **E11.** SI une suppression échoue, ALORS LE SYSTÈME DOIT la compter en échec et la commande DOIT sortir
  en erreur.

## 4. Configuration

Option `revision_rotation_policies` (une par site en multisite), surchargeable par le filtre
`revision_rotation_policy( ?Policy $policy, string $post_type )` :

```php
array(
	'default'    => array( 'keep_last' => 5, 'keep_within_days' => 30, 'keep_monthly' => 12, 'keep_yearly' => 5 ),
	'post_types' => array(
		'page'    => array( 'keep_last' => 20 ),
		'product' => false, // Comportement natif.
	),
)
```

Pas d'interface d'administration en v0.1 : les sites visés sont configurés par code (mu-plugin, filtre)
ou WP-CLI (`wp option update ... --format=json`).

## 5. Exécution et performance

- **À l'enregistrement** (`_wp_put_post_revision`) : un seul contenu, une requête légère
  (`ID`, `post_date_gmt`, sans le contenu des révisions), puis les suppressions.
- **WP-CLI** : rattrapage du stock existant. Curseur `post_parent > X` (stable pendant les suppressions,
  contrairement à `OFFSET`), `wp_cache_flush_runtime()` entre lots, `--url` respecté en multisite.
- **Vieillissement sans édition** : une révision passe du palier « 30 jours » au palier mensuel sans que
  le contenu soit modifié. Sans cron, elle n'est purgée qu'à la prochaine édition ou au prochain `prune`.
  Le cron est prévu au lot 2.

## 6. Hors périmètre v0.1

- Cron de purge planifiée (lot 2).
- Écran de réglages (lot 3, si un besoin hors grands comptes émerge).
- Purge réseau en une commande : boucle shell sur `wp site list` en attendant.
- Révisions de métadonnées hors cœur, restauration de révisions supprimées.

## 7. Impact documentaire et ADR

- `README.md` : modèle, configuration, commandes, matrice de support et choix d'outillage.
- Pas de dépendance de production, pas de table, pas de `config/` : aucun ADR déclenché.

## 8. Découpage

1. **PR 1 (cette PR)** : squelette, moteur, purge à l'enregistrement, `wp revision-rotation prune`,
   wp-env, PHPUnit, CI.
2. **PR 2** : cron par lots (Action Scheduler non requis : WP-Cron + curseur en option), verrou anti-concurrence,
   journalisation.
3. **PR 3** : `readme.txt`, packaging et publication wordpress.org (`beapi-wp-plugin-release`).

## 9. Plan de test

| Exigence | Test |
| --- | --- |
| Paliers, fuseau, semaines ISO, cumul (moteur) | `tests/php/RetentionTest.php` (PHPUnit) |
| E1, E2, E3, filtre | `tests/php/PolicyTest.php` |
| E4 à E8 | `tests/php/PrunerTest.php` (intégration, base de test) |
| E9 à E11 | Manuel sur site jetable : `prune --dry-run`, `--format=json`, `--batch-size=0`, type sans politique |

Matrice CI : WordPress 6.8 (minimum) et dernière stable, sous PHP 8.3 (minimum).

## 10. Risques et retour arrière

- **Suppression irréversible.** Pas de retour arrière sur des révisions supprimées : `--dry-run` d'abord,
  sauvegarde de la base avant le premier `prune` sur un stock existant.
- **Première édition après activation** : purge le stock du contenu édité seulement, pas de pic global.
- **Gros stock** : le premier `prune` peut supprimer des millions de lignes. Le lancer hors pointe,
  `OPTIMIZE TABLE` ensuite si l'hébergeur le permet.
