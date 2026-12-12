<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\CsvDiff;
use SulayrCompetition\Calc\CsvParser;

class CsvTest extends TestCase {

    private const HEADER = "nombre;fecha;lugar;categorias;modalidad;distancia;fecha_limite_inscripcion;url_fatri\n";

    private function parse( string $content ): array {
        return ( new CsvParser(
            [ 'triatlon' => 'Triatlón', 'triatlon_cros' => 'Triatlón cros', 'duatlon' => 'Duatlón' ],
            [ 'sprint' => 'Sprint', 'estandar' => 'Estándar / olímpico' ]
        ) )->parse( $content );
    }

    private function rows( string ...$lines ): array {
        $parsed = $this->parse( self::HEADER . implode( "\n", $lines ) );
        $this->assertSame( '', $parsed['error'] );

        return $parsed['rows'];
    }

    /** Saves the rows as competitions, with ids from 101. */
    private function saved( array $rows ): array {
        $out = [];
        $id = 100;
        foreach ( $rows as $row ) {
            unset( $row['errors'] );
            $out[ ++$id ] = $row;
        }

        return $out;
    }

    private function statuses( array $diff ): array {
        return array_values( array_column( $diff, 'status' ) );
    }

    // --- Parser -----------------------------------------------------------

    public function test_reads_a_full_row(): void {
        $row = $this->rows( 'Triatlón de Motril;11/04/2027;Motril (Granada);Circuito andaluz|Circuito provincial;Triatlón;sprint;02/04/2027;https://fatri.org/5' )[2];
        $this->assertSame( [], $row['errors'] );
        $this->assertSame( '2027-04-11', $row['date'] );
        $this->assertSame( '2027-04-02', $row['deadline'] );
        $this->assertSame( 'triatlon', $row['modality'] );
        $this->assertSame( [ 'Circuito andaluz', 'Circuito provincial' ], $row['categories'] );
    }

    public function test_bom_quotes_crlf_and_column_order(): void {
        $parsed = $this->parse( "\xEF\xBB\xBFfecha;nombre\r\n11/04/2027;\"Triatlón; el \"\"bueno\"\"\"\r\n\r\n" );
        $this->assertSame( '', $parsed['error'] );
        $this->assertCount( 1, $parsed['rows'] );
        $this->assertSame( 'Triatlón; el "bueno"', $parsed['rows'][2]['name'] );
    }

    public function test_accepts_keys_and_names(): void {
        $rows = $this->rows( 'A;11/04/2027;;;triatlon_cros;olimpico;;', 'B;11/04/2027;;;TRIATLON CROS;Estándar / olímpico;;' );
        foreach ( $rows as $row ) {
            $this->assertSame( [ 'triatlon_cros', 'estandar' ], [ $row['modality'], $row['distance'] ] );
        }
    }

    public function test_row_errors(): void {
        $rows = $this->rows(
            ';11/04/2027;;;;;;',
            'Sin fecha;;;;;;;',
            'Fecha mala;31/02/2027;;;;;;',
            'Límite posterior;11/04/2027;;;;;12/04/2027;',
            'Modalidad;11/04/2027;;;natacion;;;',
            'Distancia;11/04/2027;;;;maraton;;',
            'Enlace;11/04/2027;;;;;;javascript:alert(1)'
        );
        foreach ( $rows as $row ) {
            $this->assertCount( 1, $row['errors'], $row['name'] );
        }
        $this->assertSame( [], $this->rows( 'Mismo día;11/04/2027;;;;;11/04/2027;' )[2]['errors'] );
    }

    public function test_file_errors(): void {
        $this->assertNotSame( '', $this->parse( '' )['error'] );
        $this->assertNotSame( '', $this->parse( self::HEADER )['error'] );
        $this->assertNotSame( '', $this->parse( "nombre,fecha\nA,11/04/2027" )['error'] );
        $this->assertNotSame( '', $this->parse( "nombre;fecha\nTriatl\xF3n;11/04/2027" )['error'] );
    }

    public function test_demo_csv(): void {
        $parser = new CsvParser(
            [ 'triatlon' => '', 'triatlon_cros' => '', 'duatlon' => '', 'duatlon_cros' => '', 'acuatlon' => '', 'acuabike' => '' ],
            [ 'supersprint' => '', 'sprint' => '', 'estandar' => '', 'media' => '', 'larga' => '' ]
        );
        $rows = $parser->parse( (string) file_get_contents( __DIR__ . '/../../assets/demo/demo-competiciones-2027.csv' ) )['rows'];
        $this->assertCount( 15, $rows );
        $this->assertSame( [], array_merge( ...array_column( $rows, 'errors' ) ) );
        $this->assertSame( array_fill( 0, 15, 'new' ), $this->statuses( CsvDiff::compare( $rows, [] ) ) );
        $this->assertSame( array_fill( 0, 15, 'same' ), $this->statuses( CsvDiff::compare( $rows, $this->saved( $rows ) ) ) );
    }

    // --- Diff -------------------------------------------------------------

    public function test_same_link_updates_name_and_date(): void {
        $saved = $this->saved( $this->rows( 'Triatlón A;11/04/2027;Motril;;;;;https://f.org/1' ) );
        $diff = CsvDiff::compare( $this->rows( 'Triatlón nuevo;18/04/2027;;;;;;https://f.org/1/' ), $saved )[2];
        $this->assertSame( 'changed', $diff['status'] );
        $this->assertSame( 101, $diff['competition_id'] );
        $this->assertSame( [ 'name', 'date' ], array_keys( $diff['changes'] ) );
        $this->assertSame( [ '2027-04-11', '2027-04-18' ], $diff['changes']['date'] );
    }

    public function test_empty_cells_do_not_clear(): void {
        $saved = $this->saved( $this->rows( 'Triatlón A;11/04/2027;Motril;Circuito andaluz;triatlon;sprint;02/04/2027;https://f.org/1' ) );
        $this->assertSame( [ 'same' ], $this->statuses( CsvDiff::compare( $this->rows( 'Triatlón A;11/04/2027;;;;;;' ), $saved ) ) );
    }

    public function test_shared_link_with_different_names(): void {
        $rows = $this->rows( 'Triatlón X;11/04/2027;;;;;;https://f.org/1', 'Triatlón X (relevos);11/04/2027;;;;;;https://f.org/1' );
        $this->assertSame( [ 'new', 'new' ], $this->statuses( CsvDiff::compare( $rows, [] ) ) );
        $this->assertSame( [ 'same', 'same' ], $this->statuses( CsvDiff::compare( $rows, $this->saved( $rows ) ) ) );

        // Only the first one was saved: the second one is new, not doubtful.
        $first = array_slice( $this->saved( $rows ), 0, 1, true );
        $this->assertSame( [ 'same', 'new' ], $this->statuses( CsvDiff::compare( $rows, $first ) ) );
    }

    public function test_shared_link_with_a_postponed_race(): void {
        $saved = $this->saved( $this->rows( 'X sprint;11/04/2027;;;;;;https://f.org/1', 'X relevos;11/04/2027;;;;;;https://f.org/1' ) );
        $diff = CsvDiff::compare( $this->rows( 'x SPRINT;12/04/2027;;;;;;https://f.org/1' ), $saved )[2];
        $this->assertSame( [ 'changed', 101 ], [ $diff['status'], $diff['competition_id'] ] );
    }

    public function test_shared_link_with_another_name_is_doubtful(): void {
        $saved = $this->saved( $this->rows( 'X sprint;11/04/2027;;;;;;https://f.org/1', 'X relevos;11/04/2027;;;;;;https://f.org/1' ) );
        $rows = $this->rows( 'X por equipos;11/04/2027;;;;;;https://f.org/1', 'X relevos;11/04/2027;;;;;;https://f.org/1' );
        $diff = CsvDiff::compare( $rows, $saved );
        $this->assertSame( [ 'doubtful', 'same' ], $this->statuses( $diff ) );
        // «X relevos» is already taken by its own row.
        $this->assertSame( [ 101 ], array_keys( $diff[2]['candidates'] ) );
        $this->assertSame( [ 'new', 'same' ], $this->statuses( CsvDiff::compare( $rows, $saved, [ 2 => 'new' ] ) ) );
        $this->assertSame( [ 'changed', 'same' ], $this->statuses( CsvDiff::compare( $rows, $saved, [ 2 => '101' ] ) ) );
    }

    public function test_row_without_link_is_doubtful_when_the_date_changes(): void {
        $saved = $this->saved( $this->rows( 'Triatlón de Bermejales;26/09/2027;;;;;;' ) );
        $rows = $this->rows( 'triatlon de bermejales;03/10/2027;;;;;;' );
        $this->assertSame( [ 'doubtful' ], $this->statuses( CsvDiff::compare( $rows, $saved ) ) );
        $decided = CsvDiff::compare( $rows, $saved, [ 2 => '101' ] )[2];
        $this->assertSame( [ 'changed', 101 ], [ $decided['status'], $decided['competition_id'] ] );
        // A decision that is not one of the options is ignored.
        $this->assertSame( [ 'doubtful' ], $this->statuses( CsvDiff::compare( $rows, $saved, [ 2 => '999' ] ) ) );
        // Another season is another competition.
        $this->assertSame( [ 'new' ], $this->statuses( CsvDiff::compare( $this->rows( 'Triatlón de Bermejales;25/09/2028;;;;;;' ), $saved ) ) );
    }

    public function test_link_is_filled_in_when_it_was_missing(): void {
        $saved = $this->saved( $this->rows( 'Triatlón A;11/04/2027;;;;;;' ) );
        $diff = CsvDiff::compare( $this->rows( 'Triatlón A;11/04/2027;;;;;;https://f.org/1' ), $saved )[2];
        $this->assertSame( [ 'changed', [ 'url' ] ], [ $diff['status'], array_keys( $diff['changes'] ) ] );
    }

    public function test_different_links_are_different_competitions(): void {
        $saved = $this->saved( $this->rows( 'Triatlón A;11/04/2027;;;;;;https://f.org/1' ) );
        $this->assertSame( [ 'new' ], $this->statuses( CsvDiff::compare( $this->rows( 'Triatlón A;11/04/2027;;;;;;https://f.org/2' ), $saved ) ) );
    }

    public function test_two_rows_for_one_competition_are_an_error_in_both(): void {
        $saved = $this->saved( $this->rows( 'Triatlón A;11/04/2027;;;;;;https://f.org/1' ) );
        $rows = $this->rows( 'Triatlón A;11/04/2027;;;;;;https://f.org/1', 'Triatlón A;11/04/2027;;;;;;' );
        $this->assertSame( [ 'error', 'error' ], $this->statuses( CsvDiff::compare( $rows, $saved ) ) );
        // The same with a competition that does not exist yet.
        $this->assertSame( [ 'error', 'error' ], $this->statuses( CsvDiff::compare( $rows, [] ) ) );
        // And when the manager chooses the same one twice.
        $saved = $this->saved( $this->rows( 'B;11/04/2027;;;;;;' ) );
        $rows = $this->rows( 'B;12/04/2027;;;;;;', 'B;13/04/2027;;;;;;' );
        $this->assertSame( [ 'error', 'error' ], $this->statuses( CsvDiff::compare( $rows, $saved, [ 2 => '101', 3 => '101' ] ) ) );
    }

    public function test_saved_deadline_after_the_new_date(): void {
        $saved = $this->saved( $this->rows( 'A;11/04/2027;;;;;05/04/2027;https://f.org/1' ) );
        $this->assertSame( [ 'error' ], $this->statuses( CsvDiff::compare( $this->rows( 'A;01/04/2027;;;;;;https://f.org/1' ), $saved ) ) );
        $this->assertSame( [ 'changed' ], $this->statuses( CsvDiff::compare( $this->rows( 'A;01/04/2027;;;;;25/03/2027;https://f.org/1' ), $saved ) ) );
    }

    public function test_rows_with_errors_never_match(): void {
        $saved = $this->saved( $this->rows( 'A;11/04/2027;;;;;;https://f.org/1' ) );
        $diff = CsvDiff::compare( $this->rows( 'A;32/04/2027;;;;;;https://f.org/1' ), $saved )[2];
        $this->assertSame( [ 'error', 0 ], [ $diff['status'], $diff['competition_id'] ] );
    }
}
