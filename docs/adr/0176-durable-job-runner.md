# ADR-0176: The durable job runner

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-21\
**Depends on:** ADR-0028, ADR-0055, ADR-0057, ADR-0058, ADR-0175

## Context

ADR-0055 named the one-step durable-job executor and left the shared claim
loop, lease handling and WP-Cron/WP-CLI triggers to a later decision. Step 1
(ADR-0175) makes the durable job store the runner for the scanner: every scan
stage is a durable job kind, each slice is bounded in time and memory, and the
store counts every claim as one attempt with a ceiling of ten. ADR-0057 and
ADR-0058 also left runtime triggers and the shared loop to a separate decision.

The job-kind vocabulary is also repeated in the handler registry, the database
store and the execution contract, so adding a kind would require editing
several hard-coded lists.

## Decision

1. **One runner.** `Free_Library_Durable_Job_Runner` is the shared worker loop
   for WP-Cron and WP-CLI, and remains the only runner mechanism for step 1 and
   after. There is no fourth queue or worker.
2. **Triggers.** The triggers are one WP-Cron single-event hook,
   `free_library_run_durable_jobs`, and the WP-CLI worker
   `wp free-library jobs work [--seconds=<n>]`. A status command,
   `wp free-library jobs status`, prints counts by kind and state from a
   bounded read. The command namespace stays `free-library`.
3. **The wake.** `Free_Library_Durable_Job_Runner::wake()` wants the event at
   `time()`. When no event for `free_library_run_durable_jobs` is pending it
   schedules `wp_schedule_single_event( time(), 'free_library_run_durable_jobs' )`.
   When a pending event is later than the wanted time it unschedules that event
   with `wp_unschedule_event` and schedules the earlier one; an event at or
   before the wanted time is left. WordPress treats a same-hook event within
   ten minutes as a duplicate, so moving the event is the way to bring new work
   forward. Failed schedule calls are checked: when replacing a later event
   fails, the old timestamp is scheduled again, `wake()` returns false, and the
   trigger reports a failure that leaves no event pending. After scheduling,
   `wake()` calls `spawn_cron()`, WordPress's own loopback to `wp-cron.php`,
   only when `DISABLE_WP_CRON` is not true: `spawn_cron()` itself does not
   honour that constant, while scheduling still happens so a host's real cron
   or the CLI worker can run the event. There is no custom loopback route and
   no new authentication. A site without the verified source schema schedules
   nothing.
4. **No lease renewal, one claim at a time, with checkpoint continuation and
   yield.** A tick or CLI step claims one job at a time with a 300-second lease
   and checks its time budget (20 seconds for a tick, the CLI's `--seconds`,
   default 300) and memory budget (what the process uses when it starts, plus
   half of what `memory_limit` leaves, or 128 MiB when unlimited) before every
   claim, so no claimed job waits behind other jobs in a
   batch. Before every claim the runner reads pending work; if nothing is due
   now it stops claiming. When work is due, before its first claim it ensures
   one fallback single event at `now + lease + 30` seconds through a callable
   the trigger passes in, using the same keep-or-pull-forward rule. A failed
   arming claims nothing and returns `state: unavailable` with reason
   `scheduling_failed` and the counts so far. An unusable or unavailable claim
   result likewise returns `state: unavailable` with the accumulated counts,
   while a valid empty claim list ends the loop. After a returned run,
   settlement schedules the earliest remaining time, clamped to now, and does
   nothing when no work remains, leaving any pending event alone. Bringing
   work forward moves a later event: settlement unschedules that event,
   schedules the earlier replacement, and restores the old timestamp if
   scheduling fails, though that restore can fail too. A refused schedule
   succeeds when a pending event now exists at or before the wanted time,
   because a contender's event serves. An empty settlement removes no event,
   and a concurrent `wake()` that wrote an event at or before the wanted time
   is preserved by that event. A leftover fallback costs at most one idle
   tick, which finds nothing due, arms nothing and schedules nothing, so the
   chain ends. A tick that finds the lock held re-arms the fallback before
   returning. If `run()` throws, the trigger schedules the 300-second retry
   and reports a scheduling failure through `finish_scheduling` before the
   original exception propagates. Expired
   lease recovery names the claimable kinds, so a lease of a kind without a
   handler stays leased and cannot block registered work. A checkpoint result
   leaves the job leased with a new revision, so the runner continues that job
   with the returned envelope and the same raw lease token, step after step
   while the lease still allows; each step is one executor call. When the run
   budget is spent while the job is still at a checkpoint and its attempt is
   below `max_attempts`, the runner releases it through the store's `retry`
   with a one-second delay, counted as `yielded`, so a later claim resumes it
   from its checkpoint. Each release costs one attempt on the next claim, so
   handlers keep a job's steps within one run or chain slices as new jobs. On
   the final permitted attempt `attempt = max_attempts`, where `retry` would
   refuse the release, the runner continues the job past the budget while the
   lease is still active: the budget governs new claims and non-final
   checkpoints, and the lease is the hard limit. A step that overruns its lease
   is refused by the executor and the store, both of which check
   `lease_expires_at > now` before writing, and its job is recovered and
   retried within its attempts. Long work is cut into chained slices instead
   of one long step. Lease renewal is reconsidered only if a job kind needs a
   single step longer than the lease.
5. **Chained slices are new jobs.** Because the store counts every claim as an
   attempt and caps attempts at ten, a slice ends by enqueuing the next slice
   as a new job whose payload carries its identifying facts, such as the scan
   and cursor. The store's idempotency fingerprint makes a re-enqueue of the
   same slice return the existing job.
6. **One runner at a time, cron and CLI.** A tick and a CLI worker take the
   same MySQL named lock through `GET_LOCK`, scoped to the site's table prefix.
   A tick uses a zero timeout, returns at once when the lock is held, and
   re-arms the fallback before returning. `jobs work` waits up to 60 seconds
   for the lock and refuses with a clear message if it cannot get it. The lock
   is held from before runner composition until after settlement, so claims,
   fallbacks and settlement are serialised across both triggers. `jobs work`
   exits with an error when the run reports `scheduling_failed` or when the
   continuation cannot be scheduled.
7. **Composition is lazy.** Bootstrap requires the runner and its trigger and
   registers only the cron listener and the CLI command. The listener composes
   the store, registry and executor inside the callback and only when the source
   schema is installed and verified at its current version; otherwise it returns without
   scheduling. Nothing is scheduled at activation, upgrade or start-up. Only
   `wake()`, the fallback the runner ensures before its first due claim (or a
   lock-held tick re-arms), or settlement of remaining work schedules an
   event.
8. **Handlers are composed explicitly.** The runner's registry is built from an
   explicit list of handler factories in one method. This part ships the list
   with `source_discovery` as its first registered kind; its factory composes
   the server-folder roots reader, source registry and configuration store,
   scan store, enumerator and an enqueue port for the next slice, and remains
   registered when no source roots are configured so queued jobs fail their
   sessions plainly. A discovery job that ends without a successor, including a
   retry on its last attempt, also ends its scan session, so no source stays
   claimed by a scan that nothing continues. A worker killed on the last attempt
   cannot do that, so starting a scan first looks for a pending job of the source
   and replaces an open scan that has none. An operator can also cancel an open
   scan. The source folders are touched only when a slice runs, never when the
   runner is composed. Each slice applies at
   least one page before it checks its time and memory budget. A session that
   ended before its first page touched no object and does not count as a later
   scan. Analysis, enrichment and apply handlers arrive after it. No filter or
   action lets other code add handlers.
9. **Kinds in one place.** The handler registry, the database store (claim
   allowlist, source-ownership checks and row normalisation) and the execution
   contract read the job kinds and source ownership from the source boundary
   contract's declared vocabulary. Adding a kind is one edit there plus its
   payload schema. The claim request accepts up to the number of declared kinds
   instead of a fixed cap of four. No new job kinds are added here.
10. **Payload versions stay claimable until retired.** A kind's registered
    handlers must cover every payload version of that kind that may still be
    queued or leased. A payload version is retired only after all its jobs are
    finished, cancelled or migrated. Until then, an unsupported queued job can
    fail a claim: the runner reports the claim failure as an unavailable run
    (decision 4) and the trigger retries after 300 seconds. An expired leased
    job whose payload version has no handler fails recovery while the row is
    read, before any claim, so the job stays leased rather than queued. The
    cron tick logs each unavailable pass with its reason, `jobs work` prints
    the reason code, and `jobs status` shows counts by kind and state, not
    individual jobs. A run that throws schedules the same retry before the
    exception propagates. The store is not changed to skip versions lacking
    a handler.

## Consequences

- WP-Cron and WP-CLI share one bounded loop, one result mapping and one set of
  attempt and lease rules.
- An abrupt process exit, as opposed to a thrown exception, in either of two
  short windows leaves no runner event: after WordPress consumes the event and
  before the fallback is armed, and between unscheduling a later event and
  scheduling its replacement. Queued or leased work then waits for the next
  `wake()` or a `jobs work` pass. If this shows in practice, an hourly
  safety-net event is the remedy.
- The store gains a bounded pending-work read returning the earliest time among
  queued and retry-wait `available_at` and leased `lease_expires_at` for the
  requested kinds, and a bounded status aggregate; both are read-only. A full
  25-row recovery batch or any still-leased claimable job also counts as
  remaining work.
- A failed or malformed pending read, a failed claim result or a failed
  fallback arm returns `state: unavailable` with the run's counts (reason
  `scheduling_failed` for arming); the trigger then schedules one bounded
  retry event 300 seconds later, moved earlier from any later pending event and
  left alone when a pending event is already at or before that time.
- The runner reports recovered, claimed, completed, checkpointed, yielded,
  retried, failed, quarantined and cancelled outcomes, plus unhandled
  executor-step errors, and whether work remains with the earliest pending
  time.
- Claims take one job at a time. Before each claim the runner reads pending
  work and stops when nothing is due; due work ensures one fallback event at
  `now + 330` seconds before the first claim. A leftover fallback costs at most
  one idle tick. Empty settlement does nothing and leaves the pending event
  alone; settlement that brings work forward unschedules a later event before
  scheduling its replacement, restores the old timestamp if scheduling fails
  (the restore can fail too), and treats a refused schedule as success when a
  contender event is now pending at or before the wanted time. The trigger
  reports a failure with no event pending at the end.
- A tick and `jobs work` share one named runner lock held from before
  composition through settlement; `jobs work` waits up to 60 seconds, while a
  tick that finds the lock held re-arms the fallback and returns at once.
- `job_recovery_request` names a required `kinds` list validated against the
  declared vocabulary with the claim cap; recovery selects only those kinds and
  the runner skips recovery when it has no claimable kinds.
- Deactivation clears `free_library_run_durable_jobs` with the other plugin
  hooks; uninstall already clears every `free_library_*` hook.
- Normal start-up constructs no store, registry, executor or runner, and
  schedules nothing.

## Rejected alternatives

- **Add lease renewal now:** renewal only helps a single step that runs longer
  than the lease. Chained slices keep every step short; pending is revisited
  when a kind needs a longer step.
- **Use a custom loopback HTTP endpoint for the wake:** it would add a route,
  authentication and surface for no gain over WordPress's `spawn_cron()`.
- **Let a tick and CLI worker run concurrently under a load-only lock:**
  concurrent claims are safe, but fallback scheduling and settlement need one
  active runner and one lock, so the CLI worker waits for the same lock as a
  tick.
- **Keep hard-coded kind lists beside the contract:** duplicates drift. The
  contract's declared vocabulary is the one authority.
- **Let a filter add handlers:** runtime composition stays explicit; a filter
  would widen who can register execution code.
