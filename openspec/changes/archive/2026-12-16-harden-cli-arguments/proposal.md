# Proposal: harden-cli-arguments

## Why

A security review found two gaps:

- `wp revision-rotation prune` cast `--post_id` and `--post_type` without checking them.
  `--post_id=`, `--post_id=0` or `--post_id=abc` became 0, and `--post_type=` became `''`,
  both meaning "everything". With dry-run off by default, a script run with an empty
  variable (`--post_id=$ID`) pruned every post of the site instead of one.
- Autosaves were excluded with the pattern `{id}-autosave-v%`, while the save hook relies on
  `wp_is_post_autosave()`, which matches `{id}-autosave`. Legacy autosaves without the `-v1`
  suffix could be deleted.

## What changes

- A new `CLI\PruneArguments` value object validates the command arguments: `--post_id` and
  `--batch-size` must be strictly positive integers written in digits, `--post_type` must not
  be empty. Any invalid value stops the command before anything is read or deleted.
- The autosave exclusion uses the `{id}-autosave%` pattern, the same match as
  `wp_is_post_autosave()`.

## Impact

- `src/CLI/Command.php`, `src/CLI/PruneArguments.php`, `src/Pruner.php`.
- Behaviour change: invocations that used to silently prune the whole site now fail.
  No API, option or hook change.
