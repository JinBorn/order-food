# UI and Responsive Conventions

## Scope

These conventions apply to:

- `src/Web/Page/PageRenderer.php`
- `public/static/app/common.js`
- `public/static/app/app.css`
- page scripts under `public/static/app/*.js`
- brand assets under `public/`

The frontend remains build-free: Vue 3, Element Plus, icons, locale, CSS, and page scripts are loaded directly from the Yii3 page shell. Do not introduce Node, Vite, Tailwind, or another component library without a separate architecture decision.

## Application Shell Contract

`PageRenderer::render(string $title, string $script)` owns the HTML document and injects:

```js
window.__APP__ = {
  csrfToken: '...',
  user: null /* or current user projection */,
  urls: { login, users, suppliers, menus, profile }
};
```

`common.js` owns shared HTTP behavior, Element Plus registration, constants, and the `<app-header>` component. A page script should only:

1. enforce its page-level login/role redirect;
2. own its API calls and page state;
3. render `<app-header active="page-key">` followed by `.app-main`;
4. call `App.mount(app)`.

Do not duplicate navigation, logout, CSRF handling, or brand markup in individual page scripts.

## Design Tokens and Semantic Colors

All reusable colors, radii, shadows, and Element Plus overrides belong in `:root` in `app.css`.

```css
:root {
  --brand: #ff5a00;
  --brand-soft: #fff1e8;
  --success: #2f9d69;
  --info: #3b82c4;
  --warning: #d99a22;
  --danger: #d94b4b;
  --el-color-primary: var(--brand);
}
```

Brand orange is for branding, the single primary action, navigation selection, and lightweight emphasis. It must not replace semantic success, information, warning, or danger colors.

### Wrong

```css
.published,
.draft,
.danger {
  color: #ff5a00;
}
```

### Correct

```css
.published { color: var(--success); }
.draft { color: var(--warning); }
.danger { color: var(--danger); }
```

## Responsive Layout Contract

- Desktop admin: collapsible left sidebar plus top utility bar.
- Desktop employee: compact top navigation without the management sidebar.
- Tablet: the admin sidebar defaults to collapsed; content remains usable without horizontal page scrolling.
- Mobile (`<= 767px`): hide the sidebar, show the compact top brand and fixed bottom navigation.
- Ultra-wide desktop: admin content may use the remaining viewport width; card grids should grow with `auto-fit` instead of leaving a fixed-width island.
- Primary touch targets are at least 44px high/wide.
- Content must reserve bottom safe-area padding when the mobile navigation is fixed.

Responsive acceptance must check the layout calculation, not only a screenshot:

```js
document.documentElement.scrollWidth === document.documentElement.clientWidth
```

Fix real width sources (`100vw`, flex/grid `min-width`, fixed controls) before adding `overflow-x` protection. Mobile child controls use `max-width: 100%` and `min-width: 0`; full-page mobile containers use `width: 100%`, not `100vw`.

The sidebar collapse state is local UI preference only and is stored in `localStorage` under `oa-sidebar-collapsed`. It must never affect authorization or route visibility.

### Mobile Specificity Gotcha

The collapsed administrator shell has selectors with higher specificity than the base shell. Hiding the sidebar at `<= 767px` is not enough: explicitly reset both the topbar and main-content offsets for the collapsed class.

```css
@media (max-width: 767px) {
  .app-shell-admin.is-sidebar-collapsed .app-topbar {
    left: 0;
  }

  #app > .app-shell-admin.is-sidebar-collapsed + .app-main {
    width: 100%;
    margin-left: 0;
  }
}
```

Without these overrides, the page can look clipped on a 390px viewport even when global `overflow-x` hiding makes `scrollWidth === clientWidth` appear to pass.

## Desktop Table / Mobile Card Projection

Management data has one state and one set of action handlers. Desktop tables and mobile cards are two renderings of that same state.

```html
<el-table :data="list" class="desktop-table">...</el-table>
<div class="user-cards">
  <div v-for="row in list" :key="row.id">...</div>
</div>
```

Do not issue a second API request, copy permission rules, or create a mobile-only data model. Mobile cards must retain all core actions; low-frequency navigation may move into the “更多” drawer.

## Forms, Dialogs, and Feedback

- One primary action per page or dialog.
- Destructive or disruptive actions require confirmation and visible text; color alone is insufficient.
- Short desktop forms use dialogs. Mobile CSS converts dialogs into near-full-screen, scrollable surfaces.
- Validation remains adjacent to the field and failed submissions preserve input.
- Loading state should be local to the table, button, or form rather than blocking the entire application shell.

## Logo Assets

- Login and desktop navigation use `/logo.png` at its original aspect ratio.
- Mobile uses `/logo-compact.png`, a real cropped derivative of the source logo.
- Do not embed `/logo.png` inside an SVG loaded through `<img>`: browsers may block nested external image resources and render an empty mark.
- Do not stretch, skew, or recreate the logo with CSS text.

## Static Asset Cache Contract

`PageRenderer` appends `filemtime()` query versions to `app.css`, `common.js`, and the page script:

```html
<link rel="stylesheet" href="/static/app/app.css?v=...">
<script src="/static/app/common.js?v=..."></script>
<script src="/static/app/{page}.js?v=..."></script>
```

This is required because the application has no bundler-generated content hashes. When adding another first-party CSS or page script to the shell, give it the same versioning behavior so users do not retain stale UI after deployment.

## Verification Matrix

| Area | Required assertion |
|---|---|
| JavaScript | `node --check` passes for every changed script |
| PHP shell | PHP lint, PHP CS Fixer, and targeted Psalm pass |
| 1440px | expanded admin navigation, table operations, dialogs, and page headings fit |
| 768px | collapsed navigation/content relationship remains readable |
| 390px | bottom navigation, mobile cards, filters, dialogs, and last actions are reachable |
| 2560px | admin content uses the available width; weekly menu grids may display all seven days in one row |
| States | success/warning/info/danger include text and use separate semantic colors |
| Logo | full and compact assets render without distortion or blank nested resources |
