#!/usr/bin/env bash
#
# Block until a MariaDB container started with `docker run -d` accepts
# connections.
#
# CI starts MariaDB as the job's first step instead of as a `services:`
# container, because the runner holds a service container's job until its
# health check passes — time spent idle before checkout. This is the wait that
# check used to do, moved to just before the first step that needs the
# database, so the container initialises while the steps before it run.
#
# The probe is the image's own healthcheck.sh, with exactly the flags the
# service container's --health-cmd used.
#
# Usage: wait-for-mariadb.sh <container-name> [timeout-seconds]
set -euo pipefail

CONTAINER="${1:?usage: wait-for-mariadb.sh <container-name> [timeout-seconds]}"
TIMEOUT="${2:-90}"

for ((i = 0; i < TIMEOUT; i++)); do
	if docker exec "${CONTAINER}" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
		echo "MariaDB (${CONTAINER}) is ready after ${i}s"
		exit 0
	fi
	sleep 1
done

echo "::error::MariaDB (${CONTAINER}) was not ready after ${TIMEOUT}s"
docker logs --tail 50 "${CONTAINER}" || true
exit 1
