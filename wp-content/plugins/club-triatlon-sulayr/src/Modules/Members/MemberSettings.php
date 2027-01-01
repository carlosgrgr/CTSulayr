<?php
namespace ClubTriatlonSulayr\Modules\Members;

use ClubTriatlonSulayr\Modules\Members\Admin\MembersMenu;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Página «Socios → Ajustes» (spec §4.4).
 *
 * Página de opciones de ACF con post_id POST_ID: cada campo se guarda en la
 * opción «sulayr_members_<nombre>». get() devuelve el valor por defecto
 * cuando el campo está vacío, para que todo funcione sin configurar nada.
 */
class MemberSettings {

    public const POST_ID = 'sulayr_members';
    public const PAGE_SLUG = 'sulayr-socios-ajustes';

    /** Valores por defecto de los campos simples y de las listas. */
    private const DEFAULTS = [
        'member_types' => [
            [ 'key' => 'normal', 'label' => 'Normal' ],
            [ 'key' => 'junta', 'label' => 'Junta directiva' ],
        ],
        'enrollment_fee' => 20,
        'enrollment_fee_return' => 10,
        'enrollment_promotions' => [],
        'notice_days' => 5,
        'season_end' => '',
        'join_rate_limit' => 3,
        'join_form_intro' => '<p>Rellena este formulario para hacerte socio/a del club. Revisaremos tu solicitud y te escribiremos por email cuando esté aprobada.</p>',
        'join_success_message' => '<p>¡Gracias! Hemos recibido tu solicitud. Te escribiremos por email cuando la revisemos.</p>',
        'penalty_amount' => 2,
        'penalty_day' => 20,
        'receipts_day' => 1,
        'receipt_email_enabled' => false,
        'receipts_first_month' => '',
        'payment_methods' => [
            [ 'label' => 'SportEasy' ],
            [ 'label' => 'Bizum' ],
            [ 'label' => 'Efectivo' ],
        ],
        'receipt_footer' => 'Recibo de cuota de socio. No es una factura.',
        'receipt_concept_service' => '{servicio}',
        'receipt_concept_prorated' => '{servicio} ({dias} de {dias_mes} días)',
        'receipt_concept_bonus' => 'Bonificación {tipo}',
        'receipt_concept_enrollment' => 'Matrícula',
        'receipt_concept_subsidy' => 'Subvención: {motivo}',
        'receipt_concept_penalty' => 'Penalización por retraso',
        'receipt_concept_correction' => 'Corrección del recibo {numero}',
        'wallet_concept_receipt' => 'Pago del recibo {numero}',
        'wallet_concept_refund' => 'Devolución del pago del recibo {numero}',
        'wallet_concept_board' => 'Retribución de la junta de {mes}',
        'wallet_concept_correction' => 'Corrección del recibo {numero}',
        'coach_emails' => '',
        'club_email' => 'clubtriatlonsulayr@gmail.com',
        'club_name' => 'Club Triatlón Sulayr',
        'club_cif' => '',
        'club_address' => '',
        'club_logo' => 0,
        'whatsapp_link' => '',
        'retention_rejected_days' => 30,
        'retention_pending_days' => 60,
        'retention_former_years' => 6,
        'retention_tpv_response_months' => 18,
        'retention_documents_months' => 12,
        'welcome_items' => [
            [ 'label' => 'Camiseta' ],
            [ 'label' => 'Pantalón' ],
            [ 'label' => 'Gorro de natación' ],
            [ 'label' => 'Bidón' ],
        ],
        'steps_join' => [
            [ 'label' => 'Dar de alta en SportEasy' ],
            [ 'label' => 'Añadir a la comunidad de WhatsApp' ],
            [ 'label' => 'Bienvenida dada' ],
        ],
        'steps_change' => [
            [ 'label' => 'Actualizar importe en SportEasy' ],
        ],
        'steps_leave' => [
            [ 'label' => 'Dar de baja en SportEasy' ],
            [ 'label' => 'Quitar de la comunidad de WhatsApp' ],
        ],
        'reject_reasons' => [],
        'email_welcome_subject' => '¡Bienvenido/a al Club Triatlón Sulayr, {nombre}!',
        'email_welcome_body' => "<p>Hola {nombre}:</p>\n<p>Ya eres socio/a del Club Triatlón Sulayr con el número {numero_socio}. Tu alta cuenta desde el {fecha_alta}.</p>\n<p>Crea tu contraseña para entrar en Mi cuenta:</p>\n<p>{enlace_contrasena}</p>\n<p>Únete a la comunidad de WhatsApp del club: {enlace_whatsapp}</p>\n{bloques_servicios}\n<p>¡Nos vemos entrenando!</p>",
        'email_rejected_subject' => 'Tu solicitud de alta en el Club Triatlón Sulayr',
        'email_rejected_body' => "<p>Hola {nombre}:</p>\n<p>No hemos podido aprobar tu solicitud de alta. Motivo: {motivo}</p>\n<p>Si tienes dudas, responde a este email.</p>",
        'email_request_club_subject' => 'Nueva solicitud: {tipo} de {nombre_completo}',
        'email_request_club_body' => "<p>Hay una nueva solicitud de {tipo} de {nombre_completo}.</p>\n<p>{resumen}</p>\n<p>{enlace}</p>",
        // Documents uploaded by the member (SPEC-DOCUMENTOS §14).
        'email_member_document_subject' => '{nombre_completo} ha subido un documento',
        'email_member_document_body' => "<p>{nombre_completo} ha subido un documento a su área de socio.</p>\n<p>Puedes verlo en su ficha, en «Documentos del socio».</p>\n<p>{enlace}</p>",
        'consent_documentos_text' => 'He leído quién puede ver este documento y acepto que el club lo guarde y lo consulte para gestionar mi relación como socio. Si contiene datos de salud, doy mi consentimiento explícito para que el club los trate con el fin de comprobar mi aptitud para competir.',
        'consent_documentos_version' => '1',
        'documents_privacy_notice' => '<p><strong>Protección de datos.</strong> Responsable: Club Triatlón Sulayr. Guardamos el documento para gestionar tu relación con el club y, si contiene datos de salud, para saber si eres apto o apta para competir. Se borra cuando tú lo borras o, como máximo, un año después de tu baja. Puedes retirar tu consentimiento borrando el documento, y ejercer tus derechos en clubtriatlonsulayr@gmail.com. Más información en la <a href="{url_privacidad}">política de privacidad</a>.</p>',
        'email_change_result_subject' => 'Tu solicitud en el Club Triatlón Sulayr',
        'email_change_result_body' => "<p>Hola {nombre}:</p>\n<p>Tu solicitud de {tipo} ha sido {resultado}. {detalle}</p>\n<p>Tus servicios: {servicios}. Cuota mensual: {cuota}.</p>",
        'email_leave_subject' => 'Confirmación de baja en el Club Triatlón Sulayr',
        'email_leave_body' => "<p>Hola {nombre}:</p>\n<p>Confirmamos tu baja en el club con fecha {fecha_efectiva}. ¡Gracias por estos años con nosotros!</p>",
        // Servicios que solo asigna un gestor (spec 21, S11).
        'email_service_assigned_subject' => 'Ya formas parte de {servicio} del Club Triatlón Sulayr',
        'email_service_assigned_body' => "<p>Hola {nombre}:</p>\n<p>El club te ha incluido en {servicio} desde el {fecha_efectiva}. Desde ese mes, tu recibo mensual incluirá {servicio}: {precio} al mes.</p>\n{otros_servicios}\n<p>Lo verás en Mi cuenta → Mis cuotas. Si tienes dudas, responde a este email.</p>",
        'email_service_removed_subject' => 'Fin de {servicio} en el Club Triatlón Sulayr',
        'email_service_removed_body' => "<p>Hola {nombre}:</p>\n<p>Dejas de estar en {servicio} desde el {fecha_efectiva}. Desde ese mes, tu recibo mensual ya no lo incluirá.</p>\n{otros_servicios}\n<p>Si tienes dudas, responde a este email.</p>",
        'email_service_change_cancelled_subject' => 'Cambio anulado: {servicio}',
        'email_service_change_cancelled_body' => "<p>Hola {nombre}:</p>\n<p>El club ha anulado {cambio} en {servicio} que te anunciamos para el {fecha_efectiva}. Tus servicios y tu recibo mensual siguen como estaban.</p>\n<p>Si tienes dudas, responde a este email.</p>",
        'email_coach_subject' => 'Deportistas con plan de entrenamiento',
        'email_coach_body' => "<p>Listado actualizado de deportistas con plan de entrenamiento:</p>\n{listado}",
        'email_receipt_subject' => 'Tu recibo de {mes} del Club Triatlón Sulayr',
        'email_receipt_body' => "<p>Hola {nombre}:</p>\n<p>Ya tienes tu recibo {numero} de {mes}: {total}.</p>\n<p>Tienes el detalle y el PDF en Mi cuenta → Mis recibos.</p>\n<p>{enlace_mis_recibos}</p>",
        'email_wallet_movement_subject' => 'Nuevo movimiento en tu monedero: {importe}',
        'email_wallet_movement_body' => "<p>Hola {nombre}:</p>\n<p>Hemos apuntado un {tipo} en tu monedero del club:</p>\n<p><strong>Concepto:</strong> {concepto}<br><strong>Importe:</strong> {importe}<br><strong>Fecha:</strong> {fecha}</p>\n<p>Tu saldo actual es de <strong>{saldo}</strong>.</p>\n{estado_recibo}\n<p>Puedes ver todos tus movimientos en Mi cuenta → Mi monedero.</p>\n<p>{enlace_mi_monedero}</p>\n<p>Si algo no te cuadra, responde a este email.</p>",
        'consent_privacy_text' => 'He leído y acepto la política de privacidad del Club Triatlón Sulayr.',
        'consent_privacy_version' => '1',
        'consent_rules_text' => 'He leído y acepto las normas y condiciones del club para la temporada.',
        'consent_rules_version' => '1',
        'consent_image_text' => 'Autorizo al club a usar fotos y vídeos en los que aparezca en su web y redes sociales.',
        'consent_image_version' => '1',
        // Pago online (SPEC-COBROS §4.3). Textos legales: borradores de SPEC-PROTECCION-DE-DATOS §4, pendientes de la junta.
        'charge_method_default' => 'otro',
        'tpv_charge_day' => 5,
        'tpv_retry_first' => 3,
        'tpv_retry_second' => 6,
        'tpv_expiry_notice_days' => 30,
        // Emails al socio que cobra con tarjeta (C23).
        'email_tpv_notice_subject' => 'Cargo de tu recibo de {mes} el día {dia_cargo}',
        'email_tpv_notice_body' => "<p>Hola {nombre}:</p>\n<p>El {dia_cargo} cargaremos {importe} en tu tarjeta {tarjeta} por tu recibo {numero} de {mes}:</p>\n{desglose}\n{aviso_monedero}\n<p>No tienes que hacer nada. Si quieres revisarlo o cambiar la tarjeta, entra en Mi cuenta → Mis recibos.</p>\n<p>{enlace_mis_recibos}</p>",
        'email_tpv_charged_subject' => 'Recibo de {mes} pagado con tu tarjeta',
        'email_tpv_charged_body' => "<p>Hola {nombre}:</p>\n<p>Hemos cobrado {importe} en tu tarjeta {tarjeta} por tu recibo {numero} de {mes}. Ya está pagado.</p>\n<p>Tienes el recibo en PDF en Mi cuenta → Mis recibos.</p>\n<p>{enlace_mis_recibos}</p>",
        'email_tpv_failed_subject' => 'No hemos podido cobrar tu recibo de {mes}',
        'email_tpv_failed_body' => "<p>Hola {nombre}:</p>\n<p>El banco no ha aceptado el cargo de {importe} en tu tarjeta {tarjeta} por tu recibo {numero} de {mes}.</p>\n<p>{siguiente_intento}</p>\n<p>Puedes pagarlo ahora con otra tarjeta desde Mi cuenta → Mis recibos. Así también cambias la tarjeta guardada.</p>\n<p>{enlace_mis_recibos}</p>",
        'email_confirm_subject' => 'Confirma tu nuevo email en el Club Triatlón Sulayr',
        'email_confirm_body' => "<p>Hola {nombre}:</p>\n<p>Has pedido cambiar el email de tu cuenta del club a {email_nuevo}. Confírmalo con este botón:</p>\n<p>{enlace}</p>\n<p>El enlace caduca el {caduca}. Hasta que lo abras, sigues entrando con tu email de siempre. Si no has sido tú, ignora este mensaje.</p>",
        'email_tpv_expiring_subject' => 'Tu tarjeta guardada caduca pronto',
        'email_tpv_expiring_body' => "<p>Hola {nombre}:</p>\n<p>La tarjeta {tarjeta} que tienes guardada para pagar tus cuotas caduca el {fecha_caducidad}. A partir de entonces no podremos cobrarte con ella.</p>\n<p>Guarda otra desde Mi cuenta → Mis recibos con el botón «Cambiar tarjeta». No se cobra nada.</p>\n<p>{enlace_mis_recibos}</p>",
        'consent_cargos_recurrentes_text' => 'Autorizo al Club Triatlón Sulayr a guardar la referencia de esta tarjeta en su TPV virtual (Redsys) y a cargar en ella, sin que yo tenga que hacer nada, el importe pendiente de cada recibo mensual de mis cuotas. El cargo se hace a partir del día {dia_cobro} de cada mes, después de avisarme por email con el importe y el desglose. Si el cargo falla, se reintenta hasta dos veces en el mismo mes. Puedo retirar esta autorización cuando quiera con «Quitar tarjeta» en Mi cuenta → Mis recibos. Retirarla no anula las cuotas que ya deba.',
        'consent_cargos_recurrentes_version' => '2',
        // Texto de la casilla; el completo de arriba se despliega con «Ver condiciones».
        'consent_cargos_recurrentes_short' => 'Autorizo al Club Triatlón Sulayr a guardar esta tarjeta y a cobrar en ella mis cuotas mensuales.',
        'tpv_privacy_notice' => '<p><strong>Protección de datos.</strong> Responsable: Club Triatlón Sulayr. Tratamos tus datos de pago para cobrar tus cuotas. El club no ve ni guarda el número de tu tarjeta. Puedes ejercer tus derechos en clubtriatlonsulayr@gmail.com. Más información en la <a href="{url_privacidad}">política de privacidad</a>.</p>',
    ];

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_action( 'acf/init', [ $this, 'register_page' ] );
        add_action( 'acf/init', [ $this, 'register_fields' ] );
    }

    /**
     * Valor de un ajuste, o su valor por defecto si está vacío.
     *
     * @param   string $name Nombre del campo (sin prefijo).
     * @return 	mixed
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function get( string $name ) {
        $value = function_exists( 'get_field' ) ? get_field( $name, self::POST_ID ) : null;

        if ( null === $value || '' === $value || [] === $value || false === $value ) {
            return self::DEFAULTS[ $name ] ?? $value;
        }

        return $value;
    }

    /**
     * Tipos de socio como [ clave => nombre ].
     *
     * @return 	array<string, string>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function member_types(): array {
        $types = [];
        foreach ( (array) self::get( 'member_types' ) as $row ) {
            $key = sanitize_key( $row['key'] ?? '' );
            if ( '' !== $key && 'general' !== $key ) {
                $types[ $key ] = (string) ( $row['label'] ?? $key );
            }
        }

        return $types;
    }

    /**
     * Textos de una lista de una columna (pasos, artículos).
     *
     * @param   string $name Nombre del repetidor.
     * @return 	string[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function labels( string $name ): array {
        $labels = [];
        foreach ( (array) self::get( $name ) as $row ) {
            $label = trim( (string) ( $row['label'] ?? '' ) );
            if ( '' !== $label ) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    /**
     * Plantillas de email con su nombre legible (Ajustes → Emails y registro de emails, H19).
     *
     * @return 	array<string, string>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function email_labels(): array {
        return [
            'welcome' => __( 'Bienvenida', SULAYR_TEXTDOMAIN ),
            'rejected' => __( 'Solicitud de alta rechazada', SULAYR_TEXTDOMAIN ),
            'request_club' => __( 'Aviso al club de nueva solicitud', SULAYR_TEXTDOMAIN ),
            'member_document' => __( 'Aviso al club de un documento subido por un socio', SULAYR_TEXTDOMAIN ),
            'change_result' => __( 'Resultado de solicitud de cambio o baja', SULAYR_TEXTDOMAIN ),
            'leave' => __( 'Confirmación de baja', SULAYR_TEXTDOMAIN ),
            'service_assigned' => __( 'Servicio asignado por un gestor', SULAYR_TEXTDOMAIN ),
            'service_removed' => __( 'Servicio quitado por un gestor', SULAYR_TEXTDOMAIN ),
            'service_change_cancelled' => __( 'Cambio de servicio anulado por un gestor', SULAYR_TEXTDOMAIN ),
            'coach' => __( 'Listado del entrenador', SULAYR_TEXTDOMAIN ),
            'receipt' => __( 'Recibo mensual (si está activado el aviso)', SULAYR_TEXTDOMAIN ),
            'wallet_movement' => __( 'Nuevo movimiento del monedero', SULAYR_TEXTDOMAIN ),
            'tpv_notice' => __( 'Tarjeta: aviso previo del cargo', SULAYR_TEXTDOMAIN ),
            'tpv_charged' => __( 'Tarjeta: cobro realizado', SULAYR_TEXTDOMAIN ),
            'tpv_failed' => __( 'Tarjeta: cobro fallido', SULAYR_TEXTDOMAIN ),
            'tpv_expiring' => __( 'Tarjeta: caduca pronto', SULAYR_TEXTDOMAIN ),
            'confirm' => __( 'Confirmación del cambio de email (Mi cuenta)', SULAYR_TEXTDOMAIN ),
        ];
    }

    /**
     * Texto de un ajuste con sus marcadores {clave} sustituidos.
     *
     * @param   string $name         Ajuste.
     * @param   array  $placeholders clave => valor.
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function fill( string $name, array $placeholders = [] ): string {
        $text = (string) self::get( $name );
        foreach ( $placeholders as $key => $value ) {
            $text = str_replace( '{' . $key . '}', (string) $value, $text );
        }

        return trim( $text );
    }

    /**
     * Primer mes con recibos (AAAA-MM), o '' si no está configurado.
     *
     * @return 	string
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function first_receipts_month(): string {
        $value = MemberDates::acf_to_iso( (string) self::get( 'receipts_first_month' ) );

        return '' !== $value ? substr( $value, 0, 7 ) : '';
    }

    /**
     * Página de opciones bajo el menú Socios.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function register_page(): void {
        if ( false === function_exists( 'acf_add_options_sub_page' ) ) {
            return;
        }

        acf_add_options_sub_page( [
            'page_title' => __( 'Ajustes de socios', SULAYR_TEXTDOMAIN ),
            'menu_title' => __( 'Ajustes', SULAYR_TEXTDOMAIN ),
            'menu_slug' => self::PAGE_SLUG,
            'parent_slug' => MembersMenu::SLUG,
            'capability' => MemberRoles::MANAGE_MEMBERS,
            'post_id' => self::POST_ID,
            'autoload' => false,
            'update_button' => __( 'Guardar ajustes', SULAYR_TEXTDOMAIN ),
            'updated_message' => __( 'Ajustes guardados.', SULAYR_TEXTDOMAIN ),
        ] );
    }

    /**
     * Campos de la página.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function register_fields(): void {
        if ( false === function_exists( 'acf_add_local_field_group' ) ) {
            return;
        }

        $d = self::DEFAULTS;

        $fields = [
            $this->tab( 'general', __( 'Socios y plazos', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_member_types',
                'label' => __( 'Tipos de socio', SULAYR_TEXTDOMAIN ),
                'name' => 'member_types',
                'type' => 'repeater',
                'instructions' => __( 'La clave no se debe cambiar una vez usada: los precios y las fichas la guardan. Si se deja vacío se usan «normal» y «junta».', SULAYR_TEXTDOMAIN ),
                'layout' => 'table',
                'button_label' => __( 'Añadir tipo', SULAYR_TEXTDOMAIN ),
                'sub_fields' => [
                    $this->text( 'member_type_key', 'key', __( 'Clave', SULAYR_TEXTDOMAIN ), '', true ),
                    $this->text( 'member_type_label', 'label', __( 'Nombre', SULAYR_TEXTDOMAIN ), '', true ),
                ],
            ],
            $this->number( 'notice_days', __( 'Días de aviso para cambios y bajas', SULAYR_TEXTDOMAIN ), $d['notice_days'], __( 'Días antes de fin de mes. Si se avisa más tarde, el cambio se aplica un mes después.', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_season_end',
                'label' => __( 'Fin de temporada', SULAYR_TEXTDOMAIN ),
                'name' => 'season_end',
                'type' => 'date_picker',
                'display_format' => 'd/m',
                'return_format' => 'Y-m-d',
                'instructions' => __( 'Se usan el día y el mes; el año no importa. Desde 15 días antes, Socios avisa a los gestores de quién sigue en un servicio que solo asigna un gestor. Vacío: sin aviso.', SULAYR_TEXTDOMAIN ),
            ],

            $this->tab( 'join_form', __( 'Formulario de alta', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_join_form_help',
                'label' => __( 'Dónde se usa', SULAYR_TEXTDOMAIN ),
                'name' => '',
                'type' => 'message',
                'message' => __( 'Pon el shortcode [sulayr_solicitud_alta] en una página del club. Los servicios que salen son los del catálogo marcados como visibles en el formulario público.', SULAYR_TEXTDOMAIN ),
            ],
            $this->wysiwyg( 'join_form_intro', __( 'Texto encima del formulario', SULAYR_TEXTDOMAIN ), $d['join_form_intro'] ),
            $this->wysiwyg( 'join_success_message', __( 'Mensaje tras enviar la solicitud', SULAYR_TEXTDOMAIN ), $d['join_success_message'] ),
            $this->number( 'join_rate_limit', __( 'Solicitudes por hora desde una misma conexión (IP)', SULAYR_TEXTDOMAIN ), $d['join_rate_limit'], __( 'Antispam. Las siguientes se rechazan hasta que pase la hora.', SULAYR_TEXTDOMAIN ), 1, '', 1 ),

            $this->tab( 'enrollment', __( 'Matrícula', SULAYR_TEXTDOMAIN ) ),
            $this->number( 'enrollment_fee', __( 'Matrícula (€)', SULAYR_TEXTDOMAIN ), $d['enrollment_fee'], '', 0.01 ),
            $this->number( 'enrollment_fee_return', __( 'Matrícula de reingreso (€)', SULAYR_TEXTDOMAIN ), $d['enrollment_fee_return'], '', 0.01 ),
            [
                'key' => 'field_sulayr_members_enrollment_promotions',
                'label' => __( 'Promociones de matrícula', SULAYR_TEXTDOMAIN ),
                'name' => 'enrollment_promotions',
                'type' => 'repeater',
                'instructions' => __( 'Durante cada periodo, la matrícula de las altas aprobadas usa este importe.', SULAYR_TEXTDOMAIN ),
                'layout' => 'table',
                'button_label' => __( 'Añadir promoción', SULAYR_TEXTDOMAIN ),
                'sub_fields' => [
                    $this->date( 'promo_start', 'start', __( 'Desde', SULAYR_TEXTDOMAIN ), true ),
                    $this->date( 'promo_end', 'end', __( 'Hasta', SULAYR_TEXTDOMAIN ), true ),
                    $this->number( 'promo_amount', __( 'Importe (€)', SULAYR_TEXTDOMAIN ), 0, '', 0.01, 'amount' ),
                ],
            ],

            $this->tab( 'receipts', __( 'Recibos', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_receipts_first_month',
                'label' => __( 'Primer mes con recibos', SULAYR_TEXTDOMAIN ),
                'name' => 'receipts_first_month',
                'type' => 'date_picker',
                'display_format' => 'm/Y',
                'return_format' => 'Y-m-d',
                'instructions' => __( 'Se usa el mes de la fecha elegida. No se generan recibos de meses anteriores (siguen en el Excel). Mientras esté vacío, no se generan recibos ni se apunta la retribución de la junta.', SULAYR_TEXTDOMAIN ),
            ],
            $this->number( 'receipts_day', __( 'Día de generación automática de recibos', SULAYR_TEXTDOMAIN ), $d['receipts_day'], '', 1, '', 1, 28 ),
            $this->number( 'penalty_amount', __( 'Penalización por retraso (€)', SULAYR_TEXTDOMAIN ), $d['penalty_amount'], '', 0.01 ),
            $this->number( 'penalty_day', __( 'Día desde el que se puede penalizar', SULAYR_TEXTDOMAIN ), $d['penalty_day'], '', 1, '', 1, 28 ),
            [
                'key' => 'field_sulayr_members_receipt_email_enabled',
                'label' => __( 'Avisar por email del recibo mensual', SULAYR_TEXTDOMAIN ),
                'name' => 'receipt_email_enabled',
                'type' => 'true_false',
                'ui' => 1,
                'default_value' => 0,
            ],
            $this->label_list( 'payment_methods', __( 'Medios de pago', SULAYR_TEXTDOMAIN ), __( 'Añadir medio', SULAYR_TEXTDOMAIN ), __( '«Monedero» está siempre: descuenta del saldo del socio. Si se deja vacío se usan SportEasy, Bizum y Efectivo.', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_receipt_footer',
                'label' => __( 'Pie del recibo', SULAYR_TEXTDOMAIN ),
                'name' => 'receipt_footer',
                'type' => 'textarea',
                'rows' => 2,
                'default_value' => $d['receipt_footer'],
            ],
            [
                'key' => 'field_sulayr_members_receipt_concepts_help',
                'label' => __( 'Textos de las líneas', SULAYR_TEXTDOMAIN ),
                'name' => '',
                'type' => 'message',
                'message' => __( 'Marcadores: {servicio}, {dias}, {dias_mes}, {tipo}, {motivo}, {numero}, {mes}. Cada recibo guarda el texto que tenía al generarse.', SULAYR_TEXTDOMAIN ),
            ],
            $this->text( 'receipt_concept_service', 'receipt_concept_service', __( 'Servicio', SULAYR_TEXTDOMAIN ), $d['receipt_concept_service'] ),
            $this->text( 'receipt_concept_prorated', 'receipt_concept_prorated', __( 'Servicio prorrateado', SULAYR_TEXTDOMAIN ), $d['receipt_concept_prorated'] ),
            $this->text( 'receipt_concept_bonus', 'receipt_concept_bonus', __( 'Bonificación', SULAYR_TEXTDOMAIN ), $d['receipt_concept_bonus'] ),
            $this->text( 'receipt_concept_enrollment', 'receipt_concept_enrollment', __( 'Matrícula', SULAYR_TEXTDOMAIN ), $d['receipt_concept_enrollment'] ),
            $this->text( 'receipt_concept_subsidy', 'receipt_concept_subsidy', __( 'Subvención', SULAYR_TEXTDOMAIN ), $d['receipt_concept_subsidy'] ),
            $this->text( 'receipt_concept_penalty', 'receipt_concept_penalty', __( 'Penalización', SULAYR_TEXTDOMAIN ), $d['receipt_concept_penalty'] ),
            $this->text( 'receipt_concept_correction', 'receipt_concept_correction', __( 'Corrección', SULAYR_TEXTDOMAIN ), $d['receipt_concept_correction'] ),
            $this->text( 'wallet_concept_receipt', 'wallet_concept_receipt', __( 'Monedero: pago de recibo', SULAYR_TEXTDOMAIN ), $d['wallet_concept_receipt'] ),
            $this->text( 'wallet_concept_refund', 'wallet_concept_refund', __( 'Monedero: devolución de un pago', SULAYR_TEXTDOMAIN ), $d['wallet_concept_refund'] ),
            $this->text( 'wallet_concept_board', 'wallet_concept_board', __( 'Monedero: retribución de la junta', SULAYR_TEXTDOMAIN ), $d['wallet_concept_board'] ),
            $this->text( 'wallet_concept_correction', 'wallet_concept_correction', __( 'Monedero: corrección a favor del socio', SULAYR_TEXTDOMAIN ), $d['wallet_concept_correction'] ),

            $this->tab( 'club', __( 'Datos del club', SULAYR_TEXTDOMAIN ) ),
            $this->text( 'club_name', 'club_name', __( 'Nombre', SULAYR_TEXTDOMAIN ), $d['club_name'] ),
            $this->text( 'club_cif', 'club_cif', __( 'CIF', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_club_address',
                'label' => __( 'Dirección', SULAYR_TEXTDOMAIN ),
                'name' => 'club_address',
                'type' => 'textarea',
                'rows' => 2,
            ],
            [
                'key' => 'field_sulayr_members_club_logo',
                'label' => __( 'Logo para recibos', SULAYR_TEXTDOMAIN ),
                'name' => 'club_logo',
                'type' => 'image',
                'return_format' => 'id',
                'preview_size' => 'thumbnail',
            ],
            [
                'key' => 'field_sulayr_members_club_email',
                'label' => __( 'Email del club para avisos', SULAYR_TEXTDOMAIN ),
                'name' => 'club_email',
                'type' => 'email',
                'default_value' => $d['club_email'],
            ],
            [
                'key' => 'field_sulayr_members_coach_emails',
                'label' => __( 'Emails para el listado del entrenador', SULAYR_TEXTDOMAIN ),
                'name' => 'coach_emails',
                'type' => 'textarea',
                'rows' => 3,
                'instructions' => __( 'Uno por línea.', SULAYR_TEXTDOMAIN ),
            ],
            [
                'key' => 'field_sulayr_members_whatsapp_link',
                'label' => __( 'Enlace a la comunidad de WhatsApp', SULAYR_TEXTDOMAIN ),
                'name' => 'whatsapp_link',
                'type' => 'url',
            ],

            $this->tab( 'welcome', __( 'Welcome pack', SULAYR_TEXTDOMAIN ) ),
            $this->label_list( 'welcome_items', __( 'Artículos del welcome pack', SULAYR_TEXTDOMAIN ), __( 'Añadir artículo', SULAYR_TEXTDOMAIN ) ),

            $this->tab( 'steps', __( 'Pasos', SULAYR_TEXTDOMAIN ) ),
            $this->label_list( 'steps_join', __( 'Pasos de alta', SULAYR_TEXTDOMAIN ), __( 'Añadir paso', SULAYR_TEXTDOMAIN ), __( 'Además, cada servicio puede añadir los suyos (p. ej. TrainingPeaks).', SULAYR_TEXTDOMAIN ) ),
            $this->label_list( 'steps_change', __( 'Pasos de cambio', SULAYR_TEXTDOMAIN ), __( 'Añadir paso', SULAYR_TEXTDOMAIN ) ),
            $this->label_list( 'steps_leave', __( 'Pasos de baja', SULAYR_TEXTDOMAIN ), __( 'Añadir paso', SULAYR_TEXTDOMAIN ) ),
            $this->label_list( 'reject_reasons', __( 'Motivos de rechazo frecuentes', SULAYR_TEXTDOMAIN ), __( 'Añadir motivo', SULAYR_TEXTDOMAIN ), __( 'Salen en la página de una solicitud de cambio o baja para rellenar el motivo, que se puede seguir editando.', SULAYR_TEXTDOMAIN ) ),

            $this->tab( 'emails', __( 'Emails', SULAYR_TEXTDOMAIN ) ),
            [
                'key' => 'field_sulayr_members_emails_help',
                'label' => __( 'Marcadores', SULAYR_TEXTDOMAIN ),
                'name' => '',
                'type' => 'message',
                'message' => __( '{nombre}, {nombre_completo}, {numero_socio}, {fecha_alta}, {fecha_efectiva}, {enlace_contrasena}, {enlace_whatsapp}, {bloques_servicios}, {tipo}, {resultado}, {detalle}, {motivo}, {listado}. Aviso al club de una solicitud: también {resumen} (qué cambia y la diferencia de cuota) y {enlace} (botón a la solicitud). Resultado de la solicitud: también {servicios} (los servicios con los que queda) y {cuota} (su cuota mensual). Servicios que solo asigna un gestor: {nombre}, {nombre_completo}, {servicio}, {precio}, {fecha_efectiva}, {cambio} («el alta» o «la baja», solo al anular), {otros_servicios} (si cambia el precio de otro servicio, como Natación con Competición; si no lo pones, sale al final). Recibo mensual: {nombre}, {mes}, {numero}, {total}, {enlace_mis_recibos}, {enlace_mis_cuotas}. Movimiento del monedero: {nombre}, {nombre_completo}, {tipo} («ingreso» o «cargo»), {concepto}, {importe} (con su signo), {fecha}, {saldo}, {estado_recibo} (solo si paga un recibo: si queda pagado o cuánto falta; si no lo pones, sale al final), {enlace_mi_monedero}. Pago con tarjeta: {nombre}, {mes}, {numero}, {importe}, {tarjeta}, {dia_cargo}, {desglose}, {aviso_monedero} (solo en el aviso previo y a quien tenga saldo: su saldo y hasta qué día puede usarlo; si no lo pones, no sale), {siguiente_intento}, {fecha_caducidad}, {enlace_mis_recibos}. Cambio de email: {nombre}, {email_nuevo}, {enlace}, {caduca}. Documento subido por un socio: {nombre}, {nombre_completo}, {enlace}', SULAYR_TEXTDOMAIN ),
            ],
        ];

        $emails = self::email_labels();
        foreach ( $emails as $key => $label ) {
            $fields[] = $this->text( "email_{$key}_subject", "email_{$key}_subject", sprintf( __( '%s: asunto', SULAYR_TEXTDOMAIN ), $label ), $d[ "email_{$key}_subject" ] );
            $fields[] = [
                'key' => "field_sulayr_members_email_{$key}_body",
                'label' => sprintf( __( '%s: texto', SULAYR_TEXTDOMAIN ), $label ),
                'name' => "email_{$key}_body",
                'type' => 'wysiwyg',
                'tabs' => 'all',
                'toolbar' => 'basic',
                'media_upload' => 0,
                'default_value' => $d[ "email_{$key}_body" ],
            ];
        }

        $fields[] = $this->tab( 'consents', __( 'Consentimientos', SULAYR_TEXTDOMAIN ) );
        $fields[] = [
            'key' => 'field_sulayr_members_consents_help',
            'label' => __( 'Versiones', SULAYR_TEXTDOMAIN ),
            'name' => '',
            'type' => 'message',
            'message' => __( 'Cambia la versión cada vez que cambies un texto: cada aceptación guarda la versión que vio el socio.', SULAYR_TEXTDOMAIN ),
        ];
        $consents = [
            'privacy' => __( 'Política de privacidad (obligatoria)', SULAYR_TEXTDOMAIN ),
            'rules' => __( 'Normas y condiciones del club (obligatoria)', SULAYR_TEXTDOMAIN ),
            'image' => __( 'Uso de imagen (opcional)', SULAYR_TEXTDOMAIN ),
            'cargos_recurrentes' => __( 'Autorización de cargos recurrentes (al guardar la tarjeta; marcador {dia_cobro})', SULAYR_TEXTDOMAIN ),
            'documentos' => __( 'Subida de un documento propio (casilla obligatoria en Mi cuenta → Documentos)', SULAYR_TEXTDOMAIN ),
        ];
        foreach ( $consents as $key => $label ) {
            $fields[] = [
                'key' => "field_sulayr_members_consent_{$key}_text",
                'label' => $label,
                'name' => "consent_{$key}_text",
                'type' => 'wysiwyg',
                'tabs' => 'all',
                'toolbar' => 'basic',
                'media_upload' => 0,
                'default_value' => $d[ "consent_{$key}_text" ],
            ];
            $fields[] = $this->text( "consent_{$key}_version", "consent_{$key}_version", sprintf( __( '%s: versión', SULAYR_TEXTDOMAIN ), $label ), $d[ "consent_{$key}_version" ] );
            if ( 'cargos_recurrentes' === $key ) {
                $fields[] = $this->text( 'consent_cargos_recurrentes_short', 'consent_cargos_recurrentes_short', __( 'Autorización de cargos recurrentes: texto de la casilla (el completo se despliega con «Ver condiciones»)', SULAYR_TEXTDOMAIN ), $d['consent_cargos_recurrentes_short'] );
            }
        }

        $fields[] = $this->wysiwyg( 'documents_privacy_notice', __( 'Información de protección de datos junto al formulario de subida de documentos (marcador {url_privacidad})', SULAYR_TEXTDOMAIN ), $d['documents_privacy_notice'] );

        $fields[] = $this->tab( 'tpv', __( 'Pago con tarjeta', SULAYR_TEXTDOMAIN ) );
        $fields[] = [
            'key' => 'field_sulayr_members_charge_method_default',
            'label' => __( 'Medio de cobro de los socios sin medio propio', SULAYR_TEXTDOMAIN ),
            'name' => 'charge_method_default',
            'type' => 'select',
            'choices' => \ClubTriatlonSulayr\Modules\Payments\ChargeMethod::choices(),
            'default_value' => $d['charge_method_default'],
            'instructions' => __( 'Vale para las altas nuevas y para todo socio cuya ficha no tenga un medio de cobro puesto a mano. Durante el piloto, «Otro medio»; al arrancar con todos, «Tarjeta (TPV)».', SULAYR_TEXTDOMAIN ),
        ];
        $fields[] = $this->number( 'tpv_charge_day', __( 'Día de cobro con tarjeta', SULAYR_TEXTDOMAIN ), $d['tpv_charge_day'], __( 'Solo se cobra si un gestor aprobó el cobro del mes.', SULAYR_TEXTDOMAIN ), 1, '', 1, 28 );
        $fields[] = $this->number( 'tpv_retry_first', __( 'Primer reintento (días después del cobro)', SULAYR_TEXTDOMAIN ), $d['tpv_retry_first'], '', 1, '', 1, 15 );
        $fields[] = $this->number( 'tpv_retry_second', __( 'Segundo reintento (días después del cobro)', SULAYR_TEXTDOMAIN ), $d['tpv_retry_second'], '', 1, '', 1, 15 );
        $fields[] = $this->number( 'tpv_expiry_notice_days', __( 'Avisar de la caducidad de la tarjeta con (días)', SULAYR_TEXTDOMAIN ), $d['tpv_expiry_notice_days'], '', 1, '', 1, 90 );
        $fields[] = $this->wysiwyg( 'tpv_privacy_notice', __( 'Información de protección de datos junto a la casilla de autorización (marcador {url_privacidad}: enlace a la política de privacidad)', SULAYR_TEXTDOMAIN ), $d['tpv_privacy_notice'] );

        $fields[] = $this->tab( 'retention', __( 'Conservación de datos', SULAYR_TEXTDOMAIN ) );
        $fields[] = $this->number( 'retention_rejected_days', __( 'Borrar solicitudes rechazadas a los (días)', SULAYR_TEXTDOMAIN ), $d['retention_rejected_days'] );
        $fields[] = $this->number( 'retention_pending_days', __( 'Borrar solicitudes pendientes sin tocar a los (días)', SULAYR_TEXTDOMAIN ), $d['retention_pending_days'] );
        $fields[] = $this->number( 'retention_former_years', __( 'Avisar de antiguos socios con más de (años) de baja', SULAYR_TEXTDOMAIN ), $d['retention_former_years'] );
        $fields[] = $this->number( 'retention_tpv_response_months', __( 'Vaciar la respuesta de Redsys de las operaciones con tarjeta a los (meses)', SULAYR_TEXTDOMAIN ), $d['retention_tpv_response_months'], __( 'Plazo máximo de reclamación de un cargo con tarjeta. La operación se queda con su importe, número de pedido y resultado.', SULAYR_TEXTDOMAIN ), 1, '', 1, 120 );
        $fields[] = $this->number( 'retention_documents_months', __( 'Borrar los documentos que subió el socio a los (meses) de su baja', SULAYR_TEXTDOMAIN ), $d['retention_documents_months'], __( 'Se borran solos, con su archivo. Si cambias el plazo, cambia también la política de privacidad y el texto junto al formulario.', SULAYR_TEXTDOMAIN ), 1, '', 1, 120 );

        acf_add_local_field_group( [
            'key' => 'group_sulayr_members_settings',
            'title' => __( 'Ajustes de socios', SULAYR_TEXTDOMAIN ),
            'fields' => $fields,
            'location' => [
                [
                    [
                        'param' => 'options_page',
                        'operator' => '==',
                        'value' => self::PAGE_SLUG,
                    ],
                ],
            ],
        ] );
    }

    /** Pestaña. */
    private function tab( string $key, string $label ): array {
        return [
            'key' => 'field_sulayr_members_tab_' . $key,
            'label' => $label,
            'name' => '',
            'type' => 'tab',
            'placement' => 'left',
        ];
    }

    /** Editor de texto. */
    private function wysiwyg( string $name, string $label, string $default ): array {
        return [
            'key' => 'field_sulayr_members_' . $name,
            'label' => $label,
            'name' => $name,
            'type' => 'wysiwyg',
            'tabs' => 'all',
            'toolbar' => 'basic',
            'media_upload' => 0,
            'default_value' => $default,
        ];
    }

    /** Campo de texto. */
    private function text( string $key, string $name, string $label, string $default = '', bool $required = false ): array {
        return [
            'key' => 'field_sulayr_members_' . $key,
            'label' => $label,
            'name' => $name,
            'type' => 'text',
            'default_value' => $default,
            'required' => $required ? 1 : 0,
        ];
    }

    /** Campo numérico. */
    private function number( string $name, string $label, $default, string $instructions = '', $step = 1, string $field_name = '', ?int $min = 0, ?int $max = null ): array {
        $field = [
            'key' => 'field_sulayr_members_' . $name,
            'label' => $label,
            'name' => '' !== $field_name ? $field_name : $name,
            'type' => 'number',
            'default_value' => $default,
            'instructions' => $instructions,
            'step' => $step,
            'min' => $min,
        ];

        if ( null !== $max ) {
            $field['max'] = $max;
        }

        return $field;
    }

    /** Campo de fecha. */
    private function date( string $key, string $name, string $label, bool $required = false ): array {
        return [
            'key' => 'field_sulayr_members_' . $key,
            'label' => $label,
            'name' => $name,
            'type' => 'date_picker',
            'display_format' => 'd/m/Y',
            'return_format' => 'Y-m-d',
            'required' => $required ? 1 : 0,
        ];
    }

    /** Lista de textos de una columna. */
    private function label_list( string $name, string $label, string $button, string $instructions = '' ): array {
        return [
            'key' => 'field_sulayr_members_' . $name,
            'label' => $label,
            'name' => $name,
            'type' => 'repeater',
            'instructions' => '' !== $instructions ? $instructions : __( 'Si se deja vacío se usan los valores por defecto.', SULAYR_TEXTDOMAIN ),
            'layout' => 'table',
            'button_label' => $button,
            'sub_fields' => [
                [
                    'key' => 'field_sulayr_members_' . $name . '_label',
                    'label' => __( 'Texto', SULAYR_TEXTDOMAIN ),
                    'name' => 'label',
                    'type' => 'text',
                    'required' => 1,
                ],
            ],
        ];
    }
}
