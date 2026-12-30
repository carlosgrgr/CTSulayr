<?php
use PHPUnit\Framework\TestCase;
use SulayrCompetition\Calc\Text;

class TextTest extends TestCase {

    public function test_has_words(): void {
        $this->assertTrue( Text::has_words( 'Granada', 'granada' ) );
        $this->assertTrue( Text::has_words( 'Guadix (GRANADA)', 'Granada' ) );
        $this->assertTrue( Text::has_words( 'Almería', 'almeria' ) );
        $this->assertTrue( Text::has_words( 'Roquetas, Almería', ' Almería ' ) );
        $this->assertFalse( Text::has_words( 'Granadilla', 'Granada' ) );
        $this->assertFalse( Text::has_words( 'Málaga', 'Granada' ) );
        $this->assertFalse( Text::has_words( '', 'Granada' ) );
        $this->assertFalse( Text::has_words( 'Granada', '' ) );
    }
}
