<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Identidad Sulayr en las pantallas del menú Socios (partes B, C y D).
 *
 * Todo lo que va dentro de .sulayr-brand: Archivo en títulos, Instrument
 * Sans en el texto, JetBrains Mono en cifras, fechas y etiquetas, tablas con
 * cabecera Noche y filas alternas Nieve, franja tricolor bajo el título,
 * botones Noche y la acción principal (.sulayr-cta) en Sol de Alba. Texto
 * siempre en Noche sobre fondo claro; Cielo, Menta y Sol solo como fondo de
 * estados o filetes. Las fuentes son las de Google Fonts que ya carga el tema
 * del club. Las páginas de opciones de ACF (Ajustes) y las del catálogo y el
 * monedero (pantallas de WordPress) no se tocan.
 */
class BrandStyles {

    /**
     * __construct()
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function __construct() {
        add_action( 'admin_enqueue_scripts', [ $this, 'fonts' ] );
        add_action( 'admin_head', [ $this, 'styles' ] );
    }

    /**
     * Fuentes de marca en las pantallas de Socios.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function fonts(): void {
        if ( false === self::is_members_screen() ) {
            return;
        }

        wp_enqueue_style( 'sulayr-admin-fonts', 'https://fonts.googleapis.com/css2?family=Archivo:ital,wdth,wght@0,62..125,400..900;1,62..125,400..900&family=Instrument+Sans:wght@400;600&family=JetBrains+Mono:wght@400;600&display=swap', [], null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google Fonts.
    }

    /**
     * Hoja de estilos de marca.
     *
     * @return 	void
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public function styles(): void {
        if ( false === self::is_members_screen() ) {
            return;
        }

        echo '<style>
            .sulayr-brand{--s-noche:#0B1638;--s-cielo:#4FE6F2;--s-menta:#1EE8A3;--s-sol:#F46F5C;--s-nieve:#F3F7FA;--s-pizarra:#2A3550;--s-nube:#8C93A3;--s-texto2:#566079;--s-acento:#0A7C8A;--s-linea:#D6DCE5;
                --s-display:"Archivo","Arial Narrow",Arial,sans-serif;--s-texto:"Instrument Sans",system-ui,"Segoe UI",Arial,sans-serif;--s-mono:"JetBrains Mono",Consolas,monospace;
                font-family:var(--s-texto);color:var(--s-noche)}
            .sulayr-brand p,.sulayr-brand td,.sulayr-brand th,.sulayr-brand li,.sulayr-brand label,.sulayr-brand input,.sulayr-brand select,.sulayr-brand textarea,.sulayr-brand .button,.sulayr-brand summary,.sulayr-brand legend{font-family:var(--s-texto)}
            .sulayr-brand .sulayr-eyebrow{font-family:var(--s-mono);font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:var(--s-acento);margin:12px 0 0}
            .sulayr-brand h1{font-family:var(--s-display);font-weight:900;font-style:italic;font-stretch:118%;font-size:30px;line-height:1.05;color:var(--s-noche);padding-bottom:12px;margin-bottom:12px;position:relative}
            .sulayr-brand h1::after{content:"";position:absolute;left:0;bottom:0;width:120px;height:4px;background:linear-gradient(90deg,var(--s-cielo) 0 33.33%,var(--s-menta) 33.33% 66.66%,var(--s-sol) 66.66% 100%)}
            .sulayr-brand h1.wp-heading-inline{margin-right:8px}
            .sulayr-brand .wp-header-end{border:0;margin:0}
            .sulayr-brand h2{font-family:var(--s-display);font-weight:700;font-stretch:108%;font-size:20px;color:var(--s-noche);margin-top:28px}
            .sulayr-brand h3{font-family:var(--s-display);font-weight:700;font-size:16px;color:var(--s-noche)}
            .sulayr-brand a:not(.button):not(.page-title-action){color:var(--s-acento)}
            .sulayr-brand a:not(.button):not(.page-title-action):hover{color:var(--s-noche)}
            .sulayr-brand .description{color:var(--s-texto2)}
            .sulayr-brand .subsubsub{font-family:var(--s-texto)}
            .sulayr-brand .subsubsub a.current{color:var(--s-noche);font-weight:600;box-shadow:inset 0 -3px 0 var(--s-menta)}
            .sulayr-brand .subsubsub .count{font-family:var(--s-mono);color:var(--s-texto2)}
            /* Tablas */
            .sulayr-brand .widefat{border:1px solid var(--s-linea);border-radius:6px;overflow:hidden;border-collapse:separate;border-spacing:0;box-shadow:none}
            .sulayr-brand .widefat thead th,.sulayr-brand .widefat thead td{background:var(--s-noche);color:var(--s-nieve);font-family:var(--s-mono);font-size:11px;letter-spacing:.12em;text-transform:uppercase;font-weight:400;border-bottom:0}
            .sulayr-brand .widefat thead th.sulayr-sortable{padding:0}
            .sulayr-brand .widefat thead th.sulayr-sortable a{display:flex;align-items:center;gap:6px;padding:8px 10px;color:var(--s-nieve);text-decoration:none}
            .sulayr-brand .widefat thead th.sulayr-sortable a:hover,.sulayr-brand .widefat thead th.sulayr-sortable a:focus{color:var(--s-cielo)}
            .sulayr-brand .widefat thead th.sulayr-sortable .sulayr-sort-arrow{font-size:9px;opacity:.35}
            .sulayr-brand .widefat thead th.sulayr-sortable a:hover .sulayr-sort-arrow{opacity:.7}
            .sulayr-brand .widefat thead th.sulayr-sorted a,.sulayr-brand .widefat thead th.sulayr-sorted .sulayr-sort-arrow{color:var(--s-cielo);opacity:1}
            .sulayr-brand .widefat tfoot th{background:var(--s-nieve);color:var(--s-noche);font-weight:600}
            .sulayr-brand .widefat.striped>tbody>:nth-child(odd){background:#fff}
            .sulayr-brand .widefat.striped>tbody>:nth-child(even){background:var(--s-nieve)}
            .sulayr-brand .widefat td{color:var(--s-noche)}
            .sulayr-brand .sulayr-t-month td:nth-child(n+4):nth-child(-n+6),.sulayr-brand .sulayr-t-month tfoot th:nth-child(n+2):nth-child(-n+4),
            .sulayr-brand .sulayr-t-lines td:nth-child(3),.sulayr-brand .sulayr-t-lines tfoot th:nth-child(2),
            .sulayr-brand .sulayr-t-payments td:nth-child(1),.sulayr-brand .sulayr-t-payments td:nth-child(3),
            .sulayr-brand .sulayr-t-member td:nth-child(n+3):nth-child(-n+4),
            .sulayr-brand .sulayr-t-month td:first-child,.sulayr-brand .sulayr-t-month td:nth-child(2),.sulayr-brand .sulayr-t-member td:nth-child(2),
            .sulayr-brand .sulayr-t-members td:first-child,.sulayr-brand .sulayr-t-dates td:nth-child(2),.sulayr-brand .sulayr-t-dates td:nth-child(3){font-family:var(--s-mono);font-variant-numeric:tabular-nums}
            /* Ficha de datos (form-table) */
            .sulayr-brand .form-table th{font-family:var(--s-mono);font-size:11px;letter-spacing:.12em;text-transform:uppercase;font-weight:400;color:var(--s-texto2)}
            .sulayr-brand .form-table td{color:var(--s-noche)}
            /* Formularios */
            .sulayr-brand input[type=text],.sulayr-brand input[type=email],.sulayr-brand input[type=number],.sulayr-brand input[type=date],.sulayr-brand input[type=month],.sulayr-brand select,.sulayr-brand textarea{border-color:var(--s-linea);border-radius:4px;color:var(--s-noche)}
            .sulayr-brand input:focus,.sulayr-brand select:focus,.sulayr-brand textarea:focus{border-color:var(--s-acento);box-shadow:0 0 0 1px var(--s-acento)}
            .sulayr-brand input[type=checkbox]:focus,.sulayr-brand input[type=radio]:focus{box-shadow:0 0 0 2px var(--s-acento)}
            .sulayr-brand details{background:#fff;border:1px solid var(--s-linea);border-radius:6px;margin:10px 0;padding:0 16px;max-width:1100px}
            .sulayr-brand details>summary{cursor:pointer;padding:12px 0;font-family:var(--s-display);font-weight:700;font-stretch:108%;font-size:15px;color:var(--s-noche)}
            .sulayr-brand details[open]>summary{border-bottom:1px solid var(--s-linea);margin-bottom:8px}
            .sulayr-brand .sulayr-join-group{border-color:var(--s-linea);border-radius:6px}
            .sulayr-brand .sulayr-join-admin legend{font-family:var(--s-display);font-weight:700;font-stretch:108%;color:var(--s-noche)}
            .sulayr-brand .sulayr-join-error{color:var(--s-noche);font-weight:600;border-left:3px solid var(--s-sol);padding-left:8px}
            .sulayr-brand .sulayr-tag{background:var(--s-nieve);border:1px solid var(--s-linea);border-radius:4px;font-family:var(--s-mono);font-size:11px;letter-spacing:.06em}
            .sulayr-brand .sulayr-tag-interest{background:var(--s-noche);border-color:var(--s-noche);color:var(--s-menta);white-space:nowrap}
            /* Botones */
            .sulayr-brand .button,.sulayr-brand .page-title-action{border-radius:4px;border:1px solid var(--s-noche);color:var(--s-noche);background:#fff}
            .sulayr-brand .button:hover,.sulayr-brand .button:focus,.sulayr-brand .page-title-action:hover{background:var(--s-nieve);border-color:var(--s-noche);color:var(--s-noche)}
            .sulayr-brand .button-primary{background:var(--s-noche);border-color:var(--s-noche);color:var(--s-nieve)}
            .sulayr-brand .button-primary:hover,.sulayr-brand .button-primary:focus{background:var(--s-pizarra);border-color:var(--s-pizarra);color:var(--s-nieve)}
            .sulayr-brand .button-primary.sulayr-cta{background:var(--s-sol);border-color:var(--s-sol);color:var(--s-noche);font-weight:600}
            .sulayr-brand .button-primary.sulayr-cta:hover,.sulayr-brand .button-primary.sulayr-cta:focus{background:var(--s-noche);border-color:var(--s-noche);color:var(--s-nieve)}
            .sulayr-brand .button-link-delete{background:transparent;border-color:transparent;color:var(--s-noche);text-decoration:underline;text-decoration-color:var(--s-sol);text-underline-offset:3px}
            .sulayr-brand .button-link-delete:hover,.sulayr-brand .button-link-delete:focus{background:var(--s-nieve);border-color:var(--s-sol);color:var(--s-noche)}
            .sulayr-brand .button:focus,.sulayr-brand .page-title-action:focus{box-shadow:0 0 0 2px #fff,0 0 0 4px var(--s-acento)}
            /* Bloques y estados */
            .sulayr-brand-block{background:#fff;border:1px solid var(--s-linea);border-radius:6px;padding:4px 20px 16px;margin:20px 0;max-width:1100px}
            .sulayr-brand .sulayr-daily{background:var(--s-nieve);border-left:3px solid var(--s-menta);padding:2px 12px;margin:8px 0 12px;max-width:1100px}
            .sulayr-inline{display:inline-block;margin:0 4px 4px 0}
            .sulayr-subsidy-actions,.sulayr-subsidy-actions .sulayr-inline{display:flex;flex-wrap:wrap;align-items:center;gap:4px 8px}
            .sulayr-subsidy-actions .sulayr-inline{margin:0}
            .sulayr-subsidy-actions .button.button-small{margin:0}
            .sulayr-receipt-status,.sulayr-receipt-outdated{display:inline-block;padding:2px 8px;border-radius:4px;font-family:"JetBrains Mono",Consolas,monospace;font-size:11px;letter-spacing:.08em;text-transform:uppercase;background:#F3F7FA;color:#0B1638;border:1px solid #D6DCE5}
            .sulayr-receipt-pagado{background:#1EE8A3;border-color:#1EE8A3}
            .sulayr-receipt-parcial{background:#4FE6F2;border-color:#4FE6F2}
            .sulayr-receipt-impagado{background:#F46F5C;border-color:#F46F5C}
            .sulayr-receipt-anulado{color:#566079;text-decoration:line-through}
            .sulayr-receipt-outdated{background:#fff;border-color:#F46F5C}
            .sulayr-line-cancelled td{color:#8C93A3;text-decoration:line-through}
            .sulayr-brand .sulayr-coach-new td{box-shadow:inset 4px 0 0 #1EE8A3}
            .sulayr-brand #sulayr-coach-text{font-family:var(--s-mono);font-size:13px;border-radius:4px;border-color:var(--s-linea)}
            .sulayr-check{margin-right:8px;white-space:nowrap}
            /* Listado de socios (spec 22) */
            .sulayr-brand [hidden]{display:none!important}
            .sulayr-table-scroll{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}
            .sulayr-table-scroll>.widefat{min-width:760px}
            .sulayr-member-filters{background:#fff;border:1px solid var(--s-linea);border-radius:6px;padding:8px 16px;margin:12px 0}
            .sulayr-member-filters p{margin:8px 0}
            .sulayr-member-filters input[type=search]{width:100%;max-width:420px;min-height:34px}
            .sulayr-filter-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px 20px;margin:6px 0}
            .sulayr-filter-row fieldset{display:flex;flex-wrap:wrap;align-items:center;gap:4px 0;margin:0}
            .sulayr-filter-row legend{float:left;margin-right:10px;font-family:var(--s-mono);font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--s-texto2)}
            .sulayr-filter-field{font-family:var(--s-mono);font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--s-texto2)}
            .sulayr-filter-field select{margin-left:4px;text-transform:none;letter-spacing:0;font-size:13px}
            .sulayr-filter-actions{margin-left:auto}
            .sulayr-brand .sulayr-member-email{font-size:12px;color:var(--s-texto2)}
            .sulayr-member-status,.sulayr-flag{display:inline-block;padding:1px 7px;margin:1px 0;border-radius:4px;font-family:"JetBrains Mono",Consolas,monospace;font-size:11px;letter-spacing:.04em;white-space:nowrap;border:1px solid #D6DCE5;background:#F3F7FA;color:#0B1638}
            .sulayr-member-status-active{background:#1EE8A3;border-color:#1EE8A3}
            .sulayr-member-status-congelado{background:#4FE6F2;border-color:#4FE6F2}
            .sulayr-member-status-pendiente{background:#fff;border-color:#0A7C8A}
            .sulayr-member-status-baja{color:#566079}
            .sulayr-flag-info{background:#fff;border-color:#0A7C8A;color:#0B1638}
            .sulayr-flag-warning{background:#FFE9B3;border-color:#F2B632}
            .sulayr-flag-danger{background:#F46F5C;border-color:#F46F5C}
            .sulayr-flag-link{text-decoration:none}
            .sulayr-members-count{margin:4px 0 8px;font-family:var(--s-mono);font-size:12px;letter-spacing:.06em;color:var(--s-texto2)}
            .sulayr-member-badges{margin:-4px 0 12px;display:flex;gap:6px;flex-wrap:wrap}
            .sulayr-member-facts{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:10px 24px;margin:0 0 6px;padding:14px 16px;background:#fff;border:1px solid var(--s-linea);border-radius:6px;max-width:1100px;box-sizing:border-box}
            .sulayr-member-facts>div{min-width:0}
            .sulayr-member-facts .sulayr-fact-wide{grid-column:1/-1}
            .sulayr-member-facts dt{font-family:var(--s-mono);font-size:10px;letter-spacing:.12em;text-transform:uppercase;color:var(--s-texto2);margin:0 0 2px}
            .sulayr-member-facts dd{margin:0;font-size:14px;color:var(--s-noche);overflow-wrap:anywhere}
            .sulayr-member-top{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
            .sulayr-member-nav{display:inline-flex;align-items:center;gap:8px;margin-left:auto}
            .sulayr-member-nav-pos{font-family:var(--s-mono);font-size:12px;color:var(--s-texto2)}
            .sulayr-actions-box{background:#fff;border:1px solid #c3c4c7;padding:8px 16px;margin:0 0 12px;max-width:900px}
            .sulayr-actions-box summary{cursor:pointer;font-weight:600}
            .sulayr-actions-table{max-width:900px;margin-bottom:12px}
            .sulayr-join-admin .sulayr-join-group{border:1px solid #c3c4c7;background:#fff;padding:8px 16px 16px;margin:0 0 16px;max-width:900px}
            .sulayr-join-admin legend{font-weight:600;padding:0 4px}
            .sulayr-join-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px 16px}
            .sulayr-join-field label{display:block;font-weight:600;margin-bottom:2px}
            .sulayr-join-field input,.sulayr-join-field select{width:100%;max-width:100%}
            .sulayr-join-service{padding:4px 0}
            .sulayr-join-service.is-blocked{opacity:.5}
            .sulayr-join-options{margin:4px 0 0 24px}
            .sulayr-join-note{color:#646970}
            .sulayr-join-consent-text{color:#646970;margin-left:24px}
            .sulayr-join-error{color:#b32d2e;margin:2px 0 0}
            .sulayr-indent{margin-left:24px}
            .sulayr-tag{background:#f0f0f1;border-radius:3px;padding:0 6px;font-size:12px}
            .sulayr-situation{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin:0 0 16px;max-width:1100px}
            .sulayr-situation-card{background:#fff;border:1px solid var(--s-linea);border-top:4px solid var(--s-acento);border-radius:6px;padding:10px 14px;min-width:0;display:flex;flex-direction:column}
            .sulayr-situation-card h3{font-family:var(--s-mono);font-size:11px;letter-spacing:.12em;text-transform:uppercase;color:var(--s-texto2);margin:0 0 6px}
            .sulayr-situation-card p,.sulayr-situation-card ul{margin:0 0 6px;overflow-wrap:anywhere}
            .sulayr-situation-card ul{padding-left:16px;list-style:disc}
            .sulayr-situation-figure{font-family:var(--s-display);font-weight:900;font-size:22px}
            .sulayr-situation-figure span{font-family:var(--s-texto);font-weight:400;font-size:13px;color:var(--s-texto2)}
            .sulayr-situation-next{color:var(--s-texto2)}
            .sulayr-situation-more{margin-top:auto!important;font-size:12px}
            .sulayr-comparison{max-width:900px}
            .sulayr-t-comparison tfoot th{font-weight:700}
            .sulayr-consequences{list-style:disc;padding-left:20px}
            .sulayr-request-block{background:#fff;border:1px solid var(--s-linea);border-radius:6px;padding:8px 16px 12px;margin:0 0 16px;max-width:1100px;box-sizing:border-box}
            .sulayr-member-index{position:sticky;top:32px;z-index:5;display:flex;flex-wrap:wrap;gap:4px 16px;background:var(--s-nieve);border:1px solid var(--s-linea);border-radius:6px;padding:8px 14px;margin:0 0 16px;max-width:1100px;box-sizing:border-box}
            .sulayr-member-index a{font-weight:600;text-decoration:none}
            .sulayr-member-index-external .dashicons{font-size:15px;height:15px;width:15px;margin-left:4px;vertical-align:-2px}
            .sulayr-member-section{scroll-margin-top:90px;border-top:2px solid var(--s-linea);padding-top:4px;margin-top:24px}
            .sulayr-member-section h3,.sulayr-member-section [id]{scroll-margin-top:90px}
            .sulayr-section-title{display:flex;align-items:baseline;gap:12px;font-family:var(--s-display);font-weight:900;font-size:22px}
            .sulayr-to-top{font-family:var(--s-texto);font-size:12px;font-weight:400;margin-left:auto}
            .sulayr-history h4{margin:12px 0 6px}
            .sulayr-note{background:#fff;border:1px solid var(--s-linea);border-left:4px solid var(--s-nube);border-radius:4px;padding:6px 12px;margin:0 0 8px;max-width:900px}
            .sulayr-note.is-pinned{border-left-color:var(--s-sol)}
            .sulayr-note p{margin:4px 0;overflow-wrap:anywhere}
            .sulayr-note-meta{font-size:12px;color:var(--s-texto2)}
            .sulayr-pinned-note p{white-space:pre-wrap;overflow-wrap:anywhere}
            .sulayr-log-filters label{margin-right:12px}
            .sulayr-selection{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:8px 0}
            .sulayr-selection form{margin:0}
            .sulayr-brand .sulayr-check-column{width:2.2em;padding:8px 0 0 8px}
            .sulayr-row-links{display:block;font-size:12px;margin-top:2px}
            .sulayr-title-actions .page-title-action{font-style:normal;font-family:var(--s-texto);vertical-align:middle;margin-left:12px}
            .sulayr-tabs{margin:0 0 16px}
            .sulayr-tabs-wrap{margin-bottom:0}
            .sulayr-home-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:12px;margin:0 0 20px;max-width:1100px}
            .sulayr-home-card{display:flex;flex-direction:column;background:#fff;border:1px solid var(--s-linea);border-top:4px solid var(--s-acento);border-radius:6px;padding:12px 16px;text-decoration:none;color:var(--s-noche)}
            .sulayr-home-card:hover,.sulayr-home-card:focus{border-color:var(--s-acento)}
            .sulayr-home-card.is-alert{border-top-color:var(--s-sol)}
            .sulayr-home-number{font-family:var(--s-display);font-weight:900;font-size:28px;line-height:1.1}
            .sulayr-home-label{font-weight:600}
            .sulayr-home-extra{font-size:12px;color:var(--s-texto2);margin-top:4px}
            @media (max-width:782px){.sulayr-brand h1{font-size:24px}.sulayr-brand-block,.sulayr-brand details{padding-left:12px;padding-right:12px}.sulayr-filter-row{flex-direction:column;align-items:stretch}.sulayr-filter-actions{margin-left:0}.sulayr-member-nav{margin-left:0}.sulayr-member-facts{grid-template-columns:1fr 1fr;padding:12px}.sulayr-situation{grid-template-columns:1fr}.sulayr-join-grid{grid-template-columns:1fr}.sulayr-brand table.widefat:not(.sulayr-t-members){display:block;overflow-x:auto;-webkit-overflow-scrolling:touch}.sulayr-brand fieldset{min-width:0}.sulayr-brand .sulayr-deadline{white-space:normal;display:inline-block;max-width:100%}.sulayr-brand select{max-width:100%}.sulayr-brand form.sulayr-inline{max-width:100%}.sulayr-brand .sulayr-indent{display:block}.sulayr-brand input.regular-text,.sulayr-brand textarea{max-width:100%;box-sizing:border-box}.sulayr-brand .form-table td .description{overflow-wrap:anywhere}.sulayr-member-index{top:46px;position:static}.sulayr-section-title{font-size:19px}.sulayr-home-grid{grid-template-columns:1fr 1fr}.sulayr-home-number{font-size:22px}}
        </style>';
    }

    /**
     * True en una pantalla del menú Socios (listado, ficha, solicitudes,
     * nueva alta, recibos y listados) o del menú Ranking.
     *
     * @return 	bool
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function is_members_screen(): bool {
        $page = sanitize_key( wp_unslash( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Solo decide si pinta estilos.

        return 0 === strpos( $page, MembersMenu::SLUG ) || 0 === strpos( $page, 'sulayr-ranking' );
    }
}
