<?php
namespace SulayrCompetition\Calc;

/**
 * Reads the competitions CSV (spec 8.1). Pure PHP: no WordPress.
 *
 * Column names and error messages are in Spanish because the manager sees them.
 */
class CsvParser {

    public const COLUMNS = [ 'nombre', 'fecha', 'lugar', 'categorias', 'modalidad', 'distancia', 'fecha_limite_inscripcion', 'url_fatri' ];
    private const REQUIRED = [ 'nombre', 'fecha' ];
    private const MAX_TEXT = 190;

    /** @var array<string, string> Normalized name or key => key. */
    private array $modalities;

    /** @var array<string, string> */
    private array $distances;

    /**
     * @param array<string, string> $modalities Key => visible name.
     * @param array<string, string> $distances  Key => visible name.
     */
    public function __construct( array $modalities, array $distances ) {
        $this->modalities = self::lookup( $modalities );
        $this->distances = self::lookup( $distances );
    }

    /**
     * @return array{error: string, rows: array<int, array>} Rows by line number, each one with
     *         name, date, location, categories (names), modality, distance, deadline, url and errors.
     */
    public function parse( string $content ): array {
        if ( 0 === strpos( $content, "\xEF\xBB\xBF" ) ) {
            $content = substr( $content, 3 );
        }
        if ( '' === trim( $content ) ) {
            return self::fail( 'El archivo está vacío.' );
        }
        if ( 1 !== preg_match( '//u', $content ) ) {
            return self::fail( 'El archivo no está en UTF-8. En Excel, guárdalo como «CSV UTF-8».' );
        }

        $lines = self::read( $content );
        $header = array_map( [ Text::class, 'normalize' ], (array) array_shift( $lines ) );
        $positions = [];
        foreach ( self::COLUMNS as $column ) {
            $position = array_search( $column, $header, true );
            if ( false !== $position ) {
                $positions[ $column ] = (int) $position;
            }
        }
        $missing = array_diff( self::REQUIRED, array_keys( $positions ) );
        if ( ! empty( $missing ) ) {
            return self::fail( 'Faltan columnas en la primera fila: ' . implode( ', ', $missing ) . '. El separador tiene que ser el punto y coma.' );
        }

        $rows = [];
        foreach ( $lines as $index => $cells ) {
            if ( '' === trim( implode( '', array_map( 'strval', $cells ) ) ) ) {
                continue;
            }
            $values = [];
            foreach ( self::COLUMNS as $column ) {
                $values[ $column ] = isset( $positions[ $column ] ) ? trim( (string) ( $cells[ $positions[ $column ] ] ?? '' ) ) : '';
            }
            // Line 1 is the header.
            $rows[ $index + 2 ] = $this->row( $values );
        }
        if ( empty( $rows ) ) {
            return self::fail( 'El archivo no tiene competiciones.' );
        }

        return [ 'error' => '', 'rows' => $rows ];
    }

    private function row( array $values ): array {
        $errors = [];

        $name = (string) preg_replace( '/\s+/u', ' ', $values['nombre'] );
        if ( '' === $name ) {
            $errors[] = 'Falta el nombre.';
        }
        if ( strlen( $name ) > self::MAX_TEXT || strlen( $values['lugar'] ) > self::MAX_TEXT ) {
            $errors[] = 'El nombre o el lugar es demasiado largo.';
        }

        $date = Dates::from_spanish( $values['fecha'] );
        if ( '' === $date ) {
            $errors[] = '' === $values['fecha'] ? 'Falta la fecha.' : sprintf( 'La fecha «%s» no es válida (DD/MM/AAAA).', $values['fecha'] );
        }

        $deadline = '';
        if ( '' !== $values['fecha_limite_inscripcion'] ) {
            $deadline = Dates::from_spanish( $values['fecha_limite_inscripcion'] );
            if ( '' === $deadline ) {
                $errors[] = sprintf( 'La fecha límite «%s» no es válida (DD/MM/AAAA).', $values['fecha_limite_inscripcion'] );
            } elseif ( '' !== $date && $deadline > $date ) {
                $errors[] = 'La fecha límite es posterior a la competición.';
            }
        }

        $modality = $this->modalities[ Text::normalize( $values['modalidad'] ) ] ?? '';
        if ( '' === $modality && '' !== $values['modalidad'] ) {
            $errors[] = sprintf( 'La modalidad «%s» no existe.', $values['modalidad'] );
        }
        $distance = $this->distances[ Text::normalize( $values['distancia'] ) ] ?? '';
        if ( '' === $distance && '' !== $values['distancia'] ) {
            $errors[] = sprintf( 'La distancia «%s» no existe.', $values['distancia'] );
        }

        $url = $values['url_fatri'];
        if ( '' !== $url && ( false === filter_var( $url, FILTER_VALIDATE_URL ) || 1 !== preg_match( '#^https?://#i', $url ) ) ) {
            $errors[] = sprintf( 'El enlace «%s» no es válido.', $url );
        }

        $categories = [];
        foreach ( explode( '|', $values['categorias'] ) as $category ) {
            $category = (string) preg_replace( '/\s+/u', ' ', trim( $category ) );
            if ( '' !== $category ) {
                $categories[ Text::normalize( $category ) ] = $category;
            }
        }

        return [
            'name' => $name,
            'date' => $date,
            'location' => $values['lugar'],
            'categories' => array_values( $categories ),
            'modality' => $modality,
            'distance' => $distance,
            'deadline' => $deadline,
            'url' => $url,
            'errors' => $errors,
        ];
    }

    /**
     * @return array<int, array<int, string|null>>
     */
    private static function read( string $content ): array {
        $handle = fopen( 'php://temp', 'r+' );
        fwrite( $handle, $content );
        rewind( $handle );
        $lines = [];
        // The empty escape character makes quotes work as in RFC 4180.
        while ( false !== ( $cells = fgetcsv( $handle, 0, ';', '"', '' ) ) ) {
            $lines[] = $cells;
        }
        fclose( $handle );

        return $lines;
    }

    private static function lookup( array $labels ): array {
        $out = [];
        foreach ( $labels as $key => $label ) {
            $out[ Text::normalize( (string) $key ) ] = (string) $key;
            $out[ Text::normalize( str_replace( '_', ' ', (string) $key ) ) ] = (string) $key;
            // «Estándar / olímpico» is valid whole or by either of its names.
            $out[ Text::normalize( (string) $label ) ] = (string) $key;
            foreach ( explode( '/', (string) $label ) as $part ) {
                $out[ Text::normalize( $part ) ] = (string) $key;
            }
        }
        unset( $out[''] );

        return $out;
    }

    private static function fail( string $error ): array {
        return [ 'error' => $error, 'rows' => [] ];
    }
}
