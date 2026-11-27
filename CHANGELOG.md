# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). This project is in
the 0.x series: a minor version may include breaking changes until 1.0, which will follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-11-27

### Added

- GitHub OAuth web flow with PKCE and no session of its own: authorization request, a one-call callback (`handleCallback()`: state check, a cancelled sign-in as `AuthorizationDeniedException`, code exchange) and GitHub App user token refresh, returning typed access tokens.
- Anti-forgery state generation and constant-time verification for OAuth and installation callbacks.
- GitHub App authentication: App JWT, installation link, installation lookup (retrying a 404 when `awaitFreshInstall` asks for it) and installation tokens cached until 5 minutes before expiry (`getInstallationToken()`), optionally narrowed to repositories and permissions.
- Installation ownership check for the setup callback with any user token: `canAdminister()` compares a user account with the signed-in user and reads an organization through `getOrganizationMembership()` (active admin, matched by id).
- Webhook signature verification (`X-Hub-Signature-256`) on the raw request body.
- Token-bound REST client for users, emails, organizations, repositories, branches, releases, repository archives, repository dispatch events, issues, labels and the user's App installations (`getUserInstallations()`), with automatic pagination, and `request()` for any other endpoint.
- Readonly models that keep GitHub's payload through `toArray()` and `fromArray()`.
- Typed exceptions distinguishing API, authorization, state, signature, response and configuration failures, with messages that never carry secrets.
- Validated `fromArray()` configuration for OAuth and App credentials, reading each key in snake_case or camelCase, with secrets masked in dumps and in `json_encode()`.
- Injectable Guzzle client, PSR-20 clock and user agent, for tests and custom transports.

[Unreleased]: https://github.com/zephyrus-framework/github/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/zephyrus-framework/github/releases/tag/v0.1.0
