# Authentication and Session Contracts

## 1. Scope / Trigger

Use this specification when changing login, logout, password handling, user authorization, session cookies, or authenticated API middleware.

These rules prevent three high-impact failures: breaking compatibility with legacy user passwords, accepting ambiguous authorization flags, and reusing an expired session ID.

## 2. Signatures

```php
AuthService::login(string $username, string $password, bool $remember = false): User
AuthService::logout(): void
AuthService::currentUser(): ?User
AuthService::hashPassword(string $plain, string $authKey): string
AuthService::verifyPassword(string $plain, string $authKey, string $hash): bool

UserService::setStatus(int $id, int $status): User
UserService::setAdmin(int $id, int $isAdmin): User

AppSessionMiddleware::process(
    ServerRequestInterface $request,
    RequestHandlerInterface $handler,
): ResponseInterface
```

Authenticated administration endpoints:

- `PATCH /api/users/{id}/status` with JSON `{ "status": 0|1 }`.
- `PATCH /api/users/{id}/admin` with JSON `{ "is_admin": 0|1 }`.

## 3. Contracts

### Password compatibility

- `oa_users.password` stores `md5(auth_key . plain_password)`.
- `auth_key` is a required per-user salt, not an unused Yii2 legacy field.
- Creating a user generates a 32-character hexadecimal `auth_key`.
- Resetting or changing a password keeps the user's existing `auth_key`.
- Public user arrays must never contain `password` or `auth_key`.

### Authorization

- An administrator is `branch === 1 || is_admin === 1`.
- `status` and `is_admin` accept only integer `0` or `1`.
- Missing payload values must use an invalid sentinel such as `-1`, then fail validation; they must not silently become `0`.

### Session lifetime and rotation

- Session user key: `AuthService::SESSION_KEY` (`auth_user_id`).
- Remember flag key: `SessionLifetime::REMEMBER_FLAG_KEY` (`auth_remember`).
- Remembered login: 30-day persistent cookie, refreshed on authenticated requests.
- Normal login: browser-session cookie and a two-hour server-side idle window.
- Rotate the SID after successful login and logout.
- When the idle window expires: clear and destroy the old session, open a fresh anonymous session, then regenerate the SID before downstream middleware executes.
- Never restore the expired request SID after destroying its session.

## 4. Validation & Error Matrix

| Condition | Result |
|---|---|
| Wrong username or password | `400`, `用户名或密码错误` |
| Disabled user logs in or uses an old session | Login rejected or authenticated API returns `401` |
| Non-administrator calls an admin API | `403`, `需要管理员权限` |
| Missing/invalid `status` | `400`, `状态值不合法` |
| Missing/invalid `is_admin` | `400`, `管理员标记不合法` |
| Wrong old password during self-service change | `400`, `原密码不正确` |
| New password equals old password | `400`, `新密码不能与原密码相同` |
| Session idle time exceeds two hours | Old session destroyed and response receives a different SID |

## 5. Good / Base / Bad Cases

- Good: a remembered authenticated request retains its SID and refreshes a `Max-Age` cookie.
- Base: an active non-remembered browser session retains its SID and does not rewrite the cookie.
- Good: an idle-expired request receives a newly generated SID without the remembered lifetime.
- Bad: `{ "is_admin": 2 }`, `{ "status": -1 }`, or a missing flag is rejected instead of being coerced.
- Bad: a public user payload exposes password hashes or `auth_key`.

## 6. Tests Required

- Unit: legacy salted-MD5 hash differs when `auth_key` differs and verifies the correct password only.
- Unit: technical-department and explicit-flag administrator decisions.
- Unit: user serialization excludes password and `auth_key`.
- Unit: `status` and `is_admin` reject values outside `0|1` before database access.
- Unit: idle expiration destroys the old session, regenerates once, and emits a different session cookie.
- Unit: remembered sessions refresh `Max-Age`; normal unchanged sessions do not rewrite the cookie.
- Functional: unauthenticated `/api/users` and `/api/profile` return HTTP/business code `401` in the standard JSON envelope.

## 7. Wrong vs Correct

### Wrong: reuse an expired SID

```php
$session->clear();
$session->destroy();
$session->setId($requestSessionId);
```

This reintroduces the identifier that was supposed to expire and can turn an idle timeout into session fixation.

### Correct: create and rotate a fresh session

```php
$session->clear();
$session->destroy();
$session->open();
$session->regenerateId();
```

### Wrong: silently coerce missing authorization input

```php
$service->setAdmin($id, $input->int('is_admin') === 1);
```

### Correct: preserve invalid input for service validation

```php
$service->setAdmin($id, $input->int('is_admin', -1));
```
