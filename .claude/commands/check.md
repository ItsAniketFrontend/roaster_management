---
description: Run every code check and test, and fix what fails
---

Run the project's checks in this order and report the result of each:

```bash
./vendor/bin/pint --test
./vendor/bin/pest --parallel
npm run lint
npm run types
npm run test
npm run build
```

For each failure: find the cause, fix it in the code (not by loosening a rule, skipping a test or adding an ignore comment), and run that check again. If a fix would change behaviour described in BUSINESS_RULES.md or API.md, stop and ask first.

After `npm run build`, compare the chunk sizes with the budgets in FRONTEND.md and list any page over budget.

End with a short table: check, result, what was fixed.
