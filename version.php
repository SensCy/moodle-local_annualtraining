<?php
// This file is part of Moodle - https://moodle.org/
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_annualtraining';
$plugin->version = 2026092400;
$plugin->requires = 2024100700; // Moodle 4.5.
$plugin->supported = [405, 405];
$plugin->maturity = MATURITY_ALPHA;
$plugin->release = '0.3.1';
$plugin->dependencies = ['mod_h5pactivity' => 2024100700];
