<?php
// Isolated core + actual PHPMailer; no database, no network, test recipients only.
$root = rtrim($argv[1], '/'); $core = $argv[2]; $mode = $argv[3];
define('ABSPATH', $root . '/'); define('WPINC', 'wp-includes');
function __($s) { return $s; }
$hooks = [];
function add_filter($hook, $callback, ...$args) { global $hooks; $hooks[$hook][] = $callback; }
function add_action($hook, $callback, ...$args) { add_filter($hook, $callback, ...$args); }
function apply_filters($hook, $value, ...$args) { global $hooks; foreach ($hooks[$hook] ?? [] as $callback) { $value = $callback($value, ...$args); } return $value; }
function do_action(...$args) {}
function do_action_ref_array(...$args) {}
function wp_parse_url($u, $component=-1) { return parse_url($u, $component); }
function network_home_url() { return 'https://www.example.invalid/'; }
function is_email($e) { return filter_var($e,FILTER_VALIDATE_EMAIL); }
function get_bloginfo($key) { return 'UTF-8'; }
class WP_Error { public function __construct(...$args) {} }
require ABSPATH . 'wp-content/mu-plugins/brendy-cms/access.php';
require $core;
$headers = match ($mode) {
    'custom' => ['From: Custom Site <custom@example.invalid>'],
    'explicit-core' => "fRoM: WordPress <wordpress@example.invalid>\r\nReply-To: qa@example.invalid",
    default => [],
};
if (!wp_mail('qa@example.invalid', 'Brendy QA', 'Local test only', $headers)) exit(1);
