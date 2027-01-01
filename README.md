# Vélo 514 ghost API

The game and API can run on separate HTTPS hosts, including different ports. The PHP host needs no game assets or Node runtime. Use PHP 8.2+ with PDO MySQL and MariaDB 10.6+.

## WHC installation

Run `bash build.sh` or download the WHC-deployment artifact from Actions and unpack its outer wrapper locally. Extract **velo-ghost-backend.zip** directly into the dedicated HTTPS document root. Remove the uploaded ZIP immediately. Do not deploy GitHub’s source archive. The only root file in the deployment ZIP is index.php. Enable Show Hidden Files in cPanel to verify private/.htaccess survived extraction. Keep existing cPanel PHP handler settings.

**Before adding credentials**, open /private/schema.sql and /private/config.example.php on the API host. Both must return HTTP 403. Stop if either returns anything else. Apache 2.4 or a compatible server must honor Require all denied in .htaccess (AllowOverride AuthConfig). Nginx ignores .htaccess. Verify /index.php/health reaches PHP and returns 503 for missing settings. Repeat the protection checks after every upgrade. Keep backups outside the site and preserve private/config.php, which the ZIP excludes.


1. Create a database and import [private/schema.sql](private/schema.sql) once. Give the runtime account SELECT, INSERT and DELETE on rq_ghosts. Race rows use the same table with laps and seconds. The earlier branch's rq_ghosts table is compatible.
2. Copy private/config.example.php to private/config.php in cPanel. Set the DSN, database credentials and exact frontend origins (scheme, host and optional port, no path or trailing slash). Include the API origin if the game also runs there.
3. Import [private/sessions.sql](private/sessions.sql) for both new and existing installations. Grant SELECT, INSERT and DELETE on rq_sessions. Existing ghosts and browser deletion keys need no migration. Enable PHP sessions, cURL and outbound HTTPS to auth.bainer.ca. Keep PHP session storage private.
4. In Bainer Auth → OIDC → Client Registry, edit the existing **Vélo 514 public client**. Keep the riders authentication source, openid scope and S256 PKCE. Add the exact redirect URI `https://ghosts.velo514.bainer.ca/index.php/callback` on its own line. Keep the separate diagnostic callback if still needed. For a different host, register its exact HTTPS callback instead.
   On upgrades, preserve the database credentials and replace only the origins and oidc entries in private/config.php from [the example](private/config.example.php). Verify the client ID against the public registration. Remove client_secret. An old empty field is ignored. Add the game origin `https://kingbain.github.io` without a path. Import sessions.sql if needed. Restrict client access at Bainer Auth if membership should be limited. Otherwise every authenticated subject for this client joins the same ghost pool.
5. Enable HTTPS and PATH_INFO, preserving REQUEST_URI. PHP must see HTTPS=on or 1. Forward OPTIONS, GET, POST, DELETE and X-Ghost-Session and X-Delete-Key. Allow anonymous preflight. Limit rates on the host, omit callback query strings from logs and do not log credentials or session headers.
6. Serve ride-on-quest/ over HTTPS. Allow the API in connect-src. Use a trusted game origin dedicated to the game. Allow popups and preserve window.opener across login redirects (avoid COOP same-origin). In Settings → Ghost sharing, verify the API URL and sign in. Test both providers and disconnect. Check that signed-out rides still work and that uploads require separate opt-in.

## Sign-in and upgrades

The PHP popup keeps a five-minute state and PKCE verifier in a secure, HttpOnly, SameSite=Lax session. It exchanges the code directly with Bainer Auth and uses the resulting access token at UserInfo for the subject. No provider tokens are accepted from the game or stored. The popup sends an opaque session to the allowed game origin. The game checks the popup and API origin and keeps the session in memory. The database stores hashes of the session and issuer/subject. Expired rows are purged on login. Disconnect revokes the current ghost session only. Reloading loses the token and sessions expire after four hours. No background refresh or automatic reconnect. Uploaded ghosts retain their existing device-based deletion keys.

With the oidc entry present, a group key cannot grant access. Without that entry the old private key_hash configuration remains supported for legacy servers. Use the expandable group-key controls for those servers. Do not leave an older copy of the PHP entry point serving the same database.

## Behaviour and checks

GET /health verifies access and the table. POST /ghosts returns a record ID and a private deletion key. GET /ghosts filters by course, map version and direction. GET /races matches course, version and lap count, then orders by proximity to the target time in seconds. DELETE /ghosts/{id} also needs the original deletion key. All paths follow index.php.

Authenticated riders can read and contribute records. There is no anti-cheat. Only the rider name, avatar, game route, timing and replay points are shared. Rides stay until deleted. Back up both the database and browser data. The browser keeps the newest 100 deletion keys per server. Older records may require administrator removal. Rotate the group key if leaked.

Free rides qualify after 3 minutes. Race the Canal de Lachine from the island title screen. Results are asynchronous. Missing or unavailable opponents are filled by the simulator. Local saves still work offline. Failed uploads are not queued. Reports, stories, cloud saves and account management are outside this API.

## Verification

GitHub Actions runs tests/legacy.mjs and tests/oidc.mjs against disposable HTTPS and MariaDB services with synthetic sessions. Do not run these against production. The [game repository](https://github.com/KingBain/ride-on-quest) owns the cross-origin browser and race replay tests. Real provider sign-in needs a configured client and a manual test on the deployed hosts.
