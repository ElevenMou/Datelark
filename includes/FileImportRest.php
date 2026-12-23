<?php
/**
 * REST routes for importing a file, under /wp-json/datelark/v1/import/file.
 *
 * Every route needs the core "import" capability and the usual REST nonce.
 * The uploaded file is read where PHP put it and never moved into the uploads folder.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Upload, check, import, cancel and undo.
 */
final class FileImportRest {

	public const BASE = '/import/file';

	/**
	 * Registers routes.
	 */
	public static function register_routes(): void {
		$job   = array(
			'job'   => array(
				'type'     => 'string',
				'required' => true,
			),
			'chunk' => array(
				'type'     => 'integer',
				'minimum'  => 0,
				'required' => true,
			),
		);
		$owner = static fn(): string => (string) get_current_user_id();

		self::route(
			'',
			\WP_REST_Server::READABLE,
			static fn() => array(
				'job'         => FileImport::public_job( $owner() ),
				'runs'        => FileImport::public_runs(),
				'can_publish' => FileImport::can_publish(),
			)
		);
		self::route( '', \WP_REST_Server::CREATABLE, array( self::class, 'upload' ) );
		self::route(
			'/check',
			\WP_REST_Server::CREATABLE,
			static function ( \WP_REST_Request $request ) use ( $owner ) {
				$settings = array( 'include_past' => (bool) $request['include_past'] );
				if ( is_array( $request['map'] ) ) {
					$settings['map'] = $request['map'];
				}
				$settings['order']   = (string) $request['order'];
				$settings['publish'] = $request['publish'] && FileImport::can_publish();
				return FileImport::check( $owner(), (string) $request['job'], (int) $request['chunk'], $settings );
			},
			$job + array(
				'map'          => array(
					'type'                 => 'object',
					'additionalProperties' => array( 'type' => 'integer' ),
				),
				'order'        => array(
					'type'    => 'string',
					'enum'    => array_merge( array( '' ), FileDates::ORDERS ),
					'default' => '',
				),
				'publish'      => array(
					'type'    => 'boolean',
					'default' => false,
				),
				'include_past' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		self::route(
			'/batch',
			\WP_REST_Server::CREATABLE,
			static fn( \WP_REST_Request $request ) => FileImport::batch( $owner(), (string) $request['job'], (int) $request['chunk'] ),
			$job
		);
		self::route(
			'/cancel',
			\WP_REST_Server::CREATABLE,
			static function () use ( $owner ) {
				$done = FileImport::cancel( $owner() );
				return is_wp_error( $done ) ? $done : array( 'runs' => FileImport::public_runs() );
			}
		);
		self::route(
			'/undo',
			\WP_REST_Server::CREATABLE,
			static function ( \WP_REST_Request $request ) {
				$type = get_post_type_object( PostTypes::EVENT );
				// Undo deletes events that may be someone else's.
				if ( ! $type || ! current_user_can( $type->cap->delete_others_posts ) ) {
					return new \WP_Error( 'datelark_file_undo', __( 'You may not delete the events of others, so you cannot undo an import.', 'datelark' ), array( 'status' => 403 ) );
				}
				return FileImport::undo( (string) $request['run'], (bool) $request['also_edited'] );
			},
			array(
				'run'         => array(
					'type'     => 'string',
					'required' => true,
				),
				'also_edited' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
	}

	/**
	 * Reads the uploaded file.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function upload( \WP_REST_Request $request ) {
		$file  = $request->get_file_params()['file'] ?? null;
		$error = is_array( $file ) && is_int( $file['error'] ?? null ) ? $file['error'] : UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_OK !== $error ) {
			$message = __( 'The file did not arrive. Choose it again.', 'datelark' );
			if ( in_array( $error, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ) {
				/* translators: %s: size, such as "2 MB". */
				$message = sprintf( __( 'This file is bigger than this site accepts (%s). Split it into smaller files.', 'datelark' ), size_format( wp_max_upload_size() ) );
			}
			return new \WP_Error( 'datelark_file_upload', $message, array( 'status' => 400 ) );
		}
		// Only a file PHP itself received in this request, never a path from the request.
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new \WP_Error( 'datelark_file_upload', __( 'The file did not arrive. Choose it again.', 'datelark' ), array( 'status' => 400 ) );
		}
		if ( ! in_array( strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) ), array( 'csv', 'tsv', 'txt', 'ics', 'ical', 'zip' ), true ) ) {
			return new \WP_Error( 'datelark_file_upload', __( 'Choose a file that ends in .csv or .ics.', 'datelark' ), array( 'status' => 400 ) );
		}
		// One byte more than the limit is enough for the reader to refuse it.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$bytes = file_get_contents( $file['tmp_name'], false, null, 0, CsvReader::MAX_BYTES + 1 );
		return FileImport::upload( (string) $bytes, (string) $file['name'], (string) get_current_user_id() );
	}

	/**
	 * Registers one route.
	 *
	 * @param string               $path     Path under BASE.
	 * @param string               $methods  Methods.
	 * @param callable             $callback Callback.
	 * @param array<string, mixed> $args     Arguments.
	 */
	private static function route( string $path, string $methods, callable $callback, array $args = array() ): void {
		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . $path,
			array(
				'methods'             => $methods,
				'callback'            => $callback,
				'permission_callback' => array( ImportRest::class, 'can_import' ),
				'args'                => $args,
			)
		);
	}
}
