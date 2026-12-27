# Web accessibility audit

## Scope

The audit covers the shared SvelteKit shell, shadcn controls and representative route states. Issue #461 tracks the all-page WCAG 2.1 AA review. PR #505 introduced the skip link and increased filter chip targets to 44px.

| Area | Finding and change |
| --- | --- |
| Landmarks and keyboard order | The skip link now comes before the desktop sidebar and mobile header. It targets the focusable main landmark. |
| Control contrast | Inputs, selects and textareas use a soft neutral fill with a mid-grey boundary. The boundary measures at least 3:1 against both the field fill and the surrounding card in each theme. Separators use neutral hairlines; approval selection and profile settings use the shared checkbox primitive. |
| Focus visibility | A two-color focus indicator uses the theme's ink and surface tokens. Two opaque bands remain visible on light, dark and accented backgrounds, including controls whose component defaults suppressed the native outline. Forced-colors mode uses the system highlight. |
| Overlay names and focus | The command palette's name and description live inside the mounted dialog. The mobile drawer and command palette remember their opening controls, including the bottom navigation and Quick add. Dialogs and alert dialogs use Bits UI's focus scope and Escape behavior. |
| Reflow | Removed the 320px document minimum that caused overflow when scrollbars reduced the usable width. Authentication cards, mobile navigation, profile tabs and record tabs can shrink or wrap. Mobile pages reserve space for fixed navigation and Quick add; the floating Quick add button hides on viewports shorter than 360px while the same create actions remain in the header. |
| Labels and names | Icon-sized buttons with explicit sizes are checked for a label in frontend tests. The desktop search trigger and brand link take their names from their visible text. |
| Live regions and motion | Existing shell status messages, alerts and undo announcements remain in use. The global reduced-motion stylesheet suppresses animation, transitions and smooth scrolling. The optional assistive-technology spot-check can include announcement timing. |

## Non-text contrast

These ratios come from computed browser colors on the rendered `/login` page in the production preview, in both themes. The table includes the actual card, field and primary button styles. Ratios are rounded to two decimals. Interactive boundaries and focus indicators require at least 3:1; normal text requires 4.5:1.

| Rendered pair | Light | Dark |
| --- | ---: | ---: |
| Input boundary against field fill | 3.27:1 | 3.56:1 |
| Input boundary against card surface | 3.60:1 | 3.93:1 |
| Secondary text against card surface | 9.39:1 | 10.56:1 |
| Muted text against card surface | 6.08:1 | 6.82:1 |
| Subtle text against card surface | 5.49:1 | 6.10:1 |
| Primary button fill against card surface | 5.50:1 | 9.44:1 |
| Primary button text against its fill | 5.50:1 | 9.79:1 |
| Outer focus color against page | 16.64:1 | 17.80:1 |

Area icon colors are checked separately in Bun tests. The lowest strong-icon contrast against its tint is 4.24:1 in light mode and 6.67:1 in dark mode; against the card it is 4.69:1 and 8.07:1.

## Validation and remaining work

- `bun test` exercises both themes' control and focus token pairs, the names of explicitly icon-sized Button components, and localized dialog actions. These checks run in the existing frontend CI job.
- The Bun suite renders Svelte components to HTML through `svelte/server` and has no DOM runtime; rendered axe coverage lives in the Playwright job below.
- Playwright runs axe with the WCAG 2.0 and 2.1 A/AA tags and fails on serious or critical findings. Light and dark coverage includes setup, login, Today, shopping, tasks, notes, reminders, automation settings, profile and approvals, plus the open command palette and automation dialog.
- Populated note, recipe, tracker, meter, vehicle and member-permission details also run axe and Chromium accessibility-tree checks. The checks cover heading order, the main landmark, named navigation and controls, form labels, and the exposed list and table roles. Record tabs with histories or forms have their own cases. Each populated case checks for the expected record content before auditing it. Playwright intercepts API calls with fixtures shaped like the Laravel responses.
- Automated layout checks replace the manual browser-zoom checklist for these routes. The suite uses 640 × 360 CSS pixels for a representative 200% zoom layout and 320 × 256 for the WCAG reflow target at 400%. It separately doubles the root font size at 1280 × 720 to exercise text resizing. The checks cover document overflow, reachable main content and whether primary actions fit and can be reached. Wide tables and charts can scroll within their own regions. The sticky app header stops sticking when it wraps to more than 30% of the viewport height, so it cannot cover content at large text sizes or 400% zoom.
- The visual preview sweep covered login, Today, shopping, tasks, a utility detail, profile and module administration in English and German, light and dark, at 390px and 1440px. It reported no horizontal overflow or browser console errors.
- The accessibility-tree assertions replace the required manual screen-reader walkthrough for the populated states above. Native zoom rendering and screen-reader speech, timing and navigation can be spot-checked with browser zoom and VoiceOver or NVDA.
- Run the suite with `bun run test:e2e` after installing Playwright Chromium. CI runs it as the `Frontend accessibility` job.

The initial Playwright audit also fixed the light-theme warning text used for priority badges and removed the empty command palette's `listbox` role when there are no options.
