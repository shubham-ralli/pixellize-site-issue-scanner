<?php
defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.PropertyNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.MethodNameNotSnakeCase
// phpcs:disable WordPress.NamingConventions.ValidFunctionName.FunctionNameNotSnakeCase
// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
// phpcs:disable Generic.PHP.NoSilencedErrors.Discouraged


class SPF_DB
{
    private $table_name;

    public function __construct()
    {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'site_problem_finder';
    }

    public function get_table_name()
    {
        return $this->table_name;
    }

    public function create_table()
    {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $this->table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            batch_id varchar(50) NOT NULL,
            page_url text NOT NULL,
            issue_type varchar(50) NOT NULL,
            issue_detail text,
            element_url text,
            anchor_text text,
            crawled_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY  (id),
            KEY batch_id (batch_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    public function log_issue($batch_id, $page_url, $type, $detail, $element_url = '', $anchor_text = '')
    {
        global $wpdb;
        $wpdb->insert(
            $this->table_name,
            array(
                'batch_id' => $batch_id,
                'page_url' => $page_url,
                'issue_type' => $type,
                'issue_detail' => $detail,
                'element_url' => $element_url,
                'anchor_text' => $anchor_text,
                'crawled_at' => current_time('mysql')
            )
        );
    }

    public function delete_data_older_than($date)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        return $wpdb->query($wpdb->prepare("DELETE FROM $this->table_name WHERE crawled_at < %s", $date));
    }

    public function delete_batch($batch_id)
    {
        global $wpdb;
        return $wpdb->delete($this->table_name, array('batch_id' => $batch_id));
    }

    public function drop_table()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("DROP TABLE IF EXISTS $this->table_name");
    }

    public function empty_table()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("TRUNCATE TABLE $this->table_name");
    }
}
