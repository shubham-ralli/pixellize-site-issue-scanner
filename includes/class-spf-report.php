<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
// phpcs:disable WordPress.Security.NonceVerification.Recommended
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
// phpcs:disable WordPress.Security.ValidatedSanitizedInput.MissingUnslash
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.FunctionNameNotSnakeCase
// phpcs:disable Generic.PHP.NoSilencedErrors.Discouraged
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter


class SPF_Report
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        add_action('wp_ajax_spf_get_report_data', array($this, 'ajax_get_report_data'));
        add_action('wp_ajax_spf_get_crawl_batches', array($this, 'ajax_get_crawl_batches'));
        add_action('wp_ajax_spf_delete_batch', array($this, 'ajax_delete_batch'));
        add_action('wp_ajax_spf_get_report_html', array($this, 'ajax_get_report_html'));
    }

    public function ajax_get_report_html()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        global $wpdb;
        $table_name = $this->db->get_table_name();

        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field($_POST['batch_id']) : '';
        $issue_type = isset($_POST['issue_type']) ? sanitize_text_field($_POST['issue_type']) : '';
        $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
        $search = isset($_POST['search']) ? strtolower(sanitize_text_field($_POST['search'])) : '';
        $view_mode = isset($_POST['view_mode']) ? sanitize_text_field($_POST['view_mode']) : 'default';

        if (!$batch_id || !$issue_type) {
            wp_send_json_error('Missing parameters');
        }

        // Force page-level SEO issues to use 'page' view mode (they don't have element_url/anchor_text)
        $page_level_issues = array('meta_title_long', 'meta_title_short', 'meta_desc_long', 'meta_desc_short', 'page_noindex', 'missing_meta_title', 'missing_meta_desc', 'missing_h1');
        if (in_array($issue_type, $page_level_issues)) {
            $view_mode = 'page';
        }

        // Fetch all rows for this issue type (we need all to group/filter correctly)
        // Note: For very large datasets, we should optimize this to use SQL grouping/filtering.
        // But for now, to match JS logic exactly, we'll fetch and process.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch_id, $issue_type));

        $processed_rows = array();

        if ($view_mode === 'grouped') {
            $groups = array();
            foreach ($rows as $row) {
                $key = $row->element_url ? $row->element_url : $row->page_url;
                if (!isset($groups[$key])) {
                    $groups[$key] = array(
                        'element_url' => $key,
                        'issue_type' => $row->issue_type,
                        'issue_detail' => $row->issue_detail,
                        'count' => 0,
                        'sources' => array()
                    );
                }
                $groups[$key]['count']++;
                $groups[$key]['sources'][] = array(
                    'page_url' => $row->page_url,
                    'anchor_text' => $row->anchor_text
                );
            }
            $processed_rows = array_values($groups);
        } else {
            $processed_rows = $rows;
        }

        // Filter by Search
        if ($search) {
            $processed_rows = array_filter($processed_rows, function ($row) use ($search, $view_mode) {
                if ($view_mode === 'grouped') {
                    if (strpos(strtolower($row['element_url']), $search) !== false)
                        return true;
                    foreach ($row['sources'] as $source) {
                        if (strpos(strtolower($source['page_url']), $search) !== false)
                            return true;
                        if (isset($source['anchor_text']) && strpos(strtolower($source['anchor_text']), $search) !== false)
                            return true;
                    }
                    return false;
                } else {
                    if (strpos(strtolower($row->page_url), $search) !== false)
                        return true;
                    if (isset($row->issue_detail) && strpos(strtolower($row->issue_detail), $search) !== false)
                        return true;
                    if (isset($row->element_url) && strpos(strtolower($row->element_url), $search) !== false)
                        return true;
                    if (isset($row->anchor_text) && strpos(strtolower($row->anchor_text), $search) !== false)
                        return true;
                    return false;
                }
            });
        }

        // Pagination
        $total_items = count($processed_rows);
        $per_page = 10;
        $total_pages = ceil($total_items / $per_page);
        $page = max(1, min($page, $total_pages));
        $offset = ($page - 1) * $per_page;
        $paged_rows = array_slice($processed_rows, $offset, $per_page);

        // Render HTML
        ob_start();
        if (empty($paged_rows)) {
            $colspan = ($view_mode === 'grouped' || $view_mode === 'image') ? 4 : (($view_mode === 'page') ? (in_array($issue_type, ['missing_meta_desc', 'meta_desc_short', 'meta_desc_long', 'missing_meta_title', 'meta_title_short', 'meta_title_long']) ? 3 : 2) : 4);
            $colspan = 4; // Default for 'default' and 'image' view modes
            if ($view_mode === 'grouped') {
                // Determine colspan based on whether it's an image issue or not
                $is_image_grouped = (isset($issue_type) && strpos($issue_type, 'image_') === 0);
                $colspan = $is_image_grouped ? 4 : 5;
                if ($issue_type === 'link_no_target') {
                    $colspan = 4;
                }
            } elseif ($view_mode === 'page') {
                $colspan = (in_array($issue_type, ['missing_meta_desc', 'meta_desc_short', 'meta_desc_long', 'missing_meta_title', 'meta_title_short', 'meta_title_long']) ? 3 : 2);
            }
            echo '<tr><td colspan="' . esc_attr($colspan) . '">No issues found matching your search.</td></tr>';
        } else {
            foreach ($paged_rows as $index => $row) {
                echo '<tr>';
                if ($view_mode === 'grouped') {
                    $unique_id = 'spf-source-' . $page . '-' . $index;
                    $i_type = $row['issue_type'];
                    $is_image_grouped = (strpos($i_type, 'image_') === 0);

                    if ($i_type === 'image_size_big') {
                        // 4 Column Layout for Large Images: #, Image URL, Page URLs, Issue Details
                        echo '<td>' . esc_html($offset + $index + 1) . '</td>';
                        echo '<td style="word-break: break-all;"><a href="' . esc_url($row['element_url']) . '" target="_blank">' . esc_html($row['element_url']) . '</a></td>';

                        echo '<td><ul style="margin:0;padding-left:15px;">';
                        $sources = $row['sources'];
                        foreach ($sources as $s_index => $source) {
                            $style = $s_index >= 2 ? 'display:none;' : '';
                            $class = $s_index >= 2 ? $unique_id : '';
                            echo '<li class="' . esc_attr($class) . '" style="' . esc_attr($style) . '">';
                            echo '<a href="' . esc_url($source['page_url']) . '" target="_blank">' . esc_html($source['page_url']) . '</a>';
                            echo '</li>';
                        }
                        if (count($sources) > 2) {
                            echo '<li><a href="#" class="spf-show-more-sources" data-target="' . esc_attr($unique_id) . '">Show all (' . esc_html(count($sources)) . ')</a></li>';
                        }
                        echo '</ul></td>';

                        echo '<td>' . esc_html($row['issue_detail']) . '</td>';
                    } else {
                        if ($is_image_grouped) {
                            // 4 Column Layout for Other Images: URL, Detail, Sources, Action
                            echo '<td style="word-break: break-all;"><a href="' . esc_url($row['element_url']) . '" target="_blank">' . esc_html($row['element_url']) . '</a></td>';
                            echo '<td>' . esc_html($row['issue_detail']) . '</td>';
                        } else {
                            // 5 Column Layout for Links/Assets (Now 6 for link_redirect)
                            echo '<td style="word-break: break-all;"><a href="' . esc_url($row['element_url']) . '" target="_blank">' . esc_html($row['element_url']) . '</a></td>';
                            echo '<td>' . esc_html($row['issue_detail']) . '</td>';

                            // New column for link_redirect target
                            if ($i_type === 'link_redirect') {
                                $detail = $row['issue_detail'];
                                $final_url = '';

                                if (strpos($detail, ' -> ') !== false) {
                                    $parts = explode(' -> ', $detail);
                                    $last_part = array_pop($parts);
                                    $final_url = preg_replace('/\(Final Status: \d+\)/i', '', $last_part);
                                    $final_url = trim($final_url);
                                } elseif (preg_match('/to (https?:\/\/[^\s]+)/i', $detail, $matches)) {
                                    $final_url = $matches[1];
                                }

                                echo '<td style="word-break: break-all;">' . ($final_url ? '<a href="' . esc_url($final_url) . '" target="_blank" style="color:#16a34a; font-weight:500;">' . esc_html($final_url) . '</a>' : '-') . '</td>';
                            }

                            echo '<td>' . esc_html($row['count']) . '</td>';
                        }

                        echo '<td><ul style="margin:0;padding-left:15px;">';
                        $sources = $row['sources'];
                        foreach ($sources as $s_index => $source) {
                            $style = $s_index >= 2 ? 'display:none;' : '';
                            $class = $s_index >= 2 ? $unique_id : '';
                            echo '<li class="' . esc_attr($class) . '" style="' . esc_attr($style) . '">';
                            echo '<a href="' . esc_url($source['page_url']) . '" target="_blank">' . esc_html($source['page_url']) . '</a>';
                            if (!empty($source['anchor_text'])) {
                                echo ' (Text: ' . esc_html($source['anchor_text']) . ')';
                            }
                            echo '</li>';
                        }
                        if (count($sources) > 2) {
                            echo '<li><a href="#" class="spf-show-more-sources" data-target="' . esc_attr($unique_id) . '">Show all (' . esc_html(count($sources)) . ')</a></li>';
                        }
                        echo '</ul></td>';

                        // Action Column
                        echo '<td>';
                        $is_page_id_url = (strpos($row['element_url'], '?page_id=') !== false || strpos($row['element_url'], '&page_id=') !== false);
                        if ($is_page_id_url) {
                            echo '<span style="color:#999;">Deleted Page</span>';
                        } else {
                            $el_url = $row['element_url'];
                            $button_id = 'replace-btn-' . md5($el_url);

                            if ($i_type === 'image_dims_missing') {
                                $is_svg = (strpos(strtolower($el_url), '.svg') !== false);
                                if ($is_svg) {
                                    echo '<span style="color:#999; font-style:italic;">SVG (Skip)</span>';
                                } elseif (strpos($el_url, 'http') !== 0 && strpos($el_url, '/') !== 0) {
                                    echo '<span style="color:#999; font-style:italic;">Relative Path</span>';
                                } else {
                                    echo '<button class="button button-small spf-fix-dims-btn" data-image-url="' . esc_attr($el_url) . '" id="' . esc_attr($button_id) . '"><span class="dashicons dashicons-image-filter" style="font-size:13px; margin-top:3px;"></span> Fix Dimensions</button>';
                                }
                            } else {
                                // Check for unanchored relative path for broken images
                                $is_unanchored_rel = ($i_type === 'image_broken' && strpos($el_url, 'http') !== 0 && strpos($el_url, '/') !== 0);
                                if ($is_unanchored_rel) {
                                    echo '<span style="color:#999; font-style:italic;">Relative Path</span>';
                                } else {
                                    echo '<button class="button button-small spf-review-replace-btn" data-url="' . esc_attr($el_url) . '">Review / Replace</button>';
                                }
                            }
                        }
                        echo '</td>';
                    }
                } elseif ($view_mode === 'page') {
                    echo '<td style="word-break: break-all;"><a href="' . esc_url($row->page_url) . '" target="_blank">' . esc_html($row->page_url) . '</a></td>';
                    echo '<td>' . esc_html($row->issue_detail) . '</td>';

                    if ($issue_type == 'missing_meta_desc') {
                        echo '<td>';
                        echo '<button class="button button-small spf-add-desc-btn" data-page-url="' . esc_attr($row->page_url) . '"><span class="dashicons dashicons-plus" style="margin-top:3px;"></span> Add Description</button>';
                        echo '</td>';
                    } elseif (in_array($issue_type, ['meta_desc_short', 'meta_desc_long'])) {
                        echo '<td>';
                        echo '<button class="button button-small spf-add-desc-btn" data-page-url="' . esc_attr($row->page_url) . '"><span class="dashicons dashicons-edit" style="margin-top:3px;"></span> Edit Description</button>';
                        echo '</td>';
                    } elseif ($issue_type == 'missing_meta_title') {
                        echo '<td>';
                        echo '<button class="button button-small spf-add-title-btn" data-page-url="' . esc_attr($row->page_url) . '"><span class="dashicons dashicons-plus" style="margin-top:3px;"></span> Add Title</button>';
                        echo '</td>';
                    } elseif (in_array($issue_type, ['meta_title_short', 'meta_title_long'])) {
                        echo '<td>';
                        echo '<button class="button button-small spf-add-title-btn" data-page-url="' . esc_attr($row->page_url) . '"><span class="dashicons dashicons-edit" style="margin-top:3px;"></span> Edit Title</button>';
                        echo '</td>';
                    }

                } elseif ($view_mode === 'image') {
                    echo '<td style="word-break: break-all;"><a href="' . esc_url($row->page_url) . '" target="_blank">' . esc_html($row->page_url) . '</a></td>';
                    echo '<td>' . esc_html($row->issue_detail) . '</td>';
                    echo '<td style="word-break: break-all;">' . ($row->element_url ? '<a href="' . esc_url($row->element_url) . '" target="_blank">' . esc_html($row->element_url) . '</a>' : '-') . '</td>';

                    // Action Column - Only show for broken images, not size/dims missing
                    echo '<td>';
                    // Don't show replace button for image_dims_missing (it's about adding width/height attributes, not URL replacement)
                    // Also skip "path/to/..." type relative paths for broken images as they are risky for global replace
                    $is_unanchored_rel = ($issue_type === 'image_broken' && strpos($row->element_url, 'http') !== 0 && strpos($row->element_url, '/') !== 0);

                    if ($row->element_url && $issue_type !== 'image_dims_missing' && !$is_unanchored_rel) {
                        echo '<button class="button button-small spf-review-replace-btn" data-url="' . esc_attr($row->element_url) . '">Review / Replace</button>';
                    } else {
                        echo '-';
                    }
                    echo '</td>';

                } else if ($issue_type === 'link_no_target') {
                    // Specific layout for link_no_target: Link URL, Link Text, Page URL, Action
                    echo '<td style="word-break: break-all;"><a href="' . esc_url($row->element_url) . '" target="_blank">' . esc_html($row->element_url) . '</a></td>';
                    echo '<td>' . ($row->anchor_text ? esc_html($row->anchor_text) : '-') . '</td>';
                    echo '<td style="word-break: break-all;"><a href="' . esc_url($row->page_url) . '" target="_blank">' . esc_html($row->page_url) . '</a></td>';
                    echo '<td>';
                    $button_id = 'fix-target-btn-' . md5($row->page_url . $row->element_url);
                    echo '<button class="button button-small spf-fix-link-target-btn" data-page-url="' . esc_attr($row->page_url) . '" data-link-url="' . esc_attr($row->element_url) . '" id="' . esc_attr($button_id) . '">Add target="_blank"</button>';
                    echo '</td>';
                } else {
                    // Element view
                    echo '<td style="word-break: break-all;"><a href="' . esc_url($row->page_url) . '" target="_blank">' . esc_html($row->page_url) . '</a></td>';
                    echo '<td>' . esc_html($row->issue_detail) . '</td>';
                    echo '<td style="word-break: break-all;">' . ($row->element_url ? '<a href="' . esc_url($row->element_url) . '" target="_blank">' . esc_html($row->element_url) . '</a>' : '-') . '</td>';
                    echo '<td>' . ($row->anchor_text ? esc_html($row->anchor_text) : '-') . '</td>';
                }
                echo '</tr>';
            }
        }
        $html = ob_get_clean();

        wp_send_json_success(array(
            'html' => $html,
            'pagination' => array(
                'current_page' => $page,
                'total_pages' => $total_pages,
                'total_items' => $total_items
            )
        ));
    }

    public function ajax_get_crawl_batches()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        global $wpdb;
        $table_name = $this->db->get_table_name();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $results = $wpdb->get_results($wpdb->prepare("SELECT batch_id, MAX(crawled_at) as date, COUNT(*) as count FROM $table_name WHERE issue_type = %s GROUP BY batch_id ORDER BY date DESC", 'scan_status'));

        wp_send_json_success($results);
    }

    public function ajax_delete_batch()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        if (!current_user_can('manage_options'))
            wp_send_json_error('Unauthorized');

        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field($_POST['batch_id']) : '';
        if (!$batch_id)
            wp_send_json_error('Invalid Batch ID');

        $this->db->delete_batch($batch_id);

        wp_send_json_success('Batch deleted');
    }

    public function ajax_get_report_data()
    {
        check_ajax_referer('spf_nonce', 'nonce');
        global $wpdb;
        $table_name = $this->db->get_table_name();

        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field($_POST['batch_id']) : '';

        if (!$batch_id) {
            wp_send_json_success(array('summary' => array(), 'details' => array()));
        }

        // Get details
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $details = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE batch_id = %s AND issue_type != 'scan_status' ORDER BY id ASC LIMIT 1000", $batch_id));

        // Calculate Stats
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total_pages = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = 'scan_status'", $batch_id));

        $asset_grouped_types = ['404_error', 'broken_link', 'link_redirect', 'broken_js', 'broken_css', 'broken_iframe', 'image_broken', 'image_alt_missing', 'image_dims_missing'];
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $all_issue_types = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT issue_type FROM $table_name WHERE batch_id = %s AND issue_type != 'scan_status'", $batch_id));

        $total_issues = 0;
        $summary = array();
        foreach ($all_issue_types as $issue_type) {
            if (in_array($issue_type, ['meta_title_content', 'meta_desc_content']))
                continue;

            if (in_array($issue_type, $asset_grouped_types)) {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT element_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch_id, $issue_type));
            } else {
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $count = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type = %s", $batch_id, $issue_type));
            }

            $summary[$issue_type] = $count;
            $total_issues += $count;
        }

        $placeholders = implode(',', array_fill(0, count($error_types), '%s'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $pages_with_errors = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s AND issue_type IN ($placeholders)", array_merge([$batch_id], $error_types)));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total_pages_for_score = $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT page_url) FROM $table_name WHERE batch_id = %s", $batch_id));

        $score = 100;
        if ($total_pages_for_score > 0) {
            $score = max(0, round(100 * (1 - ($pages_with_errors / $total_pages_for_score))));
        } else {
            $score = 0;
        }

        wp_send_json_success(array(
            'details' => $details,
            'stats' => array(
                'total_pages' => $total_pages,
                'total_issues' => $total_issues,
                'score' => $score,
                'summary' => $summary
            )
        ));
    }
}
