#!/bin/bash
# Visits every 1904 site and the health page. Prints what failed into down.txt; an empty file means all is well.
check() { # address, text the page must contain
  local try code
  for try in 1 2 3; do
    code=$(curl -sSL -m 20 -o page -w '%{http_code} from %{remote_ip}' "$1" 2>error.txt || true)
    if [ "${code%% *}" = 200 ] && grep -q "$2" page; then echo "ok   $1 ($code)"; return; fi
    echo "try $try failed: $1 ($code) $(cat error.txt)"
    [ "$try" = 3 ] || sleep "${PAUSE:-20}"
  done
  echo "- $1 (answer: $code) $(cat error.txt)" >> down.txt
}
: > down.txt
if [ $# -gt 0 ]; then check "$1" "$2"; exit; fi
check https://1904solutions.com/ '1904 Solutions'
check https://admin.1904solutions.com/ '1904 Staff'
check https://app.1904solutions.com/ '1904'
check https://clock.1904solutions.com/ '1904 Clock'
check https://admin.1904solutions.com/wp-json/c1904/v1/health '"ok":true'
