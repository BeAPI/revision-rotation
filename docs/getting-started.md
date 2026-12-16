# Getting started

## Requirements

- WordPress 6.8 or newer, single site or multisite.
- PHP 8.3 or newer.
- WP-CLI, recommended to preview and prune existing content.

## Install

From a release package, upload the plugin and activate it like any other plugin.

From source, install the Composer autoloader first. Without it, the plugin shows an admin notice
and does nothing:

```bash
cd wp-content/plugins
git clone https://github.com/BeAPI/revision-rotation.git
cd revision-rotation
composer install --no-dev
wp plugin activate revision-rotation
```

Activation alone changes nothing: until a policy is configured, WordPress keeps managing
revisions as before.

## Configure a first policy

A sensible starting point for editorial content keeps every revision of the last month, then one
per month for a year, then one per year:

```bash
wp option update revision_rotation_policies --format=json '{
  "default": { "keep_last": 5, "keep_within_days": 30, "keep_monthly": 12, "keep_yearly": 5 }
}'
```

On a post edited every day for three years, this keeps 44 revisions out of 1,095. See
[Retention policies](retention-policies.md) for how it is computed and for other examples, and
[Configuration](configuration.md) to set a different policy per post type.

From that moment, every save prunes the revisions of the saved post.

## Prune existing content

Deleted revisions cannot be restored. On an existing site:

1. Back up the database, or at least the `posts` and `postmeta` tables.
2. Preview what the policy would delete:

   ```bash
   wp revision-rotation prune --dry-run
   ```

3. Check the `kept` and `deleted` columns per post type. To look at one post in detail, compare
   its revisions screen with `wp revision-rotation prune --post_id=<id> --dry-run`.
4. Prune:

   ```bash
   wp revision-rotation prune
   ```

If you skip this step, the daily WP-Cron run does the same job in short runs, starting one day
after activation. See [When pruning runs](pruning.md).

## Next steps

- Exclude post types that need their full history, such as legal pages: [Configuration](configuration.md).
- On a large site or a site without traffic-driven WP-Cron: [When pruning runs](pruning.md).
- On a network: [Multisite](multisite.md).
