<?php
defined('ABSPATH') || exit;

if (!defined('ARRAY_A')) {
    define('ARRAY_A', 'ARRAY_A');
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
// phpcs:disable WordPress.Security.NonceVerification.Recommended
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
// phpcs:disable WordPress.WP.I18n.MissingArg1
// phpcs:disable WordPress.WP.I18n.NonEmptyChild
// phpcs:disable WordPress.WP.I18n.NoEmptyEscaping
// phpcs:disable WordPress.WP.EnqueuedResourceParameters.MissingVersion
// phpcs:disable WordPress.WP.EnqueuedResourceParameters.NoExplicitVersion
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.FunctionNameNotSnakeCase
// phpcs:disable Generic.CodeAnalysis.EmptyStatement.DetectedCatch
// phpcs:disable Generic.PHP.NoSilencedErrors.Discouraged
// phpcs:disable PEAR.Functions.FunctionCallSignature.ContentAfterOpenBracket
// phpcs:disable PEAR.Functions.FunctionCallSignature.CloseBracketLine
// phpcs:disable PEAR.Functions.FunctionCallSignature.MultipleArguments
// phpcs:disable Squiz.PHP.CommentedOutCode.Found
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter


class SPF_Admin
{
    public function __construct()
    {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_spf_save_settings', array($this, 'ajax_save_settings'));
        add_action('wp_ajax_spf_replace_content', array($this, 'ajax_replace_content'));
        add_action('wp_ajax_spf_delete_all_data', array($this, 'ajax_delete_all_data'));
        add_action('wp_ajax_spf_delete_single_report', array($this, 'ajax_delete_single_report'));
        add_action('wp_ajax_spf_delete_all_reports', array($this, 'ajax_delete_all_reports'));
        add_action('wp_ajax_spf_get_home_stats', array($this, 'ajax_get_home_stats'));
        add_action('wp_ajax_spf_export_csv', array($this, 'ajax_export_csv'));
        add_action('wp_ajax_spf_save_meta_desc', array($this, 'ajax_save_meta_desc'));
        add_action('wp_ajax_spf_get_meta_desc', array($this, 'ajax_get_meta_desc'));
        add_action('wp_ajax_spf_save_meta_title', array($this, 'ajax_save_meta_title'));
        add_action('wp_ajax_spf_remove_noindex', array($this, 'ajax_remove_noindex'));
        add_action('wp_ajax_spf_fix_image_dims', array($this, 'ajax_fix_image_dims'));
        add_action('wp_ajax_spf_fix_link_target', array($this, 'ajax_fix_link_target'));
        add_action('wp_ajax_spf_log_manual_issue', array($this, 'ajax_log_manual_issue'));
        add_action('wp_ajax_spf_get_meta_title', array($this, 'ajax_get_meta_title'));
        add_action('wp_ajax_spf_set_featured_image', array($this, 'ajax_set_featured_image'));
        add_action('wp_head', array($this, 'output_meta_description'), 1);
        add_action('wp_head', array($this, 'output_meta_title'), 1);
    }

    // ... existing methods ...

    public function ajax_replace_content()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options'))
            wp_send_json_error('Unauthorized');

        $find_url = isset($_POST['find_url']) ? esc_url_raw($_POST['find_url']) : '';
        $replace_url = isset($_POST['replace_url']) ? esc_url_raw($_POST['replace_url']) : '';

        if (!$find_url || !$replace_url) {
            wp_send_json_error('Missing URLs');
        }

        global $wpdb;
        $total_updated = 0;

        $site_url = site_url();
        $parsed_site = wp_parse_url($site_url);
        $site_host = isset($parsed_site['host']) ? $parsed_site['host'] : '';
        $site_scheme = isset($parsed_site['scheme']) ? $parsed_site['scheme'] : 'http';

        $variations = array($find_url);

        // Normalize find_url to get the relative path if it's internal
        $internal_path = '';
        if (strpos($find_url, 'http') === 0 || strpos($find_url, '//') === 0) {
            if (strpos($find_url, $site_url) === 0) {
                $internal_path = '/' . ltrim(str_replace($site_url, '', $find_url), '/');
            }
        } else {
            $internal_path = '/' . ltrim($find_url, '/');
        }

        // If it's an internal path, build all 3 variations
        if (!empty($internal_path)) {
            $variations[] = $site_url . $internal_path; // Absolute
            $variations[] = $internal_path; // Root-relative (/wp-content...)
            $variations[] = ltrim($internal_path, '/'); // True relative (wp-content...)

            // Also try https/http variations of the absolute URL
            $alt_site = ($site_scheme === 'https' ? 'http' : 'https') . '://' . $site_host;
            $variations[] = $alt_site . $internal_path;
        }

        $variations = array_unique(array_filter($variations));

        // Sort by length DESC to ensure longest strings like http://... are replaced before /...
        usort($variations, function ($a, $b) {
            return strlen($b) - strlen($a);
        });

        // 1. Update wp_posts
        foreach ($variations as $find) {
            $sql_posts = $wpdb->prepare(
                "UPDATE {$wpdb->posts} SET post_content = REPLACE(post_content, %s, %s) WHERE post_content LIKE %s",
                $find,
                $replace_url,
                '%' . $wpdb->esc_like($find) . '%'
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $updated = $wpdb->query($sql_posts);
            if ($updated !== false)
                $total_updated += $updated;
        }

        // 2. Update wp_postmeta
        foreach ($variations as $find) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $meta_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s",
                '%' . $wpdb->esc_like($find) . '%'
            ));

            foreach ($meta_rows as $row) {
                $value = $row->meta_value;
                if (is_serialized($value)) {
                    $unserialized = maybe_unserialize($value);
                    $modified = $this->recursive_replace($find, $replace_url, $unserialized);
                    if ($modified !== $unserialized) {
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $wpdb->update($wpdb->postmeta, array('meta_value' => maybe_serialize($modified)), array('meta_id' => $row->meta_id));
                        $total_updated++;
                    }
                } else {
                    $new_value = str_replace($find, $replace_url, $value);
                    if ($new_value !== $value) {
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $wpdb->update($wpdb->postmeta, array('meta_value' => $new_value), array('meta_id' => $row->meta_id));
                        $total_updated++;
                    }
                }
            }
        }

        // 3. Update wp_options
        foreach ($variations as $find) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $option_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT option_id, option_name, option_value FROM {$wpdb->options} WHERE option_value LIKE %s",
                '%' . $wpdb->esc_like($find) . '%'
            ));

            foreach ($option_rows as $row) {
                if (strpos($row->option_name, '_transient_') === 0)
                    continue;
                $value = $row->option_value;
                if (is_serialized($value)) {
                    $unserialized = maybe_unserialize($value);
                    $modified = $this->recursive_replace($find, $replace_url, $unserialized);
                    if ($modified !== $unserialized) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $wpdb->update($wpdb->options, array('option_value' => maybe_serialize($modified)), array('option_id' => $row->option_id));
                        $total_updated++;
                    }
                } else {
                    $new_value = str_replace($find, $replace_url, $value);
                    if ($new_value !== $value) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $wpdb->update($wpdb->options, array('option_value' => $new_value), array('option_id' => $row->option_id));
                        $total_updated++;
                    }
                }
            }
        }

        // 4. Update the Plugin's own report table so the issue is marked as fixed
        $report_table = $wpdb->prefix . 'site_problem_finder';
        if ($total_updated > 0) {
            foreach ($variations as $find) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->delete($report_table, array('element_url' => $find));
            }
        }

        wp_send_json_success(array('updated' => $total_updated));
    }

    private function recursive_replace($find, $replace, $data)
    {
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = $this->recursive_replace($find, $replace, $value);
            }
        } elseif (is_object($data)) {
            foreach ($data as $key => $value) {
                $data->$key = $this->recursive_replace($find, $replace, $value);
            }
        } elseif (is_string($data)) {
            $data = str_replace($find, $replace, $data);
        }
        return $data;
    }

    public function add_admin_menu()
    {
        add_menu_page(
            'Pixellize Site Issue Scanner',
            'Site Issue Scanner',
            'manage_options',
            'pixellize-site-issue-scanner',
            array($this, 'render_home_page'),
            'dashicons-chart-bar',
            100
        );

        add_submenu_page(
            'pixellize-site-issue-scanner',
            'Dashboard',
            'Dashboard',
            'manage_options',
            'pixellize-site-issue-scanner',
            array($this, 'render_home_page')
        );

        add_submenu_page(
            'pixellize-site-issue-scanner',
            'Full Report',
            'Full Report',
            'manage_options',
            'spf-report',
            array($this, 'render_report_page')
        );

        add_submenu_page(
            'pixellize-site-issue-scanner',
            'Settings',
            'Settings',
            'manage_options',
            'spf-settings',
            array($this, 'render_settings_page')
        );
    }

    public function enqueue_scripts($hook)
    {
        if (strpos($hook, 'pixellize-site-issue-scanner') === false && strpos($hook, 'spf-') === false) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style('spf-admin-css', plugins_url('../pixellize-site-issue-scanner.css', __FILE__), array(), '0.1', 'all');
        wp_enqueue_script('spf-admin-js', plugins_url('../pixellize-site-issue-scanner.js', __FILE__), array('jquery'), '0.1', true);
        wp_localize_script('spf-admin-js', 'spf_vars', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('spf_nonce'),
            'site_url' => site_url('/')
        ));

        $spf_report_css = ':root {
                --spf-primary: #3c434a;
                --spf-accent: #2271b1;
                --spf-bg: #f0f0f1;
                --spf-card-bg: #ffffff;
                --spf-border: #dcdcde;
                --spf-text: #3c434a;
                --spf-text-light: #646970;
            }
            .spf-wrap-premium {
                max-width: 1280px;
                margin: 20px auto;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            }
            .spf-header-flex {
                margin-bottom: 20px;
                position: relative;
            }
            .spf-header-flex h1 {
                font-weight: 600;
                color: var(--spf-primary);
                font-size: 24px;
                margin: 0;
            }
            .spf-header-flex .spf-controls-flex{
                position: absolute;
                right: 0;
                top: 4px;
            }
            .spf-controls-flex {
                display: flex;
                gap: 10px;
                align-items: center;
            }
            .spf-stats-grid {
                display: grid;
                grid-template-columns: 300px 1fr;
                gap: 20px;
                margin-bottom: 30px;
            }
            .spf-health-card {
                background: linear-gradient(135deg, #135e96 0%, #2271b1 100%);
                color: white;
                border-radius: 8px;
                padding: 25px;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                box-shadow: 0 4px 6px rgba(0,0,0,0.05);
                position: relative;
                overflow: hidden;
            }
            .spf-health-score-ring {
                width: 120px;
                height: 120px;
                border-radius: 50%;
                border: 8px solid rgba(255,255,255,0.3);
                border-top-color: #fff;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 42px;
                font-weight: 700;
                margin-bottom: 10px;
            }
            .spf-health-label {
                font-size: 14px;
                text-transform: uppercase;
                letter-spacing: 1px;
                opacity: 0.9;
            }
            .spf-metrics-grid {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 20px;
            }
            .spf-metric-card {
                background: var(--spf-card-bg);
                border: 1px solid var(--spf-border);
                border-radius: 8px;
                padding: 20px;
                display: flex;
                flex-direction: column;
                justify-content: center;
                box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            }
            .spf-metric-val {
                font-size: 32px;
                font-weight: 600;
                color: var(--spf-primary);
                margin-bottom: 5px;
            }
            .spf-metric-label {
                color: var(--spf-text-light);
                font-size: 13px;
                font-weight: 500;
                text-transform: uppercase;
            }
            .spf-issues-container h2 {
                margin-bottom: 15px;
                font-size: 18px;
                color: var(--spf-primary);
            }
            .spf-card-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
                gap: 20px;
            }
            .spf-card {
                background: var(--spf-card-bg);
                border: 1px solid var(--spf-border);
                border-radius: 8px;
                padding: 24px;
                transition: all 0.2s ease;
                cursor: pointer;
                position: relative;
                overflow: hidden;
            }
            .spf-card:hover {
                transform: translateY(-3px);
                box-shadow: 0 8px 15px rgba(0,0,0,0.05);
                border-color: var(--spf-accent);
            }
            .spf-card-icon {
                position: absolute;
                top: 20px;
                right: 20px;
                font-size: 24px;
                color: #e5e5e5;
                transition: color 0.2s;
            }
            .spf-card:hover .spf-card-icon {
                color: var(--spf-accent);
            }
            .spf-card-title {
                font-weight: 600;
                font-size: 15px;
                color: var(--spf-text);
                margin-bottom: 12px;
                display: block;
            }
            .spf-card-count {
                font-size: 36px;
                font-weight: 700;
                color: var(--spf-primary);
                display: block;
                margin-bottom: 15px;
            }
            .spf-card-action {
                font-size: 13px;
                color: var(--spf-accent);
                font-weight: 500;
                display: flex;
                align-items: center;
                gap: 5px;
            }
            .status-critical { color: #d63638; }
            .status-warning { color: #dba617; }
            .status-good { color: #008a20; }
            .spf-table-wrapper {
                background: white;
                border: 1px solid var(--spf-border);
                border-radius: 8px;
                padding: 20px !important;
                box-shadow: 0 2px 5px rgba(0,0,0,0.02);
            }
            .spf-table-wrapper .tablenav.top { display: none; }
            .spf-table-wrapper .tablenav.bottom { display: block; }';
        wp_add_inline_style('spf-admin-css', $spf_report_css);

        $spf_report_js = "document.addEventListener('DOMContentLoaded', function () {
            var searchInput = document.getElementById('spf-category-search');
            var tableBody = document.getElementById('spf-category-tbody');
            if (!searchInput || !tableBody) { return; }
            var rows = Array.from(tableBody.querySelectorAll('tr.spf-cat-row'));
            var paginationContainer = document.getElementById('spf-category-pagination');

            var currentPage = 1;
            var rowsPerPage = 10;
            var filteredRows = rows;

            function renderTable() {
                rows.forEach(function(r) { r.style.display = 'none'; });
                var totalPages = Math.ceil(filteredRows.length / rowsPerPage);
                if (currentPage > totalPages) currentPage = 1;
                if (totalPages === 0) currentPage = 1;
                var start = (currentPage - 1) * rowsPerPage;
                var end = start + rowsPerPage;
                var pageRows = filteredRows.slice(start, end);
                pageRows.forEach(function(r) { r.style.display = ''; });
                renderPagination(totalPages);
            }

            function renderPagination(totalPages) {
                paginationContainer.innerHTML = '';
                if (totalPages <= 1 && filteredRows.length <= rowsPerPage) return;

                var prevBtn = document.createElement('button');
                prevBtn.className = 'button button-small';
                prevBtn.innerText = '\u00AB';
                prevBtn.disabled = currentPage === 1;
                prevBtn.onclick = function() { currentPage--; renderTable(); };
                paginationContainer.appendChild(prevBtn);

                var info = document.createElement('span');
                info.innerText = ' Page ' + currentPage + ' of ' + totalPages + ' ';
                info.style.margin = '0 5px';
                paginationContainer.appendChild(info);

                var nextBtn = document.createElement('button');
                nextBtn.className = 'button button-small';
                nextBtn.innerText = '\u00BB';
                nextBtn.disabled = currentPage === totalPages;
                nextBtn.onclick = function() { currentPage++; renderTable(); };
                paginationContainer.appendChild(nextBtn);
            }

            searchInput.addEventListener('keyup', function () {
                var term = this.value.toLowerCase();
                filteredRows = rows.filter(function(row) {
                    var text = row.getAttribute('data-search');
                    return text.includes(term);
                });
                currentPage = 1;
                renderTable();
            });

            renderTable();
        });";
        wp_add_inline_script('spf-admin-js', $spf_report_js);
    }

    public function render_home_page()
    {
        ?>

        <div class="wrap spf-wrap spf-google-style">
            <div id="spf-alert-container"></div>
            <h1 class="wp-heading-inline">Pixellize Site Issue Scanner - Dashboard</h1>

            <div class="spf-dashboard-grid">
                <!-- Left Column: Actions & Status -->
                <div class="spf-dashboard-column-left">
                    <div class="spf-dashboard-card spf-action-card">
                        <h2>Start New Crawl</h2>
                        <p>Scan your website for SEO issues, broken links, and image problems.</p>
                        <button id="spf-start-btn" class="button button-primary button-hero">Start Crawl</button>
                        <button id="spf-stop-btn" class="button button-secondary button-hero" disabled>Stop</button>

                        <div id="spf-progress-area" style="margin-top: 20px; display: none;">
                            <div class="spf-progress-status">
                                <span id="spf-status">Idle</span>
                                <span style="float:right"><span id="spf-crawled-count">0</span> / <span
                                        id="spf-total-count">0</span></span>
                            </div>
                            <div class="spf-progress-bar-bg">
                                <div class="spf-progress-bar-fill" id="spf-crawl-progress-bar" style="width: 0%;"></div>
                            </div>
                            <div class="spf-log-box" id="spf-log"></div>
                        </div>
                    </div>

                    <div class="spf-dashboard-card spf-quick-links-card">
                        <h3>Quick Links</h3>
                        <ul class="spf-quick-links">
                            <li><a href="<?php echo esc_url(admin_url('admin.php?page=spf-report')); ?>"><span
                                        class="dashicons dashicons-chart-bar"></span> View Full Report</a></li>
                            <li><a href="<?php echo esc_url(admin_url('admin.php?page=spf-settings')); ?>"><span
                                        class="dashicons dashicons-admin-settings"></span> Settings</a></li>
                        </ul>
                    </div>
                </div>

                <!-- Right Column: Stats & Activity -->
                <div class="spf-dashboard-column-right">
                    <!-- Latest Scan Overview -->
                    <div class="spf-dashboard-card spf-overview-card" id="spf-home-stats" style="display:none;">
                        <div class="spf-card-header">
                            <h3>Latest Scan Overview</h3>
                            <span class="spf-date-badge" id="spf-last-crawl-date"></span>
                        </div>

                        <div class="spf-score-circle-container">
                            <div class="spf-score-circle">
                                <span id="spf-home-score">0</span>
                                <small>/ 100</small>
                            </div>
                            <div class="spf-score-label">Site Health Score</div>
                        </div>

                        <div class="spf-mini-stats-grid">
                            <div class="spf-mini-stat">
                                <span class="spf-stat-number" id="spf-home-total-pages">0</span>
                                <span class="spf-stat-label">Pages Scanned</span>
                            </div>
                            <div class="spf-mini-stat">
                                <span class="spf-stat-number error-color" id="spf-home-errors">0</span>
                                <span class="spf-stat-label">Errors</span>
                            </div>
                            <div class="spf-mini-stat">
                                <span class="spf-stat-number warning-color" id="spf-home-warnings">0</span>
                                <span class="spf-stat-label">Warnings</span>
                            </div>
                        </div>

                        <div style="text-align: center; margin-top: 15px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=spf-report')); ?>"
                                class="button button-secondary">View
                                Details</a>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <div class="spf-dashboard-card spf-activity-card" style="display:none;">
                        <h3>Recent Activity</h3>
                        <ul class="spf-activity-list" id="spf-recent-activity-list">
                            <li>Loading recent activity...</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_report_page()
    {
        require_once plugin_dir_path(__FILE__) . 'class-spf-list-table.php';
        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';

        // Determine current batch
        $batch_id = isset($_REQUEST['batch_id']) ? sanitize_text_field($_REQUEST['batch_id']) : '';
        if (!$batch_id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $batch_id = $wpdb->get_var($wpdb->prepare("SELECT batch_id FROM $table_name ORDER BY crawled_at DESC LIMIT 1"));
        }

        // Determine View
        $issue_type = isset($_GET['issue_type']) ? sanitize_text_field($_GET['issue_type']) : '';

        // Export URL
        $export_url = admin_url('admin-ajax.php?action=spf_export_csv');
        if ($batch_id)
            $export_url = add_query_arg('batch_id', $batch_id, $export_url);
        if ($issue_type)
            $export_url = add_query_arg('issue_type', $issue_type, $export_url);

        ?>
        <div class="wrap spf-wrap-premium">
            <div class="spf-header-flex">
                <h1>Pixellize Site Issue Scanner Reports</h1>
                <div class="spf-controls-flex">
                    <!-- Batch Switcher Form -->
                    <form method="get" style="margin:0;">
                        <input type="hidden" name="page" value="spf-report">
                        <?php if ($issue_type)
                            echo '<input type="hidden" name="issue_type" value="' . esc_attr($issue_type) . '" />'; ?>
                        <select name="batch_id" onchange="this.form.submit()"
                            style="height: 36px; border-radius: 4px; border-color: #8c8f94;">
                            <?php
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                            $batches = $wpdb->get_results($wpdb->prepare("SELECT batch_id, MAX(crawled_at) as crawled_at FROM $table_name GROUP BY batch_id ORDER BY crawled_at DESC LIMIT 10"));
                            $error_types = ['broken_page', 'broken_link', 'image_broken', 'missing_meta_title', 'broken_js', 'broken_css', 'broken_iframe', '404_error', 'missing_meta_desc', 'missing_h1', 'multiple_h1'];
                            foreach ($batches as $batch) {
                                $date = gmdate('M j, Y H:i', strtotime($batch->crawled_at));
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                                $b_total_pages_for_score = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s", $batch->batch_id));
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                                $b_pages_errors = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type IN ($placeholders)", array_merge([$batch->batch_id], $error_types)));
                                $b_score = ($b_total_pages_for_score > 0) ? max(0, round(100 * (1 - ($b_pages_errors / $b_total_pages_for_score)))) : 0;
                                echo '<option value="' . esc_attr($batch->batch_id) . '" ' . selected($batch_id, $batch->batch_id, false) . '>' . esc_html($date) . '</option>';
                            }
                            ?>
                        </select>
                    </form>

                    <a href="<?php echo esc_url(admin_url('admin.php?page=pixellize-site-issue-scanner')); ?>"
                        class="button button-primary" style="height: 36px; line-height: 34px;">New Scan</a>
                </div>
            </div>

            <?php if (!$batch_id): ?>
                <?php
                add_action('admin_notices', function () {
                    echo '<div class="notice notice-info is-dismissible"><p>No crawl data found. Please run a new scan from the Dashboard.</p></div>';
                });
                ?>
            <?php else: ?>

                <?php if ($issue_type): ?>
                    <?php
                    $help_message = $this->get_help_message_for_key($issue_type);
                    $help_icon = $this->get_help_icon_for_key($issue_type);
                    ?>

                    <div class="spf-fix-guide">
                        <div style="font-size: 24px; line-height: 1; background: #eff6ff; padding: 10px; border-radius: 6px;">
                            <?php echo esc_html($help_icon); ?>
                        </div>
                        <div>
                            <h3 style="margin: 0 0 5px 0; color: #1e40af; font-size: 16px; font-weight: 600;">How to Fix this Issue:
                            </h3>
                            <p style="margin: 0; color: #374151; font-size: 14px; line-height: 1.6;">
                                <?php echo wp_kses_post($help_message); ?>
                            </p>
                        </div>
                    </div>


                    <!-- DRILL DOWN VIEW -->
                    <div style="margin-bottom: 20px;">
                        <a href="<?php echo esc_url(remove_query_arg('issue_type')); ?>"
                            style="text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 5px;">
                            <span class="dashicons dashicons-arrow-left-alt2"></span> Back to Overview
                        </a>
                    </div>

                    <div class="spf-table-wrapper">
                        <h2 style="margin-top: 0; margin-bottom: 20px;">Details for:
                            <?php echo esc_html($this->get_label_for_key($issue_type)); ?>
                        </h2>

                        <form id="spf-filter" method="get">
                            <input type="hidden" name="page"
                                value="<?php echo esc_attr(isset($_REQUEST['page']) ? sanitize_text_field(wp_unslash($_REQUEST['page'])) : ''); ?>" />
                            <input type="hidden" name="issue_type" value="<?php echo esc_attr($issue_type); ?>" />
                            <input type="hidden" name="batch_id" value="<?php echo esc_attr($batch_id); ?>" />

                            <?php
                            $spf_list_table = new SPF_List_Table($issue_type);
                            $spf_list_table->prepare_items();
                            $spf_list_table->search_box('Search', 'spf-search');
                            $spf_list_table->display();
                            ?>
                        </form>
                    </div>

                <?php else: ?>
                    <!-- OVERVIEW DASHBOARD -->
                    <?php
                    // Get Stats with proper counting based on issue type
                    // For asset-grouped issues (404, broken links/images), count unique assets
                    // For page-grouped issues, count occurrences (pages)
                    $asset_grouped_types = ['404_error', 'broken_link', 'link_redirect', 'broken_js', 'broken_css', 'broken_iframe', 'image_broken', 'image_alt_missing', 'image_dims_missing'];

                    $total_errors = 0;
                    $total_warnings = 0;
                    $results = [];
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $all_issue_types = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT issue_type FROM $table_name WHERE batch_id = %s AND issue_type != 'scan_status'", $batch_id));

                    foreach ($all_issue_types as $issue_type) {
                        if (in_array($issue_type, ['meta_title_content', 'meta_desc_content']))
                            continue;

                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $instance_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch_id, $issue_type));

                        if (in_array($issue_type, $asset_grouped_types)) {
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                            $display_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT element_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch_id, $issue_type));
                        } else {
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                            $display_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch_id, $issue_type));
                        }

                        $severity = $this->get_severity_for_key($issue_type);
                        if ($severity === 'error') {
                            $total_errors += $display_count;
                        } else {
                            $total_warnings += $display_count;
                        }

                        $results[] = (object) ['issue_type' => $issue_type, 'count' => $display_count];
                    }

                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $total_pages = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = 'scan_status'", $batch_id));
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $total_pages_for_score = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s", $batch_id));

                    // Simple Score Calc
                    $score = 100;
                    if ($total_pages_for_score > 0) {
                        $error_types = ['broken_page', 'broken_link', 'image_broken', 'missing_meta_title', 'broken_js', 'broken_css', 'broken_iframe', '404_error', 'missing_meta_desc', 'missing_h1', 'multiple_h1'];
                        $placeholders = implode(',', array_fill(0, count($error_types), '%s'));
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $pages_with_errors = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type IN ($placeholders)", array_merge([$batch_id], $error_types)));
                        $score = max(0, round(100 * (1 - ($pages_with_errors / $total_pages_for_score))));
                    } else {
                        // Check if crawl started but no pages (unlikely)
                        $score = 0;
                    }
                    ?>

                    <!-- Top Metrics -->
                    <div class="spf-stats-grid">
                        <div class="spf-health-card">
                            <div class="spf-health-score-ring">
                                <?php echo esc_html($score); ?>
                                <span style="font-size: 14px; color: rgba(255,255,255,0.7); margin-left: 2px;">/ 100</span>
                            </div>
                            <div class="spf-health-label">Site Health Score</div>
                        </div>
                        <div class="spf-metrics-grid">
                            <div class="spf-metric-card">
                                <span class="spf-metric-val"><?php echo esc_html(number_format($total_pages)); ?></span>
                                <span class="spf-metric-label">Pages Crawled</span>
                            </div>
                            <div class="spf-metric-card">
                                <span
                                    class="spf-metric-val <?php echo ($total_errors > 0) ? 'status-critical' : 'status-good'; ?>"><?php echo esc_html(number_format($total_errors)); ?></span>
                                <span class="spf-metric-label">Total Errors</span>
                            </div>
                            <div class="spf-metric-card">
                                <span
                                    class="spf-metric-val <?php echo ($total_warnings > 0) ? 'status-warning' : 'status-good'; ?>"><?php echo esc_html(number_format($total_warnings)); ?></span>
                                <span class="spf-metric-label">Total Warnings</span>
                            </div>
                        </div>
                    </div>

                    <!-- Issues Table (Replaces Grid) -->
                    <div class="spf-issues-container">
                        <h2>Detected Issues by Category</h2>
                        <?php if (empty($results)): ?>
                            <div class="spf-card" style="text-align:center;">
                                <h3 class="status-good" style="margin-top:0;">Everything looks good!</h3>
                                <p>No issues were detected in this scan.</p>
                            </div>
                        <?php else: ?>

                            <?php
                            // Sort results: Errors first, then Warnings
                            usort($results, function ($a, $b) {
                                $sev_a = $this->get_severity_for_key($a->issue_type);
                                $sev_b = $this->get_severity_for_key($b->issue_type);

                                // Order: 'error' (0) < 'warning' (1)
                                $val_a = ($sev_a === 'error') ? 0 : 1;
                                $val_b = ($sev_b === 'error') ? 0 : 1;

                                if ($val_a === $val_b) {
                                    return $b->count - $a->count; // Sort by count desc if severity matches
                                }
                                return $val_a - $val_b;
                            });
                            ?>

                            <!-- Search & Controls -->
                            <div style="display: flex; justify-content: space-between; margin-bottom: 10px; align-items: center;">
                                <input type="text" id="spf-category-search" placeholder="Search categories..." style="width: 250px;">
                                <div id="spf-category-pagination" style="display: flex; gap: 5px; align-items: center;">
                                    <!-- Pagination will be injected here by JS -->
                                </div>
                            </div>

                            <div class="spf-table-wrapper" style="padding: 0; overflow: hidden;">
                                <table class="wp-list-table widefat fixed striped spf-modern-table" id="spf-category-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 50px; text-align: center;">#</th>
                                            <th>Issue Category</th>
                                            <th style="width: auto; text-align: left;">Severity</th>
                                            <th style="width: auto; text-align: left;">Count</th>
                                            <th style="width: 140px; text-align: right;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="spf-category-tbody">
                                        <?php
                                        $row_index = 0;
                                        foreach ($results as $row):
                                            $row_index++;
                                            // Ensure label is fetched correctly
                                            $label_raw = $row->issue_type;
                                            $label = $this->get_label_for_key($row->issue_type);
                                            if (empty($label)) {
                                                $label = ucwords(str_replace('_', ' ', $label_raw));
                                            }

                                            $url = add_query_arg(['issue_type' => $row->issue_type, 'batch_id' => $batch_id]);
                                            $severity = $this->get_severity_for_key($row->issue_type);
                                            $severity_label = ($severity === 'error') ? 'Error' : 'Warning';
                                            $severity_class = ($severity === 'error') ? 'status-critical' : 'status-warning';

                                            // Icon
                                            $icon = 'dashicons-warning';
                                            if (strpos($row->issue_type, 'image') !== false)
                                                $icon = 'dashicons-format-image';
                                            if (strpos($row->issue_type, 'link') !== false || strpos($row->issue_type, '404') !== false)
                                                $icon = 'dashicons-admin-links';
                                            if (strpos($row->issue_type, 'meta') !== false || strpos($row->issue_type, 'h1') !== false)
                                                $icon = 'dashicons-search';
                                            if (strpos($row->issue_type, 'js') !== false || strpos($row->issue_type, 'css') !== false)
                                                $icon = 'dashicons-editor-code';
                                            ?>
                                            <tr class="spf-cat-row" data-search="<?php echo esc_attr(strtolower($label)); ?>"
                                                onclick="location.href='<?php echo esc_url($url); ?>'" style="cursor: pointer;">
                                                <td style="text-align: center; color: #888;">
                                                    <?php echo esc_html($row_index); ?>
                                                </td>
                                                <td>
                                                    <div style="display: flex; align-items: center; gap: 8px;">
                                                        <span class="dashicons <?php echo esc_attr($icon); ?>" style="color: #646970;"></span>
                                                        <a href="<?php echo esc_url($url); ?>"
                                                            style="font-weight: 600; font-size: 14px; text-decoration: none; color: #1d2327;">
                                                            <?php echo esc_html($label); ?>
                                                        </a>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span
                                                        class="spf-tag <?php echo esc_attr($severity); ?>"><?php echo esc_html($severity_label); ?></span>
                                                </td>
                                                <td>
                                                    <span
                                                        style="font-weight: bold; font-size: 14px;"><?php echo esc_html(number_format($row->count)); ?></span>
                                                </td>
                                                <td style="text-align: right;">
                                                    <a href="<?php echo esc_url($url); ?>" class="button button-small">View Details</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                        <?php endif; ?>
                    </div>

                <?php endif; ?>


            <?php endif; ?>
        </div> <!-- End .spf-wrap-premium -->

        <!-- Find & Replace Modal -->
        <div id="spf-replace-modal"
            style="display: none; position: fixed; z-index: 10001; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
            <div
                style="background-color: #fff; margin: 10% auto; padding: 30px; border-radius: 8px; width: 90%; max-width: 500px; box-shadow: 0 5px 15px rgba(0,0,0,0.3);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2 style="margin: 0; font-size: 20px; color: #1d2327;">Find & Replace URL</h2>
                    <button class="spf-close-modal"
                        style="background: none; border: none; font-size: 24px; cursor: pointer; color: #666;">&times;</button>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #1d2327;">Find URL:</label>
                    <input type="text" id="spf-find-input" readonly
                        style="width: 100%; padding: 10px; border: 1px solid #dcdcde; border-radius: 4px; background-color: #f6f7f7; font-size: 14px; box-sizing: border-box;" />
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #1d2327;">Replace
                        With:</label>
                    <input type="text" id="spf-replace-input" placeholder="Enter the correct URL..."
                        style="width: 100%; padding: 10px; border: 1px solid #dcdcde; border-radius: 4px; font-size: 14px; box-sizing: border-box;" />
                </div>

                <div id="spf-replace-progress" style="display: none; margin-bottom: 20px;">
                    <div style="background-color: #e0e0e0; border-radius: 4px; height: 8px; overflow: hidden;">
                        <div id="spf-replace-bar"
                            style="height: 100%; background-color: #2271b1; width: 0%; transition: width 0.3s;"></div>
                    </div>
                    <p id="spf-replace-status" style="margin-top: 10px; font-size: 14px; color: #50575e;">Processing...</p>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button id="spf-cancel-replace" class="button button-secondary" style="padding: 8px 16px;">Close</button>
                    <button id="spf-confirm-replace" class="button button-primary" style="padding: 8px 16px;">
                        <span class="dashicons dashicons-update" style="font-size: 16px; margin-top: 4px;"></span> Replace
                    </button>
                </div>
            </div>
        </div>

        <!-- SEO Meta Modal (Unified for Title and Description) -->
        <div id="spf-meta-modal"
            style="display: none; position: fixed; z-index: 10002; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5);">
            <div
                style="background-color: #fff; margin: 10% auto; padding: 30px; border-radius: 8px; width: 90%; max-width: 600px; box-shadow: 0 5px 15px rgba(0,0,0,0.3);">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
                    <h2 id="spf-meta-modal-title" style="margin: 0; font-size: 20px; color: #1d2327;">Add/Edit Meta Content
                    </h2>
                    <button class="spf-close-modal"
                        style="background: none; border: none; font-size: 24px; cursor: pointer; color: #666;">&times;</button>
                </div>

                <div style="margin-bottom: 20px;">
                    <label style="display: block; margin-bottom: 8px; font-weight: 600; color: #1d2327;">Current
                        Page:</label>
                    <input type="text" id="spf-meta-modal-page-url" readonly
                        style="width: 100%; padding: 10px; border: 1px solid #dcdcde; border-radius: 4px; background-color: #f6f7f7; font-size: 14px; box-sizing: border-box;" />
                </div>

                <div style="margin-bottom: 20px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                        <label id="spf-meta-modal-label" style="font-weight: 600; color: #1d2327;">Content:</label>
                        <span id="spf-meta-modal-char-count" style="font-size: 12px; font-weight: bold;">0 chars</span>
                    </div>
                    <div id="spf-meta-modal-color-bar"
                        style="height: 4px; width: 100%; background-color: #dcdcde; margin-bottom: 5px; border-radius: 2px;">
                    </div>

                    <!-- Title Input (Hidden by default) -->
                    <input type="text" id="spf-meta-modal-title-input" placeholder="Enter meta title..."
                        style="display: none; width: 100%; padding: 10px; border: 1px solid #dcdcde; border-radius: 4px; font-size: 14px; box-sizing: border-box;" />

                    <!-- Description Textarea (Hidden by default) -->
                    <textarea id="spf-meta-modal-desc-input" rows="4" placeholder="Enter meta description..."
                        style="display: none; width: 100%; padding: 10px; border: 1px solid #dcdcde; border-radius: 4px; font-size: 14px; box-sizing: border-box;"></textarea>

                    <p id="spf-meta-modal-help" style="font-size: 12px; color: #666; margin-top: 5px;">Recommended length:
                        ...</p>
                </div>

                <div style="display: flex; gap: 10px; justify-content: flex-end;">
                    <button class="button button-secondary spf-close-modal" style="padding: 8px 16px;">Cancel</button>
                    <button id="spf-meta-modal-save" class="button button-primary" style="padding: 8px 16px;">
                        <span class="dashicons dashicons-saved" style="font-size: 16px; margin-top: 4px;"></span> Save
                        Content
                    </button>
                </div>
            </div>
        </div>
        <?php
    }

    public function ajax_export_csv()
    {
        if (!isset($_GET['nonce']) || !wp_verify_nonce($_GET['nonce'], 'spf_nonce')) {
            wp_die('Unauthorized nonce');
        }

        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized user');
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';

        $batch_id = isset($_GET['batch_id']) ? sanitize_text_field($_GET['batch_id']) : '';
        $issue_type = isset($_GET['issue_type']) ? sanitize_text_field($_GET['issue_type']) : '';

        // Build SQL
        $sql = "SELECT * FROM $table_name WHERE issue_type != 'scan_status'";

        if ($batch_id) {
            $sql .= $wpdb->prepare(" AND batch_id = %s", $batch_id);
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $latest_batch = $wpdb->get_var($wpdb->prepare("SELECT batch_id FROM $table_name WHERE issue_type = 'scan_status' ORDER BY crawled_at DESC LIMIT 1"));
            if ($latest_batch) {
                $sql .= $wpdb->prepare(" AND batch_id = %s", $latest_batch);
            }
        }

        if ($issue_type) {
            $sql .= $wpdb->prepare(" AND issue_type = %s", $issue_type);
        }

        // Limit for safety, but CSV ideally should be all. WP memory might occur for huge sites.
        $sql .= " LIMIT 10000";

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $items = $wpdb->get_results($sql, ARRAY_A);

        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="spf-report-' . gmdate('Y-m-d') . '.csv"');
        header('Pragma: no-cache');
        header('Expires: 0');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        $output = fopen('php://output', 'w');

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
        fwrite($output, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM for Excel

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
        fputcsv($output, array('ID', 'Batch ID', 'Page URL', 'Issue Type', 'Issue Detail', 'Element URL', 'Anchor Text', 'Crawled At'));

        foreach ($items as $item) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
            fputcsv($output, $item);
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        fclose($output);
        wp_die();
    }

    private function get_label_for_key($key)
    {
        $labels = array(
            'missing_h1' => 'H1 Missing',
            'h1_empty' => 'H1 Tag is Empty',
            'multiple_h1' => 'Multiple H1 Tags',
            'heading_skip' => 'Heading Hierarchy Skip',
            'missing_meta_title' => 'Meta Title Missing',
            'meta_title_short' => 'Meta Title Too Short',
            'meta_title_long' => 'Meta Title Too Long',
            'missing_meta_desc' => 'Meta Description Missing',
            'meta_desc_short' => 'Meta Description Too Short',
            'meta_desc_long' => 'Meta Description Too Long',
            'image_alt_missing' => 'Image Alt Missing',
            'image_dims_missing' => 'Image Dimensions Missing',
            'image_broken' => 'Broken Images',
            'image_size_big' => 'Large Images',
            'broken_link' => 'Broken Links',
            'broken_js' => 'Broken JavaScript',
            'broken_css' => 'Broken Stylesheets',
            'broken_iframe' => 'Broken Iframes',
            'broken_page' => 'Broken Pages',
            '404_error' => '404 Errors',
            'link_redirect' => 'Link Redirects 30x',
            'link_no_target' => 'External Links Open Same Tab',

            'page_noindex' => 'Noindex Pages',
            'no_sitemap' => 'Missing Sitemap',
            'missing_featured_image' => 'Featured Image Missing'
        );
        return isset($labels[$key]) ? $labels[$key] : ucwords(str_replace('_', ' ', $key));
    }

    private function get_severity_for_key($key)
    {
        $errors = [
            'broken_page',
            'broken_link',
            'image_broken',
            'missing_meta_title',
            'broken_js',
            'broken_css',
            'broken_iframe',
            '404_error',
            'missing_meta_desc',
            'missing_h1',
            'multiple_h1'
        ];
        if (in_array($key, $errors)) {
            return 'error';
        }
        return 'warning';
    }

    private function get_help_icon_for_key($key)
    {
        return '💡';
    }

    private function get_help_message_for_key($key)
    {
        $messages = array(
            'missing_h1' => 'Ensure every page has exactly one <code>&lt;h1&gt;</code> tag containing the main topic of the page. The H1 tag is crucial for SEO and accessibility.',
            'h1_empty' => 'Your <code>&lt;h1&gt;</code> tag exists but has no text content. Add a descriptive title inside the H1 tag to help users and search engines understand the page topic.',
            'multiple_h1' => 'Each page should have only ONE <code>&lt;h1&gt;</code> tag. Multiple H1 tags confuse search engines about the main topic. Merge or convert extra H1s to <code>&lt;h2&gt;</code> or lower headings.',
            'heading_skip' => 'Maintain proper heading hierarchy (H1 → H2 → H3, etc.). Skipping levels confuses screen readers and search engines. Add the missing heading level to create a logical document structure.',
            'missing_featured_image' => 'A featured image is missing for this page or post. Featured images are important for social sharing and often used by search engines for rich results. Go to the page editor and set a featured image in the sidebar.',
            'missing_meta_title' => 'Add a <code>&lt;title&gt;</code> tag to the <code>&lt;head&gt;</code> section of your page. It should be concise (50-60 characters), descriptive, and include your target keyword.',
            'meta_title_short' => 'Your title tag is too short. Titles should be 50-60 characters to display properly in search results and effectively communicate your page topic.',
            'meta_title_long' => 'Your title tag is too long and will be truncated in search results. Keep it under 60 characters for optimal display.',
            'missing_meta_desc' => 'Add a <code>&lt;meta name="description" content="..."&gt;</code> tag. This summary often appears in search results and should be 51-160 characters long.',
            'meta_desc_short' => 'Your meta description is very short (under 50 characters). Write a more detailed description to improve click-through rates from search results.',
            'meta_desc_long' => 'Your meta description is longer than 160 characters. Search engines typically truncate descriptions longer than 160 characters to ensure it displays fully on all devices.',
            'image_alt_missing' => 'Add an <code>alt</code> attribute to your <code>&lt;img&gt;</code> tags describing the image content. This is essential for accessibility and helps search engines understand your images.',
            'image_dims_missing' => 'Specify <code>width</code> and <code>height</code> attributes for images to prevent Cumulative Layout Shift (CLS) and improve page performance scores.',
            'image_broken' => 'The image URL returns a 404 or error. Check if the file exists and the path is correct. You can use the "Find & Replace" button to fix broken image URLs.',
            'image_size_big' => 'Compress your images or use next-gen formats like WebP. Large images slow down your site. Aim for images under 250KB. Use tools like <a href="https://pixellize.com/webp-converter" target="_blank">Pixellize</a> to compress your images.',
            'broken_link' => 'A link on these pages points to a non-existent or unreachable URL. Update or remove the broken links. Use the "Review / Replace" button to fix them across your site.',
            'broken_js' => 'The JavaScript file could not be loaded. Check if the file exists, permissions are correct, or if external servers are reachable. This can break your site functionality.',
            'broken_css' => 'The Stylesheet file could not be loaded. Check the URL and ensure the file exists. Broken CSS affects your site appearance and user experience.',
            'broken_iframe' => 'The embedded iframe content is unreachable. Check the source URL or contact the content provider. Consider removing if permanently unavailable.',
            'broken_page' => 'This page itself returned an error (e.g., 404, 500). Check the URL, restore the content, or set up a proper redirect to a relevant page.',
            '404_error' => 'The page or link was not found (404 error). Either restore the missing content, fix the URL, or set up a 301 redirect to a relevant page. Use the "Find & Replace" button to fix the URLs.',
            'page_redirect' => 'Avoid internal redirects to save crawl budget and improve speed. Update links to point directly to the final destination instead of redirect chains.',
            'link_redirect' => 'These links redirect (301/302) to another URL. Update the link to point directly to the final destination to improve performance and user experience.',
            'link_no_target' => 'External links should open in a new tab using <code>target="_blank"</code> and <code>rel="noopener noreferrer"</code> to keep users on your site and improve security.',
            'page_noindex' => 'This page has a noindex meta tag, preventing search engines from indexing it. Remove the tag if you want this page to appear in search results.',
            'no_sitemap' => 'Your website is missing an XML sitemap (sitemap.xml or sitemap_index.xml). Sitemaps help search engines discover and index your content more efficiently. Consider generating one using an SEO plugin like Yoast or Rank Math.'
        );
        return isset($messages[$key]) ? $messages[$key] : 'Review the issues below and take appropriate action to fix them.';
    }

    public function render_settings_page()
    {
        $post_types = get_post_types(array('public' => true), 'objects');
        $selected_types = get_option('spf_crawled_post_types', array('post', 'page'));

        $post_statuses = get_post_stati(array('internal' => false), 'objects');
        $selected_statuses = get_option('spf_crawled_post_statuses', array('publish'));
        ?>
        <div class="wrap spf-wrap spf-google-style">
            <div id="spf-alert-container"></div>
            <h1>Settings</h1>

            <div class="spf-dashboard-grid">
                <!-- Left Column: Crawl Settings -->
                <div class="spf-dashboard-column-left">
                    <div class="spf-dashboard-card">
                        <h3>Crawl Configuration</h3>
                        <form id="spf-settings-form">
                            <div style="margin-bottom: 20px;">
                                <label style="font-weight: 500; display: block; margin-bottom: 8px;">Post Types to Crawl</label>
                                <?php foreach ($post_types as $pt): ?>
                                    <label style="display: block; margin-bottom: 5px;">
                                        <input type="checkbox" name="spf_post_types[]" value="<?php echo esc_attr($pt->name); ?>"
                                            <?php checked(in_array($pt->name, $selected_types)); ?>>
                                        <?php echo esc_html($pt->label); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <div style="margin-bottom: 20px;">
                                <label style="font-weight: 500; display: block; margin-bottom: 8px;">Post Statuses to
                                    Crawl</label>
                                <?php foreach ($post_statuses as $status): ?>
                                    <label style="display: block; margin-bottom: 5px;">
                                        <input type="checkbox" name="spf_post_statuses[]"
                                            value="<?php echo esc_attr($status->name); ?>" <?php checked(in_array($status->name, $selected_statuses)); ?>>
                                        <?php echo esc_html($status->label); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <button type="submit" class="button button-primary">Save Settings</button>
                        </form>
                    </div>
                </div>

                <!-- Right Column: Data Management -->
                <div class="spf-dashboard-column-right">
                    <!-- Report Management Card -->
                    <div class="spf-dashboard-card">
                        <h3>Report Management</h3>
                        <p>View and manage your saved crawl reports.</p>

                        <?php
                        global $wpdb;
                        $table_name = $wpdb->prefix . 'site_problem_finder';

                        // Get all distinct batch_ids with their stats
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                        $reports = $wpdb->get_results($wpdb->prepare("SELECT batch_id, MAX(crawled_at) as last_crawled, COUNT(*) as total_issues, COUNT(DISTINCT page_url) as pages_scanned FROM $table_name WHERE issue_type != 'scan_status' GROUP BY batch_id ORDER BY last_crawled DESC"));
                        ?>

                        <?php if (empty($reports)): ?>
                            <p style="color: #666; font-style: italic; margin-top: 15px;">No reports found. Run a scan to create
                                your first report.</p>
                        <?php else: ?>
                            <div style="margin-top: 15px; max-height: 400px; overflow-y: auto;">
                                <table class="wp-list-table widefat striped">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Issues</th>
                                            <th>Pages</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reports as $report): ?>
                                            <tr>
                                                <td><?php echo esc_html(gmdate('M j, Y g:i A', strtotime($report->last_crawled))); ?>
                                                </td>
                                                <td><?php echo esc_html(number_format($report->total_issues)); ?></td>
                                                <td><?php echo esc_html(number_format($report->pages_scanned)); ?></td>
                                                <td>
                                                    <a href="<?php echo esc_url(admin_url('admin-ajax.php?action=spf_export_csv&batch_id=' . $report->batch_id . '&nonce=' . wp_create_nonce('spf_nonce'))); ?>"
                                                        class="button button-small" style="margin-right: 5px;">
                                                        Export CSV
                                                    </a>
                                                    <button class="button button-small spf-delete-report-btn"
                                                        data-batch-id="<?php echo esc_attr($report->batch_id); ?>"
                                                        data-date="<?php echo esc_attr(gmdate('M j, Y', strtotime($report->last_crawled))); ?>"
                                                        style="color: #d93025; border-color: #d93025;">
                                                        Delete
                                                    </button>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Danger Zone Card -->
                    <div class="spf-dashboard-card">
                        <h3>Data Management</h3>
                        <div style="margin-top: 20px; padding-top: 20px; border-top: 1px solid #eee;">
                            <h4 style="margin-top: 0; color: #d93025;">Danger Zone</h4>

                            <?php if (!empty($reports)): ?>
                                <p><strong>Delete All Reports</strong></p>
                                <p style="font-size: 13px; color: #666;">Delete all <?php echo esc_html(count($reports)); ?> saved
                                    reports. This cannot be undone.</p>
                                <button id="spf-delete-all-reports-btn" class="button button-link-delete"
                                    style="color: #d93025; border: 1px solid #d93025;">Delete All Reports</button>
                            <?php else: ?>
                                <p style="color: #666; font-style: italic;">No reports to delete.</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }

    public function ajax_save_settings()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options'))
            wp_send_json_error('Unauthorized');

        $post_types = isset($_POST['spf_post_types']) ? array_map('sanitize_text_field', $_POST['spf_post_types']) : array();
        update_option('spf_crawled_post_types', $post_types);

        $post_statuses = isset($_POST['spf_post_statuses']) ? array_map('sanitize_text_field', $_POST['spf_post_statuses']) : array('publish');
        update_option('spf_crawled_post_statuses', $post_statuses);

        wp_send_json_success('Settings saved');
    }

    public function ajax_delete_all_data()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options'))
            wp_send_json_error('Unauthorized');

        global $spf_plugin; // Assuming main class instance is available or we instantiate DB
        // Better way: use the DB class directly if possible or pass it.
        // Since we are in SPF_Admin, we don't have direct access to SPF_DB instance unless passed.
        // Let's instantiate it temporarily.
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-spf-db.php';
        $db = new SPF_DB();
        $db->empty_table();

        wp_send_json_success('All data deleted');
    }

    public function ajax_delete_single_report()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';
        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field($_POST['batch_id']) : '';

        if (empty($batch_id)) {
            wp_send_json_error('Missing batch ID');
        }

        // Delete all records for this batch_id
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $deleted = $wpdb->delete($table_name, array('batch_id' => $batch_id));

        if ($deleted === false) {
            wp_send_json_error('Database error');
        }

        wp_send_json_success(array(
            'message' => 'Report deleted successfully',
            'deleted_count' => $deleted
        ));
    }

    public function ajax_delete_all_reports()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';

        // Delete all records
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $deleted = $wpdb->query($wpdb->prepare("DELETE FROM $table_name"));

        if ($deleted === false) {
            wp_send_json_error('Database error');
        }

        wp_send_json_success(array(
            'message' => 'All reports deleted successfully',
            'deleted_count' => $deleted
        ));
    }

    public function ajax_get_home_stats()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';

        // Get latest batch
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $latest_batch_row = $wpdb->get_row($wpdb->prepare("SELECT batch_id, crawled_at FROM $table_name ORDER BY crawled_at DESC LIMIT 1"));

        if (!$latest_batch_row) {
            wp_send_json_error('No data');
        }

        $latest_batch = $latest_batch_row->batch_id;
        $last_crawl_date = gmdate('F j, Y g:i a', strtotime($latest_batch_row->crawled_at));

        // Calculate stats for latest batch
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total_pages = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = 'scan_status'", $latest_batch));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total_pages_for_score = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s", $latest_batch));

        $error_types = ['broken_page', 'broken_link', 'image_broken', 'missing_meta_title', 'broken_js', 'broken_css', 'broken_iframe', '404_error', 'missing_meta_desc', 'missing_h1', 'multiple_h1'];
        $placeholders = implode(',', array_fill(0, count($error_types), '%s'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $pages_with_errors = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type IN ($placeholders)", array_merge([$latest_batch], $error_types)));

        $asset_grouped_types = ['404_error', 'broken_link', 'link_redirect', 'broken_js', 'broken_css', 'broken_iframe', 'image_broken', 'image_alt_missing', 'image_dims_missing'];
        $errors = 0;
        $warnings = 0;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $all_types = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT issue_type FROM $table_name WHERE batch_id = %s AND issue_type NOT IN ('scan_status', 'meta_title_content', 'meta_desc_content')", $latest_batch));
        foreach ($all_types as $type) {
            if (in_array($type, $asset_grouped_types)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT element_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $latest_batch, $type));
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $latest_batch, $type));
            }
            if (in_array($type, $error_types)) {
                $errors += $count;
            } else {
                $warnings += $count;
            }
        }

        $score = 100;
        if ($total_pages_for_score > 0) {
            $score = max(0, round(100 * (1 - ($pages_with_errors / $total_pages_for_score))));
        } else {
            $score = 0;
        }

        // Get Recent Batches
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $recent_batches = $wpdb->get_results($wpdb->prepare("SELECT batch_id, MAX(crawled_at) as date, COUNT(DISTINCT page_url) as count FROM $table_name WHERE issue_type = 'scan_status' GROUP BY batch_id ORDER BY date DESC LIMIT 5"));

        // Calculate score for each recent batch (simplified for performance, or just show basic stats)
        $formatted_batches = array();

        foreach ($recent_batches as $batch) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $b_total_pages_for_score = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s", $batch->batch_id));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $b_pages_errors = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type IN ($placeholders)", array_merge([$batch->batch_id], $error_types)));
            $b_score = ($b_total_pages_for_score > 0) ? max(0, round(100 * (1 - ($b_pages_errors / $b_total_pages_for_score)))) : 0;

            // Simple error/warning counts for the activity list
            $b_errors = 0;
            $b_warnings = 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $b_distinct_types = $wpdb->get_results($wpdb->prepare("SELECT issue_type, COUNT(*) as count FROM $table_name WHERE batch_id = %s AND issue_type NOT IN ('scan_status', 'meta_title_content', 'meta_desc_content') GROUP BY issue_type", $batch->batch_id));

            foreach ($b_distinct_types as $type_row) {
                $type = $type_row->issue_type;
                if (in_array($type, $asset_grouped_types)) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $u_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT element_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch->batch_id, $type));
                } else {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $u_count = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch->batch_id, $type));
                }

                if (in_array($type, $error_types)) {
                    $b_errors += $u_count;
                } else {
                    $b_warnings += $u_count;
                }
            }

            $formatted_batches[] = array(
                'date' => gmdate('M j, Y', strtotime($batch->date)),
                'count' => $batch->count,
                'score' => $b_score,
                'errors' => $b_errors,
                'warnings' => $b_warnings,
                'id' => $batch->batch_id
            );
        }

        wp_send_json_success(array(
            'errors' => $errors,
            'warnings' => $warnings,
            'score' => $score,
            'total_pages' => $total_pages,
            'last_crawl_date' => $last_crawl_date,
            'recent_batches' => $formatted_batches
        ));
    }

    public function ajax_save_meta_desc()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('edit_posts')) { // Allow editors
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';
        $meta_desc = isset($_POST['meta_desc']) ? sanitize_textarea_field($_POST['meta_desc']) : '';

        if (!$page_url) {
            wp_send_json_error('Missing Page URL');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id) {
            // Try matching by slug if url_to_postid fails (sometimes happens with permalinks)
            // Or if it's the home page
            if (rtrim($page_url, '/') == rtrim(home_url(), '/')) {
                $post_id = get_option('page_on_front');
            }
        }

        if (!$post_id) {
            wp_send_json_error('Could not determine Post ID from URL.');
        }

        // Save to common SEO plugins meta keys
        // Yoast SEO
        update_post_meta($post_id, '_yoast_wpseo_metadesc', $meta_desc);
        // RankMath
        update_post_meta($post_id, 'rank_math_description', $meta_desc);
        // All in One SEO
        update_post_meta($post_id, '_aioseop_description', $meta_desc);
        // The SEO Framework
        update_post_meta($post_id, '_genesis_description', $meta_desc);

        // Also save to a custom meta key just in case
        update_post_meta($post_id, '_spf_meta_description', $meta_desc);

        wp_send_json_success('Meta description updated.');
    }

    public function output_meta_description()
    {
        // Don't output if we're in admin or if a major SEO plugin is active and handling it
        if (is_admin()) {
            return;
        }

        // Check if major SEO plugins are active - they will handle meta descriptions
        if (
            defined('WPSEO_VERSION') || // Yoast SEO
            class_exists('RankMath') || // RankMath
            class_exists('AIOSEO\Plugin\AIOSEO') || // All in One SEO
            function_exists('the_seo_framework')
        ) { // The SEO Framework
            return;
        }

        // Get the current post/page ID
        $post_id = get_queried_object_id();
        if (!$post_id) {
            return;
        }

        // Try to get the custom meta description we saved
        $meta_desc = get_post_meta($post_id, '_spf_meta_description', true);

        // If we have a custom meta description, output it
        if (!empty($meta_desc)) {
            echo '<meta name="description" content="' . esc_attr($meta_desc) . '" />' . "\n";
        }
    }

    public function ajax_get_meta_desc()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';

        if (!$page_url) {
            wp_send_json_error('Missing Page URL');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id) {
            if (rtrim($page_url, '/') == rtrim(home_url(), '/')) {
                $post_id = get_option('page_on_front');
            }
        }

        if ($post_id) {
            // Try Yoast SEO first
            $yoast_desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
            if (!empty($yoast_desc)) {
                $meta_desc = $yoast_desc;
            }

            // Try RankMath
            if (empty($meta_desc)) {
                $rankmath_desc = get_post_meta($post_id, 'rank_math_description', true);
                if (!empty($rankmath_desc)) {
                    $meta_desc = $rankmath_desc;
                }
            }

            // Try All in One SEO
            if (empty($meta_desc)) {
                $aioseo_desc = get_post_meta($post_id, '_aioseop_description', true);
                if (!empty($aioseo_desc)) {
                    $meta_desc = $aioseo_desc;
                }
            }

            // Try The SEO Framework
            if (empty($meta_desc)) {
                $seo_framework_desc = get_post_meta($post_id, '_genesis_description', true);
                if (!empty($seo_framework_desc)) {
                    $meta_desc = $seo_framework_desc;
                }
            }

            // Try our custom field
            if (empty($meta_desc)) {
                $custom_desc = get_post_meta($post_id, '_spf_meta_description', true);
                if (!empty($custom_desc)) {
                    $meta_desc = $custom_desc;
                }
            }
        }

        // DATABASE FALLBACK: If still empty, try to get it from our last crawl
        if (empty($meta_desc)) {
            global $wpdb;
            $table_name = $wpdb->prefix . 'site_problem_finder';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $db_desc = $wpdb->get_var($wpdb->prepare("SELECT issue_detail FROM $table_name WHERE page_url = %s AND issue_type = 'meta_desc_content' ORDER BY id DESC LIMIT 1", $page_url));
            if ($db_desc) {
                $meta_desc = $db_desc;
            }
        }

        wp_send_json_success(array('meta_desc' => $meta_desc));
    }

    public function ajax_save_meta_title()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';
        $meta_title = isset($_POST['meta_title']) ? sanitize_text_field($_POST['meta_title']) : '';

        if (!$page_url) {
            wp_send_json_error('Missing Page URL');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id) {
            // Check if it's the homepage
            if (rtrim($page_url, '/') == rtrim(home_url(), '/')) {
                $post_id = get_option('page_on_front');
            }
        }

        if (!$post_id) {
            wp_send_json_error('Could not determine Post ID from URL.');
        }

        // Save to multiple SEO plugin meta keys for compatibility
        update_post_meta($post_id, '_yoast_wpseo_title', $meta_title);
        update_post_meta($post_id, 'rank_math_title', $meta_title);
        update_post_meta($post_id, '_aioseop_title', $meta_title);
        update_post_meta($post_id, '_genesis_title', $meta_title);
        // Also save to our custom field
        update_post_meta($post_id, '_spf_meta_title', $meta_title);

        wp_send_json_success('Meta title saved successfully!');
    }

    public function output_meta_title()
    {
        // Don't output if we're in admin area
        if (is_admin()) {
            return;
        }

        // Check if major SEO plugins are active
        if (
            defined('WPSEO_VERSION') || // Yoast SEO
            class_exists('RankMath') || // Rank Math
            defined('AIOSEO_VERSION') || // All in One SEO
            defined('THE_SEO_FRAMEWORK_VERSION') // The SEO Framework
        ) {
            return; // Let the SEO plugin handle it
        }

        $post_id = get_queried_object_id();
        if (!$post_id) {
            return;
        }

        // Try to get meta title from our custom field
        $meta_title = get_post_meta($post_id, '_spf_meta_title', true);

        if (!empty($meta_title)) {
            echo '<title>' . esc_html($meta_title) . '</title>' . "\n";
        }
    }

    public function ajax_get_meta_title()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';

        if (!$page_url) {
            wp_send_json_error('Missing Page URL');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id) {
            if (rtrim($page_url, '/') == rtrim(home_url(), '/')) {
                $post_id = get_option('page_on_front');
            }
        }

        if ($post_id) {
            // Try Yoast SEO first
            $yoast_title = get_post_meta($post_id, '_yoast_wpseo_title', true);
            if (!empty($yoast_title)) {
                $meta_title = $yoast_title;
            }

            // Try RankMath
            if (empty($meta_title)) {
                $rankmath_title = get_post_meta($post_id, 'rank_math_title', true);
                if (!empty($rankmath_title)) {
                    $meta_title = $rankmath_title;
                }
            }

            // Try All in One SEO
            if (empty($meta_title)) {
                $aioseo_title = get_post_meta($post_id, '_aioseop_title', true);
                if (!empty($aioseo_title)) {
                    $meta_title = $aioseo_title;
                }
            }

            // Try The SEO Framework
            if (empty($meta_title)) {
                $seo_framework_title = get_post_meta($post_id, '_genesis_title', true);
                if (!empty($seo_framework_title)) {
                    $meta_title = $seo_framework_title;
                }
            }

            // Try our custom field
            if (empty($meta_title)) {
                $custom_title = get_post_meta($post_id, '_spf_meta_title', true);
                if (!empty($custom_title)) {
                    $meta_title = $custom_title;
                }
            }
        }

        // DATABASE FALLBACK: If still empty, try to get it from our last crawl
        if (empty($meta_title)) {
            global $wpdb;
            $table_name = $wpdb->prefix . 'site_problem_finder';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $db_title = $wpdb->get_var($wpdb->prepare("SELECT issue_detail FROM $table_name WHERE page_url = %s AND issue_type = 'meta_title_content' ORDER BY id DESC LIMIT 1", $page_url));
            if ($db_title) {
                $meta_title = $db_title;
            }
        }

        wp_send_json_success(array('meta_title' => $meta_title));
    }

    public function ajax_remove_noindex()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';

        if (!$page_url) {
            wp_send_json_error('Missing Page URL');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id) {
            // Check if it's the homepage
            if (rtrim($page_url, '/') == rtrim(home_url(), '/')) {
                $post_id = get_option('page_on_front');
            }
        }

        if (!$post_id) {
            wp_send_json_error('Could not determine Post ID from URL.');
        }

        // Remove noindex from Yoast SEO
        $yoast_noindex = get_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', true);
        if ($yoast_noindex === '1' || $yoast_noindex === 'noindex') {
            update_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', '2'); // 2 = index
        }

        // Remove noindex from RankMath
        $rankmath_robots = get_post_meta($post_id, 'rank_math_robots', true);
        if (is_array($rankmath_robots) && in_array('noindex', $rankmath_robots)) {
            $rankmath_robots = array_diff($rankmath_robots, array('noindex'));
            update_post_meta($post_id, 'rank_math_robots', $rankmath_robots);
        }

        // Remove noindex from All in One SEO
        $aioseo_noindex = get_post_meta($post_id, '_aioseo_noindex', true);
        if ($aioseo_noindex === '1' || $aioseo_noindex === 'yes') {
            delete_post_meta($post_id, '_aioseo_noindex');
        }

        // Remove noindex from The SEO Framework
        $genesis_noindex = get_post_meta($post_id, '_genesis_noindex', true);
        if ($genesis_noindex === '1') {
            delete_post_meta($post_id, '_genesis_noindex');
        }

        wp_send_json_success('Noindex removed successfully. The page is now indexable.');
    }

    public function ajax_fix_image_dims()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $image_url = isset($_POST['image_url']) ? esc_url_raw($_POST['image_url']) : '';
        if (!$image_url) {
            wp_send_json_error('Missing Image URL');
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';

        // Get a sample page from the database to resolve the raw image_url
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $sample_page = $wpdb->get_var($wpdb->prepare("SELECT page_url FROM $table_name WHERE element_url = %s AND issue_type = 'image_dims_missing' LIMIT 1", $image_url));

        // Use the sample page to get an absolute URL for fetching dimensions
        $fetch_url = $this->resolve_url($image_url, $sample_page);

        // Get actual dimensions
        $dimensions = @getimagesize($fetch_url);
        if (!$dimensions) {
            // Try fetching via wp_remote_get
            $response = wp_remote_get($fetch_url, array('timeout' => 10, 'sslverify' => false));
            if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) == 200) {
                $body = wp_remote_retrieve_body($response);
                $temp_file = wp_tempnam($fetch_url);
                if ($temp_file) {
                    file_put_contents($temp_file, $body);
                    $dimensions = @getimagesize($temp_file);
                    wp_delete_file($temp_file);
                }
            }
        }

        if (!$dimensions) {
            wp_send_json_error('Could not determine image dimensions for: ' . $image_url);
        }

        $real_width = $dimensions[0];
        $real_height = $dimensions[1];

        global $wpdb;
        $table_name = $wpdb->prefix . 'site_problem_finder';

        // Find all pages where this image has missing dimensions in the reports
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $pages = $wpdb->get_results($wpdb->prepare("SELECT DISTINCT page_url FROM $table_name WHERE element_url = %s AND issue_type = 'image_dims_missing'", $image_url));

        if (!$pages) {
            wp_send_json_error('No entries found in report for this image. It might have been already fixed or deleted.');
        }

        $total_updated_pages = 0;
        $total_fixed_images = 0;

        foreach ($pages as $p) {
            $post_id = url_to_postid($p->page_url);
            if (!$post_id && rtrim($p->page_url, '/') == rtrim(home_url(), '/')) {
                $post_id = get_option('page_on_front');
            }

            if ($post_id) {
                $post = get_post($post_id);
                if ($post && !empty($post->post_content)) {
                    $content = $post->post_content;
                    $modified = false;

                    // Find all <img> tags and check if they resolve to the target image_url
                    $pattern = '/<img([^>]+)>/i';

                    $new_content = preg_replace_callback($pattern, function ($matches) use ($image_url, $fetch_url, $p, $real_width, $real_height, &$modified, &$total_fixed_images) {
                        $attributes = $matches[1];

                        // Extract src
                        if (!preg_match('/src=["\']([^"\']*)["\']/i', $attributes, $src_match)) {
                            return $matches[0];
                        }

                        $raw_src = $src_match[1];
                        $resolved_src = $this->resolve_url($raw_src, $p->page_url);

                        // Compare raw strings OR resolved URLs
                        if ($raw_src !== $image_url && $resolved_src !== $fetch_url) {
                            return $matches[0];
                        }

                        // Fix Width
                        if (preg_match('/width=["\']([^"\']*)["\']/i', $attributes, $w_match)) {
                            // Attribute exists, check if empty
                            if (trim($w_match[1]) === '') {
                                $attributes = preg_replace('/width=["\']([^"\']*)["\']/i', 'width="' . $real_width . '"', $attributes);
                                $modified = true;
                            }
                        } else {
                            // Missing width altogether
                            $attributes .= ' width="' . $real_width . '"';
                            $modified = true;
                        }

                        // Fix Height
                        if (preg_match('/height=["\']([^"\']*)["\']/i', $attributes, $h_match)) {
                            // Attribute exists, check if empty
                            if (trim($h_match[1]) === '') {
                                $attributes = preg_replace('/height=["\']([^"\']*)["\']/i', 'height="' . $real_height . '"', $attributes);
                                $modified = true;
                            }
                        } else {
                            // Missing height altogether
                            $attributes .= ' height="' . $real_height . '"';
                            $modified = true;
                        }

                        if ($modified) {
                            $total_fixed_images++;
                        }

                        return '<img' . $attributes . '>';
                    }, $content);

                    if ($new_content !== $content) {
                        wp_update_post(array(
                            'ID' => $post_id,
                            'post_content' => $new_content
                        ));
                        $total_updated_pages++;
                    }
                }
            }
        }

        // Clean up issues from database for this image
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->delete($table_name, array('element_url' => $image_url, 'issue_type' => 'image_dims_missing'));

        if ($total_updated_pages > 0) {
            wp_send_json_success("Successfully fixed dimensions ($real_width x $real_height) on $total_updated_pages page(s). Total image tags updated: $total_fixed_images.");


        } else {
            wp_send_json_error("Found the pages, but could not locate the <img> tag in the post content to modify. It might be hardcoded in a template or added via a plugin/widget.");
        }
    }

    private function resolve_url($rel, $base)
    {
        if (empty($rel))
            return '';
        if (wp_parse_url($rel, PHP_URL_SCHEME) != '')
            return $rel;
        if (strpos($rel, '//') === 0)
            return (wp_parse_url($base, PHP_URL_SCHEME) ?: 'http') . ':' . $rel;

        $base_parsed = wp_parse_url($base);
        $scheme = isset($base_parsed['scheme']) ? $base_parsed['scheme'] : 'http';
        $host = isset($base_parsed['host']) ? $base_parsed['host'] : '';
        $path = isset($base_parsed['path']) ? $base_parsed['path'] : '/';

        if ($rel[0] == '/') {
            return $scheme . '://' . $host . $rel;
        }

        // Handle page-relative
        // Treat as directory if ends in slash or no extension (WP style)
        if (substr($path, -1) !== '/') {
            $last_segment = basename($path);
            if (strpos($last_segment, '.') !== false) {
                $path = preg_replace('#/[^/]*$#', '', $path);
            }
        }

        $path = rtrim($path, '/') . '/';
        $abs = $scheme . '://' . $host . $path . $rel;

        $url_parts = wp_parse_url($abs);
        if (!$url_parts || !isset($url_parts['path']))
            return $abs;

        $p = explode('/', $url_parts['path']);
        $new_p = array();
        foreach ($p as $segment) {
            if ($segment == '.' || $segment === '')
                continue;
            if ($segment == '..') {
                array_pop($new_p);
            } else {
                $new_p[] = $segment;
            }
        }
        $resolved_path = '/' . implode('/', $new_p);

        // Reconstruct
        $res = $scheme . '://' . $host . $resolved_path;
        if (isset($url_parts['query']))
            $res .= '?' . $url_parts['query'];
        return $res;
    }
    public function ajax_fix_link_target()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';
        $link_url = isset($_POST['link_url']) ? esc_url_raw($_POST['link_url']) : '';

        if (!$page_url || !$link_url) {
            wp_send_json_error('Missing parameters');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id && rtrim($page_url, '/') == rtrim(home_url(), '/')) {
            $post_id = get_option('page_on_front');
        }

        if (!$post_id) {
            wp_send_json_error('Could not determine Post ID from URL.');
        }

        $post = get_post($post_id);
        if (!$post || empty($post->post_content)) {
            wp_send_json_error('Post content is empty or could not be retrieved.');
        }

        $content = $post->post_content;

        // Pattern to find the specific link. We use preg_quote for the link_url.
        $pattern = '/<a\s+[^>]*href=["\']' . preg_quote($link_url, '/') . '["\'][^>]*>/i';

        $new_content = preg_replace_callback($pattern, function ($matches) {
            $tag = $matches[0];

            // Add or Update target="_blank"
            if (stripos($tag, 'target=') === false) {
                $tag = str_replace('<a ', '<a target="_blank" ', $tag);
            } else {
                $tag = preg_replace('/target=["\'][^"\']*["\']/i', 'target="_blank"', $tag);
            }

            // Ensure rel="noopener noreferrer" for security on external links
            if (stripos($tag, 'rel=') === false) {
                $tag = str_replace('<a ', '<a rel="noopener noreferrer" ', $tag);
            } else {
                if (stripos($tag, 'noopener') === false || stripos($tag, 'noreferrer') === false) {
                    $tag = preg_replace('/rel=["\']([^"\']*)["\']/i', 'rel="$1 noopener noreferrer"', $tag);
                }
            }

            return $tag;
        }, $content);

        if ($new_content !== $content) {
            wp_update_post(array(
                'ID' => $post_id,
                'post_content' => $new_content
            ));

            // Delete specific issue from report database
            global $wpdb;
            $table_name = $wpdb->prefix . 'site_problem_finder';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete($table_name, array(
                'page_url' => $page_url,
                'element_url' => $link_url,
                'issue_type' => 'link_no_target'
            ));

            wp_send_json_success('Successfully added target="_blank" to the link.');
        } else {
            wp_send_json_error('Link not found in page content or already has target="_blank".');
        }
    }

    public function ajax_log_manual_issue()
    {
        check_ajax_referer('spf_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Permission denied'));
        }

        $issue_type = isset($_POST['issue_type']) ? sanitize_text_field($_POST['issue_type']) : '';
        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';
        $issue_detail = isset($_POST['issue_detail']) ? sanitize_textarea_field($_POST['issue_detail']) : '';
        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field($_POST['batch_id']) : 'default';

        if (!$issue_type || !$page_url) {
            wp_send_json_error(array('message' => 'Missing required fields'));
        }

        require_once plugin_dir_path(__FILE__) . 'class-spf-db.php';
        $db = new SPF_DB();
        $db->log_issue($batch_id, $page_url, $issue_type, $issue_detail);

        wp_send_json_success();
    }

    public function ajax_set_featured_image()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Unauthorized');
        }

        $page_url = isset($_POST['page_url']) ? esc_url_raw($_POST['page_url']) : '';
        $image_id = isset($_POST['image_id']) ? intval($_POST['image_id']) : 0;

        if (!$page_url || !$image_id) {
            wp_send_json_error('Missing parameters');
        }

        $post_id = url_to_postid($page_url);
        if (!$post_id && rtrim($page_url, '/') == rtrim(home_url(), '/')) {
            $post_id = get_option('page_on_front');
        }

        if ($post_id) {
            set_post_thumbnail($post_id, $image_id);

            // Clean up issue from database
            global $wpdb;
            $table_name = $wpdb->prefix . 'site_problem_finder';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->delete($table_name, array('page_url' => $page_url, 'issue_type' => 'missing_featured_image'));

            wp_send_json_success('Featured image set successfully for the post/page.');
        } else {
            // Check if it's a category
            $cat_obj = false;
            $path = wp_parse_url($page_url, PHP_URL_PATH);
            if ($path) {
                $cat_obj = get_category_by_path($path);
            }

            if ($cat_obj) {
                // Determine which meta key to use. Common are 'thumbnail_id' (WC/ACF)
                update_term_meta($cat_obj->term_id, 'thumbnail_id', $image_id);
                update_term_meta($cat_obj->term_id, 'thumbnail', $image_id); // Fallback

                // Clean up issue
                global $wpdb;
                $table_name = $wpdb->prefix . 'site_problem_finder';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $wpdb->delete($table_name, array('page_url' => $page_url, 'issue_type' => 'missing_featured_image'));

                wp_send_json_success('Featured image set successfully for the category.');
            } else {
                wp_send_json_error('Could not identify post or category for this URL.');
            }
        }
    }
}
