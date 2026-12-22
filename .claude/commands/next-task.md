---
description: Build the next unchecked ROADMAP item (or the one named) end to end
argument-hint: "[optional: roadmap item text]"
---

Build one roadmap item for ShiftGrid.

Item: $ARGUMENTS
If no item is given, take the first unchecked item in ROADMAP.md, in phase order.

Steps:
1. Read CLAUDE.md, then the documents the item touches: PRD.md for scope, BUSINESS_RULES.md for rules, DATABASE.md for tables, API.md for routes, FRONTEND.md for screens, SCALABILITY.md for queries, caching and jobs.
2. If the screen exists in the prototype (index.html, style.css, script.js, or prototype/), open it and match its layout, wording and behaviour.
3. Say in a few lines what you will build and which files you will add or change. If a document leaves a real question open, ask before writing code.
4. Build it on a new branch named `feature/<short-name>`:
   - Rules only in app/Rostering. Models use BelongsToCompany. Every route has a policy.
   - Frontend: tokens and components from FRONTEND.md, loading, empty and error states, optimistic updates where FRONTEND.md calls for them, works at 360px and in dark mode.
   - Backend: bounded, eager-loaded queries with indexes; slow work queued (SCALABILITY.md).
5. Write tests: unit tests for rules, feature tests for each route including a user from another company being refused.
6. Run the checks from /check and fix anything that fails.
7. Update the documents if behaviour changed, and tick the item in ROADMAP.md.
8. Commit with a Conventional Commits message. Don't push or open a pull request unless asked.
9. Report what was built, what was tested, and anything left open.
