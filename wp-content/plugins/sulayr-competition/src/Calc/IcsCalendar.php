<?php
namespace SulayrCompetition\Calc;

/**
 * Writes an iCalendar file (RFC 5545) with whole-day events. No WordPress here.
 */
class IcsCalendar {

    private const EOL = "\r\n";
    private const MAX_OCTETS = 75;

    /**
     * @param string  $name   Name of the calendar.
     * @param array[] $events uid, date (Y-m-d), title and, optionally, location, description and url.
     * @param string  $stamp  Time of the file in UTC, Ymd\THis\Z.
     */
    public static function build( string $name, array $events, string $stamp ): string {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Club Triatlon Sulayr//Calendario de competiciones//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escape( $name ),
            'REFRESH-INTERVAL;VALUE=DURATION:PT12H',
            'X-PUBLISHED-TTL:PT12H',
        ];
        foreach ( $events as $event ) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $event['uid'];
            $lines[] = 'DTSTAMP:' . $stamp;
            $lines[] = 'DTSTART;VALUE=DATE:' . str_replace( '-', '', $event['date'] );
            // The end is not included.
            $lines[] = 'DTEND;VALUE=DATE:' . str_replace( '-', '', Dates::add_days( $event['date'], 1 ) );
            $lines[] = 'SUMMARY:' . self::escape( $event['title'] );
            foreach ( [ 'location' => 'LOCATION', 'description' => 'DESCRIPTION' ] as $key => $property ) {
                if ( '' !== ( $event[ $key ] ?? '' ) ) {
                    $lines[] = $property . ':' . self::escape( $event[ $key ] );
                }
            }
            if ( '' !== ( $event['url'] ?? '' ) ) {
                $lines[] = 'URL:' . preg_replace( '/[\r\n]+/', '', $event['url'] );
            }
            $lines[] = 'TRANSP:TRANSPARENT';
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';

        return implode( self::EOL, array_map( [ self::class, 'fold' ], $lines ) ) . self::EOL;
    }

    private static function escape( string $text ): string {
        return str_replace( [ '\\', ';', ',', "\r\n", "\n", "\r" ], [ '\\\\', '\;', '\,', '\n', '\n', '\n' ], $text );
    }

    /**
     * Lines have 75 octets at most, without splitting a character.
     */
    private static function fold( string $line ): string {
        $out = '';
        $length = 0;
        foreach ( preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY ) ?: [] as $char ) {
            if ( $length + strlen( $char ) > self::MAX_OCTETS ) {
                $out .= self::EOL . ' ';
                $length = 1;
            }
            $out .= $char;
            $length += strlen( $char );
        }

        return $out;
    }
}
