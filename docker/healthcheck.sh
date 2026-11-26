#!/bin/sh
set -eu

health_host="${AURORAARCHIVE_TRUSTED_HOSTS:-127.0.0.1}"
health_host="${health_host%%,*}"
health_host="$(printf '%s' "$health_host" | sed 's/^[[:space:]]*//;s/[[:space:]]*$//')"

if [ -z "$health_host" ]; then
    health_host=127.0.0.1
fi

curl --fail --silent --show-error \
    --header "Host: $health_host" \
    http://127.0.0.1/up >/dev/null
