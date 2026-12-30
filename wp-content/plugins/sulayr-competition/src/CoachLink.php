<?php
namespace SulayrCompetition;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Private link to the calendar of the coach (K56, K57). One for the whole club.
 *
 * The key is the only credential, and it is stored as it is, so that «Copiar enlace» always works.
 * The log says who creates, regenerates or disables it, never the key.
 */
class CoachLink {

    public const OPTION = 'sulayr_competition_coach_token';
    public const PATH = 'calendario-entrenador';

    /** Entity and field of the log, and its values. */
    public const LOG_FIELD = 'coach_link';
    public const CREATED = 'created';
    public const REGENERATED = 'regenerated';
    public const DISABLED = 'disabled';

    private const LENGTH = 32;

    public static function exists(): bool {
        return '' !== self::key();
    }

    /**
     * URL for the coach, or '' without a link.
     */
    public static function url(): string {
        return self::exists() ? home_url( '/' . self::PATH . '/' . self::key() . '/' ) : '';
    }

    public static function matches( string $key ): bool {
        return self::exists() && hash_equals( self::key(), $key );
    }

    /**
     * First link. It does nothing if there is one: a repeated form would break the one just sent to the coach.
     */
    public static function create(): bool {
        return false === self::exists() && self::replace( self::CREATED );
    }

    /**
     * New key: the previous link stops working.
     */
    public static function regenerate(): bool {
        return self::exists() && self::replace( self::REGENERATED );
    }

    public static function disable(): bool {
        if ( false === self::exists() ) {
            return false;
        }
        delete_option( self::OPTION );
        self::log( self::DISABLED );

        return true;
    }

    private static function replace( string $action ): bool {
        if ( false === update_option( self::OPTION, wp_generate_password( self::LENGTH, false ), false ) ) {
            return false;
        }
        self::log( $action );

        return true;
    }

    private static function key(): string {
        $key = get_option( self::OPTION, '' );

        return is_string( $key ) && self::LENGTH === strlen( $key ) ? $key : '';
    }

    private static function log( string $action ): void {
        Log::record( self::LOG_FIELD, 0, 0, 0, self::LOG_FIELD, '', $action );
    }
}
