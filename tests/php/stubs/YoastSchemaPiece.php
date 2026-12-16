<?php
/**
 * Stand-in for Yoast SEO's graph piece base class, which is not installed in
 * tests. SchemaTest gives it Yoast's class name.
 *
 * @package Datelark
 */

namespace Datelark\Tests\Stubs;

/**
 * Same shape as Yoast\WP\SEO\Generators\Schema\Abstract_Schema_Piece.
 */
abstract class YoastSchemaPiece {

	/**
	 * Yoast's context.
	 *
	 * @var mixed
	 */
	public $context;

	/**
	 * Yoast's helpers.
	 *
	 * @var mixed
	 */
	public $helpers;

	/**
	 * The piece's data.
	 *
	 * @return array|bool
	 */
	abstract public function generate();

	/**
	 * Whether the piece is output.
	 *
	 * @return bool
	 */
	abstract public function is_needed();
}
