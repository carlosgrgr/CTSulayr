<?php

namespace SulayrReservas\Swimmers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Límite semanal de un nadador. Único sitio donde se definen el rango y el valor por defecto.
 */
class WeeklyLimit {

	const MIN            = 1;
	const MAX            = 5;
	const DEFAULT_LIMIT  = 3;

	/** Starting limit for a record created by the club sync. */
	const CLUB_DEFAULT_LIMIT = 2;

	/** Limit of a club swimmer with the reduced rate (Natación plus Competición). */
	const CLUB_REDUCED_LIMIT = 1;

	/**
	 * Limit the club sync gives to a swimmer.
	 *
	 * @param bool $reduced Reduced rate.
	 * @return int
	 */
	public static function forClub( $reduced ) {
		return $reduced ? self::CLUB_REDUCED_LIMIT : self::CLUB_DEFAULT_LIMIT;
	}

	/**
	 * @param mixed $value Valor ya almacenado o recibido.
	 * @return bool
	 */
	public static function isValid( $value ) {
		if ( is_bool( $value ) || is_array( $value ) || is_object( $value ) || null === $value ) {
			return false;
		}

		return 1 === preg_match( '/^[1-5]$/', (string) $value );
	}

	/**
	 * @param mixed $value Valor de la ficha. Si no es válido, el defecto.
	 * @return int
	 */
	public static function normalize( $value ) {
		return self::isValid( $value ) ? (int) $value : self::DEFAULT_LIMIT;
	}
}
