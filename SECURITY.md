# Security policy

## Reporting

Please use GitHub's private vulnerability reporting feature if enabled for this repository, or request a private contact from the maintainer. Do not post usable exploits, credentials, production logs, session identifiers or private data in public issues. Report affected version, reproducible conditions using synthetic data, impact and a suggested mitigation.

## Deployment
- Use separate production secrets, strong administrator credentials, proper DB permissions and HTTPS.
- Exclude .env, keys, backups, user uploads, sessions, logs and caches from Git and public web access. Never publish production database exports.
- Verify internal directories and maintenance endpoints are protected. Run maintenance via CLI; do not expose job tokens in URLs or logs.
- Review source permissions, provider terms and retention policies. Analytics are optional; only aggregate data should be used for SEO decisions.
- Rotate any exposed credential immediately; deleting a Git commit is not equivalent to rotating it.

## Scope

The public snapshot is based on 5.8.0 R12. Source-level screening is not an independent penetration test or a security certification. No SLA or guarantee of remediation time is implied.
