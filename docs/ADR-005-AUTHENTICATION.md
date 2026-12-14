# ADR-005 — Customer Authentication: Melipayamak SMS OTP Only

- **Status:** ACCEPTED — explicit project-owner decision
- **Decision date:** 2026-12-10
- **Scope:** Customer sign-in, account creation/linking, and phone-number verification
- **Implementation status:** NOT IMPLEMENTED; the `Identity & access` release gate (`docs/RELEASE-GATES.md` §3) remains open
- **Provider:** Melipayamak (ملی پیامک), Iran

## Context

The earlier proposal included SMS OTP with mandatory TOTP fallback. The project owner has rejected TOTP and selected SMS OTP delivered only through Melipayamak.

## Decision

1. Use one-time passwords delivered by Melipayamak SMS as the sole customer authentication factor.
2. Do not implement TOTP, authenticator applications, email OTP, passkeys, or alternate OTP channels.
3. Verify control of the mobile number before account creation/linking and before changing the account phone number.
4. Keep provider credentials exclusively in server-side deployment secrets. Never commit or expose credentials to the browser.
5. The provider API contract, sender line, credentials, delivery receipt semantics, staging account, and any provider-specific rate limits remain UNKNOWN until verified from official Melipayamak documentation and an authorized staging account.

## Mandatory security controls

- Generate OTPs using a cryptographically secure random source.
- Use short-lived, single-use OTPs; store only a secure hash; consume the challenge atomically so concurrent requests cannot both authenticate.
- Enforce independent send and verify limits by normalized phone number, IP address, account, and global service; include resend cooldowns and bounded attempts.
- Prevent account/phone enumeration through generic responses and careful timing behavior.
- Do not log OTP values or provider secrets; mask phone numbers in routine logs and restrict access to authentication audit events.
- Use HTTPS for provider API requests, validate provider responses, and fail closed on timeout, malformed response, or ambiguous delivery/verification state.
- Protect sessions with Secure, HttpOnly, SameSite cookies; rotate session identifiers after login; invalidate sessions on logout; protect state-changing requests against CSRF.
- Require fresh authentication before sensitive account changes, especially phone-number replacement.
- Provide a documented, audited support-assisted recovery process. Do not silently add an alternate authentication factor.
- Display a clear risk notice covering SIM swap, number recycling, handset compromise, and telecom interception.

## Standards deviation and risk acceptance

OWASP ASVS 5.0.0 V6.6.1 Level 2 expects SMS OTP to be accompanied by a stronger authentication method. SMS-only therefore does **not** conform to that requirement. This ADR records the owner's explicit product decision to accept that deviation; it does not waive other applicable security requirements.

The project MUST NOT claim ASVS V6.6.1 or ASVS Level 2 authentication conformance, nor describe SMS-only as phishing-resistant. The implementation must apply the compensating controls above and document residual risks in the security assessment.

Reference: [OWASP ASVS 5.0.0 V6.6.1](https://github.com/OWASP/ASVS/blob/v5.0.0_release/5.0/en/0x15-V6-Authentication.md).

## `Identity & access` release gate — acceptance evidence

- Official Melipayamak API and sender-line contract reviewed and captured.
- Credentials stored in staging secrets, never repository files.
- Tests prove OTP expiry, one-time use, replay rejection, atomic concurrent consumption, brute-force limits, resend throttling, provider timeout/failure, enumeration resistance, and phone-change verification.
- Session fixation, CSRF, capability, nonce, and account-recovery reviews pass.
- Security review records the V6.6.1 deviation and residual risks.
- Owner UAT passes on staging with evidence and rollback plan.

Until all exit criteria pass, authentication remains unimplemented and production release is not approved.
