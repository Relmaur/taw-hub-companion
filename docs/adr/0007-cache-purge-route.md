# ADR 0007: a signed route that clears the site's page caches

- **Status:** Accepted (accepted when the owner releases 0.5.1)
- **Date:** 2026-12-28
- **Deciders:** the owner; TAW umbrella session (author)
- **Tags:** companion-plugin, cache, deploy, security
- **Plan:** umbrella `docs/plans/taw-fleet-rollout.md`, Milestone 3

## Context

After a deploy, a page cache keeps showing the old pages until someone clears it by hand. taw-fleet's rollout
deploys every client site on one approval, so that step is left over once per site. The sites have no SSH access to
rely on, and `proc_open` is off on their host, so the companion is the way in. ADR-0005 requires a new ADR for any
inbound route the client relies on.

## Decision

1. **One route, `POST /cache/purge`**, behind the same signature guard as the others (ADR-0003, unchanged).
2. **No parameters.** It clears the whole site's page caches. Some layers read a path as a pattern, so none is taken
   from a request, not even a signed one.
3. **On by default.** It deletes nothing that isn't rebuilt from the site, and only a trusted key can ask. Publishing
   is opt-in (ADR-0006) because it writes content; this doesn't.
4. **Every layer found**, through its public function or action. WPMU DEV hosting's cache is asked
   directly only without Hummingbird, which clears it itself. The `taw_hub_companion_cache_layers` filter adds others, so no
   host is required.
5. **Never the object cache.** `ReplayStore` keeps the used nonces there when it's persistent. Flushing it would
   let a captured request run twice inside its time window.
6. **The answer says what happened**, layer by layer. The client still checks the home page: a cleared cache answers
   its first visit without a hit. Hummingbird reports nothing back, so that check is the proof.

## Trade-offs

- Clearing everything makes the next visits slower for a moment. Clearing single URLs would miss pages that share
  the changed templates.
- A trusted key could ask again and again and slow the site down. The same key can already ask for heavier work.

## Consequences

- Companion 0.5.1, a patch on purpose: themes require `^0.5`, which wouldn't accept 0.6.
- Older companions answer 404; taw-fleet then asks the person to clear the cache, as before.
- The signing vectors gain this route, copied to taw-fleet.
