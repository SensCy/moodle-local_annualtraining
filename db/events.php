<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\\mod_h5pactivity\\event\\course_module_viewed',
        'callback' => '\\local_annualtraining\\observer::viewed'],
    ['eventname' => '\\mod_h5pactivity\\event\\statement_received',
        'callback' => '\\local_annualtraining\\observer::statement'],
    ['eventname' => '\\core\\event\\course_deleted',
        'callback' => '\\local_annualtraining\\observer::course_deleted'],
];
