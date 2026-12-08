#!/bin/sh
# SPDX-FileCopyrightText: 2026 Thomas Vincent <thomasvincent@gmail.com>
# SPDX-License-Identifier: GPL-2.0-or-later
#
# This file is part of plugin_smokeping, a plugin for Cacti.
# https://github.com/somethingwithproof/plugin_smokeping
#
# This program is free software; you can redistribute it and/or modify it
# under the terms of the GNU General Public License as published by the Free
# Software Foundation; either version 2 of the License, or (at your option)
# any later version.
#
# This program is distributed in the hope that it will be useful, but WITHOUT
# ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
# FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
# more details.

# End-to-end check of importing an existing SmokePing configuration into a
# real Cacti from the command line: the dry run, the confirmation, the devices,
# graphs, and graph tree it creates, that the graphs render, that a second run
# creates nothing, the refusals, and that SmokePing's files are never written.
# Run from the Cacti root in the spm2-e2e container with this plugin at
# plugins/smokeping, tests/Fixtures/import read-only at /etc/smokeping, the
# fixture RRD files read-only at rra/smokeping, and a disposable installed Cacti
# database (see tests/run-import-e2e.sh):
#
#   SMOKEPING_TEST_DATABASE=disposable sh plugins/smokeping/tests/import-e2e.sh
#
# Prints one RESULT line per check and exits non-zero on any failure.
set -u

P=plugins/smokeping
L="php $P/tests/bin/lifecycle.php"
CLI="php $P/cli/smokeping.php"
fail=0
result() { echo "RESULT $1 $2${3:+ ($3)}"; [ "$1" = PASS ] || [ "$1" = INFO ] || fail=1; }
q() { $L query "$1"; }
jcell() { php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r[0] ? implode(" ", array_values($r[0])) : "";'; }
cell() { q "$1" | jcell; }
rowsof() { php -r '$r = json_decode(stream_get_contents(STDIN), true); foreach (is_array($r) ? $r : array() as $row) { echo implode(" ", array_values($row)), "\n"; }'; }
W=$(mktemp -d)

rra=$(php -r 'chdir("."); include("./include/cli_check.php"); echo $config["rra_path"];' 2>/dev/null)
mount="$rra/smokeping"
files() { (find /etc/smokeping "$mount" -type f | sort | xargs sha256sum) 2>/dev/null | sha256sum | cut -c1-16; }

# Devices and trees an earlier run left.
old=$(cell "SELECT GROUP_CONCAT(id) FROM host WHERE hostname LIKE '%.example.net'")
[ -n "$old" ] && [ "$old" != NULL ] && $L remove_devices "$old" >/dev/null 2>&1
php -r 'chdir("."); include("./include/cli_check.php"); foreach (db_fetch_assoc("SELECT id FROM graph_tree WHERE name LIKE \"SmokePing%\"") as $t) { db_execute_prepared("DELETE FROM graph_tree_items WHERE graph_tree_id = ?", array($t["id"])); db_execute_prepared("DELETE FROM graph_tree WHERE id = ?", array($t["id"])); }'
$L reset >/dev/null && $L install >/dev/null && $L enable >/dev/null
$L set_setting "path_rrdtool=$(command -v rrdtool)" >/dev/null
$L set_setting "smokeping_config_file=/etc/smokeping/config" >/dev/null
$L set_setting "smokeping_mount_path=$mount" >/dev/null
$L set_setting "smokeping_datadir=/var/lib/smokeping" >/dev/null

before=$(files)
hosts0=$(cell "SELECT COUNT(*) FROM host")
counts() { cell "SELECT (SELECT COUNT(*) FROM host WHERE hostname LIKE '%.example.net') AS d, (SELECT COUNT(*) FROM plugin_smokeping_object WHERE state = 'summary') AS s, (SELECT COUNT(*) FROM plugin_smokeping_object WHERE state = 'active') AS a, (SELECT COUNT(*) FROM plugin_smokeping_mapping) AS m, (SELECT COUNT(*) FROM graph_tree_items i JOIN graph_tree t ON t.id = i.graph_tree_id WHERE t.name = 'SmokePing' AND i.host_id = 0 AND i.local_graph_id = 0) AS b, (SELECT COUNT(*) FROM graph_tree_items i JOIN graph_tree t ON t.id = i.graph_tree_id WHERE t.name = 'SmokePing' AND i.host_id > 0) AS l, (SELECT COUNT(*) FROM graph_tree WHERE name = 'SmokePing') AS t, (SELECT COUNT(*) FROM graph_tree_items i JOIN graph_tree t ON t.id = i.graph_tree_id WHERE t.name = 'SmokePing' AND i.local_graph_id > 0) AS g"; }

# ---- Dry run of the configured file, its includes resolved.
out=$($CLI import-smokeping --dry-run --tree-name=SmokePing 2>&1); rc=$?
plan=$(echo "$out" | sed -n 's/^Plan \([0-9a-f]*\): dry run.*/\1/p')
if [ $rc -eq 0 ] && [ -n "$plan" ] && echo "$out" | grep -q '^section Europe/Nordic: 1 targets$' && echo "$out" | grep -q 'create device "paris.example.net" (paris.example.net) for Europe/paris, Europe/paris_10' && echo "$out" | grep -q '^summary only: Lab/disman: it sends 15 pings'; then
	result PASS dry-run-plan "plan $plan: sections, one device for the host of two targets, the 15-ping target summary only"
else
	result FAIL dry-run-plan "rc $rc: $(echo "$out" | head -20 | tr '\n' '|')"
fi
echo "$out" | grep -q '^load: 5 series' && result PASS dry-run-load "$(echo "$out" | grep '^load:' | head -1)" || result FAIL dry-run-load "$(echo "$out" | grep '^load:')"
[ "$(cell "SELECT COUNT(*) FROM host")" = "$hosts0" ] && [ "$(counts)" = "0 0 0 0 0 0 0 0" ] && result PASS dry-run-writes-nothing "no device, data source, mapping, or tree" || result FAIL dry-run-writes-nothing "$(counts)"

# ---- Refusals.
$CLI import-smokeping --apply --tree-name=SmokePing >/dev/null 2>&1; rc=$?
out=$($CLI import-smokeping --apply --confirm=0000000000000000 --tree-name=SmokePing 2>&1); rc2=$?
[ $rc -eq 1 ] && [ $rc2 -eq 1 ] && echo "$out" | grep -q 'changed since the check' && [ "$(counts)" = "0 0 0 0 0 0 0 0" ] && result PASS apply-needs-shown-plan "no --confirm and a plan id never shown both write nothing" || result FAIL apply-needs-shown-plan "rc $rc $rc2: $out"
out=$($CLI import-smokeping --dry-run --poller=2 2>&1); rc=$?
[ $rc -eq 2 ] && echo "$out" | grep -q 'which runs the SmokePing reader' && result PASS other-poller-refused "devices must be on the reader's poller" || result FAIL other-poller-refused "rc $rc: $out"
out=$($CLI import-smokeping --dry-run --file=/etc/smokeping/config 2>&1); rc=$?
[ $rc -eq 2 ] && echo "$out" | grep -q '/etc/smokeping/config, line 5: @include is not allowed here' && result PASS upload-refuses-include "a file read on its own names the @include line" || result FAIL upload-refuses-include "rc $rc: $out"
cat /etc/smokeping/config.d/* > "$W/whole.conf"
out=$($CLI import-smokeping --dry-run --file="$W/whole.conf" --device-per=target 2>&1); rc=$?
[ $rc -eq 0 ] && echo "$out" | grep -q 'read on its own, without @include' && [ "$(echo "$out" | grep -c '^create device')" = 4 ] && result PASS upload-one-device-per-target "a whole file, four devices for four targets" || result FAIL upload-one-device-per-target "rc $rc: $(echo "$out" | grep '^create device\|^note' | tr '\n' '|')"

# ---- Apply the plan that was shown, three times at once: exactly one applies.
for i in 1 2 3; do
	($CLI import-smokeping --apply --confirm="$plan" --tree-name=SmokePing > "$W/apply$i.out" 2>&1; echo $? > "$W/apply$i.rc") &
done
wait
ok=0
for i in 1 2 3; do
	if [ "$(cat "$W/apply$i.rc")" = 0 ]; then ok=$((ok + 1)); out=$(cat "$W/apply$i.out"); rc=0; fi
done
refused=$(cat "$W"/apply[123].out | grep -c 'Another SmokePing configuration import is running\|changed since the check')
row=$(counts)
[ $ok -eq 1 ] && [ "$refused" -eq 2 ] && result PASS concurrent-apply-once "of three simultaneous applies of one plan, one applied and two were refused" || result FAIL concurrent-apply-once "$ok applied, $refused refused, counts $row"
[ $ok -eq 1 ] && [ "$row" = "3 5 4 4 7 3 1 17" ] && result PASS apply-creates "3 devices, 5 summary and 4 smoke data sources, 4 mappings, 7 branches, 3 device leaves, 1 tree and 17 graph entries" || result FAIL apply-creates "$ok applied, counts $row: $(cat "$W"/apply[123].out | tail -5 | tr '\n' '|')"

paris=$(cell "SELECT id FROM host WHERE hostname = 'paris.example.net'")
row=$(cell "SELECT COUNT(DISTINCT m.host_id), MIN(h.poller_id), MIN(h.host_template_id = (SELECT id FROM host_template WHERE name = 'SmokePing Target')) FROM plugin_smokeping_mapping m JOIN plugin_smokeping_target t ON t.id = m.target_id JOIN host h ON h.id = m.host_id WHERE t.path IN ('Europe/paris', 'Europe/paris_10')")
[ "$row" = "1 1 1" ] && result PASS one-device-per-host "both Paris targets on device $paris, poller 1, SmokePing Target template" || result FAIL one-device-per-host "$row"
# The device is named for its host and carries both Paris targets; each graph is named for its target.
row=$(q "SELECT g.title_cache FROM graph_templates_graph g JOIN plugin_smokeping_object o ON o.local_graph_id = g.local_graph_id JOIN plugin_smokeping_target t ON t.id = o.target_id WHERE t.path IN ('Europe/paris', 'Europe/paris_10') AND o.location = '' ORDER BY t.path, o.state" | rowsof | tr '\n' '|')
[ "$row" = "Paris gateway - SmokePing|Paris gateway - SmokePing Summary|Paris gateway, 10 pings - SmokePing|Paris gateway, 10 pings - SmokePing Summary|" ] && result PASS graphs-titled-for-targets "$row" || result FAIL graphs-titled-for-targets "$row"
row=$(cell "SELECT COUNT(*) FROM graph_local WHERE host_id IN (SELECT host_id FROM plugin_smokeping_mapping) AND id NOT IN (SELECT local_graph_id FROM plugin_smokeping_object)")
[ "$row" = 0 ] && result PASS devices-hold-only-plugin-graphs "no graph on an imported device outside the plugin's objects" || result FAIL devices-hold-only-plugin-graphs "$row graphs the plugin does not own"
row=$(cell "SELECT GROUP_CONCAT(i.title ORDER BY i.id SEPARATOR ',') FROM graph_tree_items i JOIN graph_tree t ON t.id = i.graph_tree_id WHERE t.name = 'SmokePing' AND i.host_id = 0 AND i.local_graph_id = 0")
nordic=$(cell "SELECT p.title FROM graph_tree_items i JOIN graph_tree_items p ON p.id = i.parent JOIN graph_tree t ON t.id = i.graph_tree_id WHERE t.name = 'SmokePing' AND i.title = 'Nordic'")
oslo=$(cell "SELECT p.title FROM graph_tree_items i JOIN graph_tree_items p ON p.id = i.parent JOIN host h ON h.id = i.host_id WHERE h.hostname = 'oslo.example.net'")
[ "$row" = "Europe,Paris,Paris (10 pings),Nordic,Oslo,Lab,DISMAN" ] && [ "$nordic" = Europe ] && [ "$oslo" = Nordic ] && result PASS tree-mirrors-sections "branches $row; Nordic under Europe; oslo under Nordic" || result FAIL tree-mirrors-sections "$row / $nordic / $oslo"
[ "$(cell "SELECT COUNT(*) FROM plugin_smokeping_object o JOIN plugin_smokeping_target t ON t.id = o.target_id WHERE t.path = 'Lab/disman' AND o.state = 'active'")" = 0 ] && result PASS summary-only-target "the 15-ping target has a summary graph and no smoke graph" || result FAIL summary-only-target "a smoke graph exists"

smoke=$(cell "SELECT o.local_graph_id FROM plugin_smokeping_object o JOIN plugin_smokeping_target t ON t.id = o.target_id WHERE t.path = 'Europe/paris' AND o.location = 'boston' AND o.state = 'active'")
summary=$(cell "SELECT o.local_graph_id FROM plugin_smokeping_object o JOIN plugin_smokeping_target t ON t.id = o.target_id WHERE t.path = 'Europe/paris_10' AND o.state = 'summary'")
r1=$($L render "$smoke" | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r["result"] ?? "";')
r2=$($L render "$summary" | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r["result"] ?? "";')
[ "$r1" = image ] && [ "$r2" = image ] && result PASS graphs-render "smoke graph $smoke (slave location) and summary graph $summary render" || result FAIL graphs-render "$r1 $r2"

# Two targets share the Paris host. Their graph entries must stay separate.
scoped=$(cell "SELECT COUNT(*) FROM graph_tree_items g JOIN graph_tree_items p ON p.id = g.parent JOIN plugin_smokeping_object o ON o.local_graph_id = g.local_graph_id JOIN plugin_smokeping_target t ON t.id = o.target_id WHERE (p.title = 'Paris' AND t.path = 'Europe/paris') OR (p.title = 'Paris (10 pings)' AND t.path = 'Europe/paris_10')")
wrong=$(cell "SELECT COUNT(*) FROM graph_tree_items g JOIN graph_tree_items p ON p.id = g.parent JOIN plugin_smokeping_object o ON o.local_graph_id = g.local_graph_id JOIN plugin_smokeping_target t ON t.id = o.target_id WHERE (p.title = 'Paris' AND t.path <> 'Europe/paris') OR (p.title = 'Paris (10 pings)' AND t.path <> 'Europe/paris_10')")
[ "$scoped $wrong" = "6 0" ] && result PASS target-graph-scope "both targets retain only their own graphs" || result FAIL target-graph-scope "$scoped $wrong"

# Cacti renders only direct graph children of its root. Include one per target,
# even for the nested Oslo branch and for the summary-only DISMAN target.
root_previews() {
	cell "SELECT GROUP_CONCAT(CONCAT(t.path, ':', o.state) ORDER BY BINARY t.path SEPARATOR ',')
		FROM graph_tree_items i JOIN graph_tree tree ON tree.id = i.graph_tree_id
		JOIN plugin_smokeping_object o ON o.local_graph_id = i.local_graph_id
		JOIN plugin_smokeping_target t ON t.id = o.target_id
		WHERE tree.name = 'SmokePing' AND i.parent = 0"
}
expected_root='Europe/Nordic/oslo:active,Europe/paris:active,Europe/paris_10:active,Lab/disman:summary'
root=$(root_previews)
[ "$root" = "$expected_root" ] && result PASS root-previews "$root" || result FAIL root-previews "$root"

# Simulate an existing tree built by the earlier importer. Re-import must fill
# the root while retaining the existing section, destination and host nodes.
tree_items() {
	cell "SELECT GROUP_CONCAT(i.id ORDER BY i.id) FROM graph_tree_items i
		JOIN graph_tree tree ON tree.id = i.graph_tree_id WHERE tree.name = 'SmokePing' AND ($1)"
}
old_tree=$(tree_items 'i.parent <> 0 OR i.local_graph_id = 0')
php -r 'require "./include/cli_check.php"; db_execute_prepared("DELETE i FROM graph_tree_items i INNER JOIN graph_tree tree ON tree.id = i.graph_tree_id WHERE tree.name = ? AND i.parent = 0 AND i.local_graph_id > 0", ["SmokePing"]);'
empty_root=$(root_previews)
out=$($CLI import-smokeping --dry-run --tree-name=SmokePing 2>&1)
repair=$(echo "$out" | sed -n 's/^Plan \([0-9a-f]*\):.*/\1/p')
out=$($CLI import-smokeping --apply --confirm="$repair" --tree-name=SmokePing 2>&1); rc=$?
[ -z "$empty_root" ] && [ "$rc" = 0 ] && [ "$(root_previews)" = "$expected_root" ] && [ "$(tree_items 'i.parent <> 0 OR i.local_graph_id = 0')" = "$old_tree" ] && result PASS repair-existing-root "restored four previews and retained all original branch items" || result FAIL repair-existing-root "rc $rc: $(root_previews)"

# ---- A second run creates nothing new and says what exists.
first=$(counts)
first_items=$(tree_items '1 = 1')
out=$($CLI import-smokeping --dry-run --tree-name=SmokePing 2>&1)
plan2=$(echo "$out" | sed -n 's/^Plan \([0-9a-f]*\):.*/\1/p')
echo "$out" | grep -q '^create' && result FAIL rerun-plans-nothing "$(echo "$out" | grep '^create' | head -3)" || result PASS rerun-plans-nothing "every device already mapped and every graph existing"
out=$($CLI import-smokeping --apply --confirm="$plan2" --tree-name=SmokePing 2>&1); rc=$?
[ $rc -eq 0 ] && [ "$(counts)" = "$first" ] && [ "$(tree_items '1 = 1')" = "$first_items" ] && [ "$(echo "$out" | grep -c 'already in Cacti on device')" = 4 ] && result PASS rerun-idempotent "counts unchanged ($first); four targets reported already in Cacti" || result FAIL rerun-idempotent "rc $rc $(counts): $(echo "$out" | head -5 | tr '\n' '|')"

# ---- A mapped device is used, not duplicated, when the target is new to the plugin.
$L reset >/dev/null && $L install >/dev/null && $L enable >/dev/null
$L set_setting "smokeping_config_file=/etc/smokeping/config" >/dev/null
$L set_setting "smokeping_mount_path=$mount" >/dev/null
out=$($CLI import-smokeping --dry-run --sections=Europe/Nordic 2>&1)
echo "$out" | grep -q "^map Europe/Nordic/oslo to device $(cell "SELECT id FROM host WHERE hostname = 'oslo.example.net'")" && ! echo "$out" | grep -q 'Europe/paris' && result PASS existing-device-matched "with the plugin's tables reset, oslo maps to its existing device by host name and poller; only the chosen section" || result FAIL existing-device-matched "$(echo "$out" | head -8 | tr '\n' '|')"

[ "$(files)" = "$before" ] && result PASS smokeping-files-untouched "configuration and RRD files byte-identical" || result FAIL smokeping-files-untouched "a file changed"

rm -rf "$W"
exit $fail
