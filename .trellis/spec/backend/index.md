# Backend Development Guidelines

> Best practices for backend development in this project.

---

## Overview

This directory contains guidelines for backend development. Fill in each file with your project's specific conventions.

---

## Guidelines Index

| Guide | Description | Status |
|-------|-------------|--------|
| [Directory Structure](./directory-structure.md) | Module organization and file layout | Filled |
| [Database Guidelines](./database-guidelines.md) | ORM patterns, queries, migrations | Filled |
| [Authentication & Session](./authentication-and-session.md) | Legacy password contract, authorization flags, session lifetime and SID rotation | Filled |
| [Environment & Verification](./environment-and-verification.md) | Windows编辑 / Vagrant运行拓扑、迁移与验证 | Filled |
| [Meal Menu Guidelines](./meal-menu-guidelines.md) | Menu edit-date policy and stable week projection contract | Filled |
| [Meal Order Guidelines](./meal-order-guidelines.md) | Order state, immutable revisions, menu impact transactions, and sparse overview contract | Filled |
| [Meal Summary Guidelines](./meal-summary-guidelines.md) | Admin summary views (dishes/detail/users/missing), ACTIVE-only statistics, CSV export contract | Filled |
| [Operation Log Guidelines](./operation-log-guidelines.md) | Audit middleware contract: rethrow rule, actor resolution, masking, route-action mapping duty | Filled |
| [Error Handling](./error-handling.md) | Error types, handling strategies | To fill |
| [Quality Guidelines](./quality-guidelines.md) | Code standards, forbidden patterns | To fill |
| [Logging Guidelines](./logging-guidelines.md) | Structured logging, log levels | To fill |

---

## How to Fill These Guidelines

For each guideline file:

1. Document your project's **actual conventions** (not ideals)
2. Include **code examples** from your codebase
3. List **forbidden patterns** and why
4. Add **common mistakes** your team has made

The goal is to help AI assistants and new team members understand how YOUR project works.

---

**Language**: All documentation should be written in **English**.
