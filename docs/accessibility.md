# Web accessibility audit

## Method and scope

This is a source review of the shared SvelteKit shell and reusable UI components, with a token contrast calculation from the light and dark values in `apps/web/src/app.css`. The review checked landmarks and skip navigation, keyboard focus styling and interaction patterns, form semantics, status announcements, responsive target sizes, motion preferences, icon names and table primitives. It did not include a rendered desktop/mobile walkthrough of every route or assistive technology testing; those checks remain open.

Contrast values below use the WCAG relative luminance formula and the opaque token colors in the theme CSS. Ratios are rounded to two decimals. Text requires 4.5:1; non-text controls and boundaries require 3:1 where their appearance is needed to identify the control.

## Findings and changes

| Area | Finding | Change / status |
| --- | --- | --- |
| Landmarks and skip link | The skip link was inside the main landmark, after status messages, so it was not the first useful keyboard destination. | Moved it to the start of main content, made the destination programmatically focusable, and preserved a 44px minimum target. |
| Focus visibility and order | A global `:focus-visible` outline exists and the shell uses logical DOM order. The command palette and dialogs use shared Bits UI primitives. | No source evidence of a shared focus trap defect was found. Focus return and full keyboard order still need rendered interaction checks. |
| Forms | Shared shell fields have 44px minimum height and 16px text. Several forms associate helper/error copy with `aria-describedby` and use `aria-invalid`; coverage varies by route. | No broad automatic rewrite was safe from this source review. Route-by-route label and validation association checks remain open. |
| Live regions | Shared shell connectivity/loading states use `role="status"`; errors use `role="alert"`; undo feedback has a polite live region. | Existing patterns retained. Validate dynamic announcements in the rendered app. |
| Contrast, light | `ink` on page: 13.42:1; `ink-secondary` on page: 7.45:1; `ink-muted` on page: 6.12:1; `accent-ink` on page: 5.33:1; white on accent: 4.82:1. `line` on white surface: 1.25:1 and `control-line` on white: 1.88:1. | Text pairs pass. The default subtle border tokens do not meet 3:1 when used as the only control boundary; control boundary contrast remains a follow-up. |
| Contrast, dark | `ink` on page: 14.14:1; `ink-secondary` on page: 9.84:1; `ink-muted` on page: 7.56:1; `accent-ink` on page: 9.89:1; dark text on accent: 8.86:1. `line` on surface: 1.53:1 and `control-line` on page: 2.71:1. | Text pairs pass. Subtle line tokens remain below 3:1 where used as essential boundaries. |
| Target size | Navigation actions generally use 44px targets. Filter chip buttons had compact sizing below the project’s 24px minimum on some fonts. | Filter chips now have a 44px minimum height. Other route-specific controls need a rendered size audit. |
| Zoom, spacing, tables | Main content is fluid and table primitives preserve native table semantics. | 200% zoom and narrow viewport clipping have not been verified across routes; keep this open for browser QA. |
| Reduced motion | The global stylesheet disables animations, transitions and smooth scrolling under `prefers-reduced-motion: reduce`. | Existing support retained. |
| Icon names | Shell icon-only actions inspected have accessible labels; decorative icons are hidden from assistive technology. | No shared shell issue found. Route-specific icon buttons remain to be checked. |
| Automated checks | The current frontend test setup has no route-level accessibility scanner. | Automated axe coverage for key pages remains open and should be added with browser test infrastructure. |

## Remaining work and severity

- **Serious, needs design review:** increase contrast of borders used as the sole input/control boundary in both themes while preserving the existing palette. The global line token also styles nonessential separators, so changing it globally without rendered review could unnecessarily alter the visual hierarchy.
- **Moderate, needs browser QA:** walk key routes at desktop/mobile sizes and 200% zoom; verify dialog and command palette focus containment, Escape behavior and focus return; verify labels, error descriptions and icon names on route forms; test table navigation and live updates with a screen reader.
- **Moderate, follow-up implementation:** add automated axe checks for representative authenticated and unauthenticated pages when browser-based frontend checks are available in CI.

This source audit does not establish full WCAG 2.1 AA conformance. The remaining items should be resolved and retested before making that claim.
