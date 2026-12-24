<?php
/**
 * REST routes for the importer screen, under /wp-json/datelark/v1/import/tec.
 *
 * Every route needs the core "import" capability (admins by default) and the
 * usual REST nonce, which apiFetch sends.
 *
 * @package Datelark
 */

namespace Datelark;

defined( 'ABSPATH' ) || exit;

/**
 * Scan, dry run, import, undo, keep, the redirect switch and the calendar page.
 */
final class ImportRest {

	public const BASE = '/import/tec';

	/**
	 * Registers routes.
	 */
	public static function register_routes(): void {
		$permission = array( self::class, 'can_import' );

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static fn() => rest_ensure_response( Importer::scan() ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static function ( \WP_REST_Request $request ) {
					return rest_ensure_response(
						Importer::preview(
							array(
								'phase' => (string) $request->get_param( 'phase' ),
								'after' => (int) $request->get_param( 'after' ),
							)
						)
					);
				},
				'permission_callback' => $permission,
				'args'                => array(
					'phase' => array(
						'type'    => 'string',
						'enum'    => Importer::PHASES,
						'default' => Importer::PHASES[0],
					),
					'after' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/batch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static function ( \WP_REST_Request $request ) {
					return rest_ensure_response( Importer::batch( (bool) $request->get_param( 'restart' ) ) );
				},
				'permission_callback' => $permission,
				'args'                => array(
					'restart' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/undo',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static function ( \WP_REST_Request $request ) {
					return rest_ensure_response( Importer::undo( (bool) $request->get_param( 'also_edited' ) ) );
				},
				'permission_callback' => $permission,
				'args'                => array(
					'also_edited' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/keep',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static fn() => rest_ensure_response( Importer::keep() ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/redirects',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static function ( \WP_REST_Request $request ) {
					Importer::set_redirects( (bool) $request->get_param( 'enabled' ) );
					return rest_ensure_response( array( 'redirects' => Importer::redirects_enabled() ) );
				},
				'permission_callback' => $permission,
				'args'                => array(
					'enabled' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			)
		);

		// Whether the user may create pages is checked where the page is made.
		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/page',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => static fn() => rest_ensure_response( CalendarPage::create() ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			Rest::ROUTE_NAMESPACE,
			self::BASE . '/report',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => static fn() => rest_ensure_response( Importer::report() ),
				'permission_callback' => $permission,
			)
		);
	}

	/**
	 * Whether the current user may run imports.
	 *
	 * @return true|\WP_Error
	 */
	public static function can_import() {
		if ( current_user_can( 'import' ) ) {
			return true;
		}
		return new \WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to import events.', 'datelark' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
