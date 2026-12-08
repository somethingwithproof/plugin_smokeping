#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Thomas Vincent
# SPDX-License-Identifier: GPL-2.0-or-later
# Exercise the shipped importer, remote observer graph, ranked view and PNG on an installed disposable Cacti.
set -euo pipefail
: "${CACTI_PATH:?}" "${SP_COVERAGE_DIR:?}" "${PLAYWRIGHT_PATH:?}" "${SP_COVERAGE_PORT:?}"
[[ ${SMOKEPING_TEST_DATABASE:-} == disposable ]]
cd "$CACTI_PATH"
plugin="$PWD/plugins/smokeping"
mount="$PWD/rra/smokeping"
fixture="$SP_COVERAGE_DIR/import"
mkdir -p "$mount" "$fixture"
cp -R "$plugin/tests/Fixtures/import/." "$fixture"
sed "s|/etc/smokeping|$fixture|g" "$plugin/tests/Fixtures/import/config" > "$fixture/config"
with_coverage() {
    php -d "pcov.directory=$plugin" -d "auto_prepend_file=$plugin/tests/coverage/collect.php" "$@"
}
with_coverage cli/plugin_manage.php --plugin=smokeping --install --enable --allperms
with_coverage "$plugin/tests/bin/make-fixture-rrds.php" "$mount" Europe/paris:300:20:normal Europe/paris~boston:300:20:normal Europe/paris_10:300:10:normal Europe/Nordic/oslo:300:20:normal Lab/disman:300:15:normal
for setting in "smokeping_config_file=$fixture/config" "smokeping_mount_path=$mount" "smokeping_datadir=/var/lib/smokeping" "path_rrdtool=$(command -v rrdtool)"; do
    with_coverage "$plugin/tests/bin/lifecycle.php" set_setting "$setting" >/dev/null
done
with_coverage "$plugin/cli/smokeping.php" import-smokeping --dry-run --tree-name=SmokePing > "$SP_COVERAGE_DIR/plan"
plan=$(sed -n 's/^Plan \([0-9a-f]*\):.*/\1/p' "$SP_COVERAGE_DIR/plan")
test -n "$plan"
with_coverage "$plugin/cli/smokeping.php" import-smokeping --apply --confirm="$plan" --tree-name=SmokePing
with_coverage "$plugin/poller_smokeping.php" --poller=1 --inventory
export SP_ADMIN_PASSWORD
SP_ADMIN_PASSWORD=$(php -r 'echo bin2hex(random_bytes(20));')
if [[ ${GITHUB_ACTIONS:-} == true ]]; then echo "::add-mask::$SP_ADMIN_PASSWORD"; fi
php -r 'require "./include/cli_check.php"; db_execute_prepared("UPDATE user_auth SET password=?, must_change_password=\"\", password_change=\"\", enabled=\"on\", locked=\"\", failed_attempts=0 WHERE id=1", [password_hash(getenv("SP_ADMIN_PASSWORD"), PASSWORD_DEFAULT)]);'
export SP_TREE_ID SP_TARGET_ID SP_GRAPH_ID
SP_TREE_ID=$(php -r 'require "./include/cli_check.php"; echo db_fetch_cell("SELECT id FROM graph_tree WHERE name=\"SmokePing\" ORDER BY id DESC LIMIT 1");')
SP_TARGET_ID=$(php -r 'require "./include/cli_check.php"; echo db_fetch_cell("SELECT id FROM plugin_smokeping_target WHERE path=\"Europe/paris\"");')
SP_GRAPH_ID=$(php -r 'require "./include/cli_check.php"; echo db_fetch_cell_prepared("SELECT local_graph_id FROM plugin_smokeping_object WHERE state=\"active\" AND location=\"\" AND target_id=? LIMIT 1", [getenv("SP_TARGET_ID")]);')
export CACTI_URL="http://127.0.0.1:$SP_COVERAGE_PORT/cacti"
php -d "pcov.directory=$plugin" -d "auto_prepend_file=$plugin/tests/coverage/collect.php" -S "127.0.0.1:$SP_COVERAGE_PORT" -t "$(dirname "$CACTI_PATH")" > "$SP_COVERAGE_DIR/server.log" 2>&1 &
server=$!
trap 'kill "$server" 2>/dev/null || true' EXIT
for attempt in {1..30}; do
    if curl -fs -o /dev/null "$CACTI_URL/index.php"; then break; fi
    sleep 1
done
node "$plugin/tests/a11y/imported-charts-browser.mjs"
