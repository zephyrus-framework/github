# zephyrus-framework/github

[![CI](https://github.com/zephyrus-framework/github/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/zephyrus-framework/github/actions/workflows/ci.yml)
[![Packagist version](https://img.shields.io/packagist/v/zephyrus-framework/github)](https://packagist.org/packages/zephyrus-framework/github)
[![License](https://img.shields.io/packagist/l/zephyrus-framework/github)](LICENSE)

GitHub for PHP 8.4: "Sign in with GitHub" (OAuth web flow with PKCE), GitHub App authentication
(JWT, cached installation tokens, installation link), webhook signature verification and a small
REST client bound to one token. It has no session of its own: the application keeps the state and
the PKCE verifier, so it fits any request lifecycle.

The package depends on no framework. It is made for [Zephyrus](https://github.com/zephyrus-framework)
applications, but it installs and runs beside any other framework or none.

## Requirements and installation

- PHP ^8.4 with `ext-openssl`
- `guzzlehttp/guzzle` ^7.9 and `psr/clock` ^1.0 (installed by Composer)

```bash
composer require zephyrus-framework/github
```

Every client takes an optional Guzzle `ClientInterface` and an optional `User-Agent` (`null` sends
`zephyrus-framework/github`); the OAuth and App clients also take an optional PSR-20 clock. Without
a Guzzle client, the package builds one with a 15 second timeout, a 5 second connect timeout and at
most 5 redirects, https only. A client you inject replaces it: give it a `timeout` and a
`connect_timeout` of its own, since Guzzle sets none and would wait forever on a stalled connection.

## Sign in with GitHub (OAuth)

Create an OAuth App (or use a GitHub App's client credentials) and register the callback URL, then
build the configuration. `redirect_uri` is absolute and must match the one registered with GitHub;
it must be `https`, except `http` on `localhost`, `127.0.0.1` and `[::1]`.

```php
use Zephyrus\GitHub\OAuth\OAuthClient;
use Zephyrus\GitHub\OAuth\OAuthConfiguration;

$config = OAuthConfiguration::fromArray([
    'client_id' => getenv('GITHUB_CLIENT_ID'),
    'client_secret' => getenv('GITHUB_CLIENT_SECRET'),
    'redirect_uri' => 'https://app.example.com/github/callback',
]);
$oauth = new OAuthClient($config);
```

`fromArray()` reads each key in snake_case or camelCase (`client_id` or `clientId`). It throws a
`ConfigurationException` on an unknown key, a key given in both spellings, a missing key, a key that
is not set (`null` or `false`, what an undefined environment variable gives) and a non-string value.
`new OAuthConfiguration($clientId, $clientSecret, $redirectUri)` checks the values the same way.

### The login action

`createAuthorizationRequest()` returns the URL to send the user to, a `state` and the PKCE
`codeVerifier`. Store the last two where only this browser session can read them, then redirect.

```php
session_start();

// read:org only when the application also links App installations (see canAdminister()).
$request = $oauth->createAuthorizationRequest(['read:user', 'user:email', 'read:org']);
$_SESSION['github_state'] = $request->state;
$_SESSION['github_verifier'] = $request->codeVerifier;

header('Location: ' . $request->url);
exit;
```

The scopes default to `read:user` and `user:email`. A GitHub App ignores scopes: its permissions
decide what a user token can do.

### The callback

`handleCallback()` checks the state first, then turns an error GitHub sent back (the user clicked
Cancel) into an exception, then trades the code for a token. Call the API with that token.

```php
use Zephyrus\GitHub\Exception\AuthorizationDeniedException;
use Zephyrus\GitHub\Exception\InvalidGrantException;
use Zephyrus\GitHub\Exception\InvalidStateException;
use Zephyrus\GitHub\GitHubClient;

session_start();

$state = $_SESSION['github_state'] ?? '';
$verifier = $_SESSION['github_verifier'] ?? '';
unset($_SESSION['github_state'], $_SESSION['github_verifier']);

try {
    $token = $oauth->handleCallback($_GET, $state, $verifier);

    $github = new GitHubClient($token->token);
    $user = $github->getAuthenticatedUser();
    $emails = $github->getEmails(); // verified addresses only
} catch (AuthorizationDeniedException) {
    header('Location: /login');
    exit;
} catch (InvalidStateException | InvalidGrantException) {
    header('Location: /login/github');
    exit;
}

session_regenerate_id(true); // a session id chosen by the client must not outlive the sign-in
$_SESSION['github_user'] = $user->toArray();
$_SESSION['github_token'] = $token->token;
```

`exchangeCode($code, $verifier)` does the exchange alone, for a callback that checks the state with
`State::verify($expected, $received)` and reads the code itself.

`getEmails(false)` also returns the unverified addresses. Trust only a verified address to identify
a person: `$email->verified` and `$email->primary` tell which one it is.

The `AccessToken` holds `token`, `tokenType`, `scopes`, `refreshToken`, `expiresAt` and
`refreshTokenExpiresAt`; the last three are `null` for an OAuth App, whose tokens do not expire.

What the user should see:

| Exception | Meaning | What to do |
| --- | --- | --- |
| `InvalidStateException` | The state is missing or differs: a forged or stale callback | Restart the login, show nothing technical |
| `AuthorizationDeniedException` | The user declined on GitHub (`error=access_denied`) | Back to the sign-in page, no error tone |
| `InvalidGrantException` | The code is wrong, expired or already used (valid for 10 minutes, single use) | Restart the login |
| `OAuthException` | GitHub sent back another error, such as `redirect_uri_mismatch`, or refused the exchange (`getError()` has its code) | Log it, show a generic failure |
| `GitHubException` | The request could not be sent, the answer is unusable, or the callback carries neither a code nor an error | Log it, show a generic failure |

`AuthorizationDeniedException` and `InvalidGrantException` extend `OAuthException`, which extends
`GitHubException`.

### Refreshing a GitHub App user token

A GitHub App with expiring user tokens returns a refresh token with the access token. Trade it for a
new pair (the old refresh token stops working, so store both new values):

```php
$token = $oauth->refreshAccessToken($storedRefreshToken);

$token->token;
$token->refreshToken;
$token->expiresAt; // \DateTimeImmutable
```

It throws `InvalidGrantException` when the refresh token is wrong or expired: the user must sign in
again. Unlike its predecessor, it never returns `null`.

## GitHub Apps

An App authenticates twice: as itself with a short-lived JWT (to read an installation and to ask for
tokens), and as an installation with a token that expires after an hour.

```php
use Zephyrus\GitHub\App\AppClient;
use Zephyrus\GitHub\App\AppConfiguration;

$config = AppConfiguration::fromArray([
    'app_id' => getenv('GITHUB_APP_ID'),
    'private_key' => getenv('GITHUB_APP_PRIVATE_KEY'),
    'slug' => 'acme-widget',
]);
$app = new AppClient($config);
```

- `app_id`: the numeric App ID or the Client ID, as a string or an integer.
- `private_key`: the unencrypted RSA key in PEM format, the text of the `.pem` file GitHub gives you.
  A one-line environment variable works: literal `\n` sequences are turned into newlines. Keep it
  out of version control and out of the YAML file.
- `slug`: the App's URL name (`github.com/apps/<slug>`), needed only for the installation link;
  `null` or `false` means none.

Each key is also read in camelCase (`appId`, `privateKey`), with the same refusals as the OAuth
configuration.

```bash
export GITHUB_APP_PRIVATE_KEY="$(awk '{printf "%s\\n", $0}' acme-widget.private-key.pem)"
```

### The installation link and the setup callback

```php
// Link: send the user to GitHub to install the App.
$request = $app->createInstallationRequest();
header('Location: ' . $request->url);
exit;
```

```php
// Setup URL (the "Setup URL" field of the App's settings). GitHub sends the user back with
// "setup_action": "install" or "update" (enable "Redirect on update") with an "installation_id",
// or "request" when a member asked an organization owner to approve the App.
// A redirect started on GitHub carries no state: the ownership check below is what makes a forged
// "installation_id" harmless.
$setupAction = $_GET['setup_action'] ?? null;
if ($setupAction === 'request') {
    exit('Your request is waiting for approval by an organization owner.');
}

session_start();
$userToken = $_SESSION['github_token'] ?? null;
if (!is_string($userToken)) {
    // Remember this setup URL in the session to resume the installation after the sign-in.
    header('Location: /login/github');
    exit;
}

$installationId = $_GET['installation_id'] ?? null;
if (!in_array($setupAction, ['install', 'update'], true)
    || !is_string($installationId) || preg_match('/^[1-9][0-9]*\z/', $installationId) !== 1) {
    http_response_code(400);
    exit('This setup link is incomplete.');
}
$installationId = (int) $installationId;
```

**`installation_id` proves nothing.** Anyone can open the setup URL with another customer's id, and
the App JWT behind `getInstallation()` reads every installation of the App. Before linking the
installation to anything, confirm with the signed-in user's own GitHub token that the user
administers the installation's account:

```php
use Zephyrus\GitHub\Exception\ApiException;
use Zephyrus\GitHub\Exception\NotFoundException;
use Zephyrus\GitHub\Exception\UnauthorizedException;
use Zephyrus\GitHub\GitHubClient;

try {
    $installation = $app->getInstallation($installationId, awaitFreshInstall: true);
} catch (NotFoundException) {
    http_response_code(404);
    exit('GitHub does not know this installation.');
}
$github = new GitHubClient($userToken);
try {
    $administers = $github->canAdminister($installation->account);
} catch (UnauthorizedException) {
    header('Location: /login/github'); // the user token was revoked or has expired
    exit;
} catch (ApiException $e) {
    if ($e->getStatusCode() !== 403) {
        throw $e;
    }
    error_log($e->getMessage()); // GitHub's reason
    http_response_code(403);
    exit('GitHub refused the check: ask an organization owner to approve this application'
        . ' if your organization restricts third-party access.');
}
if (!$administers) {
    http_response_code(403);
    exit('Only an owner of this GitHub account can link it.');
}
```

`canAdminister()` works with any user token; an OAuth App token needs the `read:org` scope for an
organization (ask for it at sign-in). Without it, GitHub may answer 404, which `canAdminister()`
reads as "no": it fails closed. A `User` account must be the signed-in user; an `Organization`
account needs the user's active admin membership (`getOrganizationMembership()`), and a user who is
not a member gets `false`. Both are compared by id, so a renamed or recycled login never matches. A
403 is not a "no": the organization may restrict OAuth App access, or the token may lack a
permission. The exception message carries GitHub's reason: log it.

`createInstallationRequest()` also returns a `state`, which GitHub sends back only when the install
started from that link: use it to restore your own context (the page to return to), never as the
ownership check.

With a GitHub App user token (the user signed in through the App's own client ID and secret, or the
App requests user authorization during installation), `getUserInstallations()` is an alternative
that needs no installation lookup first:

```php
use Zephyrus\GitHub\App\Installation;
use Zephyrus\GitHub\GitHubClient;

$github = new GitHubClient($userToken);
$owned = array_any($github->getUserInstallations(), fn (Installation $mine): bool => $mine->id === $installationId);
if (!$owned) {
    http_response_code(403);
    exit('Only an owner of this GitHub account can link it.');
}
$installation = $app->getInstallation($installationId, awaitFreshInstall: true);
```

Then link it. The recipe links the installation to the signed-in user. When the target is a shared
context (a team workspace the session points to), confirm with a POST that carries a CSRF token
first: a cross-site GET could make a signed-in admin link their own installation there.

```php
$installation->id;
$installation->account->login;       // the user or organization
$installation->repositorySelection;  // "all" or "selected"
$installation->permissions;          // ["contents" => "read", ...]
$installation->isSuspended();
```

A fresh installation can answer 404 for a second or two after the setup redirect. With
`awaitFreshInstall: true`, `getInstallation()` retries a 404 twice, after 500 then 1500 ms, before
giving up with a `NotFoundException`. Pass it only on the setup callback: nothing else retries, so
an unknown or removed installation fails at once everywhere else.

### Acting as the installation

`forInstallation()` returns a `GitHubClient` bound to an installation token. The token is created
once per installation, kept in memory by the `AppClient` and renewed when it expires in less than 5
minutes. Keep the `AppClient` instance alive for the whole process (or request) to benefit from it.

```php
$github = $app->forInstallation($installation->id);

foreach ($github->getInstallationRepositories() as $repository) {
    echo $repository->fullName, "\n";
}
$github->createIssue('acme', 'widget', 'Dependencies are outdated', 'Please update.', ['maintenance']);
```

`getInstallationToken($installationId)` returns that cached `InstallationToken` itself (`->token`,
`->expiresAt`), for a tool that needs the raw token. Nothing is persisted: a new process asks GitHub
for a new token.

### Narrowing a token

Hand a token the least it needs, for example to a job or a third-party tool:

```php
$token = $app->createInstallationToken(
    $installation->id,
    repositories: ['widget'],                 // repository names
    permissions: ['issues' => 'write'],       // never more than the App was granted
);

$token->token;
$token->expiresAt;
$github = new \Zephyrus\GitHub\GitHubClient($token->token);
```

This always asks GitHub for a new token and does not touch the cache. `createJwt()` returns the App
JWT (valid for about 9 minutes) if you need to call another App endpoint yourself.

## Webhooks

GitHub signs every delivery with your webhook secret in `X-Hub-Signature-256`. Verify the **raw
body, before decoding it**: a re-encoded payload no longer matches.

```php
use Zephyrus\GitHub\Exception\InvalidSignatureException;
use Zephyrus\GitHub\Webhook\WebhookSignature;

$payload = file_get_contents('php://input');

try {
    WebhookSignature::verify(
        $payload,
        $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? null,
        (string) getenv('GITHUB_WEBHOOK_SECRET'),
    );
} catch (InvalidSignatureException) {
    http_response_code(401);
    exit;
}

$event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
```

A missing, malformed or mismatching signature throws `InvalidSignatureException`; an empty secret
throws `\InvalidArgumentException` (a bug in your setup, not in the delivery). The comparison is
constant-time.

## REST client reference

`GitHubClient` is bound to one token: `new GitHubClient($token)`. Every method validates its
arguments before sending anything (`\InvalidArgumentException`) and throws a `GitHubException` when
the call fails. Lists are paginated for you.

| Method | Endpoint | Token |
| --- | --- | --- |
| `getAuthenticatedUser()` | `GET /user` | User |
| `getUser($login)` | `GET /users/{login}` | Any |
| `getEmails($verifiedOnly = true)` | `GET /user/emails` | User, `user:email` scope |
| `getOrganizations($role = null)` | `GET /user/orgs`, or `GET /user/memberships/orgs` with `"admin"` or `"member"` | User, `read:org` scope |
| `getOrganization($login)` | `GET /orgs/{org}` | Any |
| `getOrganizationMembership($org)` | `GET /user/memberships/orgs/{org}` | User, `read:org` scope |
| `canAdminister($account)` | `GET /user`, or `GET /user/memberships/orgs/{org}` for an organization | User, `read:org` scope for an organization |
| `getSocialAccounts($login)` | `GET /users/{login}/social_accounts` | Any |
| `getRepositories()` | `GET /user/repos` | User |
| `getOrganizationRepositories($org)` | `GET /orgs/{org}/repos` | Any |
| `getInstallationRepositories()` | `GET /installation/repositories` | Installation |
| `getUserInstallations()` | `GET /user/installations` | A user token issued through the GitHub App (its client ID and secret, or user authorization during installation): an OAuth App token gets a 403 |
| `getRepository($owner, $repo)` | `GET /repos/{owner}/{repo}` | One that can read it |
| `getBranches($owner, $repo)` | `GET /repos/{owner}/{repo}/branches` | One that can read it |
| `getReleases($owner, $repo)` | `GET /repos/{owner}/{repo}/releases` | One that can read it |
| `downloadZipball($owner, $repo, $ref, $targetFile)` | `GET /repos/{owner}/{repo}/zipball/{ref}` | One that can read it |
| `dispatchRepositoryEvent($owner, $repo, $eventType, $clientPayload = [])` | `POST /repos/{owner}/{repo}/dispatches` | Write access to contents |
| `createIssue($owner, $repo, $title, $body = '', $labels = [])` | `POST /repos/{owner}/{repo}/issues` | Write access to issues |
| `addIssueLabels($owner, $repo, $issueNumber, $labels)` | `POST /repos/{owner}/{repo}/issues/{number}/labels` | Write access to issues |
| `ensureLabel($owner, $repo, $name, $color = 'ededed', $description = '')` | `POST /repos/{owner}/{repo}/labels` | Write access to issues |
| `request($method, $path, $query = [], $json = null)` | Any endpoint of `api.github.com` | What the endpoint needs |

"Any" means a user or installation token (public data). The App-level calls (`getInstallation()`,
`createInstallationToken()`) belong to `AppClient` and use the App JWT. A token that lacks a scope
or permission gets an `ApiException` with status 403 or 404.

The results are readonly models: `User`, `Organization`, `OrganizationMembership`, `Account`,
`Email`, `SocialAccount`, `Repository`, `Branch`, `Release` and `Issue`, with camelCase properties
(`$repository->fullName`, `$release->tagName`). Each has `toArray()`, which returns GitHub's payload
as received (an organization `Account` from `getOrganizations()` or a membership also carries the
`type` GitHub leaves out there), and a static `fromArray()` that rebuilds the model from it, so a
model can live in a session or a cache.

```php
$_SESSION['github_user'] = $user->toArray();
$user = \Zephyrus\GitHub\Model\User::fromArray($_SESSION['github_user']);
```

`ensureLabel()` returns `true` when it created the label and `false` when it already existed.
`downloadZipball()` writes exactly the file you name, in a directory that must already exist and be
writable; it replaces an existing file, and the file it writes is readable by its owner only (0600).

```php
$github->downloadZipball('acme', 'widget', 'main', '/var/tmp/widget-main.zip');
```

`request()` reaches any other endpoint with the client's token, through the same transport and with
the same exceptions. The path starts with `/` and holds only visible ASCII characters: encode every
segment you build from data with `rawurlencode()`, and pass the query as an array. It returns the
decoded JSON body, or `null` when the body is empty (a 204), and reads a single page.

```php
$topics = $github->request('GET', '/repos/acme/widget/topics')['names'] ?? [];
$github->request('PUT', '/repos/acme/widget/topics', json: ['names' => [...$topics, 'oauth']]);
```

## Errors

```
\RuntimeException
└── GitHubException
    ├── ApiException               GitHub answered 400 or more: getStatusCode(), getErrors()
    │   ├── UnauthorizedException  401: the token is invalid or expired
    │   └── NotFoundException      404: missing, or hidden from this token
    ├── OAuthException             GitHub refused the authorization or a token request: getError()
    │   ├── AuthorizationDeniedException  the user declined the authorization
    │   └── InvalidGrantException  the code or refresh token is expired, used or wrong
    ├── UnexpectedResponseException  an answer this package cannot use
    ├── InvalidStateException      the callback's state does not match
    └── InvalidSignatureException  a webhook signature does not verify

\InvalidArgumentException
└── ConfigurationException         an invalid configuration, raised at boot
```

Catch `ConfigurationException` where you build the configuration, `AuthorizationDeniedException`,
`InvalidStateException` and `InvalidGrantException` in the OAuth callback,
`InvalidSignatureException` in the webhook, and `UnauthorizedException` where a stored user token
may have been revoked (ask the user to sign in again). Catch `GitHubException` for the rest. A
plain `\InvalidArgumentException` from a client method means your code passed a bad argument.
Messages never contain a token, a secret, a code or a private key.

## Using it in a Zephyrus application

Zephyrus ignores a top-level `config.yml` section unless a `ConfigSection` subclass is registered
for it. Add one in your application, with secrets read from the environment through `!env`:

```yaml
github:
  oauth:
    client_id: !env GITHUB_CLIENT_ID
    client_secret: !env GITHUB_CLIENT_SECRET
    redirect_uri: https://app.example.com/github/callback
  app:
    app_id: !env GITHUB_APP_ID
    private_key: !env GITHUB_APP_PRIVATE_KEY
    slug: acme-widget
```

```php
namespace App\Config;

use Zephyrus\Core\Config\ConfigSection;
use Zephyrus\GitHub\App\AppConfiguration;
use Zephyrus\GitHub\OAuth\OAuthConfiguration;

final class GitHubConfig extends ConfigSection
{
    public function oauth(): OAuthConfiguration
    {
        return OAuthConfiguration::fromArray($this->getArray('oauth'));
    }

    public function app(): AppConfiguration
    {
        return AppConfiguration::fromArray($this->getArray('app'));
    }
}
```

```php
use Zephyrus\Core\Config\Configuration;
use Zephyrus\GitHub\App\AppClient;
use Zephyrus\GitHub\OAuth\OAuthClient;

$configuration = Configuration::fromYamlFile('config.yml', ['github' => App\Config\GitHubConfig::class]);
$github = $configuration->section('github');

$oauth = new OAuthClient($github->oauth());
$app = new AppClient($github->app());
```

Zephyrus hands the nested keys over in camelCase (`clientId`), which `fromArray()` reads like the
snake_case ones. An undefined environment variable reaches it as `null` and is refused as not set,
except the optional `slug`, where `null` means no slug. A section may hold only `oauth`, only `app`,
or both: build what you use.

## Testing your application

Every client takes a Guzzle `ClientInterface`: give it a `MockHandler` stack and nothing leaves your
machine.

```php
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Zephyrus\GitHub\GitHubClient;

$history = [];
$stack = HandlerStack::create(new MockHandler([
    new Response(200, [], json_encode([
        'id' => 1, 'login' => 'octo', 'node_id' => 'N', 'type' => 'User',
        'avatar_url' => 'https://example.com/a.png', 'html_url' => 'https://github.com/octo',
    ])),
]));
$stack->push(Middleware::history($history));

$github = new GitHubClient('<token>', new Client(['handler' => $stack]));
$github->getAuthenticatedUser()->login; // "octo"
$history[0]['request']->getUri()->getPath(); // "/user"
```

Responses are consumed in order: the OAuth client sends one request per exchange, `forInstallation()`
one request for the token, then your calls. The package turns Guzzle's `http_errors` off on every
request, so a queued 4xx or 5xx `Response` reaches it as GitHub's answer. For an `AppClient` test,
give `installationRetryDelays: [0, 0]` so `awaitFreshInstall` does not sleep, and a PSR-20 clock of
your own to control expiry.

## Migrating from `ophelios/pulsar-oauth-github`

The namespace changes from `Pulsar\OAuth\GitHub` to `Zephyrus\GitHub`, and the package no longer
needs Zephyrus, a global request or `$_SESSION`.

| `ophelios/pulsar-oauth-github` | `zephyrus-framework/github` |
| --- | --- |
| `GitHubOauthConfiguration` with `client_id`, `client_secret` and a relative `callback` | `OAuthConfiguration` with `client_id`, `client_secret` and an absolute `redirect_uri` |
| `GitHubOauth::getAuthorizationUrl()` wrote `$_SESSION['oauth_state']` and `$_SESSION['pkce_verifier']` | `OAuthClient::createAuthorizationRequest()` returns the URL, `state` and `codeVerifier`: store them yourself |
| Callback state compared by hand | `handleCallback($_GET, $state, $verifier)` checks it, or `State::verify($expected, $received)` alone |
| `getAccessToken($code)` returned a `string`, reading the verifier from the session | `handleCallback()` or `exchangeCode($code, $verifier)` returns an `AccessToken` (`->token`) |
| Nothing handled a cancelled sign-in (`error=access_denied`) | `handleCallback()` throws `AuthorizationDeniedException` |
| `refreshAccessToken()` returned `?string` | `refreshAccessToken()` returns an `AccessToken` or throws |
| `Exceptions\GitHubException` and its subclasses extended `\Exception` | `Exception\GitHubException` (singular namespace) and its subclasses extend `\RuntimeException` |
| `GitHubHttpClient`, injected into `GitHubOauth` and `GitHubService` | Gone: inject any Guzzle `ClientInterface` |
| `GitHubService` | `GitHubClient` |
| `getUser()` | `getAuthenticatedUser()` |
| `getUserEmails()` returned GitHub's raw arrays | `getEmails()` returns `Email` objects |
| `getUserOrganizations()` returned full organizations as `stdClass` | `getOrganizations()` returns `Account` objects (`id`, `login`, `type`, `avatarUrl`) |
| `getOrganization($orgName)` returned a `stdClass` | `getOrganization($login)` returns an `Organization` |
| `getUserRepositories()` | `getRepositories()` |
| `getRepository($fullName)` | `getRepository($owner, $repo)` |
| `$branch->commit->sha` | `$branch->commitSha` |
| `downloadRepositoryZip($owner, $repo, $ref, $directory)` returned a path it built | `downloadZipball($owner, $repo, $ref, $targetFile)` writes the exact file you name |
| Entities with snake_case properties and `getRawData()` | Readonly models with camelCase properties; `toArray()` returns GitHub's payload, `fromArray()` rebuilds the model |

## Security notes

- The OAuth state is 32 random bytes, compared in constant time, and the flow uses PKCE (S256). Make
  the state single-use: remove it from the session when you read it, as above.
- Secrets are masked in `var_dump()`, `print_r()` and `json_encode()`, so also in a logger that
  serializes objects to JSON such as Monolog: the client secret, the private key, the code verifier
  and every token show as `********`. `var_export()` and an `(array)` cast still show them: never log
  an object that way. Sensitive parameters are also hidden from stack traces.
- The token is only ever sent to `api.github.com`. A pagination link that points elsewhere is
  refused, and the OAuth exchange posts to `github.com/login/oauth/access_token` without following
  redirects. The archive download follows GitHub's https redirect to its archive host, and Guzzle
  drops the `Authorization` header when the host changes; if you inject your own client, you own its
  redirect policy.
- A downloaded archive is written only to the file you name: the body goes to a temporary file in
  the same directory and is renamed onto the target after a successful answer.
- Outside text echoed in an exception message (a GitHub error, an unknown configuration key) is
  flattened to one line of valid UTF-8 and cut at 200 characters.
- The App private key must be unencrypted PEM RSA. Provide it through the environment or a secret
  store, never in a committed file.

## Versioning

This package is in the 0.x series: a minor version may include breaking changes until 1.0. From 1.0
it follows [semantic versioning](https://semver.org). See the [changelog](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).
