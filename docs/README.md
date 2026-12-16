# Revision Rotation documentation

Revision Rotation replaces the single revision count of WordPress with retention policies per
post type: keep recent work complete, then thin out older history like a backup rotation.

## For site owners and integrators

| Guide | Read it to |
| --- | --- |
| [Getting started](getting-started.md) | Install the plugin, write a first policy and prune an existing site safely. |
| [Retention policies](retention-policies.md) | Understand each rule, how they combine, and pick a policy (with worked examples). |
| [Configuration](configuration.md) | Set policies per post type, in the option or in code, and know how they interact with WordPress settings. |
| [When pruning runs](pruning.md) | Know what happens on save, every day through WP-Cron and on demand, and how to run it from a system cron. |
| [WP-CLI reference](wp-cli.md) | Use `wp revision-rotation prune` and read its report. |
| [Hooks reference](hooks.md) | Filter policies, tune or disable the daily run, and log what it did. |
| [Multisite](multisite.md) | Configure and prune a network. |
| [FAQ and troubleshooting](faq.md) | Find answers to common questions and diagnose unexpected results. |

## For contributors

| Guide | Read it to |
| --- | --- |
| [Contributing](contributing.md) | Set up the development environment, run the test suites and quality tools, and change the specification. |

The behaviour described here is specified in [`openspec/specs/`](../openspec/specs/), and every
scenario there is covered by a test. When this documentation and the specification disagree, the
specification wins: please open an issue.
