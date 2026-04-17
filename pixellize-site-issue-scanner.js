jQuery(document).ready(function ($) {
    var queue = [];
    var crawledUrls = new Set();
    var isCrawling = false;
    var crawledCount = 0;
    var issuesCount = 0;
    var currentBatchId = '';

    // Determine which page we are on
    if ($('#spf-home-stats').length > 0) {
        loadHomeStats();
    }

    if ($('#spf-batch-select').length > 0) {
        loadBatches();
    }

    // Home Page Stats
    function loadHomeStats() {
        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_home_stats',
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    var data = response.data;
                    $('#spf-home-stats').show();

                    // Update Overview Card
                    $('#spf-last-crawl-date').text(data.last_crawl_date || 'N/A');
                    $('#spf-home-score').text(data.score);
                    $('#spf-home-total-pages').text(data.total_pages);
                    $('#spf-home-errors').text(data.errors);
                    $('#spf-home-warnings').text(data.warnings);

                    // Update Circle Color based on score
                    var borderColor = '#34a853';
                    if (data.score < 90) borderColor = '#1e8e3e';
                    if (data.score < 70) borderColor = '#f9ab00';
                    if (data.score < 50) borderColor = '#d93025';
                    $('.spf-score-circle').css('border-color', borderColor);

                    // Update Recent Activity
                    if (data.recent_batches && data.recent_batches.length > 0) {
                        $('.spf-activity-card').show();
                        var activityHtml = '';
                        data.recent_batches.forEach(function (batch) {
                            var scoreClass = 'spf-score-high';
                            if (batch.score < 70) scoreClass = 'spf-score-med';
                            if (batch.score < 50) scoreClass = 'spf-score-low';

                            activityHtml += '<li class="spf-activity-item">';
                            activityHtml += '<div>';
                            activityHtml += '<div class="spf-activity-date">' + batch.date + '</div>';
                            activityHtml += '<div style="display: flex; gap: 10px; margin-top: 4px;">';
                            activityHtml += '<span class="spf-activity-meta">' + batch.count + ' pages</span>';
                            activityHtml += '<span class="spf-activity-meta" style="color: #dc2626;">' + batch.errors + ' errors</span>';
                            activityHtml += '<span class="spf-activity-meta" style="color: #d97706;">' + batch.warnings + ' warnings</span>';
                            activityHtml += '</div>';
                            activityHtml += '</div>';
                            activityHtml += '<div class="spf-activity-score ' + scoreClass + '">Score: ' + batch.score + '</div>';
                            activityHtml += '</li>';
                        });
                        $('#spf-recent-activity-list').html(activityHtml);
                    } else {
                        $('.spf-activity-card').hide();
                    }
                }
            }
        });
    }

    // Alert Helper
    function showAlert(message, type) {
        var alertClass = 'alert-' + (type || 'info');
        var html = '<div class="alert ' + alertClass + ' alert-dismissible fade show" role="alert">' +
            '<strong>' + (type === 'success' ? 'Success!' : (type === 'danger' ? 'Error!' : 'Notice')) + '</strong> ' + message +
            '<button type="button" class="close" data-dismiss="alert" aria-label="Close">' +
            '<span aria-hidden="true">&times;</span>' +
            '</button>' +
            '</div>';
        $('#spf-alert-container').html(html);

        // Auto dismiss after 5 seconds
        setTimeout(function () {
            $('.alert').fadeOut('slow', function () { $(this).remove(); });
        }, 5000);
    }

    $(document).on('click', '.alert .close', function () {
        $(this).closest('.alert').fadeOut('slow', function () { $(this).remove(); });
    });

    // Settings Page
    $('#spf-settings-form').on('submit', function (e) {
        e.preventDefault();
        var formData = $(this).serialize();

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: formData + '&action=spf_save_settings&nonce=' + spf_vars.nonce,
            success: function (response) {
                if (response.success) {
                    showAlert('Settings saved successfully!', 'success');
                } else {
                    showAlert('Error saving settings.', 'danger');
                }
            }
        });
    });

    $('#spf-delete-all-data-btn').on('click', function (e) {
        e.preventDefault();
        if (confirm('Are you sure you want to delete ALL crawl data? This cannot be undone.')) {
            $.post(spf_vars.ajax_url, {
                action: 'spf_delete_all_data',
                nonce: spf_vars.nonce
            }, function (response) {
                if (response.success) {
                    alert('All data deleted.');
                    location.reload();
                } else {
                    showAlert('Error deleting data.', 'danger');
                }
            });
        }
    });

    function loadBatches() {
        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_crawl_batches',
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    var options = '';
                    if (response.data.length > 0) {
                        response.data.forEach(function (batch) {
                            options += '<option value="' + batch.batch_id + '">' + batch.date + ' (' + batch.count + ' pages)</option>';
                        });
                        $('#spf-batch-select').html(options);

                        // Auto-load the latest batch
                        var latestBatchId = response.data[0].batch_id;
                        $('#spf-batch-select').val(latestBatchId);
                        loadReport(latestBatchId);
                    } else {
                        $('#spf-batch-select').html('<option value="">No crawls found</option>');
                        $('#spf-no-data').show();
                        $('#spf-report-dashboard').hide();
                    }
                }
            }
        });
    }

    $(document).on('click', '#spf-start-btn', function () {
        console.log('SPF: Start button clicked');

        // Generate Batch ID
        currentBatchId = 'batch_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);

        // Fetch all URLs first
        $('#spf-start-btn').prop('disabled', true);
        $('#spf-stop-btn').prop('disabled', false);
        $('#spf-progress-area').show();
        $('#spf-status').text('Fetching URL list...');
        $('#spf-log').html('');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_all_urls',
                nonce: spf_vars.nonce
            },
            success: function (response) {
                console.log('SPF: URL fetch response', response);
                if (response.success && response.data) {
                    // Handle new response format with URLs and sitemap check
                    var urls = Array.isArray(response.data) ? response.data : (response.data.urls || []);
                    var hasSitemap = response.data.has_sitemap !== undefined ? response.data.has_sitemap : true;

                    queue = [];
                    urls.forEach(function (url) {
                        queue.push({ url: url, referrer: '' });
                    });

                    $('#spf-total-count').text(queue.length);
                    crawledUrls = new Set();
                    crawledCount = 0;
                    issuesCount = 0;
                    isCrawling = true;

                    // If no sitemap found, log it as an issue
                    if (!hasSitemap) {
                        $.post(spf_vars.ajax_url, {
                            action: 'spf_log_manual_issue',
                            issue_type: 'no_sitemap',
                            page_url: spf_vars.site_url || window.location.origin,
                            issue_detail: 'No XML sitemap found (sitemap.xml or sitemap_index.xml)',
                            batch_id: currentBatchId,
                            nonce: spf_vars.nonce
                        });
                        issuesCount++;
                    }

                    $('#spf-status').text('Starting crawl...');
                    processQueue();
                } else {
                    console.error('SPF: Error fetching URLs or invalid data format', response);
                    $('#spf-status').text('Error fetching URLs: ' + (response.data || 'Unknown error'));
                    $('#spf-start-btn').prop('disabled', false);
                }
            },
            error: function (xhr, status, error) {
                console.error('SPF: System error fetching URLs', error);
                $('#spf-status').text('System error fetching URLs');
                $('#spf-start-btn').prop('disabled', false);
            }
        });
    });

    $('#spf-stop-btn').on('click', function () {
        isCrawling = false;
        $('#spf-status').text('Stopped');
        $('#spf-start-btn').prop('disabled', false);
        $('#spf-stop-btn').prop('disabled', true);
        if ($('#spf-batch-select').length > 0) loadBatches();
        if ($('#spf-home-stats').length > 0) loadHomeStats();
    });

    function processQueue() {
        if (!isCrawling || queue.length === 0) {
            if (queue.length === 0 && isCrawling) {
                $('#spf-status').text('Completed');
                $('#spf-start-btn').prop('disabled', false);
                $('#spf-stop-btn').prop('disabled', true);
                if ($('#spf-batch-select').length > 0) loadBatches();
                if ($('#spf-home-stats').length > 0) loadHomeStats();
                showAlert('Crawl Completed! <a href="admin.php?page=spf-report" style="text-decoration: underline; font-weight: bold;">View Report</a>', 'success');
            }
            return;
        }

        var item = queue.shift();
        var url = item.url;
        var referrer = item.referrer;

        if (crawledUrls.has(url)) {
            processQueue();
            return;
        }
        crawledUrls.add(url);

        $('#spf-status').text('Crawling: ' + url);
        $('#spf-log').prepend('<div>Checking: ' + url + '</div>');

        // Update Progress Bar
        var total = parseInt($('#spf-total-count').text()) || 1;
        var progress = (crawledCount / total) * 100;
        $('#spf-crawl-progress-bar').css('width', progress + '%');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_crawl_url',
                url: url,
                referrer: referrer,
                batch_id: currentBatchId,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    crawledCount++;
                    $('#spf-crawled-count').text(crawledCount);

                    // Update Progress Bar again after success
                    var progress = (crawledCount / total) * 100;
                    $('#spf-crawl-progress-bar').css('width', progress + '%');

                    if (response.data.issues > 0) {
                        issuesCount += response.data.issues;
                        $('#spf-issues-count').text(issuesCount);
                        $('#spf-log').prepend('<div style="color:orange">Found ' + response.data.issues + ' issues on ' + url + '</div>');
                    }

                    if (response.data.links && response.data.links.length > 0) {
                        response.data.links.forEach(function (link) {
                            if (!crawledUrls.has(link)) {
                                var inQueue = queue.some(function (q) { return q.url === link; });
                                if (!inQueue) {
                                    queue.push({ url: link, referrer: url });
                                }
                            }
                        });
                        // Update total count as queue grows
                        $('#spf-total-count').text(crawledUrls.size + queue.length);
                    }
                } else {
                    if (response.data && response.data.message) {
                        $('#spf-log').prepend('<div style="color:red">' + response.data.message + '</div>');
                    }
                }
                processQueue();
            },
            error: function () {
                $('#spf-log').prepend('<div style="color:red">System error crawling ' + url + '</div>');
                processQueue();
            }
        });
    }

    // Report Tab Logic
    $('#spf-batch-select').on('change', function () {
        loadReport($(this).val());
    });

    $('#spf-refresh-report').on('click', function () {
        loadReport($('#spf-batch-select').val());
    });

    var reportData = null;
    var currentIssueType = null;

    // Details Table State
    var filteredRows = [];
    var currentPage = 1;
    var rowsPerPage = 10;
    var isGroupedView = false;

    // Summary Table State
    var summaryData = [];
    var filteredSummary = [];
    var summaryPage = 1;
    var summaryRowsPerPage = 5;

    function loadReport(batchId) {
        if (!batchId) {
            $('#spf-report-dashboard').hide();
            return;
        }

        $('#spf-report-dashboard').show();
        $('#spf-no-data').hide();
        $('#spf-issue-summary-section').show();
        $('#spf-issue-details-view').hide();

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_report_data',
                batch_id: batchId,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    reportData = response.data;
                    renderDashboard(reportData);
                }
            }
        });
    }

    function renderDashboard(data) {
        // Update Score
        var score = data.stats.score;
        $('#spf-score-val').text(score);
        $('#spf-score-bar').css('width', score + '%');

        var scoreText = 'Excellent';
        var scoreColor = '#137333';
        if (score < 90) { scoreText = 'Good'; scoreColor = '#1e8e3e'; }
        if (score < 70) { scoreText = 'Needs Improvement'; scoreColor = '#f9ab00'; }
        if (score < 50) { scoreText = 'Poor'; scoreColor = '#d93025'; }

        $('#spf-score-text').text(scoreText).css('color', scoreColor);
        $('#spf-score-bar').css('background-color', scoreColor);

        // Render Donut Chart
        renderDonutChart(data.stats);

        // Render Issue Summary Table
        prepareSummaryData(data.stats.summary);
        renderSummaryTable();
    }

    function renderDonutChart(stats) {
        var summary = stats.summary;
        var totalIssues = stats.total_issues;
        var legendHtml = '';
        var gradientParts = [];
        var currentDeg = 0;
        var colors = ['#4285f4', '#ea4335', '#fbbc04', '#34a853', '#ab47bc', '#00acc1', '#ff7043', '#9e9d24'];
        var colorIndex = 0;

        if (totalIssues === 0) {
            $('#spf-donut-chart').css('background', '#e8eaed');
            legendHtml = '<div class="spf-legend-item">No issues found</div>';
        } else {
            for (var key in summary) {
                var count = summary[key];
                var deg = (count / totalIssues) * 360;
                var color = colors[colorIndex % colors.length];
                gradientParts.push(color + ' ' + currentDeg + 'deg ' + (currentDeg + deg) + 'deg');
                currentDeg += deg;
                legendHtml += '<div class="spf-legend-item"><div class="spf-legend-dot" style="background:' + color + '"></div>' + getLabel(key) + ' (' + count + ')</div>';
                colorIndex++;
            }
            $('#spf-donut-chart').css('background', 'conic-gradient(' + gradientParts.join(', ') + ')');
        }
        $('#spf-chart-legend').html(legendHtml);
    }

    function prepareSummaryData(summary) {
        summaryData = [];
        for (var key in summary) {
            summaryData.push({
                type: key,
                count: summary[key],
                severity: getSeverity(key)
            });
        }
        filteredSummary = summaryData;
        summaryPage = 1;
    }

    function getSeverity(key) {
        var errors = ['broken_page', 'broken_link', 'image_broken', 'missing_meta_title', 'broken_js', 'broken_css', 'broken_iframe', '404_error', 'missing_meta_desc', 'missing_h1', 'multiple_h1'];
        return errors.includes(key) ? 'error' : 'warning';
    }

    function renderSummaryTable() {
        var start = (summaryPage - 1) * summaryRowsPerPage;
        var end = start + summaryRowsPerPage;
        var pageRows = filteredSummary.slice(start, end);
        var totalPages = Math.ceil(filteredSummary.length / summaryRowsPerPage) || 1;

        var html = '';
        if (pageRows.length === 0) {
            html = '<tr><td colspan="4">No issues found.</td></tr>';
        } else {
            pageRows.forEach(function (item) {
                var severityTag = '<span class="spf-tag ' + item.severity + '">' + item.severity + '</span>';
                html += '<tr>';
                html += '<td><strong>' + getLabel(item.type) + '</strong></td>';
                html += '<td>' + severityTag + '</td>';
                html += '<td>' + item.count + '</td>';
                html += '<td><button class="button button-small spf-view-details-btn" data-issue="' + item.type + '">View Details</button></td>';
                html += '</tr>';
            });
        }
        $('#spf-summary-table tbody').html(html);

        // Update Summary Pagination
        $('#spf-summary-page-info').text('Page ' + summaryPage + ' of ' + totalPages);
        $('#spf-summary-prev-page').prop('disabled', summaryPage === 1);
        $('#spf-summary-next-page').prop('disabled', summaryPage === totalPages);
    }

    // Summary Table Events
    $('#spf-summary-search').on('keyup', function () {
        var term = $(this).val().toLowerCase();
        filteredSummary = summaryData.filter(function (item) {
            return getLabel(item.type).toLowerCase().includes(term);
        });
        summaryPage = 1;
        renderSummaryTable();
    });

    $('#spf-summary-prev-page').on('click', function () {
        if (summaryPage > 1) {
            summaryPage--;
            renderSummaryTable();
        }
    });

    $('#spf-summary-next-page').on('click', function () {
        var totalPages = Math.ceil(filteredSummary.length / summaryRowsPerPage);
        if (summaryPage < totalPages) {
            summaryPage++;
            renderSummaryTable();
        }
    });

    $(document).on('click', '.spf-view-details-btn', function () {
        var issueType = $(this).data('issue');
        showIssueDetails(issueType);
    });

    function getLabel(key) {
        var labels = {
            'missing_h1': 'H1 Missing',
            'missing_meta_title': 'Meta Title Missing',
            'missing_meta_desc': 'Meta Desc Missing',
            'meta_title_short': 'Meta Title Too Short',
            'meta_title_long': 'Meta Title Too Long',
            'meta_desc_short': 'Meta Desc Too Short',
            'meta_desc_long': 'Meta Desc Too Long',
            'image_alt_missing': 'Image Alt Missing',
            'image_dims_missing': 'Image Size Missing',
            'image_broken': 'Broken Images',
            'image_size_big': 'Large Images',
            'broken_link': 'Broken Links',
            'broken_js': 'Broken JavaScript',
            'broken_css': 'Broken Stylesheets',
            'broken_iframe': 'Broken Iframes',
            'broken_page': 'Broken Pages',
            '404_error': '404 Errors',
            'link_redirect': 'Link Redirects (30x)',
            'missing_featured_image': 'Featured Image Missing'
        };
        return labels[key] || key;
    }

    function getHelpMessage(key) {
        var messages = {
            'missing_h1': '<b>How to fix:</b> Ensure every page has exactly one <code>&lt;h1&gt;</code> tag containing the main topic of the page.',
            'missing_meta_title': '<b>How to fix:</b> Add a <code>&lt;title&gt;</code> tag to the <code>&lt;head&gt;</code> section of your page. It should be concise and descriptive.',
            'missing_meta_desc': '<b>How to fix:</b> Add a <code>&lt;meta name="description" content="..."&gt;</code> tag. This summary often appears in search results.',
            'image_alt_missing': '<b>How to fix:</b> Add an <code>alt</code> attribute to your <code>&lt;img&gt;</code> tags describing the image content for accessibility and SEO.',
            'image_dims_missing': '<b>How to fix:</b> Specify <code>width</code> and <code>height</code> attributes for images to prevent layout shifts (CLS).',
            'image_broken': '<b>How to fix:</b> The image URL returns a 404 or error. Check if the file exists and the path is correct.',
            'image_size_big': '<b>How to fix:</b> Compress your images or use next-gen formats like WebP. Large images slow down your site.',
            'broken_link': '<b>How to fix:</b> A link on this page points to a non-existent URL. Update or remove the link.',
            'broken_js': '<b>How to fix:</b> The JavaScript file could not be loaded. Check if the file exists, permissions are correct, or the external server is reachable.',
            'broken_css': '<b>How to fix:</b> The Stylesheet file could not be loaded. Check the URL and ensure the file exists.',
            'broken_iframe': '<b>How to fix:</b> The embedded iframe content is unreachable. Check the source URL.',
            'broken_page': '<b>How to fix:</b> This page itself returned an error (e.g., 404, 500). Check the URL or server logs.',
            '404_error': '<b>How to fix:</b> The page or link was not found. Check if the URL is correct or if the page has been moved.',
            'link_redirect': '<b>How to fix:</b> These links redirect to another URL (301/302/etc). Update the link to point directly to the final destination to improve performance.',
            'meta_title_short': '<b>How to fix:</b> Your title is under 30 characters. Recommended length is 50-60 characters. Add more descriptive keywords while keeping it natural.',
            'meta_title_long': '<b>How to fix:</b> Your title is over 60 characters and may be truncated in search results. Shorten it to the most important keywords.',
            'meta_desc_short': '<b>How to fix:</b> Your description is under 120 characters. A good description is between 120-160 characters and summarizes the page content.',
            'meta_desc_long': '<b>How to fix:</b> Your description is over 160 characters and will likely be cut off by search engines. Focus on a concise summary.',
            'missing_featured_image': '<b>How to fix:</b> A featured image is missing. Go to the page/post editor and set a featured image in the sidebar to improve SEO and social sharing appearances.'
        };
        return messages[key] || 'Review the issues below.';
    }


    $(document).on('click', '.spf-show-more-sources', function (e) {
        e.preventDefault();
        var targetClass = $(this).data('target');
        $('.' + targetClass).show();
        $(this).parent().hide(); // Hide the "Show all" link
    });

    $('#spf-back-to-summary').on('click', function () {
        $('#spf-issue-details-view').hide();
        $('#spf-issue-summary-section').show();
    });

    var viewMode = 'default'; // 'grouped', 'page', 'element'
    var currentBatchId = null;

    function showIssueDetails(issueType) {
        currentIssueType = issueType;
        $('#spf-issue-summary-section').hide();
        $('#spf-issue-details-view').show();
        $('#spf-detail-title').text(getLabel(issueType));
        $('#spf-issue-help-msg').html(getHelpMessage(issueType));

        // Reset Search & Pagination
        $('#spf-table-search').val('');
        currentPage = 1;
        currentBatchId = $('#spf-batch-select').val();

        // Determine View Mode & Headers
        if (issueType === 'image_size_big') {
            viewMode = 'grouped';
            $('#spf-details-table thead tr').html('<th style="width:50px;">#</th><th>Image URL</th><th>Page URLs</th><th>Issue Details</th>');
        } else if (['image_broken', 'image_dims_missing', 'image_alt_missing'].includes(issueType)) {
            viewMode = 'grouped';
            $('#spf-details-table thead tr').html('<th>Image URL</th><th>Details</th><th>Used on Pages</th><th>Action</th>');
        } else if (['broken_link', '404_error', 'broken_js', 'broken_css', 'broken_iframe', 'link_redirect'].includes(issueType)) {
            viewMode = 'grouped';
            if (issueType === 'link_redirect') {
                $('#spf-details-table thead tr').html('<th>Source Link</th><th>Details</th><th>Redirect To</th><th>Occurrences</th><th>Source Pages</th><th>Action</th>');
            } else {
                $('#spf-details-table thead tr').html('<th>Asset / Link URL</th><th>Details</th><th>Occurrences</th><th>Source Pages</th><th>Action</th>');
            }
        } else if (['missing_h1', 'broken_page'].includes(issueType)) {
            viewMode = 'page';
            $('#spf-details-table thead tr').html('<th>Page URL</th><th>Issue Detail</th>');
        } else if (['missing_meta_desc', 'meta_desc_short', 'meta_desc_long', 'missing_meta_title', 'meta_title_short', 'meta_title_long'].includes(issueType)) {
            viewMode = 'page';
            $('#spf-details-table thead tr').html('<th>Page URL</th><th>Issue Detail</th><th>Action</th>');
        } else if (issueType === 'link_no_target') {
            viewMode = 'element';
            $('#spf-details-table thead tr').html('<th>Link URL</th><th>Link Text</th><th>Used on Page</th><th>Action</th>');
        } else {
            viewMode = 'element';
            $('#spf-details-table thead tr').html('<th>Source Page</th><th>Issue Detail</th><th>Element URL</th><th>Anchor/Alt Text</th>');
        }

        loadTableData();
    }

    function loadTableData() {
        var term = $('#spf-table-search').val();
        var colCount = $('#spf-details-table thead th').length || 4;

        // Show loading state
        $('#spf-details-table tbody').html('<tr><td colspan="' + colCount + '" style="text-align:center;">Loading...</td></tr>');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_report_html',
                batch_id: currentBatchId,
                issue_type: currentIssueType,
                page: currentPage,
                search: term,
                view_mode: viewMode,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    $('#spf-details-table tbody').html(response.data.html);

                    // Update Pagination
                    var pagination = response.data.pagination;
                    $('#spf-page-info').text('Page ' + pagination.current_page + ' of ' + pagination.total_pages);
                    $('#spf-prev-page').prop('disabled', pagination.current_page <= 1);
                    $('#spf-next-page').prop('disabled', pagination.current_page >= pagination.total_pages);

                    // Update current page if server adjusted it
                    currentPage = pagination.current_page;
                } else {
                    $('#spf-details-table tbody').html('<tr><td colspan="4">Error loading data.</td></tr>');
                }
            },
            error: function () {
                $('#spf-details-table tbody').html('<tr><td colspan="4">Error loading data.</td></tr>');
            }
        });
    }

    // Replace Modal Logic
    var replaceModal = $('#spf-replace-modal');
    var findInput = $('#spf-find-input');
    var replaceInput = $('#spf-replace-input');
    var replaceBar = $('#spf-replace-bar');
    var replaceStatus = $('#spf-replace-status');
    var replaceProgress = $('#spf-replace-progress');

    $(document).on('click', '.spf-review-replace-btn', function (e) {
        e.preventDefault();
        var url = $(this).data('url');
        findInput.val(url);
        replaceInput.val('');
        replaceProgress.hide();
        replaceBar.css('width', '0%');
        replaceStatus.text('Processing...');
        replaceModal.show();
    });

    // Handler for Find & Replace button in 404 errors table
    $(document).on('click', '.spf-replace-btn', function (e) {
        e.preventDefault();
        var url = $(this).data('find-url');
        findInput.val(url);
        replaceInput.val('');
        replaceProgress.hide();
        replaceBar.css('width', '0%');
        replaceStatus.text('Processing...');
        replaceModal.show();
    });

    $('.spf-close-modal, #spf-cancel-replace').on('click', function () {
        replaceModal.hide();
        $('#spf-meta-modal').hide();
    });

    $('#spf-confirm-replace').on('click', function () {
        var findUrl = findInput.val();
        var replaceUrl = replaceInput.val();

        if (!replaceUrl) {
            alert('Please enter a replacement URL.');
            return;
        }

        if (!confirm('Are you sure you want to replace all occurrences of this URL? This cannot be undone.')) {
            return;
        }

        replaceProgress.show();
        replaceBar.css('width', '50%');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_replace_content',
                find_url: findUrl,
                replace_url: replaceUrl,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                replaceBar.css('width', '100%');
                if (response.success) {
                    replaceStatus.text('Success! Replaced ' + response.data.updated + ' occurrences.');
                    setTimeout(function () {
                        replaceModal.hide();
                        loadTableData(); // Refresh table
                    }, 1500);
                } else {
                    replaceStatus.text('Error: ' + response.data);
                    replaceBar.css('background-color', '#d93025');
                }
            },
            error: function () {
                replaceBar.css('width', '100%');
                replaceBar.css('background-color', '#d93025');
                replaceStatus.text('Server Error.');
            }
        });
    });

    // Close modal if clicking outside
    $(window).on('click', function (e) {
        if ($(e.target).is(replaceModal)) {
            replaceModal.hide();
        }
        if ($(e.target).is(metaModal)) {
            metaModal.hide();
        }
    });

    // ===== Unified SPF Meta Modal Logic =====
    var metaModal = $('#spf-meta-modal');
    var metaModalTitle = $('#spf-meta-modal-title');
    var metaModalPageUrl = $('#spf-meta-modal-page-url');
    var metaModalLabel = $('#spf-meta-modal-label');
    var metaModalTitleInput = $('#spf-meta-modal-title-input');
    var metaModalDescInput = $('#spf-meta-modal-desc-input');
    var metaModalCharCount = $('#spf-meta-modal-char-count');
    var metaModalColorBar = $('#spf-meta-modal-color-bar');
    var metaModalHelp = $('#spf-meta-modal-help');
    var metaModalSaveBtn = $('#spf-meta-modal-save');
    var currentMetaMode = ''; // 'title' or 'desc'

    // Open Modal for Meta Description
    $(document).on('click', '.spf-add-desc-btn', function (e) {
        e.preventDefault();
        var pageUrl = $(this).data('page-url');
        var currentVal = $(this).data('current-val') || '';
        currentMetaMode = 'desc';

        // Setup UI
        metaModalTitle.text('Add/Edit Meta Description');
        metaModalLabel.text('Meta Description:');
        metaModalPageUrl.val(pageUrl);
        metaModalTitleInput.hide();

        // Pre-fill with passed value if available, else show loading
        metaModalDescInput.show().val(currentVal ? currentVal : 'Loading...');
        if (currentVal) {
            updateMetaModalCount(currentVal.length);
        }

        metaModalHelp.text('Recommended length: 120-160 characters.');
        metaModalSaveBtn.prop('disabled', true).html('<span class="dashicons dashicons-saved" style="margin-top:4px;"></span> Save Description');

        metaModal.show();

        // Fetch current desc
        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_meta_desc',
                page_url: pageUrl,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    var currentDesc = response.data.meta_desc || '';
                    metaModalDescInput.val(currentDesc);
                    updateMetaModalCount(currentDesc.length);
                    metaModalSaveBtn.prop('disabled', false);
                } else {
                    metaModalDescInput.val('');
                    updateMetaModalCount(0);
                    metaModalSaveBtn.prop('disabled', false);
                }
            },
            error: function () {
                metaModalDescInput.val('');
                updateMetaModalCount(0);
                metaModalSaveBtn.prop('disabled', false);
            }
        });
    });

    // Open Modal for Meta Title
    $(document).on('click', '.spf-add-title-btn', function (e) {
        e.preventDefault();
        var pageUrl = $(this).data('page-url');
        var currentVal = $(this).data('current-val') || '';
        currentMetaMode = 'title';

        // Setup UI
        metaModalTitle.text('Add/Edit Meta Title');
        metaModalLabel.text('Meta Title:');
        metaModalPageUrl.val(pageUrl);
        metaModalDescInput.hide();

        // Pre-fill with passed value if available, else show loading
        metaModalTitleInput.show().val(currentVal ? currentVal : 'Loading...');
        if (currentVal) {
            updateMetaModalCount(currentVal.length);
        }

        metaModalHelp.text('Recommended length: 50-60 characters.');
        metaModalSaveBtn.prop('disabled', true).html('<span class="dashicons dashicons-saved" style="margin-top:4px;"></span> Save Title');

        metaModal.show();

        // Fetch current title
        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_get_meta_title',
                page_url: pageUrl,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    var currentTitle = response.data.meta_title || '';
                    metaModalTitleInput.val(currentTitle);
                    updateMetaModalCount(currentTitle.length);
                    metaModalSaveBtn.prop('disabled', false);
                } else {
                    metaModalTitleInput.val('');
                    updateMetaModalCount(0);
                    metaModalSaveBtn.prop('disabled', false);
                }
            },
            error: function () {
                metaModalTitleInput.val('');
                updateMetaModalCount(0);
                metaModalSaveBtn.prop('disabled', false);
            }
        });
    });

    // Input Events
    metaModalTitleInput.on('input', function () {
        updateMetaModalCount($(this).val().length);
    });
    metaModalDescInput.on('input', function () {
        updateMetaModalCount($(this).val().length);
    });

    function updateMetaModalCount(count) {
        metaModalCharCount.text(count + ' chars');
        var color = '#dcdcde';

        if (currentMetaMode === 'title') {
            if (count > 0) {
                if (count < 50) color = '#f9ab00'; // Yellow
                else if (count <= 60) color = '#34a853'; // Green
                else color = '#d93025'; // Red
            }
        } else {
            if (count === 0) {
                color = '#d93025'; // Red for missing
            } else if (count <= 50) {
                color = '#f9ab00'; // Yellow for short
            } else if (count <= 160) {
                color = '#34a853'; // Green for good
            } else if (count <= 180) {
                color = '#f9ab00'; // Yellow for long
            } else {
                color = '#d93025'; // Red for truncated risk
            }
        }
        metaModalColorBar.css('background-color', color);
        metaModalCharCount.css('color', color === '#dcdcde' ? '#666' : color);
    }

    // Save Button
    metaModalSaveBtn.on('click', function () {
        var pageUrl = metaModalPageUrl.val();
        var $btn = $(this);
        var originalHtml = $btn.html();

        $btn.prop('disabled', true).text('Saving...');

        var ajaxData = {
            nonce: spf_vars.nonce,
            page_url: pageUrl
        };

        if (currentMetaMode === 'title') {
            ajaxData.action = 'spf_save_meta_title';
            ajaxData.meta_title = metaModalTitleInput.val();
        } else {
            ajaxData.action = 'spf_save_meta_desc';
            ajaxData.meta_desc = metaModalDescInput.val();
        }

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: ajaxData,
            success: function (response) {
                if (response.success) {
                    alert('Saved successfully!');
                    metaModal.hide();
                    if (typeof loadTableData === 'function') loadTableData();
                    else location.reload();
                } else {
                    alert('Error: ' + response.data);
                    $btn.prop('disabled', false).html(originalHtml);
                }
            },
            error: function () {
                alert('Server Error.');
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });


    // Handle Remove Noindex Button
    $(document).on('click', '.spf-remove-noindex-btn', function (e) {
        e.preventDefault();
        var pageUrl = $(this).data('page-url');
        var $btn = $(this);
        var originalHtml = $btn.html();

        if (!confirm('Are you sure you want to remove the noindex tag from this page? This will make it indexable by search engines.')) {
            return;
        }

        $btn.prop('disabled', true).html('Noindex');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_remove_noindex',
                page_url: pageUrl,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    alert('Success! ' + response.data);
                    // Reload the table to reflect changes
                    if (typeof loadTableData === 'function') {
                        loadTableData();
                    } else {
                        location.reload();
                    }
                } else {
                    alert('Error: ' + response.data);
                    $btn.prop('disabled', false).html(originalHtml);
                }
            },
            error: function () {
                alert('Server Error. Please try again.');
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });


    // Search & Pagination Logic
    var searchTimeout;
    $('#spf-table-search').on('keyup', function () {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(function () {
            currentPage = 1;
            loadTableData();
        }, 300); // Debounce search
    });

    $('#spf-prev-page').on('click', function () {
        if (currentPage > 1) {
            currentPage--;
            loadTableData();
        }
    });

    $('#spf-next-page').on('click', function () {
        // We rely on the disabled state, but double check
        if (!$(this).prop('disabled')) {
            currentPage++;
            loadTableData();
        }
    });

    // Delete Batch
    $('#spf-delete-batch-btn').on('click', function () {
        var batchId = $('#spf-batch-select').val();
        if (!batchId) {
            showAlert('Please select a crawl to delete.', 'warning');
            return;
        }
        if (!confirm('Are you sure you want to delete this crawl report?')) return;

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_delete_single_report',
                batch_id: batchId,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    showAlert('Report deleted.', 'success');
                    loadBatches();
                    $('#spf-report-dashboard').hide();
                    $('#spf-batch-select').val('');
                } else {
                    showAlert('Error: ' + response.data, 'danger');
                }
            }
        });
    });

    // Settings Page: Delete Single Report
    $(document).on('click', '.spf-delete-report-btn', function (e) {
        e.preventDefault();
        var batchId = $(this).data('batch-id');
        var date = $(this).data('date');

        if (!confirm('Are you sure you want to delete the report from ' + date + '?')) {
            return;
        }

        var $btn = $(this);
        var originalText = $btn.text();
        $btn.prop('disabled', true).text('Deleting...');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_delete_single_report',
                batch_id: batchId,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    // Remove the row
                    $btn.closest('tr').fadeOut(400, function () {
                        $(this).remove();
                        // Optionally reload if empty to show empty state, or just let it be
                        if ($('.spf-delete-report-btn').length === 0) {
                            location.reload();
                        }
                    });
                } else {
                    alert('Error: ' + (response.data || 'Unknown error'));
                    $btn.prop('disabled', false).text(originalText);
                }
            },
            error: function () {
                alert('System error. Please try again.');
                $btn.prop('disabled', false).text(originalText);
            }
        });
    });

    // Settings Page: Delete All Reports
    $('#spf-delete-all-reports-btn').on('click', function (e) {
        e.preventDefault();
        if (!confirm('Are you sure you want to delete ALL crawl reports? This cannot be undone.')) {
            return;
        }

        var $btn = $(this);
        var originalText = $btn.text();
        $btn.prop('disabled', true).text('Deleting...');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_delete_all_reports',
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    alert('All reports deleted successfully.');
                    location.reload();
                } else {
                    alert('Error: ' + (response.data || 'Unknown error'));
                    $btn.prop('disabled', false).text(originalText);
                }
            },
            error: function () {
                alert('System error. Please try again.');
                $btn.prop('disabled', false).text(originalText);
            }
        });
    });

    // Settings Tab
    $('#spf-delete-btn').on('click', function () {
        var date = $('#spf-delete-date').val();
        if (!date) {
            showAlert('Please select a date', 'warning');
            return;
        }
        if (!confirm('Are you sure you want to delete data older than ' + date + '?')) return;

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_delete_data',
                date: date,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    showAlert('Data deleted.', 'success');
                    if ($('#spf-batch-select').length > 0) loadBatches();
                } else {
                    showAlert('Error: ' + response.data, 'danger');
                }
            }
        });
    });
    // Fix Image Dimensions
    $(document).on('click', '.spf-fix-dims-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var imageUrl = $btn.data('image-url');

        if (!imageUrl) {
            alert('Error: Image URL not found.');
            return;
        }

        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="dashicons dashicons-update dashicons-spin" style="margin-top:3px;"></span> Fix Dimensions');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_fix_image_dims',
                image_url: imageUrl,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    alert(response.data);
                    // Reload table if it exists
                    if (typeof loadTableData === 'function') {
                        loadTableData();
                    } else {
                        location.reload();
                    }
                } else {
                    alert('Error: ' + response.data);
                    $btn.prop('disabled', false).html(originalHtml);
                }
            },
            error: function () {
                alert('System error. Please try again.');
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });

    // Fix Link Target (Add target="_blank")
    $(document).on('click', '.spf-fix-link-target-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var pageUrl = $btn.data('page-url');
        var linkUrl = $btn.data('link-url');

        if (!pageUrl || !linkUrl) {
            alert('Error: Missing parameters.');
            return;
        }

        var originalHtml = $btn.html();
        $btn.prop('disabled', true).html('<span class="dashicons dashicons-update dashicons-spin" style="margin-top:3px;"></span> Fixing...');

        $.ajax({
            url: spf_vars.ajax_url,
            type: 'POST',
            data: {
                action: 'spf_fix_link_target',
                page_url: pageUrl,
                link_url: linkUrl,
                nonce: spf_vars.nonce
            },
            success: function (response) {
                if (response.success) {
                    alert(response.data);
                    // Reload table
                    if (typeof loadTableData === 'function') {
                        loadTableData();
                    } else {
                        location.reload();
                    }
                } else {
                    alert('Error: ' + response.data);
                    $btn.prop('disabled', false).html(originalHtml);
                }
            },
            error: function () {
                alert('System error. Please try again.');
                $btn.prop('disabled', false).html(originalHtml);
            }
        });
    });

    $(document).on('click', '.spf-set-fi-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var pageUrl = $btn.data('page-url');

        if (typeof wp === 'undefined' || !wp.media) {
            alert('WordPress media library is not loaded. Please refresh the page.');
            return;
        }

        var frame = wp.media({
            title: 'Select or Upload Featured Image',
            button: {
                text: 'Use as Featured Image'
            },
            multiple: false
        });

        frame.on('select', function () {
            var attachment = frame.state().get('selection').first().toJSON();
            var originalHtml = $btn.html();
            $btn.prop('disabled', true).html('Setting...');

            $.ajax({
                url: spf_vars.ajax_url,
                type: 'POST',
                data: {
                    action: 'spf_set_featured_image',
                    page_url: pageUrl,
                    image_id: attachment.id,
                    nonce: spf_vars.nonce
                },
                success: function (response) {
                    if (response.success) {
                        alert(response.data);
                        if (typeof loadTableData === 'function') {
                            loadTableData();
                        } else {
                            location.reload();
                        }
                    } else {
                        alert('Error: ' + response.data);
                        $btn.prop('disabled', false).html(originalHtml);
                    }
                },
                error: function () {
                    alert('System error.');
                    $btn.prop('disabled', false).html(originalHtml);
                }
            });
        });

        frame.open();
    });

});
