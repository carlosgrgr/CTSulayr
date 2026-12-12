<?php
namespace SulayrCompetition;

use ClubTriatlonSulayr\Modules\Members\MemberRoles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * «Gestor deportivo» role and sulayr_manage_calendar capability (K11).
 *
 * Permissions are always checked with the capability, never with the role.
 */
class Roles {

    public const MANAGE = 'sulayr_manage_calendar';
    public const ROLE = 'sulayr_sport_manager';

    private const VERSION = 1;
    private const VERSION_OPTION = 'sulayr_competition_roles_version';

    public function __construct() {
        // After MemberRoles (20), which creates the ranking manager role.
        add_action( 'init', [ $this, 'maybe_sync' ], 25 );
        add_filter( 'sulayr_admin_access_caps', [ $this, 'admin_access_caps' ] );
        add_filter( 'sulayr_manager_roles', [ $this, 'manager_roles' ] );
        add_filter( 'sulayr_manager_admin_url', [ $this, 'manager_admin_url' ] );
    }

    public function maybe_sync(): void {
        if ( self::VERSION !== (int) get_option( self::VERSION_OPTION ) || null === get_role( self::ROLE ) ) {
            self::sync();
        }
    }

    /**
     * Creates the role if it is missing and adds the capabilities.
     */
    public static function sync(): void {
        if ( null === get_role( self::ROLE ) ) {
            add_role( self::ROLE, __( 'Gestor deportivo', 'sulayr-competition' ), [ 'read' => true ] );
        }

        $all_found = true;
        $map = [
            'administrator' => [ self::MANAGE ],
            MemberRoles::ROLE_RANKING_MANAGER => [ self::MANAGE ],
            self::ROLE => [ 'read', 'view_admin_dashboard', self::MANAGE ],
        ];
        foreach ( $map as $name => $caps ) {
            $role = get_role( $name );
            if ( null === $role ) {
                $all_found = false;
                continue;
            }
            foreach ( $caps as $cap ) {
                if ( false === $role->has_cap( $cap ) ) {
                    $role->add_cap( $cap );
                }
            }
        }

        if ( $all_found ) {
            update_option( self::VERSION_OPTION, self::VERSION );
        }
    }

    public function admin_access_caps( array $caps ): array {
        $caps[] = self::MANAGE;

        return $caps;
    }

    public function manager_roles( array $roles ): array {
        $roles[ self::ROLE ] = __( 'Gestor deportivo', 'sulayr-competition' );

        return $roles;
    }

    /**
     * «Gestión del club» takes a sport manager to Competiciones.
     *
     * @param string $url Default destination.
     */
    public function manager_admin_url( $url ): string {
        return current_user_can( self::MANAGE ) ? Admin\Menu::url() : (string) $url;
    }
}
