---
description: Run every code check and test, and fix what fails
---

Run the project's checks in this order and report the result of each:

```bash
npm run check          # Vite+: Oxlint and Oxfmt
npm run types:check    # TypeScript
composer test          # Pint check, PHPStan, Pest
npm run build
```

`composer run ci:check` runs the first three together, as CI does. If `php` or `composer` isn't found on Windows, add `%USERPROFILE%\.config\herd\bin` to PATH.

For each failure: find the cause, fix it in the code (not by loosening a rule, skipping a test or adding an ignore comment), and run that check again. `npm run check:fix` and `composer lint` fix formatting. If a fix would change behaviour described in BUSINESS_RULES.md or API.md, stop and ask first.

After `npm run build`, compare the chunk sizes with the budgets in FRONTEND.md and list any page over budget.

End with a short table: check, result, what was fixed.
