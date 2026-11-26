# Changelog

## Unreleased

- Preserve non-standard Docker host ports in generated redirects, asset URLs, and media URLs.
- Normalise reverse-proxy forwarding through the bundled Nginx server, reject malformed Host headers, and support an optional strict host allow-list.
- Defer trusted-host configuration until HTTP request handling so Artisan commands remain safe during container builds.
- Build frontend assets with the Node.js 26 LTS container image.
- Add a dry-run-first command for safely migrating an existing AuroraArchive SQLite database to an empty MySQL/MariaDB database.
- Make Docker health checks compatible with strict trusted-host allow-lists by probing Laravel with an allowed hostname.
