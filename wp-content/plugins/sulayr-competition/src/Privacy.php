<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Removes the calendar data of a member (spec 9.3, P1 of the data protection spec).
 *
 * The club plugin does not fire sulayr_member_anonymize yet; this works as soon as it does.
 */
class Privacy {

    public function __construct() {
        add_action( 'sulayr_member_anonymize', [ self::class, 'erase' ] );
        // Deleting the account from the network: its marks would keep the competitions from being deleted.
        add_action( 'wpmu_delete_user', [ self::class, 'erase' ] );
    }

    /**
     * @param int $user_id Member.
     */
    public static function erase( $user_id ): void {
        $user_id = (int) $user_id;
        if ( $user_id <= 0 ) {
            return;
        }
        Marks::delete_for_user( $user_id );
        delete_user_meta( $user_id, Marks::META_EMAILS );
        IcsFeed::retire( $user_id );
    }
}
