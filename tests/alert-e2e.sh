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

# End-to-end check of alerting on SmokePing data: the summary data source is
# polled by Cacti's poller through the script server, Thold evaluates it, and
# Maint suppresses the notification. Real poller.php, real script server,
# real plugin_thold and plugin_maint, real rrdtool; the SmokePing collector is
# a fixture that appends rounds to an RRD the way smokeping does.
#
# Run from the Cacti root in the spm2-e2e container with this plugin at
# plugins/smokeping, plugin_thold at plugins/thold, plugin_maint at
# plugins/maint, SmokePing's fixture directory (writable) at rra/smokeping,
# and a disposable installed Cacti database (see tests/run-alert-e2e.sh):
#
#   SMOKEPING_TEST_DATABASE=disposable sh plugins/smokeping/tests/alert-e2e.sh
#
# Takes about three minutes: the collector stops for longer than the age
# threshold. Prints one RESULT line per check and exits non-zero on failure.
set -u

P=plugins/smokeping
L="php $P/tests/bin/lifecycle.php"
FX=/cacti/rra/smokeping/Alert/gateway.rrd
fail=0
result() {
	echo "RESULT $1 $2${3:+ ($3)}"

	if [ "$1" != PASS ] && [ "$1" != INFO ]; then
		fail=1
		# What Cacti logged just before the failure, without the noise of unrelated plugins.
		$L query "SELECT id, local_data_id, data_source_name, lastread, thold_alert, thold_fail_count FROM thold_data" | sed 's/^/DUMP /'
		tail -25 log/cacti.log | grep -v 'AUTOM8\|snmpagent\|Backtrace' | cut -c1-220 | sed 's/^/LOG /'
	fi
}
q() { $L query "$1"; }
jcell() { php -r '$r = json_decode(stream_get_contents(STDIN), true); echo $r[0] ? implode(" ", array_values($r[0])) : "";'; }

# A database loaded from cacti.sql records "new_install"; record the version of
# the tree under test, as a finished install would, so plugins see a real Cacti.
php -r 'chdir("/cacti"); include("./include/cli_check.php"); db_execute_prepared("UPDATE version SET cacti = ?", array($config["cacti_version"]));'

# Start from nothing: devices an earlier run created, then the plugins themselves.
old=$(q "SELECT DISTINCT host_id FROM plugin_smokeping_object" 2>/dev/null | php -r '$r = json_decode(stream_get_contents(STDIN), true); echo is_array($r) ? implode(",", array_column($r, "host_id")) : "";')
[ -n "$old" ] && $L remove_devices "$old" >/dev/null 2>&1
for p in thold maint; do php cli/plugin_manage.php --plugin=$p --uninstall >/dev/null 2>&1; done
$L reset >/dev/null
php cli/plugin_manage.php --plugin=thold --install --enable >/dev/null 2>&1
php cli/plugin_manage.php --plugin=maint --install --enable >/dev/null 2>&1
$L install >/dev/null && $L enable >/dev/null
for kv in "path_rrdtool=$(command -v rrdtool)" "path_php_binary=$(command -v php)" "smokeping_mount_path=/cacti/rra/smokeping" "smokeping_datadir=/cacti/rra/smokeping" "poller_enabled=on"; do
	$L set_setting "$kv" >/dev/null
done

php_version=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')
cacti_version=$(q "SELECT cacti AS v FROM version" | jcell)
if [ "$php_version" = 8.6 ] && [ "$cacti_version" = 1.2.31 ]; then
	# This Cacti release tests binary mail attachments with file_exists(), which
	# throws on PHP 8.6. Thold's text notifications still exercise delivery.
	$L set_setting "thold_send_text_only=on" >/dev/null
fi

result INFO versions "thold $(sed -n 's/^version = //p' plugins/thold/INFO), maint $(sed -n 's/^version = //p' plugins/maint/INFO), Cacti $cacti_version"

php $P/tests/bin/make-fixture-rrds.php /cacti/rra/smokeping Alert/gateway:300:20:normal Alert/stale:300:20:stale
$L add_target "Alert/gateway:gateway.example:20:300" >/dev/null
$L add_target "Alert/stale:stale.example:20:300" >/dev/null

# The reader reads a configuration that lists both targets, so the inventory
# keeps them present, as it would on a SmokePing host. No target may be named
# probe: SmokePing refuses a section named after a variable it inherits.
{
	printf '*** General ***\nowner = o\ncontact = o@example.net\ncgiurl = http://localhost/\nimgcache = /c\nimgurl = c\ndatadir = /cacti/rra/smokeping\npiddir = /run\nsmokemail = /m\n'
	printf '*** Database ***\nstep = 300\npings = 20\n*** Presentation ***\ntemplate = /t\n+ overview\nwidth = 600\nheight = 50\n+ detail\nwidth = 600\nheight = 200\n'
	printf '*** Probes ***\n+ FPing\nbinary = /usr/bin/fping\n'
	printf '*** Alerts ***\nto = alertee@example.net\nfrom = smokealert@example.net\n+ someloss\ntype = loss\npattern = >0%%,*12*,>0%%,*12*,>0%%\ncomment = loss 3 times in a row\n'
	printf '*** Targets ***\nprobe = FPing\nmenu = Top\ntitle = Top\n'
	printf '+ Alert\nmenu = Alert\ntitle = Alert\n++ gateway\nhost = gateway.example\nalerts = someloss\n++ stale\nhost = stale.example\n'
} > /cacti/rra/smokeping/alert.conf
$L set_setting "smokeping_config_file=/cacti/rra/smokeping/alert.conf" >/dev/null

out=$(php $P/cli/smokeping.php provision Alert/gateway 2>&1)
dev=$(echo "$out" | sed -n 's/^Created device \([0-9]*\)$/\1/p')
sds=$(echo "$out" | sed -n 's/^Summary data source \([0-9]*\) graph \([0-9]*\)$/\1/p')
[ -n "$dev" ] && [ -n "$sds" ] && result PASS provisioned "device $dev, summary data source $sds" || { result FAIL provisioned "$out"; exit 1; }

php $P/tests/bin/alert-setup.php "$sds" 5 2 90 1 >/dev/null || { result FAIL thold-setup "could not create thresholds"; exit 1; }
tholds=$(q "SELECT id, data_source_name FROM thold_data WHERE local_data_id = $sds ORDER BY id")
loss_id=$(echo "$tholds" | php -r '$r = json_decode(stream_get_contents(STDIN), true); foreach ($r as $x) if ($x["data_source_name"] === "loss_pct") echo $x["id"];')
age_id=$(echo "$tholds" | php -r '$r = json_decode(stream_get_contents(STDIN), true); foreach ($r as $x) if ($x["data_source_name"] === "age") echo $x["id"];')

# A second series whose last round is three steps old: median and loss are
# unknown, age is numeric.
out=$(php $P/cli/smokeping.php provision Alert/stale --device="$dev" 2>&1)
sds2=$(echo "$out" | sed -n 's/^Summary data source \([0-9]*\) graph \([0-9]*\)$/\1/p')
php $P/tests/bin/alert-setup.php "$sds2" 5 1 90 1 >/dev/null || { result FAIL thold-setup-stale "could not create thresholds"; exit 1; }
loss2_id=$(q "SELECT id FROM thold_data WHERE local_data_id = $sds2 AND data_source_name = 'loss_pct'" | jcell)
age2_id=$(q "SELECT id FROM thold_data WHERE local_data_id = $sds2 AND data_source_name = 'age'" | jcell)

thold_stats() { grep -c 'SYSTEM THOLD STATS' log/cacti.log 2>/dev/null || true; }

# One collector round and one Cacti poll: the fixture appends a round, the
# reader caches it, and the poller runs the script server and Thold.
cycle() {
	[ "${2:-write}" = write ] && php $P/tests/bin/fixture-update.php "$FX" 20 "$1"
	php $P/poller_smokeping.php >/dev/null 2>&1
	before=$(thold_stats)
	php poller.php --force >/dev/null 2>&1
	n=0
	while [ "$(thold_stats)" = "$before" ] && [ $n -lt 40 ]; do sleep 1; n=$((n + 1)); done
	sleep 2
}
thold_row() { q "SELECT lastread, thold_alert, thold_fail_count FROM thold_data WHERE id = $1" | jcell; }
notices() { q "SELECT COUNT(*) FROM plugin_thold_log WHERE threshold_id = $1 AND status = $2" | jcell; }
ST_NOTIFYAL=4
ST_NOTIFYRS=5

# 1. Healthy: no alert, values reach Thold through poller_output.
cycle 0
row=$(thold_row "$loss_id")
[ "$row" = "0 0 0" ] && result PASS thold-receives-script-server-values "loss_pct lastread 0 from the script server, no alert" || result FAIL thold-receives-script-server-values "$row"
row=$(q "SELECT arg1 FROM poller_item WHERE local_data_id = $sds" | jcell)
echo "$row" | grep -q 'ss_smokeping_summary' && result PASS summary-polled-by-script-server "$row" || result FAIL summary-polled-by-script-server "$row"

# The health page lists the target that alerts in SmokePing and has Thold
# thresholds, and not the one with thresholds alone.
php $P/poller_smokeping.php --inventory >/dev/null 2>&1
dual=$(php -r 'chdir("/cacti"); include("./include/cli_check.php"); include_once("./plugins/smokeping/setup.php"); smokeping_boot(); $f = Somethingwithproof\Smokeping\HealthCheck::dualAlerting((new Somethingwithproof\Smokeping\CactiObjectRepository(false))->dualAlerting(1)); echo $f->level->value, " ", $f->message;' 2>/dev/null)
case "$dual" in
	*"warning"*"1 targets"*"Alert/gateway"*) case "$dual" in *Alert/stale*) result FAIL health-dual-alerting "$dual" ;; *) result PASS health-dual-alerting "$dual" ;; esac ;;
	*) result FAIL health-dual-alerting "$dual" ;;
esac

# A stale series raises no loss alert (its loss is unknown) and does raise the age alert.
[ "$(notices "$loss2_id" $ST_NOTIFYAL)" = 0 ] && result PASS stale-loss-unknown-no-alert "loss_pct is U for a stale round, so no loss alert ($(thold_row "$loss2_id"))" || result FAIL stale-loss-unknown-no-alert "$(notices "$loss2_id" $ST_NOTIFYAL) alerts"
[ "$(notices "$age2_id" $ST_NOTIFYAL)" = 1 ] && result PASS stale-age-alerts "age $(thold_row "$age2_id" | cut -d' ' -f1) s on the stale series fires the age threshold" || result FAIL stale-age-alerts "$(notices "$age2_id" $ST_NOTIFYAL) alerts, row $(thold_row "$age2_id")"

# 2. Loss: 8 of 20 pings lost is 40 percent. The trigger is two polls.
cycle 8
row=$(thold_row "$loss_id")
[ "$row" = "40 0 0" ] || [ "$row" = "40 2 1" ] && result PASS loss-value-reaches-thold "lastread 40 ($row)" || result FAIL loss-value-reaches-thold "$row"
[ "$(notices "$loss_id" $ST_NOTIFYAL)" = 0 ] && result PASS loss-not-yet-triggered "one breach is below the trigger of 2" || result FAIL loss-not-yet-triggered "$(notices "$loss_id" $ST_NOTIFYAL)"
cycle 8
[ "$(notices "$loss_id" $ST_NOTIFYAL)" = 1 ] && result PASS thold-triggers-on-loss "one alert notification after two breaching polls" || result FAIL thold-triggers-on-loss "$(notices "$loss_id" $ST_NOTIFYAL) notifications, row $(thold_row "$loss_id")"
cycle 8
[ "$(notices "$loss_id" $ST_NOTIFYAL)" = 1 ] && result PASS no-repeat-alert "still one notification" || result FAIL no-repeat-alert "$(notices "$loss_id" $ST_NOTIFYAL)"

# 3. Recovery.
cycle 0
row=$(thold_row "$loss_id")
[ "$(notices "$loss_id" $ST_NOTIFYRS)" = 1 ] && result PASS thold-recovers-on-loss "restoral notification sent, state $row" || result FAIL thold-recovers-on-loss "$(notices "$loss_id" $ST_NOTIFYRS) restorals, row $row"

# 4. Maint: a device schedule suppresses the notification while the
# measurements continue.
now=$(date +%s)
php -r '
	chdir("/cacti"); include("./include/cli_check.php");
	db_execute_prepared("INSERT INTO plugin_maint_schedules (enabled, name, mtype, stime, etime, minterval) VALUES (\"on\", \"smokeping-test\", 1, ?, ?, 0)", array(time() - 600, time() + 7200));
	$id = db_fetch_cell("SELECT MAX(id) FROM plugin_maint_schedules");
	db_execute_prepared("INSERT INTO plugin_maint_hosts (type, host, schedule) VALUES (1, ?, ?)", array((int) $argv[1], $id));
' "$dev"
# The SmokePing page asks Maint the same way, through is_device_in_maintenance.
in_maint() { php -r 'chdir("/cacti"); include("./include/cli_check.php"); include_once("./plugins/smokeping/setup.php"); smokeping_boot(); echo (new Somethingwithproof\Smokeping\MaintMaintenance())->inMaintenance((int) $argv[1]) ? "yes" : "no";' "$1" 2>/dev/null; }
[ "$(in_maint "$dev")" = yes ] && result PASS page-shows-maintenance "device $dev reads as in maintenance" || result FAIL page-shows-maintenance "$(in_maint "$dev")"
alerts_before=$(notices "$loss_id" $ST_NOTIFYAL)
cycle 8; cycle 8; cycle 8
row=$(thold_row "$loss_id")
[ "$(notices "$loss_id" $ST_NOTIFYAL)" = "$alerts_before" ] && result PASS maint-suppresses-notification "no new notification in three breaching polls during maintenance" || result FAIL maint-suppresses-notification "$(notices "$loss_id" $ST_NOTIFYAL) vs $alerts_before"
lastread=${row%% *}
[ "$lastread" = 40 ] && result PASS measurements-continue-in-maint "loss_pct lastread still 40; the summary data source keeps being polled" || result FAIL measurements-continue-in-maint "$row"
# The data source's own file: other suites leave files with the same id suffix in a shared rra directory.
rrd=$(q "SELECT REPLACE(data_source_path, '<path_rra>', 'rra') AS p FROM data_template_data WHERE local_data_id = ${sds:-0}" | jcell)
last=$(rrdtool lastupdate "$rrd" 2>/dev/null | tail -1 | cut -d: -f1)
[ -n "$last" ] && [ $(( $(date +%s) - last )) -lt 60 ] && result PASS summary-rrd-updated-in-maint "the Cacti RRD was updated $(( $(date +%s) - last )) s ago" || result FAIL summary-rrd-updated-in-maint "last update $last"

# Maintenance ends while loss continues: the alert follows the trigger.
php -r 'chdir("/cacti"); include("./include/cli_check.php"); db_execute("DELETE FROM plugin_maint_hosts"); db_execute("DELETE FROM plugin_maint_schedules");'
[ "$(in_maint "$dev")" = no ] && result PASS page-shows-maintenance-ended "device $dev reads as out of maintenance" || result FAIL page-shows-maintenance-ended "$(in_maint "$dev")"
cycle 8; cycle 8
[ "$(notices "$loss_id" $ST_NOTIFYAL)" = $((alerts_before + 1)) ] && result PASS alert-after-maint "the alert fires once maintenance has ended" || result FAIL alert-after-maint "$(notices "$loss_id" $ST_NOTIFYAL) vs $alerts_before"
cycle 0

# 5. Age: the collector stops. The threshold is 90 seconds; the fixture
# collector wrote a round at the last cycle above and writes no more.
age_alerts=$(notices "$age_id" $ST_NOTIFYAL)
[ "$age_alerts" = 0 ] && result PASS age-quiet-while-collecting "no age alert while rounds arrive" || result FAIL age-quiet-while-collecting "$age_alerts"
sleep 100
cycle 0 nowrite
row=$(thold_row "$age_id")
[ "$(notices "$age_id" $ST_NOTIFYAL)" = 1 ] && result PASS thold-triggers-on-age "age ${row%% *} s exceeded 90 s after the collector stopped" || result FAIL thold-triggers-on-age "$(notices "$age_id" $ST_NOTIFYAL) notifications, row $row"
row=$(thold_row "$loss_id")
result INFO loss-after-collector-stops "loss_pct state while the round is delayed: $row"

# The collector resumes.
cycle 0
[ "$(notices "$age_id" $ST_NOTIFYRS)" = 1 ] && result PASS thold-recovers-on-age "restoral notification once rounds arrive again" || result FAIL thold-recovers-on-age "$(notices "$age_id" $ST_NOTIFYRS) restorals, row $(thold_row "$age_id")"

# 6. Loss colors (#34): the reader finds SmokePing 2.7.3 beside it, records
# it with the inventory, and the main poller moves the smoke graph to the
# template with 2.7's loss colors. Last, because it changes the graph.
smoke=$(q "SELECT o.local_graph_id FROM plugin_smokeping_object AS o INNER JOIN plugin_smokeping_target AS t ON t.id = o.target_id WHERE t.path = 'Alert/gateway' AND o.state = 'active'" | jcell)
tpl_name() { q "SELECT gt.name FROM graph_local AS gl INNER JOIN graph_templates AS gt ON gt.id = gl.graph_template_id WHERE gl.id = ${smoke:-0}" | jcell; }
mkdir -p /usr/share/perl5
printf 'package Smokeping;\n\n$VERSION = "2.007003";\n' > /usr/share/perl5/Smokeping.pm
php $P/poller_smokeping.php --inventory >/dev/null 2>&1
found=$(q "SELECT smokeping_version FROM plugin_smokeping_health WHERE poller_id = 1" | jcell)
php $P/poller_smokeping.php >/dev/null 2>&1
[ -n "$smoke" ] && [ "$found" = 2.007003 ] && [ "$(tpl_name)" = "SmokePing Smoke (20 pings, 2.7 loss colors)" ] \
	&& result PASS loss-colors-follow-detected-smokeping "found $found; graph $smoke on $(tpl_name)" \
	|| result FAIL loss-colors-follow-detected-smokeping "graph '$smoke', found '$found', template '$(tpl_name)'"
health=$(php -r 'chdir("/cacti"); include("./include/cli_check.php"); include_once("./plugins/smokeping/setup.php"); smokeping_boot(); $h = (new Somethingwithproof\Smokeping\HealthRepository(false))->forPoller(1); $f = Somethingwithproof\Smokeping\HealthCheck::lossColors((string) read_config_option("smokeping_loss_colors"), $h->smokepingVersion); echo $f->level->value, " ", $f->message;' 2>/dev/null)
case "$health" in ok*2.7.3*) result PASS health-loss-colors "$health" ;; *) result FAIL health-loss-colors "$health" ;; esac
rm -f /usr/share/perl5/Smokeping.pm

# 7. SmokePing-to-Thold conversion (CLI + HTTP) against real plugin_thold.
# Configure both a supported consecutive loss pattern (>10%,>10%) and an
# unsupported wildcard pattern, and set poller_interval=60 so round-to-poll
# conversion (2 rounds at 300s step / 60s poll -> 10 polls) is verified end-to-end.
{
	printf '*** General ***\nowner = o\ncontact = o@example.net\ncgiurl = http://localhost/\nimgcache = /c\nimgurl = c\ndatadir = /cacti/rra/smokeping\npiddir = /run\nsmokemail = /m\n'
	printf '*** Database ***\nstep = 300\npings = 20\n*** Presentation ***\ntemplate = /t\n+ overview\nwidth = 600\nheight = 50\n+ detail\nwidth = 600\nheight = 200\n'
	printf '*** Probes ***\n+ FPing\nbinary = /usr/bin/fping\n'
	printf '*** Alerts ***\nto = alertee@example.net\nfrom = smokealert@example.net\n+ someloss\ntype = loss\npattern = >0%%,*12*,>0%%,*12*,>0%%\ncomment = loss 3 times in a row\n+ highloss\ntype = loss\npattern = >10%%,>10%%\ncomment = two consecutive rounds above 10%% loss\n'
	printf '*** Targets ***\nprobe = FPing\nmenu = Top\ntitle = Top\n'
	printf '+ Alert\nmenu = Alert\ntitle = Alert\n++ gateway\nhost = gateway.example\nalerts = someloss,highloss\n++ stale\nhost = stale.example\nalerts = highloss\n'
} > /cacti/rra/smokeping/alert.conf
conf_sha_before=$(sha256sum /cacti/rra/smokeping/alert.conf | awk '{print $1}')
$L set_setting "poller_interval=60" >/dev/null
php $P/poller_smokeping.php --inventory >/dev/null 2>&1

before_tholds=$(q "SELECT COUNT(*) FROM thold_data" | jcell)
dry_out=$(php $P/cli/smokeping.php thold-generate Alert/gateway 2>&1)
after_dry=$(q "SELECT COUNT(*) FROM thold_data" | jcell)
if echo "$dry_out" | grep -q 'SUPPORTED highloss.*> 10% for 10 consecutive poll(s) (2 round(s) at 300s step / 60s poll)' && echo "$dry_out" | grep -q 'UNSUPPORTED someloss'; then
	[ "$after_dry" = "$before_tholds" ] && result PASS thold-generate-cli-dryrun "converted 2 rounds to 10 polls, skipped someloss, wrote 0 rows" || result FAIL thold-generate-cli-dryrun "dry run wrote rows ($before_tholds -> $after_dry)"
else
	result FAIL thold-generate-cli-dryrun "$dry_out"
fi

apply_out=$(php $P/cli/smokeping.php thold-generate Alert/gateway --apply 2>&1)
gen_row=$(q "SELECT ROUND(thold_hi, 0) AS hi, thold_fail_trigger, thold_enabled FROM thold_data WHERE local_data_id = $sds AND name = 'SmokePing Alert/gateway (master) [highloss]'" | jcell)
someloss_cnt=$(q "SELECT COUNT(*) FROM thold_data WHERE local_data_id = $sds AND name LIKE '%[someloss]%'" | jcell)
[ "$gen_row" = "10 10 on" ] && [ "$someloss_cnt" = "0" ] \
	&& result PASS thold-generate-cli-apply "created highloss threshold (hi=10, trigger=10 polls), skipped someloss" \
	|| result FAIL thold-generate-cli-apply "row='$gen_row', someloss=$someloss_cnt, out='$apply_out'"

dup_out=$(php $P/cli/smokeping.php thold-generate Alert/gateway --apply 2>&1)
gen_cnt=$(q "SELECT COUNT(*) FROM thold_data WHERE local_data_id = $sds AND name = 'SmokePing Alert/gateway (master) [highloss]'" | jcell)
[ "$gen_cnt" = "1" ] && echo "$dup_out" | grep -q 'already exists' \
	&& result PASS thold-generate-cli-idempotent "second --apply skipped existing threshold" \
	|| result FAIL thold-generate-cli-idempotent "cnt=$gen_cnt, out='$dup_out'"

# HTTP Thold preview & CSRF-protected POST create via smokeping_health.php.
W=$(mktemp -d)
BASE=http://127.0.0.1:8098/cacti
mkdir -p /var/www && ln -sfn /cacti /var/www/cacti
(cd /var/www && php -S 127.0.0.1:8098 -t /var/www > "$W/web.log" 2>&1 &)
n=0; until curl -s -o /dev/null "$BASE/index.php" || [ $n -ge 30 ]; do sleep 1; n=$((n + 1)); done
SP_PW=$(php -r 'echo bin2hex(random_bytes(12));')
SP_PW=$SP_PW php -r 'chdir("/cacti"); include("./include/cli_check.php"); db_execute_prepared("UPDATE user_auth SET password = ?, must_change_password = \"\", password_change = \"\", enabled = \"on\", locked = \"\", failed_attempts = 0 WHERE id = 1", array(password_hash(getenv("SP_PW"), PASSWORD_DEFAULT)));'
jar="$W/admin.jar"; : > "$jar"
tok=$(curl -s -c "$jar" "$BASE/index.php" | grep -o "name='__csrf_magic' value=\"[^\"]*\"" | head -1 | sed 's/.*value="//;s/"$//')
curl -s -b "$jar" -c "$jar" -o /dev/null --data-urlencode "__csrf_magic=$tok" --data "action=login&login_username=admin" --data-urlencode "login_password=$SP_PW" "$BASE/index.php"

prev_html=$(curl -s -b "$jar" -c "$jar" "$BASE/plugins/smokeping/smokeping_health.php?action=thold_preview&target=Alert/stale")
stale_cnt0=$(q "SELECT COUNT(*) FROM thold_data WHERE local_data_id = $sds2 AND name LIKE '%[highloss]%'" | jcell)
echo "$prev_html" | grep -q 'for 10 consecutive poll(s) (2 SmokePing round(s) at 300s step / 60s poll)' && echo "$prev_html" | grep -q 'Create Thold Threshold(s)' && [ "$stale_cnt0" = "0" ] \
	&& result PASS thold-generate-http-preview "GET thold_preview shows converted trigger and writes nothing" \
	|| result FAIL thold-generate-http-preview "cnt=$stale_cnt0"

curl -s -b "$jar" -c "$jar" -o /dev/null "$BASE/plugins/smokeping/smokeping_health.php?action=thold_create&target=Alert/stale"
stale_cnt_get=$(q "SELECT COUNT(*) FROM thold_data WHERE local_data_id = $sds2 AND name LIKE '%[highloss]%'" | jcell)
[ "$stale_cnt_get" = "0" ] \
	&& result PASS thold-generate-http-get-refused "GET thold_create writes nothing" \
	|| result FAIL thold-generate-http-get-refused "cnt=$stale_cnt_get"

ptok=$(echo "$prev_html" | grep -o "name='__csrf_magic' value=\"[^\"]*\"" | head -1 | sed 's/.*value="//;s/"$//')
curl -s -b "$jar" -c "$jar" -o /dev/null --data-urlencode "__csrf_magic=$ptok" --data "action=thold_create&target=Alert/stale" "$BASE/plugins/smokeping/smokeping_health.php"
stale_row=$(q "SELECT ROUND(thold_hi, 0) AS hi, thold_fail_trigger, thold_enabled FROM thold_data WHERE local_data_id = $sds2 AND name = 'SmokePing Alert/stale (master) [highloss]'" | jcell)
[ "$stale_row" = "10 10 on" ] \
	&& result PASS thold-generate-http-create "POST thold_create created real Thold threshold (hi=10, trigger=10)" \
	|| result FAIL thold-generate-http-create "row='$stale_row'"

conf_sha_after=$(sha256sum /cacti/rra/smokeping/alert.conf | awk '{print $1}')
[ "$conf_sha_before" = "$conf_sha_after" ] \
	&& result PASS thold-generate-config-untouched "alert.conf stayed byte-identical (observe mode)" \
	|| result FAIL thold-generate-config-untouched "sha changed"

# Missing config surfaces an operator-facing error banner on thold_preview instead of failing silently.
# Use a fresh admin session so Cacti does not serve a stale cached setting from $_SESSION['sess_config_array'].
$L set_setting "smokeping_config_file=/nonexistent/missing.conf" >/dev/null
err_jar="$W/admin-err.jar"; : > "$err_jar"
err_tok=$(curl -s -c "$err_jar" "$BASE/index.php" | grep -o "name='__csrf_magic' value=\"[^\"]*\"" | head -1 | sed 's/.*value="//;s/"$//')
curl -s -b "$err_jar" -c "$err_jar" -o /dev/null --data-urlencode "__csrf_magic=$err_tok" --data "action=login&login_username=admin" --data-urlencode "login_password=$SP_PW" "$BASE/index.php"
err_html=$(curl -s -b "$err_jar" -c "$err_jar" "$BASE/plugins/smokeping/smokeping_health.php?action=thold_preview&target=Alert/stale")
echo "$err_html" | grep -q 'Cannot read SmokePing alerts from' && echo "$err_html" | grep -q 'missing\.conf' \
	&& result PASS thold-generate-http-config-error "missing SmokePing config surfaces error message on preview" \
	|| result FAIL thold-generate-http-config-error "missing config error not shown"
rm -rf "$W"

exit $fail
