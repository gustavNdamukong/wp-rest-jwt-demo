# WordPress REST API Auth Demo: JWT

A small WordPress plugin that lets an app **log in once, receive a JSON Web Token (JWT), and then call protected
REST API endpoints with that token** — the way phone apps and separate ("headless") JavaScript front ends log in
to WordPress.

It is a teaching example. It signs tokens with the standard PHP library
[`firebase/php-jwt`](https://github.com/firebase/php-jwt) when it is installed, and otherwise with a short,
hand-written signer, so you can see how a JWT works inside. Its twin,
[wp-rest-app-passwords-demo](https://github.com/gustavNdamukong/wp-rest-app-passwords-demo), offers the same two
protected endpoints using WordPress's built-in Application Passwords.

## What it does

| Endpoint | Method | Who may call it | Answers |
|---|---|---|---|
| `/wp-json/jwtdemo/v1/token` | POST | anyone, with a correct username and password | `{"token": "…", "expires_in": 3600, "signed_with": "…"}` |
| `/wp-json/jwtdemo/v1/me` | GET | any user with a valid token | the caller's user ID, username and roles |
| `/wp-json/jwtdemo/v1/admin-only` | GET | **administrators** with a valid token | a message only administrators can see |

Tokens are signed with **HS256** and expire after **one hour**. A tampered or expired token is refused with
**401**; a valid token belonging to a non-administrator gets **403** from `/admin-only`.

## Requirements

- WordPress (any modern version) and **PHP 8.0 or newer**
- A site served over **HTTPS** in production — the password and the token are as sensitive as each other
- Optional but recommended: [Composer](https://getcomposer.org/), to install `firebase/php-jwt`

## Installation

1. Download or clone this repository into your site's `wp-content/plugins/` folder, so you have
   `wp-content/plugins/wp-rest-jwt-demo/wp-rest-jwt-demo.php`.
2. Install the JWT library (recommended). In the plugin's folder, run:

   ```bash
   composer install
   ```

   This creates the `vendor/` folder (which is not stored in this repository). Without it, the plugin falls back to
   its hand-written signer; the token response's `signed_with` field tells you which one was used.
3. Add the secret to `wp-config.php` (next section).
4. In the dashboard, go to **Plugins** and activate **REST API Auth Demo: JWT**.

## The secret: `JWT_DEMO_SECRET` in `wp-config.php`

Every token is signed with a secret that only your server knows. **The secret must live in `wp-config.php` — never
in the plugin's code, never in a repository, never in the database.**

1. Make a long random secret, for example in a terminal:

   ```bash
   openssl rand -hex 32
   ```

   This prints 64 random characters.
2. Add this line to `wp-config.php`, above `/* That's all, stop editing! */`, pasting your own characters:

   ```php
   define( 'JWT_DEMO_SECRET', 'paste-your-64-random-characters-here' );
   ```

- Without it, `/token` answers **500** `jwt_not_configured`.
- Anyone who knows the secret can create tokens for **any** user. If it ever leaks, replace it: every existing
  token stops working at once, and users simply log in again.
- `wp-config.php` also holds your database password: never commit it to a public repository.

## Trying it out

Replace `example.com` and the login details with your own:

```bash
# 1. Log in once and receive a token
curl -i -X POST https://example.com/wp-json/jwtdemo/v1/token \
  --data-urlencode 'username=admin' --data-urlencode 'password=your-password'

# 2. Keep the token in a shell variable, and send it with each request
TOKEN='paste-the-token-here'
curl -i -H "Authorization: Bearer $TOKEN" https://example.com/wp-json/jwtdemo/v1/me
curl -i -H "Authorization: Bearer $TOKEN" https://example.com/wp-json/jwtdemo/v1/admin-only

# 3. Tamper with the token (change its last character): 401
curl -i -H "Authorization: Bearer ${TOKEN%?}x" https://example.com/wp-json/jwtdemo/v1/me

# 4. When finished, forget the token
unset TOKEN
```

| Request | Expected status |
|---|---|
| `/token`, correct username and password | **200** and a token |
| `/token`, wrong password | **403** `jwt_bad_login` |
| `/me` or `/admin-only` with no token, or a tampered/expired one | **401** `rest_forbidden` |
| `/me` with a valid token | **200** |
| `/admin-only` with an administrator's token | **200** |
| `/admin-only` with a non-administrator's token | **403** `rest_forbidden` |

## Good to know

- **A JWT is signed, not encrypted.** Anyone holding a token can read its payload (user ID, times). Never put
  private data in it.
- **Apache and the `Authorization` header.** Some Apache set-ups don't pass the `Authorization` header to PHP.
  WordPress's standard `.htaccess` includes the line that fixes this:
  `RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]`. If every token is refused, check it is there.
- **This is a demo.** For a production site, keep `firebase/php-jwt` installed (or use a maintained JWT plugin
  from wordpress.org), always use HTTPS, and consider limiting login attempts on the `/token` endpoint.

## Licence

GPL-2.0-or-later, the same licence as WordPress. See [LICENSE](LICENSE).
