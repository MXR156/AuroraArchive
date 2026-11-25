# Changelog

## Unreleased

- Preserve non-standard Docker host ports in generated redirects, asset URLs, and media URLs.
- Normalise reverse-proxy forwarding through the bundled Nginx server, reject malformed Host headers, and support an optional strict host allow-list.
- Defer trusted-host configuration until HTTP request handling so Artisan commands remain safe during container builds.
- Build frontend assets with the Node.js 26 LTS container image.
