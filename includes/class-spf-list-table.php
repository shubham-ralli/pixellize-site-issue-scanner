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
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.FunctionNameNotSnakeCase
// phpcs:disable Generic.PHP.NoSilencedErrors.Discouraged
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter


if (!class_exists('WP_List_Table')) {
    require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

class SPF_List_Table extends WP_List_Table
{
    private $issue_type;
    private $table_name;

    public function __construct($issue_type = '')
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'site_problem_finder';
        $this->issue_type = $issue_type;

        parent::__construct(array(
            'singular' => 'issue',
            'plural' => 'issues',
            'ajax' => false
        ));
    }

    public function get_columns()
    {
        $columns = array(
            'index' => '#',
        );

        $issue_type = isset($_REQUEST['issue_type']) ? sanitize_text_field($_REQUEST['issue_type']) : '';
        $view = isset($_REQUEST['view']) ? sanitize_text_field($_REQUEST['view']) : '';

        // Define column configurations for each issue type category
        if ($issue_type) {
            return $this->get_columns_for_issue_type($issue_type, $columns);
        } elseif ($view) {
            return $this->get_columns_for_view($view, $columns);
        }

        // Default: All issues view
        $columns['issue_type'] = 'Issue Type';
        $columns['page_url'] = 'Found On Page';
        $columns['issue_detail'] = 'Details';
        $columns['crawled_at'] = 'Date';

        return $columns;
    }

    private function get_columns_for_issue_type($issue_type, $columns)
    {

        // Broken links and 404 errors - show broken element first, then where found
        if (in_array($issue_type, ['404_error', 'broken_link', 'link_redirect'])) {
            $columns['broken_asset'] = ($issue_type === 'link_redirect') ? 'Source Link' : 'Broken URL';

            if ($issue_type === 'link_redirect') {
                $columns['redirect_to'] = 'Redirect Destination';
            }

            $columns['page_url'] = 'Found On Page';
            $columns['anchor_text'] = 'Link Text';

            // Add action column for 404 errors (to show find & replace button)
            if ($issue_type === '404_error' || $issue_type === 'link_redirect') {
                $columns['action'] = 'Action';
            }

            return $columns;
        }

        // Broken assets (JS, CSS, Iframes) - show broken asset first
        if (in_array($issue_type, ['broken_js', 'broken_css', 'broken_iframe'])) {
            $columns['broken_asset'] = 'Broken Asset URL';
            $columns['page_url'] = 'Found On Page';
            $columns['issue_detail'] = 'Error Details';
            return $columns;
        }

        // Broken images - group by image URL, show which pages it's found on
        if (in_array($issue_type, ['image_broken'])) {
            $columns['broken_asset'] = 'Broken Image URL';
            $columns['page_url'] = 'Found On Page';
            $columns['issue_detail'] = 'Issue Details';
            $columns['action'] = 'Action';
            return $columns;
        }

        // Image Alt Missing - special handling with action button
        if (in_array($issue_type, ['image_alt_missing', 'image_dims_missing'])) {
            $columns['broken_asset'] = 'Image URL';
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Issue Details';
            $columns['action'] = 'Action';
            return $columns;
        }

        // Oversized/dims images - group by page
        if (in_array($issue_type, ['image_size_big'])) {
            $columns['broken_asset'] = 'Image URL';
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Issue Details';
            return $columns;
        }

        if ($issue_type === 'link_no_target') {
            return array(
                'index' => '#',
                'element_url' => 'Link URL',
                'anchor_text' => 'Link Text',
                'page_url' => 'Used on Page',
                'action' => 'Action'
            );
        }



        // SEO issues (H1, redirects, etc.) - simple page + details (NO Action column)
        if (in_array($issue_type, ['missing_h1', 'multiple_h1', 'heading_skip', 'no_sitemap'])) {
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Details';
            return $columns;
        }

        // Missing Featured Image - Add Action Column
        if ($issue_type === 'missing_featured_image') {
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Details';
            $columns['action'] = 'Action';
            return $columns;
        }

        // Noindex Pages - Add Action Column for removing noindex
        if ($issue_type === 'page_noindex') {
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Details';
            $columns['action'] = 'Action';
            return $columns;
        }

        // Meta Title Issues - Add Action Column
        if (in_array($issue_type, ['missing_meta_title', 'meta_title_short', 'meta_title_long'])) {
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Details';
            $columns['action'] = 'Action';
            return $columns;
        }

        // Meta Description Issues - Add Action Column
        if (in_array($issue_type, ['missing_meta_desc', 'meta_desc_short', 'meta_desc_long'])) {
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Details';
            $columns['action'] = 'Action';
            return $columns;
        }

        // Default fallback for any unhandled issue types
        $columns['page_url'] = 'Page URL';
        $columns['issue_detail'] = 'Details';
        return $columns;
    }

    private function get_columns_for_view($view, $columns)
    {
        if ($view === 'broken_links') {
            $columns['issue_type'] = 'Issue Type';
            $columns['broken_asset'] = 'Broken URL';
            $columns['page_url'] = 'Found On Page';
            $columns['crawled_at'] = 'Date';
            return $columns;
        }

        if ($view === 'broken_assets') {
            $columns['issue_type'] = 'Asset Type';
            $columns['broken_asset'] = 'Asset URL';
            $columns['page_url'] = 'Found On Page';
            $columns['crawled_at'] = 'Date';
            return $columns;
        }

        if ($view === 'seo') {
            $columns['issue_type'] = 'SEO Issue';
            $columns['page_url'] = 'Page URL';
            $columns['issue_detail'] = 'Details';
            $columns['action'] = 'Action';
            $columns['crawled_at'] = 'Date';
            return $columns;
        }

        if ($view === 'redirects') {
            $columns['issue_type'] = 'Type';
            $columns['page_url'] = 'Page/Link URL';
            $columns['issue_detail'] = 'Redirect Details';
            $columns['crawled_at'] = 'Date';
            return $columns;
        }

        // Default view
        $columns['issue_type'] = 'Issue Type';
        $columns['page_url'] = 'Found On Page';
        $columns['issue_detail'] = 'Details';
        $columns['crawled_at'] = 'Date';
        return $columns;
    }

    protected function get_sortable_columns()
    {
        return array(
            'issue_type' => array('issue_type', false),
            'page_url' => array('page_url', false),
            'crawled_at' => array('crawled_at', false)
        );
    }

    protected function column_default($item, $column_name)
    {
        switch ($column_name) {
            case 'issue_type':
                $label = $this->get_label($item['issue_type']);
                $severity = $this->get_severity($item['issue_type']);
                $class = ($severity === 'error') ? 'error' : 'warning';
                return '<span class="spf-tag ' . $class . '">' . esc_html($label) . '</span>';

            case 'redirect_to':
                $detail = isset($item['issue_detail']) ? $item['issue_detail'] : '';
                $final_url = '';

                // Extract final URL from chain: "Redirect chain: A -> B -> C (Final Status: 200)"
                if (strpos($detail, ' -> ') !== false) {
                    $parts = explode(' -> ', $detail);
                    $last_part = array_pop($parts);
                    // Remove (Final Status: ...) if present
                    $final_url = preg_replace('/\(Final Status: \d+\)/i', '', $last_part);
                    $final_url = trim($final_url);
                }
                // Extract from "Link redirects (301) to http://..."
                elseif (preg_match('/to (https?:\/\/[^\s]+)/i', $detail, $matches)) {
                    $final_url = $matches[1];
                }

                if ($final_url) {
                    return '<a href="' . esc_url($final_url) . '" target="_blank" style="color:#16a34a; font-weight:500;">' . esc_html($final_url) . '</a>';
                }
                return '-';

            case 'element_url':
                $url = isset($item['element_url']) ? $item['element_url'] : '';
                if (!$url)
                    return '-';
                return '<a href="' . esc_url($url) . '" target="_blank">' . esc_html($url) . '</a>';

            case 'anchor_text':
                // Display anchor text for links
                if (!empty($item['found_on_pages'])) {
                    // For grouped results, extract anchor text from found_on_pages
                    $pages_raw = explode('|||', $item['found_on_pages']);
                    $anchor_texts = array();

                    foreach ($pages_raw as $p_data) {
                        $p_parts = explode(':::', $p_data);
                        if (isset($p_parts[1]) && !empty($p_parts[1])) {
                            $anchor_texts[] = $p_parts[1];
                        }
                    }

                    $anchor_texts = array_unique($anchor_texts);

                    if (!empty($anchor_texts)) {
                        $output = '<ul style="margin:0; padding:0; list-style:none;">';
                        foreach (array_slice($anchor_texts, 0, 3) as $text) {
                            $output .= '<li style="margin-bottom:4px; font-style:italic; color:#666;">"' . esc_html($text) . '"</li>';
                        }
                        $output .= '</ul>';

                        if (count($anchor_texts) > 3) {
                            $output .= '<div style="color:#888; font-size:11px;">+' . (count($anchor_texts) - 3) . ' more</div>';
                        }

                        return $output;
                    }
                }

                // For single items, check anchor_text field
                if (!empty($item['anchor_text'])) {
                    return '<span style="font-style:italic; color:#666;">"' . esc_html($item['anchor_text']) . '"</span>';
                }

                return '-';

            case 'issue_detail':
                $issue_type = isset($item['issue_type']) ? $item['issue_type'] : '';
                $detail = isset($item['issue_detail']) ? $item['issue_detail'] : '';

                // Format Redirect Chains for better readability
                if (($issue_type === 'page_redirect' || $issue_type === 'link_redirect') && strpos($detail, ' -> ') !== false) {
                    $parts = explode(' -> ', $detail);

                    // Extract hops vs final status info
                    $last_part = array_pop($parts);
                    $final_status = '';
                    if (preg_match('/\(Final Status: (\d+)\)/', $last_part, $matches)) {
                        $final_status = $matches[1];
                        $last_url = trim(str_replace($matches[0], '', $last_part));
                        if ($last_url)
                            $parts[] = $last_url;
                    } else {
                        $parts[] = $last_part;
                    }

                    $output = '<div class="spf-redirect-chain-display">';
                    if (strpos($detail, 'Chain') !== false) {
                        $output .= '<strong style="color:#d93025; display:block; margin-bottom:5px;">Redirect Chain Detected:</strong>';
                    } elseif (strpos($detail, 'Circular') !== false) {
                        $output .= '<strong style="color:#d93025; display:block; margin-bottom:5px;">Circular Redirect!</strong>';
                    }

                    $output .= '<ul style="margin:0; padding:0; list-style:none;">';
                    foreach ($parts as $index => $hop) {
                        $is_last = ($index === count($parts) - 1);
                        $icon = $is_last ? '🏷️' : '转向'; // Using simple arrow or icon
                        $color = $is_last ? '#16a34a' : '#646970';
                        $weight = $is_last ? '600' : '400';

                        $output .= '<li style="margin-bottom:8px; display:flex; gap:8px; align-items:flex-start;">';
                        $output .= '<span style="color:#94a3b8; font-size:12px; margin-top:2px;">' . ($index + 1) . '.</span>';
                        $output .= '<div style="word-break: break-all;">';
                        $output .= '<code style="font-size:12px; color:' . $color . '; font-weight:' . $weight . ';">' . esc_html($hop) . '</code>';
                        if ($is_last && $final_status) {
                            $status_class = ($final_status == 200) ? 'status-good' : 'status-critical';
                            $output .= ' <span class="spf-tag ' . ($final_status == 200 ? 'warning' : 'error') . '" style="font-size:10px; padding:1px 4px; margin-left:5px;">HTTP ' . $final_status . '</span>';
                        }
                        $output .= '</div></li>';
                    }
                    $output .= '</ul></div>';
                    return $output;
                }

                // For length-related issues, show content and character count
                if (in_array($issue_type, ['meta_title_short', 'meta_title_long', 'meta_desc_short', 'meta_desc_long'])) {
                    // Parse the detail to extract length and content
                    // Format: "Title too short (25 chars): Some title text"
                    if (preg_match('/\((\d+) chars?\):?\s*(.*)/', $detail, $matches)) {
                        $length = $matches[1];
                        $content = isset($matches[2]) ? trim($matches[2]) : '';

                        if (!$content && preg_match('/\((\d+) chars?\)/', $detail, $length_match)) {
                            $length = $length_match[1];
                            $content = str_replace($length_match[0], '', $detail);
                            $content = trim($content);
                        }

                        $output = '<div style="margin-bottom: 5px;">';
                        $output .= '<strong style="color: #2271b1;">Length:</strong> ' . esc_html($length) . ' characters';
                        $output .= '</div>';

                        if ($content) {
                            $output .= '<div style="padding: 8px; background: #f0f0f1; border-left: 3px solid #2271b1; border-radius: 3px;">';
                            $output .= '<strong>Content:</strong><br>';
                            $output .= '<span style="font-style: italic;">"' . esc_html($content) . '"</span>';
                            $output .= '</div>';
                        }

                        return $output;
                    }
                }

                // Default display for other issue types
                return esc_html($detail);

            case 'broken_asset':
                // Check if we have aggregated broken elements (Grouped by Page)
                if (!empty($item['broken_elements'])) {
                    $elements = explode('|||', $item['broken_elements']);
                    $elements = array_unique($elements);
                    $total = count($elements);
                    $show_limit = 2;
                    $shown = array_slice($elements, 0, $show_limit);

                    $output = '<ul style="margin:0; padding:0; list-style:none;">';
                    foreach ($shown as $el) {
                        $output .= '<li style="margin-bottom:4px;"><a href="' . esc_url($el) . '" target="_blank">' . esc_html($el) . '</a></li>';
                    }
                    $output .= '</ul>';

                    if ($total > $show_limit) {
                        $hidden_id = 'hidden-assets-' . md5($item['page_url'] . wp_rand());
                        $remaining = array_slice($elements, $show_limit);

                        $output .= '<div style="margin-top:5px;">';
                        $output .= '<a href="#" onclick="document.getElementById(\'' . $hidden_id . '\').style.display = (document.getElementById(\'' . $hidden_id . '\').style.display === \'none\' ? \'block\' : \'none\'); return false;">Show all ' . $total . ' items</a>';
                        $output .= '<div id="' . $hidden_id . '" style="display:none; margin-top:5px; padding-left:10px; border-left:2px solid #ddd;">';
                        foreach ($remaining as $el) {
                            $output .= '<div style="margin-bottom:2px;"><a href="' . esc_url($el) . '" target="_blank">' . esc_html($el) . '</a></div>';
                        }
                        $output .= '</div></div>';
                    }
                    return $output;
                }

                // Normal Display
                $url = isset($item['element_url']) ? $item['element_url'] : '';
                if (!$url)
                    return '-';
                return '<a href="' . esc_url($url) . '" target="_blank">' . esc_html($url) . '</a>';

            case 'page_url':
                // Check if we have aggregated results
                if (!empty($item['found_on_pages'])) {
                    $pages_raw = explode('|||', $item['found_on_pages']);
                    $pages_raw = array_unique($pages_raw); // Dedupe
                    $total = count($pages_raw);
                    $show_limit = 2;
                    $shown = array_slice($pages_raw, 0, $show_limit);

                    $output = '<ul style="margin:0; padding:0; list-style:none;">';
                    foreach ($shown as $p_data) {
                        // Extract URL and Anchor Text
                        $p_parts = explode(':::', $p_data);
                        $p_url = $p_parts[0];
                        $p_text = isset($p_parts[1]) ? $p_parts[1] : '';

                        $output .= '<li style="margin-bottom:4px;">';
                        $output .= '<a href="' . esc_url($p_url) . '" target="_blank">' . esc_html($p_url) . '</a>';
                        $output .= ' <a href="' . esc_url($p_url) . '" target="_blank" style="text-decoration:none;">&#8599;</a>';
                        if ($p_text) {
                            $output .= '<br><span style="color:#666; font-size:12px; font-style:italic;">Text: "' . esc_html($p_text) . '"</span>';
                        }
                        $output .= '</li>';
                    }
                    $output .= '</ul>';

                    if ($total > $show_limit) {
                        // Use element_url for distinct ID if available, else random
                        $id_base = isset($item['element_url']) ? $item['element_url'] : (isset($item['id']) ? $item['id'] : wp_rand());
                        $hidden_id = 'hidden-pages-' . md5($id_base . wp_rand());
                        $remaining = array_slice($pages_raw, $show_limit);

                        $output .= '<div style="margin-top:5px;">';
                        $output .= '<a href="#" onclick="document.getElementById(\'' . $hidden_id . '\').style.display = (document.getElementById(\'' . $hidden_id . '\').style.display === \'none\' ? \'block\' : \'none\'); return false;">Show all ' . $total . ' pages</a>';
                        $output .= '<div id="' . $hidden_id . '" style="display:none; margin-top:5px; padding-left:10px; border-left:2px solid #ddd;">';
                        foreach ($remaining as $p_data) {
                            $p_parts = explode(':::', $p_data);
                            $p_url = $p_parts[0];
                            $p_text = isset($p_parts[1]) ? $p_parts[1] : '';

                            $output .= '<div style="margin-bottom:4px;">';
                            $output .= '<a href="' . esc_url($p_url) . '" target="_blank">' . esc_html($p_url) . '</a>';
                            if ($p_text) {
                                $output .= ' <span style="color:#888; font-size:11px;">(Text: "' . esc_html($p_text) . '")</span>';
                            }
                            $output .= '</div>';
                        }
                        $output .= '</div></div>';
                    }
                    return $output;
                }

                // Fallback for single/non-grouped items
                $url = $item['page_url'];
                return '<a href="' . esc_url($url) . '" target="_blank">' . esc_html($url) . '</a>';


            case 'action':
                $element_url = isset($item['element_url']) ? $item['element_url'] : '';
                $issue_type = isset($item['issue_type']) ? $item['issue_type'] : '';
                $page_url = isset($item['page_url']) ? $item['page_url'] : '';

                // If page_url is empty but we have found_on_pages (by_asset grouping)
                if (!$page_url && !empty($item['found_on_pages'])) {
                    $pages_raw = explode('|||', $item['found_on_pages']);
                    $p_parts = explode(':::', $pages_raw[0]);
                    $page_url = $p_parts[0];
                }

                // Show "Add Description" button for Missing Meta Description
                if ($issue_type === 'missing_meta_desc') {
                    $button_id = 'add-desc-btn-' . md5($page_url);
                    $output = '<button type="button" class="button button-small spf-add-desc-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= 'Add Description';
                    $output .= '</button>';
                    return $output;
                }

                // Show "Edit Description" button for Meta Description Too Short/Long
                if ($issue_type === 'meta_desc_short' || $issue_type === 'meta_desc_long') {
                    $button_id = 'edit-desc-btn-' . md5($page_url);
                    $current_val = '';
                    if (preg_match('/chars?\):?\s*(.*)/is', $item['issue_detail'], $matches)) {
                        $current_val = trim($matches[1], ' "');
                    }
                    $output = '<button type="button" class="button button-small spf-add-desc-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'data-current-val="' . esc_attr($current_val) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= '<span class="dashicons dashicons-edit" style="font-size:13px; margin-top:3px;"></span> Edit Description';
                    $output .= '</button>';
                    return $output;
                }

                // Show "Add Title" button for Missing Meta Title
                if ($issue_type === 'missing_meta_title') {
                    $button_id = 'add-title-btn-' . md5($page_url);
                    $output = '<button type="button" class="button button-small spf-add-title-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= '<span class="dashicons dashicons-plus" style="font-size:13px; margin-top:3px;"></span> Add Title';
                    $output .= '</button>';
                    return $output;
                }

                // Show "Edit Title" button for Meta Title Too Short/Long
                if (in_array($issue_type, ['meta_title_short', 'meta_title_long'])) {
                    $button_id = 'edit-title-btn-' . md5($page_url);
                    $current_val = '';
                    if (preg_match('/chars?\):?\s*(.*)/is', $item['issue_detail'], $matches)) {
                        $current_val = trim($matches[1], ' "');
                    }
                    $output = '<button type="button" class="button button-small spf-add-title-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'data-current-val="' . esc_attr($current_val) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= '<span class="dashicons dashicons-edit" style="font-size:13px; margin-top:3px;"></span> Edit Title';
                    $output .= '</button>';
                    return $output;
                }

                // Show "Set Featured Image" button
                if ($issue_type === 'missing_featured_image') {
                    $button_id = 'set-fi-btn-' . md5($page_url);
                    $output = '<button type="button" class="button button-small spf-set-fi-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= '<span class="dashicons dashicons-format-image" style="font-size:13px; margin-top:3px;"></span> Set Featured Image';
                    $output .= '</button>';
                    return $output;
                }



                // Show \"Remove Noindex\" button for Noindex Pages
                if ($issue_type === 'page_noindex') {
                    $button_id = 'remove-noindex-btn-' . md5($page_url);
                    $output = '<button type="button" class="button button-small spf-remove-noindex-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= 'Remove Noindex';
                    $output .= '</button>';
                    return $output;
                }

                // Show "Add target=_blank" button for link_no_target (MUST be before generic Find & Replace)
                if ($issue_type === 'link_no_target') {
                    $button_id = 'fix-target-btn-' . md5($page_url . $element_url);
                    $output = '<button type="button" class="button button-small spf-fix-link-target-btn" ';
                    $output .= 'data-page-url="' . esc_attr($page_url) . '" ';
                    $output .= 'data-link-url="' . esc_attr($element_url) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= 'Add target="_blank"';
                    $output .= '</button>';
                    return $output;
                }

                // For 404 errors: Check if this is a page_id link (deleted page)
                if ($issue_type === '404_error' && (strpos($element_url, '?page_id=') !== false || strpos($element_url, '&page_id=') !== false)) {
                    return '<span style="color:#999; font-style:italic;">Deleted Page</span>';
                }

                // Remove replace button for relative path images of "path/to/..." type for image_broken
                // These are often risky to replace globally from the dashboard
                if ($issue_type === 'image_broken' && strpos($element_url, 'http') !== 0 && strpos($element_url, '/') !== 0) {
                    return '<span style="color:#999; font-style:italic;">Relative Path</span>';
                }

                // Show Find & Replace button for 404 errors and broken images
                if (!empty($element_url)) {
                    $button_id = 'replace-btn-' . md5($element_url);

                    // Special CTA for missing dimensions
                    if ($issue_type === 'image_dims_missing') {
                        // Skip SVG files - getimagesize doesn't work well on them and they usually use viewBox
                        $is_svg = (strpos(strtolower($element_url), '.svg') !== false);
                        if ($is_svg) {
                            return '<span style="color:#999; font-style:italic;">SVG (Skip)</span>';
                        }

                        // Skip unanchored relative paths "path/to/..."
                        if (strpos($element_url, 'http') !== 0 && strpos($element_url, '/') !== 0) {
                            return '<span style="color:#999; font-style:italic;">Relative Path</span>';
                        }

                        $output = '<button type="button" class="button button-small spf-fix-dims-btn" ';
                        $output .= 'data-image-url="' . esc_attr($element_url) . '" ';
                        $output .= 'id="' . esc_attr($button_id) . '">';
                        $output .= '<span class="dashicons dashicons-image-filter" style="font-size:13px; margin-top:3px;"></span> Fix Dimensions';
                        $output .= '</button>';
                        return $output;
                    }

                    $output = '<button type="button" class="button button-small spf-replace-btn" ';
                    $output .= 'data-find-url="' . esc_attr($element_url) . '" ';
                    $output .= 'id="' . esc_attr($button_id) . '">';
                    $output .= '<span class="dashicons dashicons-update" style="font-size:13px; margin-top:3px;"></span> Find & Replace';
                    $output .= '</button>';
                    return $output;
                }

                return '-';

            case 'crawled_at':
                return esc_html($item['crawled_at']);
            default:
                return isset($item[$column_name]) ? esc_html($item[$column_name]) : '';
        }
    }

    protected function column_index($item)
    {
        static $row_index = 0;
        $per_page = 20; // Must match prepare_items
        $page = $this->get_pagenum();
        $row_index++;
        return ($page - 1) * $per_page + $row_index;
    }


    private function get_issue_label($key)
    {
        $labels = array(
            'missing_h1' => 'H1 Missing',
            'missing_meta_title' => 'Meta Title Missing',
            'missing_meta_desc' => 'Meta Desc Missing',
            'image_alt_missing' => 'Image Alt Missing',
            'image_dims_missing' => 'Image Size Missing',
            'image_broken' => 'Broken Images',
            'image_size_big' => 'Large Images',
            'broken_link' => 'Broken Links',
            'broken_js' => 'Broken JavaScript',
            'broken_css' => 'Broken Stylesheets',
            'broken_iframe' => 'Broken Iframes',
            'broken_page' => 'Broken Pages',
            '404_error' => '404 Errors',
            'link_redirect' => 'Link Redirects (30x)',
            'missing_featured_image' => 'Featured Image Missing'
        );
        return isset($labels[$key]) ? $labels[$key] : ucwords(str_replace('_', ' ', $key));
    }

    private function get_severity($key)
    {
        if (in_array($key, ['broken_page', 'broken_link', 'image_broken', 'missing_h1', 'missing_meta_title', 'broken_js', 'broken_css', 'broken_iframe', '404_error'])) {
            return 'error';
        }
        return 'warning';
    }

    protected function get_views()
    {
        $screen = get_current_screen();
        $base_url = add_query_arg(array('page' => 'spf-report'), admin_url('admin.php'));

        // Batch filter
        $batch_id = isset($_REQUEST['batch_id']) ? sanitize_text_field($_REQUEST['batch_id']) : '';
        if ($batch_id) {
            $base_url = add_query_arg('batch_id', $batch_id, $base_url);
        }

        $current_view = isset($_REQUEST['view']) ? $_REQUEST['view'] : 'all';

        $views = array(
            'all' => 'All Issues',
            'broken_links' => 'Broken Links',
            'broken_assets' => 'Broken Assets (JS/CSS)',
            'seo' => 'SEO Issues',
            'redirects' => 'Redirects'
        );

        $view_links = array();
        foreach ($views as $view => $label) {
            $class = ($current_view == $view) ? 'class="current"' : '';
            $url = add_query_arg('view', $view, $base_url);
            $view_links[$view] = sprintf('<a href="%s" %s>%s</a>', esc_url($url), $class, esc_html($label));
        }
        return $view_links;
    }

    public function prepare_items()
    {
        global $wpdb;

        $per_page = 20;
        $columns = $this->get_columns();
        $hidden = array();
        $sortable = $this->get_sortable_columns();

        $this->_column_headers = array($columns, $hidden, $sortable);

        // Filters
        $batch_id = isset($_REQUEST['batch_id']) ? sanitize_text_field($_REQUEST['batch_id']) : '';
        $view = isset($_REQUEST['view']) ? sanitize_text_field($_REQUEST['view']) : 'all';
        $issue_type = isset($_REQUEST['issue_type']) ? sanitize_text_field($_REQUEST['issue_type']) : '';
        $search = isset($_REQUEST['s']) ? sanitize_text_field($_REQUEST['s']) : '';

        // Determine Grouping Mode
        $group_mode = 'none';
        if ($issue_type) {
            if (in_array($issue_type, ['broken_link', '404_error', 'link_redirect', 'broken_js', 'broken_css', 'broken_iframe', 'image_broken', 'image_alt_missing', 'image_dims_missing', 'image_size_big'], true)) {
                $group_mode = 'by_asset'; // Group by Broken assets
            } elseif (in_array($issue_type, ['missing_h1', 'multiple_h1', 'heading_skip', 'missing_meta_title', 'missing_meta_desc', 'page_noindex', 'meta_title_short', 'meta_title_long', 'meta_desc_short', 'meta_desc_long', 'page_redirect', 'no_sitemap', 'missing_featured_image'], true)) {
                $group_mode = 'by_page'; // Group by Page URL
            }
        }

        // Build Query based on Group Mode
        if ($group_mode === 'by_asset') {
            $sql = "SELECT MAX(id) as id, batch_id, issue_type, issue_detail, element_url, MAX(crawled_at) as crawled_at, COUNT(*) as count, GROUP_CONCAT(CONCAT(page_url, ':::', IFNULL(anchor_text, '')) SEPARATOR '|||') as found_on_pages FROM $this->table_name WHERE issue_type != 'scan_status'";
        } elseif ($group_mode === 'by_page') {
            // In 'by_page', we group by page_url, and aggregate element_url
            $sql = "SELECT MAX(id) as id, batch_id, issue_type, issue_detail, page_url, MAX(crawled_at) as crawled_at, COUNT(*) as count, GROUP_CONCAT(element_url SEPARATOR '|||') as broken_elements FROM $this->table_name WHERE issue_type != 'scan_status'";
        } else {
            $sql = "SELECT * FROM $this->table_name WHERE issue_type != 'scan_status'";
        }

        if ($batch_id) {
            $sql .= $wpdb->prepare(" AND batch_id = %s", $batch_id);
        } else {
            // Default to latest batch if not specified
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $latest_batch = $wpdb->get_var($wpdb->prepare("SELECT batch_id FROM $this->table_name WHERE issue_type = %s ORDER BY crawled_at DESC LIMIT 1", 'scan_status'));
            if ($latest_batch) {
                $sql .= $wpdb->prepare(" AND batch_id = %s", $latest_batch);
            }
        }

        // View Filtering
        if ($issue_type) {
            $sql .= $wpdb->prepare(" AND issue_type = %s", $issue_type);
        } elseif ($view === 'broken_links') {
            $sql .= " AND issue_type IN ('broken_link', '404_error', 'broken_page')";
        } elseif ($view === 'broken_assets') {
            $sql .= " AND issue_type IN ('broken_js', 'broken_css', 'broken_iframe', 'image_broken')";
        } elseif ($view === 'seo') {
            $sql .= " AND issue_type IN ('missing_h1', 'missing_meta_title', 'missing_meta_desc', 'image_alt_missing', 'link_no_target')";
        } elseif ($view === 'redirects') {
            $sql .= " AND issue_type IN ('page_redirect', 'link_redirect')";
        }

        // Search
        if ($search) {
            $like = '%' . $wpdb->esc_like($search) . '%';
            $sql .= $wpdb->prepare(" AND (page_url LIKE %s OR element_url LIKE %s OR issue_detail LIKE %s)", $like, $like, $like);
        }

        // Apply Grouping
        if ($group_mode === 'by_asset') {
            $sql .= " GROUP BY element_url";
        } elseif ($group_mode === 'by_page') {
            $sql .= " GROUP BY page_url";
        }

        // Count total items (Do this BEFORE Order By and Limit)
        if ($group_mode !== 'none') {
            // We need a complex count query because of GROUP BY
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_items = (int) $wpdb->get_var("SELECT COUNT(*) FROM ($sql) as sub");
        } else {
            // For simple queries, we can optimize or just use subquery for safety given the dynamic WHEREs
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $total_items = (int) $wpdb->get_var("SELECT COUNT(*) FROM ($sql) AS count_query");
        }

        // Sorting
        $orderby = isset($_GET['orderby']) ? $_GET['orderby'] : 'crawled_at';
        $order = isset($_GET['order']) ? $_GET['order'] : 'DESC';
        $sql .= " ORDER BY " . esc_sql($orderby) . " " . esc_sql($order);

        // Pagination
        $current_page = $this->get_pagenum();
        $offset = ($current_page - 1) * $per_page;

        $sql .= $wpdb->prepare(" LIMIT %d OFFSET %d", $per_page, $offset);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $this->items = $wpdb->get_results($sql, ARRAY_A);

        $this->set_pagination_args(array(
            'total_items' => $total_items,
            'per_page' => $per_page,
            'total_pages' => ceil($total_items / $per_page)
        ));
    }

    public function extra_tablenav($which)
    {
        // if ($which == 'top') {
        //     global $wpdb;
        //     $batches = $wpdb->get_results("SELECT batch_id, crawled_at, COUNT(*) as count FROM $this->table_name WHERE issue_type = 'scan_status' GROUP BY batch_id ORDER BY crawled_at DESC LIMIT 10");

        //     $current_batch = isset($_REQUEST['batch_id']) ? $_REQUEST['batch_id'] : '';
        //     if (!$current_batch && !empty($batches)) {
        //         $current_batch = $batches[0]->batch_id;
        //     }

        //     echo '<div class="alignleft actions">';
        //     echo '<select name="batch_id">';
        //     foreach ($batches as $batch) {
        //         $date = gmdate('M j, Y H:i', strtotime($batch->crawled_at));
        //         $selected = selected($current_batch, $batch->batch_id, false);
        //         echo "<option value='" . esc_attr($batch->batch_id) . "' $selected>$date</option>";
        //     }
        //     echo '</select>';
        //     echo '<input type="submit" class="button" value="Filter Batch">';
        //     echo '</div>';
        // }
    }
}
