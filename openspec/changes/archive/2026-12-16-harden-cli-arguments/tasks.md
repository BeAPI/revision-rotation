# Tasks: harden-cli-arguments

## 1. CLI
- [x] 1.1 Validate `--post_id`, `--post_type` and `--batch-size` before building the pruner

## 2. Autosaves
- [x] 2.1 Exclude every revision named `{id}-autosave*`

## 3. Verification
- [x] 3.1 One PHPUnit test per new scenario
- [x] 3.2 E2E check that a malformed `--post_id` deletes nothing
