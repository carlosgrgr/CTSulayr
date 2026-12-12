<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Join\MemberMailer;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Emails of the calendar (spec section 10): texts of Settings with the brand and the log of the club plugin.
 */
class Mailer {

    /**
     * Sends an email to a member, and to the guardian if there is one. Nothing is sent to members who left.
     *
     * @param string                $key          Email, e.g. «calendar_changed».
     * @param int                   $user_id      Member.
     * @param array<string, string> $placeholders Name without braces => value. The ones ending in «_html» are not escaped.
     * @return bool True if wp_mail() accepted it.
     */
    public static function send( string $key, int $user_id, array $placeholders ): bool {
        $user = get_userdata( $user_id );
        if ( false === $user || false === Roster::is_active( $user_id ) ) {
            return false;
        }

        $placeholders += [
            'nombre' => (string) get_user_meta( $user_id, 'first_name', true ) ?: $user->display_name,
            'enlace_calendario_html' => MemberMailer::button( Front\CalendarAccount::url(), __( 'Ver mi calendario', 'sulayr-competition' ) ),
        ];
        $subject = MemberMailer::fill( self::template( "email_{$key}_subject" ), $placeholders, false );
        $body = wpautop( MemberMailer::fill( self::template( "email_{$key}_body" ), $placeholders, true ) );

        return MemberMailer::send_html( $key, array_filter( [
            $user->user_email,
            (string) get_user_meta( $user_id, CustomFields::MEMBER_GUARDIAN . '_email', true ),
        ] ), $subject, $body, $user_id );
    }

    /**
     * The spec calls «{cambios_html}» what MemberMailer::fill() replaces as «{cambios}»: both work.
     */
    private static function template( string $setting ): string {
        return (string) preg_replace( '/\{([a-z_]+)_html\}/', '{$1}', (string) Settings::get( $setting ) );
    }
}
