<?php
namespace SulayrCompetition\Admin;

use SulayrCompetition\Calc\CsvDiff;
use SulayrCompetition\Calc\CsvParser;
use SulayrCompetition\Competition;
use SulayrCompetition\Competitions;
use SulayrCompetition\Labels;
use SulayrCompetition\Log;
use SulayrCompetition\Roles;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Competiciones → Importar CSV (spec section 8): simulation first, then apply.
 */
class ImportPage {

    public const SLUG = 'sulayr-calendar-importar';
    private const ACTION_UPLOAD = 'sulayr_calendar_import_upload';
    private const ACTION_APPLY = 'sulayr_calendar_import_apply';
    private const ACTION_CANCEL = 'sulayr_calendar_import_cancel';
    private const TRANSIENT = 'sulayr_calendar_import_';
    private const TTL = 2 * HOUR_IN_SECONDS;
    private const MAX_BYTES = MB_IN_BYTES;

    public function __construct() {
        add_action( 'admin_menu', [ $this, 'register' ], 10 );
        add_action( 'admin_post_' . self::ACTION_UPLOAD, [ $this, 'handle_upload' ] );
        add_action( 'admin_post_' . self::ACTION_APPLY, [ $this, 'handle_apply' ] );
        add_action( 'admin_post_' . self::ACTION_CANCEL, [ $this, 'handle_cancel' ] );
    }

    public function register(): void {
        add_submenu_page( Menu::PARENT, __( 'Importar CSV', 'sulayr-competition' ), __( 'Importar CSV', 'sulayr-competition' ), Roles::MANAGE, self::SLUG, [ $this, 'render' ] );
    }

    public function handle_upload(): void {
        check_admin_referer( self::ACTION_UPLOAD );
        Menu::require_cap();

        $file = $_FILES['csv'] ?? []; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the temporary file is read.
        if ( empty( $file['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file['error'] || false === is_uploaded_file( $file['tmp_name'] ) ) {
            Menu::redirect( Menu::url( self::SLUG ), 'error', __( 'Elige un archivo CSV.', 'sulayr-competition' ) );
        }
        if ( (int) $file['size'] > self::MAX_BYTES ) {
            Menu::redirect( Menu::url( self::SLUG ), 'error', __( 'El archivo es demasiado grande (máximo 1 MB).', 'sulayr-competition' ) );
        }

        $parsed = self::parse( (string) file_get_contents( $file['tmp_name'] ) );
        if ( '' !== $parsed['error'] ) {
            Menu::redirect( Menu::url( self::SLUG ), 'error', $parsed['error'] );
        }

        set_transient( self::key(), $parsed['rows'], self::TTL );
        wp_safe_redirect( Menu::url( self::SLUG ) );
        exit;
    }

    public function handle_apply(): void {
        check_admin_referer( self::ACTION_APPLY );
        Menu::require_cap();

        $rows = get_transient( self::key() );
        if ( false === is_array( $rows ) ) {
            Menu::redirect( Menu::url( self::SLUG ), 'error', __( 'La simulación ha caducado. Sube el archivo otra vez.', 'sulayr-competition' ) );
        }

        $decisions = array_map( 'sanitize_key', array_filter( (array) wp_unslash( $_POST['decision'] ?? [] ), 'is_scalar' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitize_key().
        $result = self::apply( $rows, $decisions, sanitize_text_field( wp_unslash( $_POST['fingerprint'] ?? '' ) ) );
        if ( '' !== $result['error'] ) {
            Menu::redirect( Menu::url( self::SLUG ), 'error', $result['error'] );
        }

        delete_transient( self::key() );
        Menu::redirect(
            Menu::url( '', [ 'temporada' => $result['season'] ] ),
            'success',
            /* translators: 1: new, 2: changed, 3: without changes, 4: with errors. */
            sprintf( __( 'Importación terminada: %1$d nuevas, %2$d cambiadas, %3$d sin cambios y %4$d con errores que no se han importado.', 'sulayr-competition' ), $result['new'], $result['changed'], $result['same'], $result['errors'] )
        );
    }

    public function handle_cancel(): void {
        check_admin_referer( self::ACTION_CANCEL );
        Menu::require_cap();
        delete_transient( self::key() );
        wp_safe_redirect( Menu::url( self::SLUG ) );
        exit;
    }

    public static function parse( string $content ): array {
        return ( new CsvParser( Labels::modalities(), Labels::distances() ) )->parse( $content );
    }

    /**
     * Simulation against what is saved now.
     */
    public static function simulate( array $rows, array $decisions = [] ): array {
        return CsvDiff::compare( $rows, array_map( function ( Competition $c ) {
            return $c->to_csv_fields();
        }, Competitions::all_for_import() ), $decisions );
    }

    /**
     * Identifies a simulation: if the competitions change in the meantime, nothing is applied without seeing it again.
     */
    public static function fingerprint( array $diff ): string {
        return md5( (string) wp_json_encode( $diff ) );
    }

    /**
     * Creates and updates. It never deletes nor cancels.
     *
     * @param array  $rows        Rows of the file.
     * @param array  $decisions   Line => «new» or the competition id.
     * @param string $fingerprint Simulation that the manager saw.
     * @return array{error: string, new: int, changed: int, same: int, errors: int, season: int}
     */
    public static function apply( array $rows, array $decisions, string $fingerprint ): array {
        $out = [ 'error' => '', 'new' => 0, 'changed' => 0, 'same' => 0, 'errors' => 0, 'season' => 0 ];
        if ( $fingerprint !== self::fingerprint( self::simulate( $rows ) ) ) {
            $out['error'] = __( 'Las competiciones han cambiado desde la simulación. Revísala otra vez antes de aplicarla.', 'sulayr-competition' );
            return $out;
        }

        $before = self::simulate( $rows );
        $diff = self::simulate( $rows, $decisions );
        foreach ( $diff as $line => $item ) {
            if ( CsvDiff::DOUBTFUL === $item['status'] ) {
                $out['error'] = __( 'Decide antes todas las filas dudosas. No se ha importado nada.', 'sulayr-competition' );
                return $out;
            }
            // The manager chose the same competition for two rows, or a date that does not fit its deadline.
            if ( CsvDiff::ERROR === $item['status'] && CsvDiff::ERROR !== $before[ $line ]['status'] ) {
                $out['error'] = sprintf( __( 'Fila %1$d: %2$s No se ha importado nada.', 'sulayr-competition' ), $line, implode( ' ', $item['errors'] ) );
                return $out;
            }
        }

        Log::with_note( __( 'Importación CSV', 'sulayr-competition' ), function () use ( $diff, &$out ) {
            foreach ( $diff as $item ) {
                if ( CsvDiff::NEW === $item['status'] ) {
                    $row = $item['row'];
                    unset( $row['errors'] );
                    $ok = Competitions::save( 0, $row ) > 0;
                    $out[ $ok ? 'new' : 'errors' ]++;
                } elseif ( CsvDiff::CHANGED === $item['status'] ) {
                    Competitions::save( $item['competition_id'], array_map( function ( $change ) {
                        return $change[1];
                    }, $item['changes'] ) );
                    $out['changed']++;
                } elseif ( CsvDiff::SAME === $item['status'] ) {
                    $out['same']++;
                } else {
                    $out['errors']++;
                }
                $out['season'] = $out['season'] ?: (int) substr( $item['row']['date'], 0, 4 );
            }
        } );

        return $out;
    }

    public function render(): void {
        Menu::require_cap();
        $rows = get_transient( self::key() );

        Menu::open( __( 'Importar CSV', 'sulayr-competition' ) );
        if ( is_array( $rows ) ) {
            $this->render_simulation( $rows );
        } else {
            $this->render_upload();
        }
        echo '</div>';
    }

    private function render_upload(): void {
        echo '<div class="sulayr-brand-block"><h2>' . esc_html__( 'Archivo', 'sulayr-competition' ) . '</h2>';
        echo '<p>' . esc_html__( 'Antes de guardar nada verás una simulación con lo que se va a crear y a cambiar.', 'sulayr-competition' ) . '</p>';
        Menu::form( self::ACTION_UPLOAD, [], 'enctype="multipart/form-data"' );
        printf( '<p><input type="file" name="csv" accept=".csv,text/csv" required aria-label="%s"></p>', esc_attr__( 'Archivo CSV', 'sulayr-competition' ) );
        printf( '<p><button class="button button-primary sulayr-cta">%s</button></p></form></div>', esc_html__( 'Simular', 'sulayr-competition' ) );

        echo '<div class="sulayr-brand-block"><h2>' . esc_html__( 'Formato', 'sulayr-competition' ) . '</h2>';
        printf( '<p><a href="%s" download>%s</a></p>', esc_url( SULAYR_COMPETITION_URL . 'assets/demo/demo-competiciones-2027.csv' ), esc_html__( 'Descargar CSV de ejemplo', 'sulayr-competition' ) );
        echo '<p>' . esc_html__( 'Separado por punto y coma, en UTF-8 y con esta primera fila:', 'sulayr-competition' ) . '</p>';
        echo '<p class="sulayr-calendar-code"><code>' . esc_html( implode( ';', CsvParser::COLUMNS ) ) . '</code></p><ul class="sulayr-calendar-list">';
        foreach ( [
            __( 'Solo son obligatorios el nombre y la fecha (DD/MM/AAAA).', 'sulayr-competition' ),
            __( 'Las categorías van separadas por «|». Las que no existan se crean.', 'sulayr-competition' ),
            /* translators: %s: list of keys. */
            sprintf( __( 'Modalidad: %s.', 'sulayr-competition' ), implode( ', ', array_keys( Labels::modalities() ) ) ),
            /* translators: %s: list of keys. */
            sprintf( __( 'Distancia: %s.', 'sulayr-competition' ), implode( ', ', array_keys( Labels::distances() ) ) ),
            __( 'Si un evento tiene varias pruebas, pon una fila por prueba con un nombre que la distinga. Pueden compartir el enlace.', 'sulayr-competition' ),
            __( 'Puedes importar el archivo otra vez: solo cambia lo que sea distinto. Una celda vacía no borra nada.', 'sulayr-competition' ),
        ] as $line ) {
            echo '<li>' . esc_html( $line ) . '</li>';
        }
        echo '</ul></div>';
    }

    private function render_simulation( array $rows ): void {
        $diff = self::simulate( $rows );
        $groups = [];
        foreach ( $diff as $line => $item ) {
            $groups[ $item['status'] ][ $line ] = $item;
        }
        $titles = [
            CsvDiff::ERROR => __( 'Con errores: no se importan', 'sulayr-competition' ),
            CsvDiff::DOUBTFUL => __( 'Dudosas: decide cada una', 'sulayr-competition' ),
            CsvDiff::CHANGED => __( 'Cambiadas', 'sulayr-competition' ),
            CsvDiff::NEW => __( 'Nuevas', 'sulayr-competition' ),
            CsvDiff::SAME => __( 'Sin cambios', 'sulayr-competition' ),
        ];

        echo '<p>' . esc_html__( 'Esto es una simulación: todavía no se ha guardado nada.', 'sulayr-competition' ) . '</p>';
        Menu::form( self::ACTION_APPLY, [ 'fingerprint' => self::fingerprint( $diff ) ] );
        foreach ( $titles as $status => $title ) {
            if ( empty( $groups[ $status ] ) ) {
                continue;
            }
            printf( '<h2>%s (%d)</h2>', esc_html( $title ), count( $groups[ $status ] ) );
            echo '<div class="sulayr-table-scroll"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Fila', 'sulayr-competition' ) . '</th><th scope="col">' . esc_html__( 'Competición', 'sulayr-competition' ) . '</th><th scope="col">' . esc_html__( 'Fecha', 'sulayr-competition' ) . '</th><th scope="col">' . esc_html__( 'Detalle', 'sulayr-competition' ) . '</th></tr></thead><tbody>';
            foreach ( $groups[ $status ] as $line => $item ) {
                printf( '<tr><td>%d</td><td><strong>%s</strong></td><td>%s</td><td>', (int) $line, esc_html( $item['row']['name'] ), esc_html( Labels::date( $item['row']['date'] ) ) );
                $this->render_detail( (int) $line, $item );
                echo '</td></tr>';
            }
            echo '</tbody></table></div>';
        }

        $pending = count( $groups[ CsvDiff::NEW ] ?? [] ) + count( $groups[ CsvDiff::CHANGED ] ?? [] ) + count( $groups[ CsvDiff::DOUBTFUL ] ?? [] );
        echo '<p class="submit">';
        if ( $pending > 0 ) {
            printf( '<button class="button button-primary sulayr-cta">%s</button>', esc_html__( 'Aplicar', 'sulayr-competition' ) );
        } else {
            esc_html_e( 'No hay nada que importar.', 'sulayr-competition' );
        }
        echo '</p></form>';
        Menu::form( self::ACTION_CANCEL );
        printf( '<button class="button">%s</button></form>', esc_html__( 'Descartar y subir otro archivo', 'sulayr-competition' ) );
    }

    private function render_detail( int $line, array $item ): void {
        switch ( $item['status'] ) {
            case CsvDiff::ERROR:
                echo esc_html( implode( ' ', $item['errors'] ) );
                return;
            case CsvDiff::CHANGED:
                $this->render_changes( $item['changes'] );
                return;
            case CsvDiff::DOUBTFUL:
                $competitions = Competitions::all_for_import();
                foreach ( $item['candidates'] as $id => $changes ) {
                    /* translators: 1: competition, 2: date. */
                    printf( '<label><input type="radio" name="decision[%d]" value="%d" required> %s</label>', $line, (int) $id, esc_html( sprintf( __( 'Es la misma: %1$s (%2$s)', 'sulayr-competition' ), $competitions[ $id ]->name, Labels::date( $competitions[ $id ]->date ) ) ) );
                    $this->render_changes( $changes );
                }
                printf( '<label><input type="radio" name="decision[%d]" value="%s" required> %s</label>', $line, esc_attr( CsvDiff::DECISION_NEW ), esc_html__( 'Es nueva', 'sulayr-competition' ) );
                return;
            case CsvDiff::NEW:
                $row = $item['row'];
                echo esc_html( implode( ' · ', array_filter( [
                    $row['location'],
                    Labels::modalities()[ $row['modality'] ] ?? '',
                    Labels::distances()[ $row['distance'] ] ?? '',
                    implode( ', ', $row['categories'] ),
                    '' !== $row['deadline'] ? sprintf( __( 'cierra el %s', 'sulayr-competition' ), Labels::date( $row['deadline'] ) ) : '',
                ] ) ) );
                return;
            default:
                echo '—';
        }
    }

    private function render_changes( array $changes ): void {
        echo '<ul class="sulayr-calendar-list">';
        foreach ( $changes as $field => $change ) {
            list( $old, $new ) = array_map( function ( $value ) use ( $field ): string {
                return self::value( $field, $value );
            }, $change );
            printf( '<li>%s: <del>%s</del> → <strong>%s</strong></li>', esc_html( Labels::fields()[ $field ] ), esc_html( $old ), esc_html( $new ) );
        }
        echo '</ul>';
    }

    /**
     * @param mixed $value
     */
    private static function value( string $field, $value ): string {
        if ( in_array( $field, [ 'date', 'deadline' ], true ) ) {
            return Labels::date( (string) $value );
        }
        if ( is_array( $value ) ) {
            $value = implode( ', ', $value );
        }
        $names = [ 'modality' => Labels::modalities(), 'distance' => Labels::distances() ];

        return ( $names[ $field ][ $value ] ?? (string) $value ) ?: '—';
    }

    private static function key(): string {
        return self::TRANSIENT . get_current_user_id();
    }
}
