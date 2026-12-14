# MCP for customers (client mode), 2026-12-12

Off by default: setting `mcp[client_mode]` (parameter `mcp_client_mode`), also needs `mcp_is_enabled`.

## Endpoints

| Address | Who |
| --- | --- |
| `/api/v1/mcp/shop` | guest (a signed in token also works) |
| `/api/v1/mcp/account` | OAuth sign in required (401 + `WWW-Authenticate` starts it) |
| `/.well-known/oauth-protected-resource[/...]`, `/.well-known/oauth-authorization-server` | discovery |
| `/oauth/register`, `/oauth/authorize`, `/oauth/token` | OAuth 2.1: dynamic registration, PKCE S256, rotated refresh tokens |

`/api/v1/mcp` (staff, API keys) is unchanged and does not know the client tools; API keys mean nothing on the client addresses.

## Tools

Public catalog (4 existing tools), `shop_info`, `order_create` (shop prices only, letters as from the cart, 10 per hour per address,
`dry_run`), `order_status` (by uuid). Signed in: `me_get`, `me_update` (no login/e-mail/phone/password), `my_order_list`, `my_order_get`.
Payment: `payment_url` of the payment plugin, the person pays in the browser and the plugin brings them back.
A plugin adds a customer tool with `registerClientTool()` of the `mcp` container entry (extend `AbstractMcpClientTool`).

## Rules

- The access token keeps the user in `data.user` and leaves `uuid` empty: the site and the REST API read `uuid` as a session.
- Refresh tokens are in `oauth_grant`, not `user_token`; a password change or a blocked account ends the access at once.
- Sign in and registration are throttled (`user_login_attempts`); registration follows `user_is_enabled` and `user_confirmation`.

## Deployment

nginx must pass `/.well-known/` to PHP (changed in `docker/rootfs/etc/nginx/nginx.conf`, needs a new image); an outer proxy too.
`common_homepage` must be the public https address: it is the OAuth issuer. Run `phinx migrate` (two new tables).

## Not done

Translations of the consent page (English keys), a list of connected applications in the profile (revoke = change the password).
Not tried with a real MCP client yet.
