<?php
namespace ClubTriatlonSulayr\Modules\Members;

use ClubTriatlonSulayr\Infrastructure\CustomFields;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServiceCatalog;
use ClubTriatlonSulayr\Modules\Members\Catalog\ServicePostType;
use ClubTriatlonSulayr\Modules\Members\Join\ReservationsSync;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Lleva a reservas los datos personales que cambian en el club (spec 22, G21).
 *
 * Nombre, apellidos, email, teléfono y DNI se copian en la ficha de nadador
 * de reservas. Su propio enganche solo salta si edita un administrador; este
 * cubre cualquier vía (ficha del socio, Mi cuenta, el perfil de WordPress).
 * Junta los cambios de la petición y sincroniza una vez por socio al final.
 */
class ReservationsProfileSync {

    /** Metas que reservas copia. */
    private const META = [ 'first_name', 'last_name', CustomFields::USER_PROFILE_PHONE, CustomFields::USER_PROFILE_DNI ];

    /** @var array<int, true> Socios pendientes de sincronizar en esta petición. */
    private static array $queue = [];

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_action( 'profile_update', [ $this, 'on_profile_update' ], 20, 2 );
        add_action( 'added_user_meta', [ $this, 'on_meta' ], 20, 3 );
        add_action( 'updated_user_meta', [ $this, 'on_meta' ], 20, 3 );
        add_action( 'shutdown', [ $this, 'flush' ] );
        add_action( 'acf/save_post', [ $this, 'on_service_saved' ], 40 );
    }

    /**
     * A service was saved: its combined price may move members in or out of
     * the reduced swimming rate (spec 26).
     *
     * @param   mixed $post_id Post.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function on_service_saved( $post_id ): void {
        if ( is_numeric( $post_id ) && ServicePostType::POST_TYPE_NAME === get_post_type( (int) $post_id ) ) {
            ServiceCatalog::flush();
            ReservationsAccess::refresh_reduced();
        }
    }

    /**
     * Cambio en la cuenta: solo importa el email.
     *
     * @param   int      $user_id  Usuario.
     * @param   \WP_User $old_user Datos anteriores.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function on_profile_update( int $user_id, $old_user ): void {
        $user = get_userdata( $user_id );
        if ( false !== $user && is_object( $old_user ) && strtolower( (string) $old_user->user_email ) !== strtolower( (string) $user->user_email ) ) {
            self::queue( $user_id );
        }
    }

    /**
     * Cambio de una meta que reservas copia.
     *
     * @param   int    $meta_id  ID de la meta.
     * @param   int    $user_id  Usuario.
     * @param   string $meta_key Meta.
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function on_meta( $meta_id, $user_id, $meta_key ): void {
        if ( in_array( (string) $meta_key, self::META, true ) ) {
            self::queue( (int) $user_id );
        }
    }

    /**
     * Sincroniza una vez cada socio de la cola.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function flush(): void {
        $ids = array_keys( self::$queue );
        self::$queue = [];
        foreach ( $ids as $user_id ) {
            clean_user_cache( $user_id );
            ReservationsSync::sync( $user_id );
        }
    }

    /**
     * Añade un deportista a la cola. Las demás cuentas no tienen ficha en reservas por esta vía.
     *
     * @param   int $user_id Usuario.
     * @return 	void
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function queue( int $user_id ): void {
        $user = get_userdata( $user_id );
        if ( false !== $user && in_array( 'athlete', (array) $user->roles, true ) ) {
            self::$queue[ $user_id ] = true;
        }
    }
}
