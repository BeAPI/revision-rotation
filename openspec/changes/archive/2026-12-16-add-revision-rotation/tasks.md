# Tasks: add-revision-rotation

## 1. Retention engine
- [x] 1.1 `Policy` value object with strict validation
- [x] 1.2 `Retention::select()` pure selection (last, within, daily, weekly, monthly, yearly)

## 2. Configuration
- [x] 2.1 `Policies::for_post_type()` (option, default, per post type, `false`, filter)
- [x] 2.2 Settings removed on uninstall, every site of a network

## 3. Pruning
- [x] 3.1 Lift the native limit for managed post types, never re-enable disabled revisions
- [x] 3.2 Prune on `_wp_put_post_revision`, autosaves skipped
- [x] 3.3 `Pruner::prune_post()` with dry run, undated revisions kept, failures reported

## 4. Batch pruning
- [x] 4.1 `BatchPruner` (validation, ID cursor, totals per post type)
- [x] 4.2 `wp revision-rotation prune` command

## 5. Verification
- [x] 5.1 One PHPUnit test per scenario, enforced by `ScenarioCoverageTest`
- [x] 5.2 wp-env, single site and multisite suites, CI on WordPress 6.8 and latest stable (PHP 8.3)
- [x] 5.3 `openspec validate --all --strict` in CI

## 6. Close
- [x] 6.1 Archive this change once the pull request is merged (`openspec archive add-revision-rotation`)
