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
| Live regions and motion | Existing shell status messages, alerts and undo announcements remain in use. The global reduced-motion stylesheet suppresses animation, transitions and smooth scrolling. The optional assistive-technology spot-check can include announcement timing. |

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
- Playwright runs axe with the WCAG 2.0 and 2.1 A/AA tags and fails on serious or critical findings. Light and dark coverage includes setup, login, Today, shopping, tasks, notes, reminders, automation settings, profile and approvals, plus the open command palette and automation dialog.
- Populated note, recipe, tracker, meter, vehicle and member-permission details also run axe and Chromium accessibility-tree checks. The checks cover heading order, the main landmark, named navigation and controls, form labels, and the exposed list and table roles. Record tabs with histories or forms have their own cases. Each populated case checks for the expected record content before auditing it. Playwright intercepts API calls with fixtures shaped like the Laravel responses.
- Automated layout checks replace the manual browser-zoom checklist for these routes. The suite uses 640 × 360 CSS pixels for a representative 200% zoom layout and 320 × 256 for the WCAG reflow target at 400%. It separately doubles the root font size at 1280 × 720 to exercise text resizing. The checks cover document overflow, reachable main content and whether primary actions fit and can be reached. Wide tables and charts can scroll within their own regions. The sticky app header stops sticking when it wraps to more than 30% of the viewport height, so it cannot cover content at large text sizes or 400% zoom.
- The accessibility-tree assertions replace the required manual screen-reader walkthrough for the populated states above. Native zoom rendering and screen-reader speech, timing and navigation can be spot-checked with browser zoom and VoiceOver or NVDA.
- Run the suite with `bun run test:e2e` after installing Playwright Chromium. CI runs it as the `Frontend accessibility` job.

The initial Playwright audit also fixed the light-theme warning text used for priority badges and removed the empty command palette's `listbox` role when there are no options.
