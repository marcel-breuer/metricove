# Web accessibility audit

## Scope

The audit covers the shared SvelteKit shell, shadcn controls and representative route states. Issue #461 tracks the all-page WCAG 2.1 AA review. PR #505 introduced the skip link and increased filter chip targets to 44px.

| Area | Finding and change |
| --- | --- |
| Landmarks and keyboard order | The skip link now comes before the desktop sidebar and mobile header. It targets the focusable main landmark. |
| Control contrast | Inputs, selects, textareas and unchecked checkboxes use the existing ink-subtle colors as their control boundary. The glass inset keeps its translucent fill and specular edge. Decorative separators and the disclosure rim retain their original colors. Approval selection and profile settings use the shared checkbox primitive. |
| Focus visibility | A two-color focus indicator uses the theme's ink and surface tokens. Two opaque bands remain visible on light, dark and accented backgrounds, including controls whose component defaults suppressed the native outline. Forced-colors mode uses the system highlight. |
| Overlay names and focus | The command palette's name and description live inside the mounted dialog. The mobile drawer and command palette remember their opening controls, including the bottom navigation and Quick add. Dialogs and alert dialogs use Bits UI's focus scope and Escape behavior. |
| Reflow | Removed the 320px document minimum that caused overflow when scrollbars reduced the usable width. Authentication cards, mobile navigation, profile tabs and record tabs can shrink or wrap. Mobile pages reserve space for fixed navigation and Quick add. |
| Labels and names | Icon-sized buttons with explicit sizes are checked for a label in frontend tests. The desktop search trigger and brand link take their names from their visible text. |
| Live regions and motion | Existing shell status messages, alerts and undo announcements remain in use. The global reduced-motion stylesheet suppresses animation, transitions and smooth scrolling. Screen-reader announcement timing still needs manual verification. |

## Non-text contrast

The WCAG relative luminance calculation uses the opaque sRGB theme values. Ratios are rounded to two decimals. Interactive boundaries and focus indicators require at least 3:1. The values describe the token pairs. The rendered contrast of glass varies with the composited backdrop.

| Token pair | Light | Dark |
| --- | ---: | ---: |
| Input boundary on page | 6.11:1 | 7.64:1 |
| Input boundary on surface | 6.56:1 | 6.63:1 |
| Input boundary on subtle surface | 5.88:1 | 5.70:1 |
| Input boundary on opaque control fill | 6.56:1 | 7.64:1 |
| Checked control fill on page | 4.66:1 | 8.13:1 |
| Checked control fill on surface | 5.01:1 | 7.05:1 |
| Checked control fill on subtle surface | 4.49:1 | 6.07:1 |
| Checkbox mark on checked control fill | 5.01:1 | 8.07:1 |
| Outer focus band on page | 14.03:1 | 14.67:1 |
| Outer focus band on subtle surface | 13.51:1 | 10.94:1 |
| Outer focus band against inner focus band | 15.07:1 | 12.72:1 |

Light uses `#516158` and dark uses `#a2b5aa` for `control-line`. The two focus bands have more than 9:1 contrast with each other, so at least one band meets 3:1 against a uniform neighboring color.

## Validation and remaining work

- `bun test` exercises both themes' control and focus token pairs, the names of explicitly icon-sized Button components, and localized dialog actions. These checks run in the existing frontend CI job.
- The Bun suite renders Svelte components to HTML through `svelte/server` and has no DOM runtime; rendered axe coverage lives in the Playwright job below.
- `apps/web/e2e/a11y.playwright.ts` runs axe (WCAG 2.0/2.1 A and AA) against the setup, login, Today, shopping, tasks, notes, reminders, automation settings, profile and approvals routes, the open command palette (with results and with an empty result list) and the open automation dialog, in light and dark themes. It also checks 320px reflow. Every case first asserts that real page content rendered, not the session error shell or a 500/404 page. API requests are intercepted by Playwright fixtures that mirror the real response shapes, so no backend is required. Run it with `bun run test:e2e`; Playwright Chromium must be installed first. CI runs this as the `Frontend accessibility` job. Violations found while building it and fixed: the warning text color in the light theme (priority badges) and the empty command palette result list, which no longer exposes a `listbox` role without options.
- Finish the all-page keyboard and assistive-technology walkthrough, including populated detail routes, validation errors, live announcements and separate browser/device zoom checks. Wide data tables and charts can still require scrolling inside their own container.
