# How we work

## Branches and pull requests

- `main` is always deployable and deploys to staging automatically. Nobody pushes to it directly.
- Create a branch per task: `feature/roster-grid`, `fix/short-rest-across-weeks`, `chore/upgrade-inertia`.
- Open a pull request into `main`. It needs passing CI and one approving review.
- Keep pull requests small enough to review in one sitting. Split large features behind a feature flag if needed.
- Squash-merge. The squashed message follows the commit format below.

## Commit messages

[Conventional Commits](https://www.conventionalcommits.org/):

```
feat(roster): add drag to swap shifts
fix(rules): check short rest across week boundaries
chore(deps): update laravel/framework
docs: explain auto-fill scoring
```

Types: `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `perf`, `style`.

## Code standards

**PHP**
- `declare(strict_types=1);`, typed properties, parameters and return types.
- Format with Laravel Pint (`composer lint`). PHPStan (Larastan) must pass (`composer types:check`).
- Controllers stay thin: validate with a Form Request, authorise with a Policy, call an Action or the `app/Rostering` engine, return an Inertia page or Resource.
- Business rules only in `app/Rostering`. Don't repeat a rule in a controller or in React.
- Use enums (`app/Enums`) for statuses and kinds, never bare strings.
- Every query on company data goes through a model with `BelongsToCompany`. Raw queries must filter by `company_id` explicitly.

**TypeScript and React**
- Strict TypeScript; no `any` without a comment explaining why.
- Vite+ lint (Oxlint) and format (Oxfmt) must pass: `npm run check`, fix with `npm run check:fix`.
- Pages in `resources/js/pages`, shared parts in `resources/js/components` (shadcn/ui parts in `components/ui`).
- Times: format with the helpers in `resources/js/lib/time.ts`, always in the branch time zone.
- Every control reachable by keyboard, with a visible focus state and a label.

**Database**
- Every schema change is a new migration; never edit a migration that has been merged.
- Migrations must work with the previous release's code (zero-downtime deploys): add columns first, remove them in a later release.
- Add indexes for every foreign key and every column used in a `where` on large tables.

## Tests

- Pest for PHP; Vitest (through Vite+) for TypeScript once the first frontend tests are added.
- Every rule in [BUSINESS_RULES.md](BUSINESS_RULES.md) has unit tests in `tests/Unit/Rostering`, including edge cases: overnight shifts, week boundaries, different time zones, closed days.
- Every controller action has feature tests for: the happy path, validation errors, and a user from **another company** getting 403 or 404.
- Run before pushing:

```bash
composer run ci:check   # npm run check, npm run types:check, then Pint, PHPStan and Pest
npm run build
```

## Pull request checklist

- [ ] Tests added or updated, and passing
- [ ] No business rule outside `app/Rostering`
- [ ] Tenant isolation covered for new models and routes
- [ ] Policies on new routes
- [ ] Works on a 360px-wide phone screen and in dark mode
- [ ] Migrations safe for zero-downtime deploys
- [ ] Docs updated if behaviour changed ([BUSINESS_RULES.md](BUSINESS_RULES.md), [API.md](API.md), [DATABASE.md](DATABASE.md))

## Secrets

- Never commit `.env`, keys, or client data exports. `.env.example` lists every variable with a safe placeholder.
- Real client rosters used for testing go in the seeder only after the client agrees, and never with phone numbers or emails.
