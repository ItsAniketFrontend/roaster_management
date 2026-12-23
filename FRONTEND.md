# Frontend: design and performance

The admin app and the employee PWA must feel **instant** and look **polished**. This document sets the visual system, the performance budgets, and the techniques that keep both. The HTML prototype in `prototype/` is the visual reference.

## Stack

| Concern | Choice |
|---|---|
| Framework | React 19 + TypeScript (strict), rendered through Inertia.js 3 |
| Build, lint, format | Vite+ (`vp`): Vite build with code splitting per page, Oxlint, Oxfmt |
| Styling | Tailwind CSS 4, design tokens as CSS variables |
| Components | shadcn/ui (Radix primitives) from the Laravel React starter kit, restyled with our tokens |
| Icons | lucide-react, imported one icon at a time |
| Drag and drop | dnd-kit |
| Long lists | @tanstack/react-virtual |
| Animation | CSS transitions first; Motion (framer-motion) only for layout animations such as moving a shift |
| Dates and time zones | date-fns + date-fns-tz (never Moment) |
| Charts (reports) | Recharts, loaded only on the reports page |
| PWA | vite-plugin-pwa (Workbox) |

Don't add a UI library, state library or date library beyond this list without a decision in [DECISIONS.md](DECISIONS.md).

## Visual design

### Character
Confident and clean: a strong cobalt sidebar, warm off-white background, bold shift colours that can be read at a glance, generous spacing, and rounded cards. It should look like a modern product, not a spreadsheet.

### Type
- Font: **Outfit** (400, 500, 600, 700, 800), self-hosted as a variable WOFF2 file with `font-display: swap`. Don't load it from Google Fonts in production.
- Scale (rem): 0.75 · 0.8125 · 0.875 (body) · 1 · 1.125 · 1.375 · 1.75 · 2.25.
- Numbers in tables and totals use `font-variant-numeric: tabular-nums`.

### Colour tokens
Defined once in `resources/css/tokens.css` as CSS variables, with light and dark values, and mapped into Tailwind's theme.

The variables use shadcn/ui's names so the kit's components pick them up: `--bg` below is `--background`, `--ink` is `--foreground`, `--soft` is `--secondary`, `--muted` and `--accent` (text on it: `--muted-foreground`), `--line` is `--border` and `--input`, `--danger` is `--destructive`. `resources/css/app.css` maps them into Tailwind, so use classes such as `bg-background`, `text-muted-foreground`, `bg-shift-morning text-shift-morning-foreground`, `border-shift-duty-border` and `bg-badge`. Never write a hex value in a component.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--bg` | `#f4f2ec` | `#0f1117` | Page background |
| `--card` | `#ffffff` | `#191c25` | Cards, dialogs |
| `--soft` | `#f0eee7` | `#20242f` | Hover, inputs, table stripes |
| `--ink` | `#15161c` | `#eef0f7` | Main text |
| `--muted` | `#62646e` | `#a0a5b6` | Secondary text |
| `--line` | `#e4e1d8` | `#2b303d` | Borders |
| `--primary` | `#2639e0` | `#8f9bff` | Buttons, links, active nav |
| `--danger` | `#c9281c` | `#ff7a6e` | Issues, short-staffed periods |
| `--sidebar` | `#2639e0` | `#141b6e` | Sidebar |
| `--badge` | `#ffc53d` | `#ffc53d` | Counts in the sidebar |

Shift colours (same in both modes, text colour chosen for contrast):

| Band | Background | Text | Meaning |
|---|---|---|---|
| Morning | `#ffc53d` | `#241a00` | Starts before 10am |
| Midday | `#ff8f6b` | `#2b0f04` | Starts 10am–3pm |
| Evening | `#5b3df5` | `#ffffff` | Starts 3pm or later |
| Duty | `#dfe3ff` / dark `#26306e` | `#1a28a8` / dark `#e3e6ff` | All-day duty such as "Training" |
| Other branch | `--soft` with a dashed `--line` border | `--muted` | The person's shift at another branch, read-only, with the branch code |
| Unavailable | `#22242d` / dark `#3a3e4c` | `#ffffff` | Unavailable or day off |

Every text and background pair must meet WCAG AA contrast (4.5:1 for text). Check new colours before adding them.

### Shape, space and depth
- Spacing on a 4px grid. Card padding 16–20px; page gutter 24px on desktop, 16px on phones.
- Radius: 8px for inputs and chips, 12px for cards, 16px for dialogs.
- Shadows are soft and rare: cards have a 1px border and no shadow; dialogs and dragged shifts get a shadow.
- Dark mode follows the device setting, with a manual override saved per user.

### Motion
- Hover and press: 120ms. Dialogs and drawers: 180ms ease-out in, 120ms out.
- A moved or swapped shift animates to its new cell (Motion layout animation).
- New issues and toasts slide in; nothing bounces or loops.
- Respect `prefers-reduced-motion`: turn off movement, keep fades.

### Key screens
- **Branch switcher:** in the top bar (e.g. "Delhi 6 · Wanneroo"), remembered per user; company admins also get "All branches".
- **Roster week grid:** sticky header row (days, trading hours, holiday name) and sticky first column (people). Coverage row at the bottom, red cells for short periods. Shift chips show time, break and note; issues show a red dot.
- **Day view:** horizontal timeline, open hours shaded, staff-on-the-floor count per 30 minutes.
- **Dashboard:** large figures, today's timeline, a "needs attention" list.
- **Employee PWA:** bottom navigation, large tap targets (at least 44×44px), the next shift as a big card at the top.

### States every screen needs
Loading (skeletons the same shape as the content, never a blank page or a full-page spinner), empty (a short sentence and the next action), error (what happened and a retry), and offline (PWA: a banner and the cached data).

## Performance budgets

Measured on a mid-range Android phone over "Fast 4G" for the PWA, and a normal laptop for the admin app. CI fails the build if a JavaScript budget is exceeded.

| Metric | Admin app | Employee PWA |
|---|---|---|
| Largest Contentful Paint | < 2.0s | < 1.8s |
| Interaction to Next Paint | < 200ms | < 200ms |
| Cumulative Layout Shift | < 0.05 | < 0.05 |
| JavaScript on first load (gzip) | < 250 KB | < 150 KB |
| CSS (gzip) | < 30 KB | < 20 KB |
| Roster grid, 100 people × 7 days, first render | < 300ms | n/a |
| Adding or moving a shift, visible change | < 50ms (optimistic) | n/a |
| Repeat visit (cached) | n/a | < 1s, works offline |

## How we keep it fast

**Loading**
- Each Inertia page is its own chunk (`import.meta.glob` with lazy pages). Heavy parts load on demand: charts on reports, Excel import, dnd-kit only on the roster page.
- The admin layouts (`AppLayout` with the sidebar, `SettingsLayout`) are lazy chunks too, so employee pages under `/app` never load the sidebar. `app.tsx` starts loading the admin layout at boot on any path outside `/app`, so admin pages don't wait for it. Employee pages use native form controls (such as `<select>`) where a Radix component would cost more than it gives.
- Preload the font and the current page's chunk. Use Inertia's link prefetch on hover for main navigation.
- Send only what the page needs: Inertia props come from API Resources with explicit fields, never whole models. Use partial reloads (`only: ['shifts', 'issues']`) after changes, and deferred props for slow, non-essential data (such as the reports summary on the dashboard).
- Images: SVG for icons and logos; WebP or AVIF with `width`/`height` set for photos; lazy-load below the fold.

**Rendering**
- The week grid is one memoised component per row (`React.memo`), keyed by employee. A change to one shift re-renders only its row and the coverage row.
- Virtualise rows when there are more than 40 people, and any list longer than 100 items (people, requests, timesheets).
- Coverage and issue calculations for instant feedback run in a `useMemo` keyed by the week's shifts; heavy recalculation (auto-fill preview) runs in a Web Worker.
- No layout thrash: no reading sizes in loops, and animate only `transform` and `opacity`.
- Avoid global context for frequently changing data; keep roster state in one store per page (`useReducer`, or Zustand if it grows) with selectors.

**Feeling instant**
- Optimistic updates for shift create, edit, move, delete and request decisions: update the screen first, send the request, roll back with a toast if the server refuses.
- Undo is immediate (client keeps the previous state) and also calls the server.
- Debounce search inputs (200ms). Never block typing.
- Live updates from other managers merge into the page without a reload or scroll jump. On Hostinger the roster page polls every 20 seconds while visible (Inertia `usePoll` with `only: ['roster']`, which runs no shift queries) and reloads the grid props only when the roster's `revision` has moved; on a VPS a Reverb event triggers the same reload.

**PWA**
- Precache the app shell; cache "my shifts" with stale-while-revalidate so it opens instantly and refreshes in the background.
- Queue leave requests and clock-ins made offline (Workbox background sync) and show them as "waiting to send".
- Keep the service worker update flow simple: a "New version available, refresh" toast.

## Checking performance and quality

- `npm run size` builds and then checks every page's first load (`scripts/check-bundle-size.mjs`): the app entry, the page's chunk and their static imports, plus the global CSS, gzipped, against the JavaScript and CSS budgets above. Pages under `resources/js/pages/app/` get the PWA budgets; admin pages also count the lazy admin layout chunks, since every admin page loads them. CI runs it as part of `composer ci:check`, so a page over budget fails the build.
- Lighthouse CI (`.github/workflows/lighthouse.yml`, `scripts/lighthouse.sh`, `lighthouserc.json`) runs on every pull request into `main`: desktop preset, 3 runs per page, median score; below 90 for performance or accessibility fails. It covers `/login`; `/dashboard`, `/roster` and `/people` as the seeded Super admin; and `/app` and `/app/requests` as a seeded employee. Add new pages to `scripts/lighthouse.sh`. Run it locally with the app served and seeded, and `LHCI_EMAIL`, `LHCI_EMPLOYEE_EMAIL` and `LHCI_PASSWORD` set.
- React Profiler check before merging changes to the roster grid.
- Real-user monitoring: Sentry performance (web vitals) in production. `resources/js/lib/error-tracking.ts` loads the Sentry SDK in its own chunk once the browser is idle, only when `SENTRY_BROWSER_DSN` is set, so it never adds to first-load JavaScript. Errors in the first second or two after load are not caught.
- Visual check: every new screen at 360px, 768px and 1440px wide, in light and dark mode.
- Accessibility: keyboard alternatives for drag and drop (select shift, then arrow keys and Enter), visible focus rings, labelled controls, `aria-live` for toasts and issue counts.
