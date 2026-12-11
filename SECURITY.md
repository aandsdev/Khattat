# Security Policy

**A&S Software Development Team** takes the security of **Khattat (خطاط)** seriously—particularly around font binary validation, Server-Side Request Forgery (SSRF) prevention in the Font Extractor, capability enforcement, and CSS/XSS injection protection.

---

## Supported Versions

Security updates are provided for the latest release branch:

| Version | Supported |
| --- | --- |
| `1.0.x` | Yes |

---

## Reporting a Vulnerability

**Please do not report security vulnerabilities through public GitHub Issues, Discussions, or Pull Requests.**

### Preferred Reporting Method: GitHub Security Advisories

Please report suspected vulnerabilities privately via **GitHub Private Vulnerability Reporting (Security Advisories)**:

- **Report URL:** [https://github.com/aandsdev/khattat/security/advisories/new](https://github.com/aandsdev/khattat/security/advisories/new)

If Private Vulnerability Reporting is temporarily unavailable on the repository, please contact **A&S Software Development Team** via the official website at [https://dev.aandsglobal.com](https://dev.aandsglobal.com) to request a private security communication channel before disclosing technical details publicly.

---

## What to Include in Your Report

To help us triage and resolve the issue quickly, please include:

1. Affected Khattat version, WordPress version, and PHP version.
2. The component involved (e.g., `UrlGuard`, `FontValidator`, `FontExtractor`, `RestController`, `CustomSelectors`, `uninstall.php`).
3. Step-by-step reproduction instructions or a minimal proof-of-concept (PoC).
4. Required user privileges (e.g., unauthenticated visitor, low-privilege user, or administrator with `manage_options`).
5. Potential impact assessment (e.g., SSRF bypass, arbitrary file deletion, stored XSS, CSRF, SQL injection).

---

## Disclosure Policy

- We aim to acknowledge receipt of vulnerability reports promptly and validate reproduction steps.
- Once a fix is developed and verified, we will publish a patched release and coordinate public disclosure via the GitHub Security Advisory, crediting the reporter unless anonymity is requested.
