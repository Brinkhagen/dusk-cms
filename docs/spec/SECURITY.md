# Security and privacy

Threat model: anonymous visitor, malicious editor/client, compromised extension/publisher, compromised host/CI, malicious archive/media, failed update and storage loss. Target OWASP ASVS 5.0 L2, higher controls for trust/recovery; no certification claim. https://owasp.org/www-project-application-security-verification-standard/ .

| Boundary | Controls and required negative evidence |
|---|---|
| setup | HTTPS, out-of-band random one-time secret in private storage, lock, replay/concurrent owner denial, fail closed |
| identity | Argon2id via maintained password hasher, calibrated cost, rate limit, rotation/revocation, MFA and recovery, no enumeration |
| authorization | deny by default, object and operation checks, reviewer/designer separation, revoked session denial |
| HTTP | CSRF, context escaping, CSP, trusted proxy allowlist, safe cookies, bound SQL, validated inputs, no debug output |
| uploads | type/signature/decode, size/pixel quotas, random immutable names, no execution, SVG reject/sanitize, archive traversal/link/bomb denial |
| outbound | explicit consent/config, SSRF private address/DNS/redirect checks, timeouts, quotas, no mandatory calls |
| extensions | declarative validated manifests; no arbitrary code in restricted mode; trusted PHP has full process access, explicit fingerprint approval |
| release | TUF-style independent trust root, signatures, digest/length, expiry, anti-rollback/freeze, key rotation/revocation, offline recovery |
| storage | private secrets/backup/logs, least privilege, encrypted backups with independently recoverable key, retention and restore drills |
| CI | pinned actions, least privilege, no untrusted secret-bearing PR, SBOM, dependency/license/secret scans, reviewed release |

No core web-write permission by default; owner-controlled verified package activation or panel manual fallback. Site remains usable without marketplace. Privacy: no required telemetry, local fonts/assets, consent for optional providers, data minimization, purpose-specific retention, export and deletion with lawful retention exceptions. Robots is voluntary, not authorization. Forms and analytics do not claim universal legal compliance.

Release requires mapped ASVS controls, independent security review, no unresolved critical/high exploitable findings, actual recovery and package verification. Public policy: private vulnerability reporting, acknowledge/triage/disclose responsibly, supported-version policy before beta. No production data in tests.
