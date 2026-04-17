<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.FunctionNameNotSnakeCase

/**
 * Plugin Name: Pixellize Site Issue Scanner
 * Description: Pixellize Site Issue Scanner is a powerful SEO and site health auditor. It crawls your site to fix broken links, missing meta tags, and unoptimized images.
 * Version: 0.1
 * Author: Pixellize
 * Author URI: https://pixellize.com
 * Text Domain: pixellize-site-issue-scanner
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) {
    exit;
}

// Include classes
require_once plugin_dir_path(__FILE__) . 'includes/class-spf-db.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-spf-crawler.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-spf-report.php';
require_once plugin_dir_path(__FILE__) . 'includes/class-spf-admin.php';

class SPF_Plugin
{
    private $db;
    private $crawler;
    private $report;
    private $admin;

    public function __construct()
    {
        $this->db = new SPF_DB();
        $this->crawler = new SPF_Crawler($this->db);
        $this->report = new SPF_Report($this->db);
        $this->admin = new SPF_Admin();

        register_activation_hook(__FILE__, array($this->db, 'create_table'));
        register_deactivation_hook(__FILE__, array($this->db, 'drop_table'));

        // Add settings link to plugin list
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_plugin_links'));
    }

    public function add_plugin_links($links)
    {
        $settings_link = '<a href="admin.php?page=spf-settings">Settings</a>';
        $dashboard_link = '<a href="admin.php?page=pixellize-site-issue-scanner">Dashboard</a>';
        array_unshift($links, $dashboard_link, $settings_link);
        return $links;
    }
}

// Initialize Plugin
new SPF_Plugin();
