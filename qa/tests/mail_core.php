<?php
// Isolated core + actual PHPMailer; no database, no network, test recipients only.
$root = rtrim($argv[1], '/'); $core = $argv[2]; $mode = $argv[3];
define('ABSPATH', $root . '/'); define('WPINC', 'wp-includes');
function __($s) { return $s; }
function apply_filters($hook, $value, ...$args) { return $value; }
function do_action(...$args) {}
function do_action_ref_array(...$args) {}
function wp_parse_url($u, $component=-1) { return parse_url($u, $component); }
function network_home_url() { return 'https://www.example.invalid/'; }
function is_email($e) { return filter_var($e,FILTER_VALIDATE_EMAIL); }
function get_bloginfo($key) { return 'UTF-8'; }
class WP_Error { public function __construct(...$args) {} }
require $core;
$headers = $mode === 'custom' ? ['From: Custom Site <custom@example.invalid>'] : [];
if (!wp_mail('qa@example.invalid', 'Brendy QA', 'Local test only', $headers)) exit(1);
