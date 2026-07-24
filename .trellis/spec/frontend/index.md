# Frontend Development Guidelines

The frontend is a build-free Vue 3 + Element Plus application rendered by the Yii3 page shell.

## Guidelines Index

| Guide | Description | Status |
|---|---|---|
| [UI and Responsive Conventions](./ui-guidelines.md) | Application shell, tokens, responsive projections, logo and asset delivery | Filled |

## Pre-Development Checklist

- Read [UI and Responsive Conventions](./ui-guidelines.md) before changing `PageRenderer.php` or `public/static/app/*`.
- Search `public/static/app/app.css` before introducing a new color, spacing value, card class, or responsive rule.
- Preserve the existing API payload and permission checks when changing desktop tables or mobile cards.

## Quality Check

- Run `node --check` for every changed page script and `common.js`.
- Run PHP CS Fixer and targeted Psalm when `PageRenderer.php` changes.
- Visually check desktop, tablet, and mobile widths; management tables must become cards below the mobile breakpoint.
- Verify that the mobile bottom navigation and dialogs do not cover the last actionable content.

