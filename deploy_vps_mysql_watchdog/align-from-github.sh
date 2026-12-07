#!/usr/bin/env bash
set -euo pipefail

# Keeps the VPS watchdog artifacts aligned with GitHub main.
REPO_URL="${DTM_ISP_REPO_URL:-https://github.com/dtmmas/dtm_isp.git}"
BRANCH="${DTM_ISP_BRANCH:-main}"
WORKDIR="${DTM_ISP_WORKDIR:-$HOME/dtm_isp}"

if [ ! -d "$WORKDIR/.git" ]; then
  git clone --branch "$BRANCH" --depth 1 "$REPO_URL" "$WORKDIR"
else
  git -C "$WORKDIR" fetch origin "$BRANCH"
  git -C "$WORKDIR" checkout "$BRANCH"
  git -C "$WORKDIR" reset --hard "origin/$BRANCH"
fi

bash "$WORKDIR/deploy_vps_mysql_watchdog/install-on-vps.sh"