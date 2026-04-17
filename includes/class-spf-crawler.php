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


class SPF_Crawler
{
    private $db;

    public function __construct($db)
    {
        $this->db = $db;
        add_action('wp_ajax_spf_get_all_urls', array($this, 'ajax_get_all_urls'));
        add_action('wp_ajax_spf_crawl_url', array($this, 'ajax_crawl_url'));
    }

    public function ajax_get_all_urls()
    {
        check_ajax_referer('spf_nonce', 'nonce');

        // Increase limits for large sites
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        @set_time_limit(0);
        // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged
        @ini_set('memory_limit', '512M');

        $post_types = get_option('spf_crawled_post_types', array('post', 'page'));
        $post_statuses = get_option('spf_crawled_post_statuses', array('publish'));

        $query = new WP_Query(array(
            'post_type' => $post_types,
            'post_status' => $post_statuses,
            'posts_per_page' => -1,
            'fields' => 'ids'
        ));

        $urls = array();
        if ($query->have_posts()) {
            foreach ($query->posts as $post_id) {
                $urls[] = get_permalink($post_id);
            }
        }

        // Also add homepage
        $urls[] = home_url('/');

        // Add Categories
        $categories = get_categories(array('hide_empty' => false));
        if (!empty($categories)) {
            foreach ($categories as $cat) {
                $urls[] = get_category_link($cat->term_id);
            }
        }

        // Check for sitemap.xml existence
        $sitemap_url = home_url('/sitemap.xml');
        $sitemap_response = wp_remote_get($sitemap_url, array('timeout' => 10, 'sslverify' => false, 'redirection' => 5));
        $sitemap_exists = !is_wp_error($sitemap_response) && (wp_remote_retrieve_response_code($sitemap_response) >= 200 && wp_remote_retrieve_response_code($sitemap_response) < 400);

        if (!$sitemap_exists) {
            // Try sitemap_index.xml as alternative
            $sitemap_index_url = home_url('/sitemap_index.xml');
            $sitemap_index_response = wp_remote_get($sitemap_index_url, array('timeout' => 10, 'sslverify' => false, 'redirection' => 5));
            $sitemap_exists = !is_wp_error($sitemap_index_response) && (wp_remote_retrieve_response_code($sitemap_index_response) >= 200 && wp_remote_retrieve_response_code($sitemap_index_response) < 400);
        }

        if (!$sitemap_exists) {
            // Check robots.txt for Sitemap entry
            $robots_url = home_url('/robots.txt');
            $robots_response = wp_remote_get($robots_url, array('timeout' => 10, 'sslverify' => false, 'redirection' => 5));
            if (!is_wp_error($robots_response) && (wp_remote_retrieve_response_code($robots_response) >= 200 && wp_remote_retrieve_response_code($robots_response) < 400)) {
                $robots_body = wp_remote_retrieve_body($robots_response);
                if (stripos($robots_body, 'Sitemap:') !== false) {
                    $sitemap_exists = true;
                }
            }
        }

        wp_send_json_success(array(
            'urls' => array_values(array_unique($urls)),
            'has_sitemap' => $sitemap_exists
        ));
    }

    public function ajax_crawl_url()
    {
        check_ajax_referer('spf_nonce', 'nonce');

        $url = isset($_POST['url']) ? esc_url_raw($_POST['url']) : '';
        $referrer = isset($_POST['referrer']) ? esc_url_raw($_POST['referrer']) : '';
        $batch_id = isset($_POST['batch_id']) ? sanitize_text_field($_POST['batch_id']) : 'default';

        if (!$url) {
            wp_send_json_error(array('message' => 'Invalid URL'));
        }

        // Normalize base URL
        $base_url = $url;
        if (rtrim($url, '/') == rtrim(site_url(), '/')) {
            $base_url = rtrim($url, '/') . '/';
        }

        // Fetch the page
        $response = wp_remote_get($url, array('timeout' => 30, 'sslverify' => false, 'redirection' => 0));

        if (is_wp_error($response)) {
            $error_msg = $response->get_error_message();
            if ($referrer) {
                $this->db->log_issue($batch_id, $referrer, 'broken_link', "Broken link found: $error_msg", $url);
            } else {
                $this->db->log_issue($batch_id, $url, 'broken_page', "Page crawl failed: $error_msg");
            }
            wp_send_json_success(array('links' => array(), 'issues' => 1));
            return;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        // Handle Redirects (3xx) - Silently follow to reach page content
        if ($response_code >= 300 && $response_code < 400) {
            $location = wp_remote_retrieve_header($response, 'location');
            if ($location) {
                $resolved_location = $this->resolve_url($location, $url);
                // Just add target to links so it gets crawled in next iteration, 0 issues
                wp_send_json_success(array('links' => array($resolved_location), 'issues' => 0));
            } else {
                wp_send_json_success(array('links' => array(), 'issues' => 0));
            }
            return;
        }

        if ($response_code == 200) {
            if (preg_match('/<meta\s+http-equiv=["\']refresh["\']\s+content=["\']\d+;\s*url=([^"\']+)["\']/i', $body, $refresh_matches)) {
                $refresh_url = trim($refresh_matches[1]);
                $resolved_refresh = $this->resolve_url($refresh_url, $url);
                wp_send_json_success(array('links' => array($resolved_refresh), 'issues' => 0));
                return;
            }
        }

        if ($response_code != 200) {
            if ($response_code == 404) {
                if ($referrer) {
                    $this->db->log_issue($batch_id, $referrer, '404_error', "Broken link (404 Not Found)", $url);
                } else {
                    $this->db->log_issue($batch_id, $url, '404_error', "Page not found (404)");
                }
            } else {
                if ($referrer) {
                    $this->db->log_issue($batch_id, $referrer, 'broken_link', "Broken link (Status $response_code)", $url);
                } else {
                    $this->db->log_issue($batch_id, $url, 'broken_page', "Page returned status $response_code");
                }
            }
            wp_send_json_success(array('links' => array(), 'issues' => 1));
            return;
        }

        // Parse HTML
        // Suppress DOM warnings
        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        // Use mb_convert_encoding to handle UTF-8 correctly if needed, but loadHTML usually works if meta charset is present.
        // Adding a hack to ensure UTF-8:
        $body = mb_convert_encoding($body, 'HTML-ENTITIES', 'UTF-8');
        @$dom->loadHTML($body);
        libxml_clear_errors();

        $issues_found = 0;

        // 1. H1 Missing and Multiple H1s
        $h1s = $dom->getElementsByTagName('h1');
        if ($h1s->length == 0) {
            $this->db->log_issue($batch_id, $url, 'missing_h1', 'No H1 tag found');
            $issues_found++;
        } elseif ($h1s->length == 1) {
            if (strlen(trim($h1s->item(0)->nodeValue)) == 0) {
                $this->db->log_issue($batch_id, $url, 'h1_empty', 'H1 tag is empty');
                $issues_found++;
            }
        } elseif ($h1s->length > 1) {
            // Multiple H1 tags detected
            $h1_texts = array();
            for ($i = 0; $i < $h1s->length; $i++) {
                $h1_texts[] = trim($h1s->item($i)->nodeValue);
            }
            $this->db->log_issue($batch_id, $url, 'multiple_h1', 'Found ' . $h1s->length . ' H1 tags: ' . implode(', ', array_slice($h1_texts, 0, 3)));
            $issues_found++;
        }

        // Check heading hierarchy (H1 → H2 → H3, etc.)
        $heading_levels = array();
        for ($level = 1; $level <= 6; $level++) {
            $headings = $dom->getElementsByTagName('h' . $level);
            if ($headings->length > 0) {
                $heading_levels[] = $level;
            }
        }

        // Check for skipped levels
        if (count($heading_levels) > 1) {
            $prev_level = $heading_levels[0];
            for ($i = 1; $i < count($heading_levels); $i++) {
                $current_level = $heading_levels[$i];
                // Check if we skipped a level (e.g., H1 → H3)
                if ($current_level - $prev_level > 1) {
                    $this->db->log_issue($batch_id, $url, 'heading_skip', 'Skipped heading level: H' . $prev_level . ' → H' . $current_level . ' (missing H' . ($prev_level + 1) . ')');
                    $issues_found++;
                    break; // Only report the first skip to avoid too many issues
                }
                $prev_level = $current_level;
            }
        }


        // 2. Meta Title Missing and Too Short
        $titles = $dom->getElementsByTagName('title');
        $title_text = '';
        if ($titles->length == 0 || strlen(trim($titles->item(0)->nodeValue)) == 0) {
            $this->db->log_issue($batch_id, $url, 'missing_meta_title', 'Missing or empty <title> tag');
            $issues_found++;
        } else {
            $title_text = trim($titles->item(0)->nodeValue);
            $title_length = mb_strlen($title_text);

            // Store title for duplicate detection (always store, even if no length issues)
            $this->db->log_issue($batch_id, $url, 'meta_title_content', $title_text, '', '');

            // Check if title is too short (less than 30 characters)
            if ($title_length < 30) {
                $this->db->log_issue($batch_id, $url, 'meta_title_short', 'Title too short (' . $title_length . ' chars): ' . $title_text);
                $issues_found++;
            }
            // Check if title is too long (more than 60 characters)
            elseif ($title_length > 60) {
                $this->db->log_issue($batch_id, $url, 'meta_title_long', 'Title too long (' . $title_length . ' chars): ' . $title_text);
                $issues_found++;
            }
        }

        // 3. Meta Description Missing & Too Long/Short
        $metas = $dom->getElementsByTagName('meta');
        $has_desc = false;
        $desc_content = '';
        $has_noindex = false;

        foreach ($metas as $meta) {
            $meta_name = strtolower($meta->getAttribute('name'));
            $meta_content = trim($meta->getAttribute('content'));

            // Check for description
            if ($meta_name == 'description') {
                if (strlen($meta_content) > 0) {
                    $has_desc = true;
                    $desc_content = $meta_content;
                }
            }

            // Check for robots noindex
            if ($meta_name == 'robots') {
                if (strpos(strtolower($meta_content), 'noindex') !== false) {
                    $has_noindex = true;
                }
            }
        }

        if (!$has_desc) {
            $this->db->log_issue($batch_id, $url, 'missing_meta_desc', 'Meta description missing');
            $issues_found++;
        } else {
            // Store description for duplicate detection (always store, even if no length issues)
            $this->db->log_issue($batch_id, $url, 'meta_desc_content', $desc_content, '', '');

            // Check meta description length
            $desc_length = mb_strlen($desc_content);

            if ($desc_length == 0) {
                // This case is technically handled by !$has_desc but just in case
                $this->db->log_issue($batch_id, $url, 'missing_meta_desc', 'Meta description is empty');
                $issues_found++;
            } elseif ($desc_length <= 50) {
                $this->db->log_issue($batch_id, $url, 'meta_desc_short', 'Meta description too short (' . $desc_length . ' chars): ' . $desc_content);
                $issues_found++;
            } elseif ($desc_length > 160) {
                $this->db->log_issue($batch_id, $url, 'meta_desc_long', 'Meta description too long (' . $desc_length . ' chars): ' . $desc_content);
                $issues_found++;
            }
        }

        // Check for noindex
        if ($has_noindex) {
            $this->db->log_issue($batch_id, $url, 'page_noindex', 'Page has noindex meta tag');
            $issues_found++;
        }

        // 4. Images & Backgrounds
        $images = $dom->getElementsByTagName('img');
        $image_urls = array(); // Store unique URLs to check

        // Check alt attributes and dimensions for all img tags
        foreach ($images as $img) {
            $src = $img->getAttribute('src');
            $data_src = $img->getAttribute('data-src');
            $image_url = $src ? $src : $data_src; // Get primary image URL

            if ($image_url) {
                $resolved_url = $this->resolve_url($image_url, $url);

                // Check for missing alt attribute
                $alt = $img->getAttribute('alt');
                if (empty($alt) || trim($alt) === '') {
                    $this->db->log_issue($batch_id, $url, 'image_alt_missing', 'Image missing alt attribute', $image_url);
                    $issues_found++;
                }

                // Check for missing dimensions (width and height)
                $width = $img->getAttribute('width');
                $height = $img->getAttribute('height');
                if (empty($width) || empty($height)) {
                    $this->db->log_issue($batch_id, $url, 'image_dims_missing', 'Image missing width/height attributes', $image_url);
                    $issues_found++;
                }
            }
        }

        // Collect from <img> tags for broken/size checks
        foreach ($images as $img) {
            // Check src
            $src = $img->getAttribute('src');
            if ($src) {
                $image_urls[] = array('url' => $src, 'element' => 'img src');
            }

            // Check data-src (Lazy Loading)
            $data_src = $img->getAttribute('data-src');
            if ($data_src) {
                $image_urls[] = array('url' => $data_src, 'element' => 'img data-src');
            }

            // Check srcset
            $srcset = $img->getAttribute('srcset');
            if ($srcset) {
                $sources = explode(',', $srcset);
                foreach ($sources as $source) {
                    $source = trim($source);
                    // Split by space to get URL and descriptor
                    $parts = preg_split('/\s+/', $source);
                    if (!empty($parts[0])) {
                        $image_urls[] = array('url' => $parts[0], 'element' => 'img srcset');
                    }
                }
            }
        }

        // Collect from inline styles (Background Images)
        $xpath = new DOMXPath($dom);
        $nodes_with_style = $xpath->query('//*[@style]');
        foreach ($nodes_with_style as $node) {
            $style = $node->getAttribute('style');
            if (preg_match_all('/url\s*\(\s*[\'"]?([^\'"\)]+)[\'"]?\s*\)/i', $style, $matches)) {
                foreach ($matches[1] as $bg_url) {
                    // Skip data URIs
                    if (strpos($bg_url, 'data:') === 0)
                        continue;
                    $image_urls[] = array('url' => $bg_url, 'element' => 'background-image');
                }
            }
        }

        // Check Broken Status for ALL collected images
        $checked_images = array(); // Avoid duplicates

        foreach ($image_urls as $img_data) {
            $raw_src = $img_data['url'];

            if (in_array($raw_src, $checked_images))
                continue;
            $checked_images[] = $raw_src;

            $src = $this->resolve_url($raw_src, $url);
            if (empty($src))
                continue;

            // Check broken status
            $src_clean = strtok($src, '#');

            $args = array(
                'timeout' => 15,
                'sslverify' => false,
                'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
            );

            $img_head = wp_remote_head($src_clean, $args);

            if (is_wp_error($img_head) || wp_remote_retrieve_response_code($img_head) != 200) {
                // Try GET if HEAD fails
                if (is_wp_error($img_head) || wp_remote_retrieve_response_code($img_head) == 405 || wp_remote_retrieve_response_code($img_head) == 403) {
                    $img_head = wp_remote_get($src_clean, $args);
                }
            }

            if (is_wp_error($img_head) || wp_remote_retrieve_response_code($img_head) != 200) {
                $code = is_wp_error($img_head) ? 'Error' : wp_remote_retrieve_response_code($img_head);
                $this->db->log_issue($batch_id, $url, 'image_broken', "Image failed to load ($code) [" . $img_data['element'] . "]", $raw_src);
                $issues_found++;
            } else {
                // Check size (Internal only)
                if (strpos($src, site_url()) !== false) {
                    $size = wp_remote_retrieve_header($img_head, 'content-length');
                    if ($size && $size > 250000) { // 250KB
                        $this->db->log_issue($batch_id, $url, 'image_size_big', 'Image size > 250KB (' . round($size / 1024) . 'KB)', $raw_src);
                        $issues_found++;
                    }
                }
            }
        }

        // Log scan status
        $this->db->log_issue($batch_id, $url, 'scan_status', 'Page Scanned');

        // 5. Links
        $links = $dom->getElementsByTagName('a');
        $internal_links = array();
        $ignored_extensions = array('jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'zip', 'rar', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'mp3', 'mp4');

        foreach ($links as $link) {
            $raw_href = $link->getAttribute('href');
            if (!$raw_href || strpos($raw_href, '#') === 0 || strpos($raw_href, 'mailto:') === 0 || strpos($raw_href, 'tel:') === 0 || strpos($raw_href, 'javascript:') === 0)
                continue;

            $href = $this->resolve_url($raw_href, $url);
            $href_clean = strtok($href, '#');
            $raw_href_clean = strtok($raw_href, '#');

            // Skip social media links (they often block automated checks)
            $social_domains = array(
                'facebook.com',
                'fb.com',
                'twitter.com',
                'x.com',
                'linkedin.com',
                'instagram.com',
                'youtube.com',
                'tiktok.com',
                'pinterest.com',
                'reddit.com',
                'snapchat.com',
                'whatsapp.com',
                'telegram.org',
                'discord.com',
                'tumblr.com',
                'vimeo.com',
                'flickr.com',
                't.me',
                'wa.me'
            );

            $is_social = false;
            foreach ($social_domains as $domain) {
                if (strpos($href_clean, $domain) !== false) {
                    $is_social = true;
                    break;
                }
            }

            if ($is_social) {
                continue;
            }

            if ($this->is_internal_url($href_clean)) {
                if (strpos($href_clean, '/wp-admin/') !== false)
                    continue;
                if (strpos($href_clean, '/wp-login.php') !== false)
                    continue;
                $ext = pathinfo(wp_parse_url($href_clean, PHP_URL_PATH), PATHINFO_EXTENSION);
                if (in_array(strtolower($ext), $ignored_extensions))
                    continue;
                $internal_links[] = $href_clean;

                // Check Internal Link Status - use batch_id in cache key for fresh results per scan
                $cache_key = 'spf_link_' . substr(md5($batch_id . $href_clean), 0, 16);
                $cached_status = get_transient($cache_key);

                if ($cached_status === false) {
                    $status_info = $this->get_url_status_info($href_clean);
                    $cached_status = $status_info;
                    set_transient($cache_key, $cached_status, HOUR_IN_SECONDS);
                }

                // Log broken links or redirects
                if (isset($cached_status['is_redirect']) && $cached_status['is_redirect']) {
                    $anchor_text = trim($link->nodeValue);
                    $detail = "Link redirects (" . $cached_status['status'] . ")";
                    if (!empty($cached_status['chain'])) {
                        $detail = "Redirect chain: " . implode(' -> ', $cached_status['chain']);
                    } else {
                        $detail .= " to " . $cached_status['final_url'];
                    }
                    if (isset($cached_status['detail'])) {
                        $detail = $cached_status['detail'] . ": " . $detail;
                    }
                    $this->db->log_issue($batch_id, $url, 'link_redirect', $detail, $raw_href_clean, $anchor_text);
                    $issues_found++;
                } elseif (isset($cached_status['status']) && $cached_status['status'] != 200) {
                    $anchor_text = trim($link->nodeValue);
                    $status_code = $cached_status['status'];

                    if ($status_code == 404) {
                        $this->db->log_issue($batch_id, $url, '404_error', "Page not found (404)", $raw_href_clean, $anchor_text);
                    } else {
                        $issue_detail = "Link broken (HTTP " . $status_code . ")";
                        $this->db->log_issue($batch_id, $url, 'broken_link', $issue_detail, $raw_href_clean, $anchor_text);
                    }
                    $issues_found++;
                }
            } else {
                // Check External Links - use batch_id in cache key
                $cache_key = 'spf_ext_' . substr(md5($batch_id . $href_clean), 0, 16);
                $cached_status = get_transient($cache_key);

                if ($cached_status === false) {
                    $status_info = $this->get_url_status_info($href_clean);
                    $cached_status = $status_info;
                    set_transient($cache_key, $cached_status, HOUR_IN_SECONDS);
                }

                // Log external redirects or broken links
                if (isset($cached_status['is_redirect']) && $cached_status['is_redirect']) {
                    $anchor_text = trim($link->nodeValue);
                    $detail = "External link redirects (" . $cached_status['status'] . ")";
                    if (!empty($cached_status['chain'])) {
                        $detail = "External redirect chain: " . implode(' -> ', $cached_status['chain']);
                    } else {
                        $detail .= " to " . $cached_status['final_url'];
                    }
                    if (isset($cached_status['detail'])) {
                        $detail = $cached_status['detail'] . ": " . $detail;
                    }
                    $this->db->log_issue($batch_id, $url, 'link_redirect', $detail, $href_clean, $anchor_text);
                    $issues_found++;
                } elseif (isset($cached_status['status']) && $cached_status['status'] != 200) {
                    $anchor_text = trim($link->nodeValue);
                    $status_code = $cached_status['status'];
                    $hdrs = isset($cached_status['headers']) ? $cached_status['headers'] : array();
                    if ($status_code == 404) {
                        $this->db->log_issue($batch_id, $url, '404_error', "External link not found (404)", $href_clean, $anchor_text);
                        $issues_found++;
                    } elseif ($status_code == 403 || $status_code == 401 || $status_code == 503) {
                        $body = isset($cached_status['body']) ? $cached_status['body'] : '';
                        $is_actually_404 = false;

                        // Deep Check: Look for 404 strings in the body of the 403 page
                        if ($body) {
                            $check_body = strtolower($body);
                            if (strpos($check_body, '404') !== false || strpos($check_body, 'not found') !== false || strpos($check_body, 'page missing') !== false) {
                                $is_actually_404 = true;
                            }
                        }
                        if ($is_actually_404) {
                            $this->db->log_issue($batch_id, $url, '404_error', "External link not found (Verified 404 in 403 body)", $href_clean, $anchor_text);
                            $issues_found++;
                        } else {
                            // If it's not a verified 404, we assume it's just bot protection (Cloudflare, etc.)
                            // Per user request: If we can't crawl it definitively, skip it and don't add anywhere.
                            continue;
                        }
                    } elseif ($status_code == 0) {
                        $this->db->log_issue($batch_id, $url, 'broken_link', "External link unreachable", $href_clean, $anchor_text);
                        $issues_found++;
                    } else {
                        $issue_detail = "External link broken (HTTP " . $status_code . ")";
                        $this->db->log_issue($batch_id, $url, 'broken_link', $issue_detail, $href_clean, $anchor_text);
                        $issues_found++;
                    }
                }
            }
        }

        // 6. Deep Check: Scripts, Stylesheets, Iframes
        $deep_urls = array();

        // Scripts
        $scripts = $dom->getElementsByTagName('script');
        foreach ($scripts as $script) {
            $src = $script->getAttribute('src');
            if ($src) {
                $deep_urls[] = array('url' => $src, 'type' => 'Script');
            }
        }

        // Stylesheets
        $links_tags = $dom->getElementsByTagName('link');
        foreach ($links_tags as $link_tag) {
            $rel = strtolower($link_tag->getAttribute('rel'));
            $href = $link_tag->getAttribute('href');
            if ($href && strpos($rel, 'stylesheet') !== false) {
                $deep_urls[] = array('url' => $href, 'type' => 'Stylesheet');
            }
        }

        // Iframes
        $iframes = $dom->getElementsByTagName('iframe');
        foreach ($iframes as $iframe) {
            $src = $iframe->getAttribute('src');
            if ($src) {
                $deep_urls[] = array('url' => $src, 'type' => 'Iframe');
            }
        }

        foreach ($deep_urls as $item) {
            $raw_url = $item['url'];
            $type = $item['type'];

            // Resolve URL
            $full_url = $this->resolve_url($raw_url, $url);
            if (!$full_url)
                continue;

            $full_url_clean = strtok($full_url, '#');

            // Skip if already checked/cached (Basic optimization)
            $cache_key = 'spf_asset_' . md5($full_url_clean);
            $cached_status = get_transient($cache_key);

            if ($cached_status === false) {
                $args = array(
                    'timeout' => 15,
                    'sslverify' => false,
                    'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
                );

                $response = wp_remote_head($full_url_clean, $args);
                $status_code = 0;

                if (is_wp_error($response) || wp_remote_retrieve_response_code($response) != 200) {
                    // Retry with GET
                    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) == 405 || wp_remote_retrieve_response_code($response) == 403) {
                        $response = wp_remote_get($full_url_clean, $args);
                    }
                }

                if (!is_wp_error($response)) {
                    $status_code = wp_remote_retrieve_response_code($response);
                }

                // Cache
                set_transient($cache_key, $status_code, HOUR_IN_SECONDS);
                $cached_status = $status_code;
            }

            if ($cached_status != 200) {
                $msg = "$type broken (HTTP $cached_status)";
                if ($cached_status == 0)
                    $msg = "$type unreachable";

                // Log with specific types
                $issue_type = 'broken_link'; // Default
                if ($type === 'Script')
                    $issue_type = 'broken_js';
                if ($type === 'Stylesheet')
                    $issue_type = 'broken_css';
                if ($type === 'Iframe')
                    $issue_type = 'broken_iframe';

                $this->db->log_issue($batch_id, $url, $issue_type, $msg, $full_url);
                $issues_found++;
            }
        }

        // Check external links without target="_blank"
        $external_links_count = 0;
        $external_no_target = array();

        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            if (!$href || strpos($href, '#') === 0 || strpos($href, 'mailto:') === 0 || strpos($href, 'tel:') === 0 || strpos($href, 'javascript:') === 0)
                continue;

            $href_resolved = $this->resolve_url($href, $url);

            // Check if external
            if (!$this->is_internal_url($href_resolved)) {
                $target = $link->getAttribute('target');
                // Check if target is not _blank
                if ($target !== '_blank') {
                    $link_text = trim($link->nodeValue);
                    $this->db->log_issue($batch_id, $url, 'link_no_target', 'External link missing target="_blank"', $href_resolved, $link_text);
                    $issues_found++;
                }
            }
        }        // 7. Check for Featured Image
        $post_id = url_to_postid($url);
        if (!$post_id && rtrim($url, '/') == rtrim(home_url(), '/')) {
            $post_id = get_option('page_on_front');
        }

        if ($post_id) {
            $post_type = get_post_type($post_id);
            if (in_array($post_type, array('post', 'page'))) {
                if (!has_post_thumbnail($post_id)) {
                    $this->db->log_issue($batch_id, $url, 'missing_featured_image', 'Featured image is missing for this ' . $post_type);
                    $issues_found++;
                }
            }
        } else {
            // Check if it's a category page
            $cat_obj = false;
            $path = wp_parse_url($url, PHP_URL_PATH);
            if ($path) {
                $cat_obj = get_category_by_path($path);
            }
            if ($cat_obj) {
                // Check common ways themes/plugins store category images
                $thumb_id = get_term_meta($cat_obj->term_id, 'thumbnail_id', true); // WooCommerce/ACF
                if (!$thumb_id) {
                    $thumb_id = get_term_meta($cat_obj->term_id, 'thumbnail', true);
                }

                if (!$thumb_id) {
                    $this->db->log_issue($batch_id, $url, 'missing_featured_image', 'Category archive is missing a featured image/thumbnail');
                    $issues_found++;
                }
            }
        }

        wp_send_json_success(array(
            'links' => array_unique($internal_links),
            'issues' => $issues_found
        ));
    }

    /**
     * Helper to get URL status including redirect information
     */
    private function get_url_status_info($url)
    {
        $args = array(
            'timeout' => 15,
            'sslverify' => false,
            'redirection' => 0,
            'user-agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36',
            'headers' => array(
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.9',
                'Cache-Control' => 'no-cache',
                'Pragma' => 'no-cache',
            )
        );

        $response = wp_remote_head($url, $args);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) == 405 || wp_remote_retrieve_response_code($response) == 403 || wp_remote_retrieve_response_code($response) == 0) {
            $response = wp_remote_get($url, $args);
        }

        if (is_wp_error($response)) {
            return array('status' => 0, 'is_redirect' => false, 'headers' => array());
        }

        $code = wp_remote_retrieve_response_code($response);
        $headers = wp_remote_retrieve_headers($response);

        if ($code >= 400 && $code != 404) {
            $body = wp_remote_retrieve_body($response);
            return array('status' => $code, 'is_redirect' => false, 'headers' => $headers, 'body' => $body);
        }

        // Check for Meta Refresh in body if it's a 200 response
        if ($code == 200) {
            $body = wp_remote_retrieve_body($response);
            if (preg_match('/<meta\s+http-equiv=["\']refresh["\']\s+content=["\']\d+;\s*url=([^"\']+)["\']/i', $body, $refresh_matches)) {
                $refresh_url = trim($refresh_matches[1]);
                $resolved_refresh = $this->resolve_url($refresh_url, $url);
                return array(
                    'status' => 200,
                    'is_redirect' => true,
                    'final_url' => $resolved_refresh,
                    'detail' => 'Meta Refresh',
                    'chain' => array($url, $resolved_refresh)
                );
            }

            // Also check for Refresh Header
            $refresh_header = wp_remote_retrieve_header($response, 'refresh');
            if ($refresh_header && preg_match('/url=([^;]+)/i', $refresh_header, $header_matches)) {
                $refresh_url = trim($header_matches[1]);
                $resolved_refresh = $this->resolve_url($refresh_url, $url);
                return array(
                    'status' => 200,
                    'is_redirect' => true,
                    'final_url' => $resolved_refresh,
                    'detail' => 'Refresh Header',
                    'chain' => array($url, $resolved_refresh)
                );
            }
        }

        if ($code >= 300 && $code < 400) {
            $location = wp_remote_retrieve_header($response, 'location');
            if (!$location) {
                return array('status' => $code, 'is_redirect' => false);
            }

            $first_jump = $this->resolve_url($location, $url);
            $chain = array($url, $first_jump);
            $current_url = $first_jump;
            $final_status = $code;

            // Follow up to 3 more hops to detect chains
            for ($i = 0; $i < 3; $i++) {
                $next_res = wp_remote_head($current_url, $args);
                if (is_wp_error($next_res) || wp_remote_retrieve_response_code($next_res) == 405) {
                    $next_res = wp_remote_get($current_url, $args);
                }

                if (is_wp_error($next_res))
                    break;

                $next_code = wp_remote_retrieve_response_code($next_res);
                if ($next_code >= 300 && $next_code < 400) {
                    $next_loc = wp_remote_retrieve_header($next_res, 'location');
                    if (!$next_loc)
                        break;
                    $current_url = $this->resolve_url($next_loc, $current_url);

                    if (in_array($current_url, $chain)) {
                        // Loop detected
                        return array(
                            'status' => $code,
                            'is_redirect' => true,
                            'final_url' => $current_url,
                            'chain' => $chain,
                            'loop' => true
                        );
                    }
                    $chain[] = $current_url;
                    $final_status = $next_code;
                } else {
                    $final_status = $next_code;
                    break;
                }
            }

            return array(
                'status' => $code,
                'is_redirect' => true,
                'final_url' => $current_url,
                'final_status' => $final_status,
                'chain' => (count($chain) > 2) ? $chain : array()
            );
        }

        return array('status' => $code, 'is_redirect' => false);
    }

    private function resolve_url($rel, $base)
    {
        if (empty($rel))
            return '';
        if (wp_parse_url($rel, PHP_URL_SCHEME) != '')
            return $rel;
        if (substr($rel, 0, 2) == '//')
            return (wp_parse_url($base, PHP_URL_SCHEME) ?: 'http') . ':' . $rel;
        if ($rel[0] == '#')
            return $base . $rel;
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

    private function is_internal_url($url)
    {
        $site_url = site_url();
        $site_host_full = wp_parse_url($site_url, PHP_URL_HOST);
        $site_port = wp_parse_url($site_url, PHP_URL_PORT);
        $site_host = $site_port ? $site_host_full . ':' . $site_port : $site_host_full;
        $url_parts = wp_parse_url($url);
        $url_host_full = isset($url_parts['host']) ? $url_parts['host'] : '';
        $url_port = isset($url_parts['port']) ? $url_parts['port'] : '';

        if (!$url_host_full)
            return true; // Relative path

        $site_host = str_replace('www.', '', $site_host_full);
        $url_host = str_replace('www.', '', $url_host_full);

        if ($site_host !== $url_host)
            return false;

        // If ports are specified, they must match
        if ($site_port && $url_port && $site_port != $url_port)
            return false;

        $site_path = wp_parse_url($site_url, PHP_URL_PATH);
        if ($site_path && $site_path !== '/') {
            $url_path = wp_parse_url($url, PHP_URL_PATH);
            if (strpos($url_path, $site_path) !== 0)
                return false;
        }

        return true;
    }
}
