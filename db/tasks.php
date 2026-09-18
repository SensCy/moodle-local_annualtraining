<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$tasks = [[
    'classname' => '\\local_annualtraining\\task\\process_training',
    'blocking' => 0,
    'minute' => 'R', 'hour' => '*', 'day' => '*', 'month' => '*', 'dayofweek' => '*',
]];
