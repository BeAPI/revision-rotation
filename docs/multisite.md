# Multisite

Everything in Revision Rotation is per site: policies, the daily event, the cursor and the lock
live in each site's options and cron. Sites never prune each other's content.

## Activation

Network activation and per-site activation both work. With network activation, WordPress does
not run activation code on each site; the plugin does not need it. Each site schedules its daily
event on its first request after activation, for one day later.

## Policies

The `revision_rotation_policies` option is a site option, not a network option. Set it per site:

```bash
wp option update revision_rotation_policies --format=json --url=https://site.example/blog/ '{
  "default": { "keep_last": 5, "keep_within_days": 30, "keep_monthly": 12, "keep_yearly": 5 }
}'
```

Same policy on every site:

```bash
wp site list --field=url | xargs -I {} wp option update revision_rotation_policies --format=json --url={} \
  '{"default":{"keep_last":5,"keep_within_days":30,"keep_monthly":12,"keep_yearly":5}}'
```

To enforce one policy across the network from code, including sites created later, use the
[`revision_rotation_policy`](hooks.md#revision_rotation_policy) filter in a must-use plugin. It
runs on every site and wins over the option:

```php
<?php
/**
 * Plugin Name: Network revision policy
 */

use BeAPI\RevisionRotation\Policy;

add_filter(
	'revision_rotation_policy',
	static fn( ?Policy $policy ): Policy => $policy ?? new Policy( keep_last: 5, keep_within_days: 30, keep_monthly: 12, keep_yearly: 5 )
);
```

This example keeps a site's own policy when it has one, and applies the network default
otherwise.

## Pruning

- On save: per site, as on a single site.
- Daily run: each site runs its own event, with its own time budget and lock. The WP-Cron of a
  site only runs when that site gets requests, so prefer a system cron that runs due events on
  every site:

  ```cron
  */5 * * * * cd /var/www/network && wp site list --field=url | xargs -I {} wp cron event run --due-now --quiet --url={}
  ```

- Command: it prunes the site selected by `--url` (the main site without it). Loop over the
  sites to prune the network:

  ```bash
  wp site list --field=url | xargs -I {} wp revision-rotation prune --dry-run --url={}
  ```

## Deactivation and uninstall

- Network deactivation clears the daily event of the site where it runs (usually the main site).
  The other sites keep their event: WP-Cron still fires it every day, but nothing listens to it
  anymore, so it does nothing. It is removed on uninstall, and reused if the plugin is activated
  again.
- Uninstall removes the policies, the cursor, the lock and the daily event on every site of the
  network. Revisions already deleted are not restored.
