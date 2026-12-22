---
description: Check a page or feature against the frontend and backend performance targets
argument-hint: "[page, route or feature, e.g. roster week grid]"
---

Check the performance of: $ARGUMENTS
If nothing is named, check the files changed on this branch compared with main.

Frontend (targets in FRONTEND.md):
- Bundle: is the page code-split, and are heavy libraries (charts, dnd-kit, Excel) loaded only where needed? Report the page's gzip size against the budget.
- Rendering: unnecessary re-renders (rows not memoised, unstable props or keys, context holding fast-changing data); long lists not virtualised; layout reads in loops; animations on properties other than transform and opacity.
- Data: Inertia props limited to needed fields; partial reloads after changes; deferred props for slow, non-essential data.
- Feel: optimistic updates where FRONTEND.md calls for them; skeletons instead of spinners.

Backend (targets in SCALABILITY.md):
- N+1 queries (run the feature tests with lazy loading prevented), unbounded queries, missing indexes (run EXPLAIN on the main queries), work that should be queued, missing or wrong cache invalidation, missing tenant filter.

Report each finding with file and line, the likely cost, and the fix. Fix clear problems directly; ask before changes that alter behaviour or the schema.
