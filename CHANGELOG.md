# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). This project is in
the 0.x series: a minor version may include breaking changes until 1.0, which will follow
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-11-27

### Added

- GitHub OAuth web flow with PKCE and no session of its own: authorization request, code exchange and GitHub App user token refresh, returning typed access tokens.
- Anti-forgery state generation and constant-time verification for OAuth and installation callbacks.
- GitHub App authentication: App JWT, installation link, installation lookup and installation tokens cached until 5 minutes before expiry, optionally narrowed to repositories and permissions.
- Webhook signature verification (`X-Hub-Signature-256`) on the raw request body.
- Token-bound REST client for users, emails, organizations, repositories, branches, releases, repository archives, repository dispatch events, issues and labels, with automatic pagination.
- Readonly models that keep GitHub's payload through `toArray()` and `fromArray()`.
- Typed exceptions distinguishing API, authorization, state, signature, response and configuration failures, with messages that never carry secrets.
- Validated `fromArray()` configuration for OAuth and App credentials, with secrets masked in dumps.
- Injectable Guzzle client, PSR-20 clock and user agent, for tests and custom transports.

[Unreleased]: https://github.com/zephyrus-framework/github/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/zephyrus-framework/github/releases/tag/v0.1.0
