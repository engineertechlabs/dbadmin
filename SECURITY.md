# Security Policy

## Supported Versions

| Version | Supported |
|---|---|
| `1.0.x` | Yes |

## Security Model

- **Localhost-only by default**: Requests from non-loopback IPs (`127.0.0.1`, `::1`) are rejected unless explicitly configured in `config/app.php`.
- **Credential storage**: Database passwords are held only in the authenticated PHP session unless the user explicitly enables persistent encrypted storage, which uses **AES-256-GCM** (`storage/connections/.vault.key`).
- **CSRF & Input Validation**: All state-changing endpoints validate CSRF tokens, data queries use prepared statements, and XML import blocks `DOCTYPE` / external entities (XXE protection).

## Reporting a Vulnerability

Please **do not** open a public GitHub issue for security vulnerabilities.
Instead, report security issues privately to the project maintainers with:

- A description of the vulnerability and affected component/file.
- Steps to reproduce or a minimal proof of concept.
- Any suggested remediation if known.

We will acknowledge receipt and work on a fix promptly.
