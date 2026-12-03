#!/bin/bash
# SessionStart hook, Claude cloud sessions only: start docker, then set up the project (php image,
# dependencies). Does nothing on a laptop or in CI. See docs/external/ghcr.md.
[ "$CLAUDE_CODE_REMOTE" = "true" ] || exit 0
# cd "" succeeds in bash, so an unset project dir must stop here, not set up whatever folder this is.
[ -n "$CLAUDE_PROJECT_DIR" ] && cd "$CLAUDE_PROJECT_DIR" || exit 0
# Docker is installed but not running, both on a fresh machine and after a resume (a resumed session
# restarts the machine: files stay, processes do not). setsid detaches dockerd so it keeps running
# after this hook ends. Docker Hub answers 429 to anonymous pulls from the shared cloud addresses,
# so Docker Hub images come through Google's public mirror; dockerd falls back to Docker Hub for an
# image the mirror lacks.
# Pid files from before the restart are removed first. A pid number is reused after a restart, so
# "a process with this pid runs" is not enough: it must be the program itself. Otherwise dockerd
# refuses to start (docker.pid), or takes another process for its containerd and gives up after
# 15 s with "timeout waiting for containerd to start" (containerd.pid).
runs() { [ "$(cat "/proc/$(cat "$1" 2>/dev/null)/comm" 2>/dev/null)" = "$2" ]; }
if ! docker info >/dev/null 2>&1; then
  # No docker on this machine: nothing to start or set up.
  command -v dockerd >/dev/null || { echo "dockerd is not installed, skipping the docker setup"; exit 0; }
  if ! runs /var/run/docker.pid dockerd; then
    runs /var/run/docker/containerd/containerd.pid containerd \
      || rm -f /var/run/docker/containerd/containerd.pid
    rm -f /var/run/docker.pid
    setsid nohup dockerd --registry-mirror=https://mirror.gcr.io >>/var/log/dockerd.log 2>&1 < /dev/null &
  fi
  for i in $(seq 1 60); do docker info >/dev/null 2>&1 && break; sleep 1; done
fi
if ! docker info >/dev/null 2>&1; then
  echo "docker did not start within a minute, see /var/log/dockerd.log"
  exit 0
fi

# Containers reach the package registries (Packagist, npm) through the session's TLS-intercepting
# proxy, so they must trust its CA. compose reads compose.override.yaml by itself; it is git-ignored
# and only written here, so laptops and CI never see it. The services and variables are this
# project's: php (Composer: SSL_CERT_FILE) and node (npm: NODE_EXTRA_CA_CERTS).
# GHCR needs no login here: the proxy adds the read:packages token saved on the cloud environment.
CA=/root/.ccr/ca-bundle.crt
if [ -f "$CA" ]; then
  cat > compose.override.yaml <<YAML
# Written by .claude/hooks/cloud-up.sh (Claude cloud session only). Not in git.
services:
  php:
    volumes: ["$CA:/etc/ssl/cloud-proxy-ca.crt:ro"]
    environment: { SSL_CERT_FILE: /etc/ssl/cloud-proxy-ca.crt }
  node:
    volumes: ["$CA:/etc/ssl/cloud-proxy-ca.crt:ro"]
    environment: { NODE_EXTRA_CA_CERTS: /etc/ssl/cloud-proxy-ca.crt }
YAML
fi

# setup, not up: a fresh machine has no php image, vendor/ or node_modules/ yet. make setup pulls
# the php dev image from GHCR (make php-image).
make setup || echo "make setup failed, see the output above"
exit 0
