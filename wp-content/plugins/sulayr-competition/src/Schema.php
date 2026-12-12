<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Tables of the calendar (spec 3.2 and 3.3). Raise VERSION when one changes; dbDelta keeps the data.
 */
class Schema {

    public const VERSION = 1;
    public const VERSION_OPTION = 'sulayr_competition_db_version';

    public const MARKS = 'sulayr_competition_marks';
    public const LOG = 'sulayr_competition_log';

    public function __construct() {
        add_action( 'init', [ $this, 'maybe_install' ], 5 );
    }

    public static function table( string $table ): string {
        global $wpdb;

        return $wpdb->prefix . $table;
    }

    public function maybe_install(): void {
        if ( self::VERSION !== (int) get_option( self::VERSION_OPTION ) ) {
            self::install();
        }
    }

    public static function install(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $marks = self::table( self::MARKS );
        $log = self::table( self::LOG );

        dbDelta( "CREATE TABLE {$marks} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  competition_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  origin varchar(10) NOT NULL DEFAULT 'athlete',
  club_type varchar(10) NOT NULL DEFAULT '',
  priority char(1) NOT NULL DEFAULT '',
  athlete_priority char(1) NOT NULL DEFAULT '',
  athlete_had_mark tinyint(1) unsigned NOT NULL DEFAULT 0,
  note varchar(255) NOT NULL DEFAULT '',
  registered tinyint(1) unsigned NOT NULL DEFAULT 0,
  outcome varchar(10) NOT NULL DEFAULT '',
  outcome_by bigint(20) unsigned NOT NULL DEFAULT 0,
  outcome_at datetime DEFAULT NULL,
  deadline_notice_early_at datetime DEFAULT NULL,
  deadline_notice_day_at datetime DEFAULT NULL,
  result_notice_at datetime DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_at datetime DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY competition_user (competition_id,user_id),
  KEY user_id (user_id)
) $charset;" );

        dbDelta( "CREATE TABLE {$log} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  entity varchar(20) NOT NULL,
  entity_id bigint(20) unsigned NOT NULL DEFAULT 0,
  competition_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  field varchar(64) NOT NULL,
  old_value text NOT NULL,
  new_value text NOT NULL,
  note varchar(255) NOT NULL DEFAULT '',
  author_id bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY competition_id (competition_id),
  KEY user_id (user_id),
  KEY author_id (author_id)
) $charset;" );

        update_option( self::VERSION_OPTION, self::VERSION );
    }
}
