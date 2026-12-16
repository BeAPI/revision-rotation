# Proposal: fix-scheduler-lock-ownership

## Why

Review of the scheduled pruning found two gaps in the per-site lock:

- A stale lock was taken over with `update_option()`, without checking that it was still stale:
  two runs that both saw the expired lock could both continue.
- The lock was released with an unconditional `delete_option()`: a run that outlived the
  timeout could delete the lock of the run that took it over.

## What changes

- A stale lock is taken over with a compare-and-swap `UPDATE ... WHERE option_value = <stale value>`:
  only one run can win it.
- A run releases the lock only if it still holds the value it wrote.

## Impact

- `src/Scheduler.php` only. No API, option or hook change.
