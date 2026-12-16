# Tasks: add-scheduled-pruning

## 1. Batch pruning
- [x] 1.1 `BatchPruner`: start cursor, stop condition, last visited parent, completed flag

## 2. Scheduled pruning
- [x] 2.1 Schedule on `init` when missing, unschedule on deactivation
- [x] 2.2 Scheduled run: enabled filter, policy check, lock, time budget, cursor, follow-up event
- [x] 2.3 `revision_rotation_scheduled_run` action
- [x] 2.4 Uninstall removes the cursor and lock options

## 3. Verification
- [x] 3.1 One PHPUnit test per scenario (`ScenarioCoverageTest`)
- [x] 3.2 README: scheduled pruning, opt-out, system cron alternative

## 4. Close
- [ ] 4.1 Archive this change once the pull request is merged
