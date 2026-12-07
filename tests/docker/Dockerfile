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

# syntax=docker/dockerfile:1
#
# The image the end-to-end runners (tests/run-*.sh) use as "spm2-e2e": PHP 8.2
# with the extensions Cacti 1.2 needs, rrdtool, the MariaDB client, and the
# SmokePing package for its Perl library and probe binaries.
#
#   docker build -t spm2-e2e tests/docker
#
# It is a test image and is never deployed. It runs as root on purpose: the
# runners bind-mount Cacti and SmokePing directories from the host, rely on
# read-only mounts and on files the poller creates there, and run the plugin's
# own privilege-sensitive checks. A single stage, because nothing is compiled
# here that a later stage could drop. The base is pinned by digest and kept
# current by Dependabot.
FROM php:8.6-cli@sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13

RUN apt-get update \
	&& DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends \
		curl libgmp-dev libicu-dev libldap2-dev libonig-dev libpng-dev libsnmp-dev mariadb-client rrdtool smokeping snmp \
	&& docker-php-ext-install -j"$(nproc)" gd gmp intl ldap mbstring pcntl pdo_mysql snmp sockets \
	&& rm -rf /var/lib/apt/lists/*
