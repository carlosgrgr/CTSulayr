<?php
namespace ClubTriatlonSulayr\Modules\Members\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Columnas ordenables de los listados de Socios (listado de socios y recibos
 * del mes).
 *
 * El orden va en la URL (`orden` = columna, `dir` = asc|desc) y se aplica en
 * PHP, porque los listados no tienen paginación y ya cargan todas las filas.
 * Cada fila es un array con un valor de orden por columna:
 *
 * - null o '' van siempre al final, sea cual sea el sentido.
 * - Números (int/float) se comparan como números.
 * - Textos, sin tildes ni mayúsculas y en orden natural (R-2026-0002 < R-2026-0010).
 *
 * Con valores iguales manda el orden de las columnas de desempate y, al
 * final, el orden en que llegaron las filas.
 */
class SortableTable {

    public const ARG_COLUMN = 'orden';
    public const ARG_DIR = 'dir';

    public const ASC = 'asc';
    public const DESC = 'desc';

    /**
     * Columna y sentido pedidos, o los de por defecto si no valen.
     *
     * @param   string[] $columns     Columnas ordenables.
     * @param   string   $default     Columna por defecto.
     * @param   string   $default_dir Sentido por defecto.
     * @return 	array{0:string,1:string} [ columna, sentido ].
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function requested( array $columns, string $default, string $default_dir = self::ASC ): array {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Orden de lectura.
        $column = isset( $_GET[ self::ARG_COLUMN ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG_COLUMN ] ) ) : '';
        $dir = isset( $_GET[ self::ARG_DIR ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG_DIR ] ) ) : '';
        // phpcs:enable

        if ( false === in_array( $column, $columns, true ) ) {
            return [ $default, $default_dir ];
        }

        return [ $column, self::DESC === $dir ? self::DESC : self::ASC ];
    }

    /**
     * Argumentos de URL del orden, para que filtros y selectores lo conserven.
     * Vacío si es el orden por defecto.
     *
     * @param   string $column      Columna.
     * @param   string $dir         Sentido.
     * @param   string $default     Columna por defecto.
     * @param   string $default_dir Sentido por defecto.
     * @return 	array<string,string>
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function args( string $column, string $dir, string $default, string $default_dir = self::ASC ): array {
        if ( $column === $default && $dir === $default_dir ) {
            return [];
        }

        return [ self::ARG_COLUMN => $column, self::ARG_DIR => $dir ];
    }

    /**
     * Ordena las filas.
     *
     * @param   array[]  $rows     Filas; cada una con 'sort' => [ columna => valor ].
     * @param   string   $column   Columna.
     * @param   string   $dir      Sentido.
     * @param   string[] $tiebreak Columnas de desempate (siempre ascendentes).
     * @return 	array[]
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function sort( array $rows, string $column, string $dir, array $tiebreak = [] ): array {
        $sign = self::DESC === $dir ? -1 : 1;
        $keyed = [];
        foreach ( array_values( $rows ) as $i => $row ) {
            $keyed[] = [ $i, $row ];
        }

        usort( $keyed, function ( $a, $b ) use ( $column, $sign, $tiebreak ) {
            $result = self::compare( $a[1]['sort'][ $column ] ?? null, $b[1]['sort'][ $column ] ?? null, $sign );
            foreach ( $tiebreak as $key ) {
                if ( 0 !== $result ) {
                    break;
                }
                if ( $key !== $column ) {
                    $result = self::compare( $a[1]['sort'][ $key ] ?? null, $b[1]['sort'][ $key ] ?? null, 1 );
                }
            }

            return 0 !== $result ? $result : $a[0] <=> $b[0];
        } );

        return array_column( $keyed, 1 );
    }

    /**
     * Cabecera de una columna: enlace para ordenar si es ordenable.
     *
     * @param   string $label   Texto.
     * @param   string $key     Columna ('' = no ordenable).
     * @param   string $column  Columna actual.
     * @param   string $dir     Sentido actual.
     * @param   array  $base    Argumentos de la URL del listado (page, filtros).
     * @param   string $attrs   Atributos extra del <th> (ya escapados).
     * @return 	string HTML.
     * @access 	public
     * @package	club-triatlon-sulayr
     */
    public static function th( string $label, string $key, string $column, string $dir, array $base, string $attrs = '' ): string {
        if ( '' === $key ) {
            return sprintf( '<th scope="col"%s>%s</th>', $attrs, esc_html( $label ) );
        }

        $current = $key === $column;
        // Columna actual: el clic invierte. Otra columna: empieza ascendente.
        $next = $current && self::ASC === $dir ? self::DESC : self::ASC;
        $url = add_query_arg( array_merge( $base, [ self::ARG_COLUMN => $key, self::ARG_DIR => $next ] ), admin_url( 'admin.php' ) );

        return sprintf(
            '<th scope="col" class="sulayr-sortable%1$s"%2$s%3$s><a href="%4$s"><span>%5$s</span><span class="sulayr-sort-arrow" aria-hidden="true">%6$s</span></a></th>',
            $current ? ' sulayr-sorted' : '',
            $current ? ' aria-sort="' . ( self::ASC === $dir ? 'ascending' : 'descending' ) . '"' : '',
            $attrs,
            esc_url( $url ),
            esc_html( $label ),
            $current && self::DESC === $dir ? '▼' : '▲'
        );
    }

    /**
     * Compara dos valores; los vacíos van al final en ambos sentidos.
     *
     * @param   mixed $a    Valor.
     * @param   mixed $b    Valor.
     * @param   int   $sign 1 ascendente, -1 descendente.
     * @return 	int
     * @access 	private
     * @package	club-triatlon-sulayr
     */
    private static function compare( $a, $b, int $sign ): int {
        $a_empty = null === $a || '' === $a;
        $b_empty = null === $b || '' === $b;
        if ( $a_empty || $b_empty ) {
            return $a_empty <=> $b_empty;
        }

        if ( ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) ) {
            return $sign * ( $a <=> $b );
        }

        return $sign * strnatcasecmp( remove_accents( (string) $a ), remove_accents( (string) $b ) );
    }
}
