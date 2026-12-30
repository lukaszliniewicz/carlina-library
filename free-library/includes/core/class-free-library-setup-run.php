<?php
/**
 * The whole setup in one go.
 *
 * The guided screen, `wp free-library setup` and the MCP tool all ask this one
 * routine. It checks every answer before it writes the first and then goes
 * through the stages of the setup with the services that the advanced screen
 * uses, so the record of the setup stays what it is.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Where the setup stands, what an answer may be and how it is carried out. */
final class Free_Library_Setup_Run {
	const STATUS_OPEN        = 'open';
	const STATUS_BEGUN       = 'begun';
	const STATUS_FINISHED    = 'finished';
	const STATUS_UNAVAILABLE = 'unavailable';
	const STATUS_STUCK       = 'stuck';

	/** The answers that may be given. */
	const FIELDS = array( 'type', 'name', 'summary', 'audience', 'page', 'roles' );

	/** The kinds of library that can be set up; the host-managed one is not among them. */
	const TYPES = array( 'personal_vault', 'private_circle', 'family_library', 'personal_publisher', 'organization_library' );

	/** The kinds whose summary may be left out. */
	const SUMMARY_OPTIONAL = array( 'personal_vault', 'private_circle', 'family_library' );

	/** Who can see the library, as catalogue and access visibility. */
	const AUDIENCES = array(
		'everyone'        => array( 'public', 'public' ),
		'readers_sign_in' => array( 'public', 'members_only' ),
		'members'         => array( 'members_only', 'members_only' ),
	);

	/**
	 * Where the setup stands and what is set.
	 *
	 * While it is open or begun, `choices` says what can be answered.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function status(): array|WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::forbidden();
		}
		$found = self::find();
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$status = $found['status'];
		$reply  = array(
			'status'   => $status,
			'type'     => null,
			'name'     => null,
			'audience' => null,
			'page'     => null,
		);
		if ( self::STATUS_UNAVAILABLE === $status ) {
			return $reply;
		}
		if ( self::STATUS_OPEN !== $status ) {
			$operation     = $found['operation'];
			$reply['type'] = $operation['preset_id'] ?? $found['finished_type'];
			$name          = self::saved_name( $found['state'] );
			$reply['name'] = '' === $name ? null : $name;
			if ( self::STATUS_FINISHED === $status || self::visible( $operation ) ) {
				$reply['audience'] = self::current_audience();
			}
			$reply['page'] = self::current_page();
		}
		if ( self::STATUS_OPEN === $status || self::STATUS_BEGUN === $status ) {
			$choices = self::choices( $found['operation'] );
			if ( is_wp_error( $choices ) ) {
				return $choices;
			}
			$reply['choices'] = $choices;
		}
		return $reply;
	}

	/** Whether a setup was begun on this new site and is not finished, also when it broke off before its first stage. */
	public static function is_begun(): bool {
		$found = self::find();
		return ! is_wp_error( $found ) && in_array( $found['status'], array( self::STATUS_BEGUN, self::STATUS_STUCK ), true );
	}

	/**
	 * Why the setup cannot be run now, or null when it can.
	 *
	 * @return WP_Error|null
	 */
	public static function refusal(): ?WP_Error {
		if ( ! current_user_can( 'manage_options' ) ) {
			return self::forbidden();
		}
		$found = self::find();
		return is_wp_error( $found ) ? $found : self::refused_for( $found['status'] );
	}

	/**
	 * Check and complete every answer and write nothing.
	 *
	 * @param array<array-key,mixed> $answers type, name, summary, audience, page and roles.
	 * @param int                    $actor   The current user, who must manage the site.
	 * @return array{type:string,name:string,summary:string,audience:string,page:int|string,roles:array<string,string>}|WP_Error
	 */
	public static function check( array $answers, int $actor ): array|WP_Error {
		$checked = self::checked( $answers, $actor );
		return is_wp_error( $checked ) ? $checked : $checked['answers'];
	}

	/**
	 * Set the library up, or go on with a run of the same kind that broke off.
	 *
	 * One run at a time: the name and the summary are saved before there is an
	 * operation, so a second run could put its own under the first one's stages.
	 *
	 * @param array<array-key,mixed> $answers As for check().
	 * @param int                    $actor   The current user, who must manage the site.
	 * @return array<string,mixed>|WP_Error Where the setup stands afterwards, as status().
	 */
	public static function run( array $answers, int $actor ): array|WP_Error {
		global $wpdb;
		// GET_LOCK names are server-wide: database and prefix scope this one.
		$lock = 'free_library_setup_run_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) . '|' . $wpdb->prefix ), 0, 16 );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock ) ) ) {
			return new WP_Error( 'free_library_setup_busy', __( 'Another setup is under way. Try again in a moment.', 'free-library' ), array( 'status' => 409 ) );
		}
		try {
			return self::run_alone( $answers, $actor );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
	}

	/**
	 * The run itself, while no other one goes on.
	 *
	 * @param array<array-key,mixed> $answers As for check().
	 * @param int                    $actor   The current user.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function run_alone( array $answers, int $actor ): array|WP_Error {
		$checked = self::checked( $answers, $actor );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$answers   = $checked['answers'];
		$operation = $checked['operation'];

		// An operation that changed nothing yet would hold on to the answers from before.
		if ( null !== $operation && self::changed_nothing( $operation ) ) {
			$abandoned = Free_Library_Setup_Adoption_Service::abandon( self::command( Free_Library_Setup_Adoption_Service::COMMAND_ABANDON, $operation ) );
			if ( is_wp_error( $abandoned ) ) {
				return $abandoned;
			}
			$operation = null;
		}
		if ( null === $operation ) {
			$operation = self::begin( $answers, $checked['state'] );
			if ( is_wp_error( $operation ) ) {
				return $operation;
			}
		}
		$operation = self::roles_stage( $operation, $answers['roles'] );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		$operation = self::page_stage( $operation, $answers['page'] );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		$closed = Free_Library_Setup_Adoption_Service::finalize( self::command( Free_Library_Setup_Adoption_Service::COMMAND_FINALIZE, $operation ) );
		if ( is_wp_error( $closed ) ) {
			return $closed;
		}
		return 'verified' === ( $closed['status'] ?? null ) ? self::status() : self::stuck();
	}

	/**
	 * Where the setup stands, with the records that say so.
	 *
	 * Once the name is saved the setup is not "offered" any more, so an unfinished
	 * one is known from the journal: finished is what the journal holds as
	 * verified; begun is a new site (it has the activation marker) that is
	 * configured and holds no such record. Anything that cannot be told apart
	 * counts as finished, so an existing library is never set up again.
	 *
	 * @return array{status:string,state:array<string,mixed>,operation:array<string,mixed>|null,finished_type:string|null}|WP_Error
	 */
	private static function find(): array|WP_Error {
		$found   = array(
			'status'        => self::STATUS_UNAVAILABLE,
			'state'         => array(),
			'operation'     => null,
			'finished_type' => null,
		);
		$context = Free_Library_Installation_Context::get_current();
		if ( is_multisite() || Free_Library_Installation_Context::COMPATIBILITY_PROFILE_IARF === $context['compatibility_profile'] ) {
			return $found;
		}
		$state = Free_Library_Setup_State::read();
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$journal = Free_Library_Setup_Adoption_Service::status();
		if ( is_wp_error( $journal ) ) {
			return $journal;
		}
		foreach ( $journal['terminal_summaries'] as $summary ) {
			if ( 'verified' === $summary['status'] ) {
				$found['finished_type'] = (string) $summary['preset_id'];
			}
		}
		$found['state']     = $state;
		$found['operation'] = $journal['active_operation'];
		$installation       = $state['installation'];

		if ( Free_Library_Installation_Context::is_setup_offered() ) {
			$found['status'] = null === $found['operation'] ? self::STATUS_OPEN : self::STATUS_BEGUN;
		} elseif ( null !== $found['finished_type'] ) {
			$found['status']    = self::STATUS_FINISHED;
			$found['operation'] = null;
		} elseif (
			'configured' === $installation['setup_status']
			&& 'neutral' === $installation['compatibility_profile']
			// A full journal may have dropped the record of the finished setup.
			&& count( $journal['terminal_summaries'] ) < Free_Library_Setup_Adoption_Journal::MAX_TERMINAL_SUMMARIES
			&& Free_Library_Installation_Lifecycle::has_valid_marker()
		) {
			$found['status'] = self::STATUS_BEGUN;
		} else {
			// An older site that never had the setup, or one that was set up before there was a journal or by hand.
			$found['status']    = 'configured' === $installation['setup_status'] ? self::STATUS_FINISHED : self::STATUS_UNAVAILABLE;
			$found['operation'] = null;
		}
		if ( self::STATUS_BEGUN === $found['status'] && null !== $found['operation'] && self::is_stuck( $found['operation'] ) ) {
			$found['status'] = self::STATUS_STUCK;
		}
		return $found;
	}

	/**
	 * The completed answers and the operation that they would go on with.
	 *
	 * @param array<array-key,mixed> $answers As for check().
	 * @param int                    $actor   The current user.
	 * @return array{answers:array{type:string,name:string,summary:string,audience:string,page:int|string,roles:array<string,string>},operation:array<string,mixed>|null,state:array<string,mixed>}|WP_Error
	 */
	private static function checked( array $answers, int $actor ): array|WP_Error {
		if ( $actor < 1 || get_current_user_id() !== $actor || ! user_can( $actor, 'manage_options' ) ) {
			return self::forbidden();
		}
		$found = self::find();
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		$refusal = self::refused_for( $found['status'] );
		if ( null !== $refusal ) {
			return $refusal;
		}
		foreach ( array_keys( $answers ) as $field ) {
			if ( ! in_array( $field, self::FIELDS, true ) ) {
				return self::invalid( (string) $field, __( 'This is not an answer the setup takes.', 'free-library' ) );
			}
		}
		$operation = $found['operation'];
		$applied   = null !== $operation && ! self::changed_nothing( $operation );

		$type = $answers['type'] ?? null;
		if ( ! is_string( $type ) || ! in_array( $type, self::TYPES, true ) ) {
			/* translators: %s: the kinds of library, separated by commas. */
			return self::invalid( 'type', sprintf( __( 'Say which kind of library it is: %s.', 'free-library' ), implode( ', ', self::TYPES ) ) );
		}
		if ( $applied && $operation['preset_id'] !== $type ) {
			return self::stuck( __( 'The setup was begun for another kind of library. Go on with that kind, or undo it on the advanced setup screen.', 'free-library' ) );
		}

		$name = self::text( $answers['name'] ?? '', Free_Library_Public_Presentation::MAX_CATALOGUE_NAME_LENGTH );
		if ( null === $name || strlen( $name ) > Free_Library_Setup_State::MAX_IDENTITY_NAME_LENGTH || '' === trim( sanitize_text_field( $name ) ) ) {
			return self::invalid( 'name', __( 'Give the library a name of up to 190 characters, in plain text without links.', 'free-library' ) );
		}
		if ( $applied && trim( sanitize_text_field( $name ) ) !== self::saved_name( $found['state'] ) ) {
			return self::invalid( 'name', __( 'The setup went on under another name. Give that name; it can be changed afterwards in Settings.', 'free-library' ) );
		}

		$saved_summary = null;
		if ( $applied ) {
			$presentation = Free_Library_Public_Presentation::read();
			if ( is_wp_error( $presentation ) ) {
				return $presentation;
			}
			$saved_summary = $presentation['presentation']['catalogue_summary'] ?? null;
		}
		$summary = $answers['summary'] ?? '';
		if ( '' === $summary ) {
			$summary = $saved_summary ?? ( in_array( $type, self::SUMMARY_OPTIONAL, true ) ? __( 'A private library.', 'free-library' ) : '' );
		}
		$summary = self::text( $summary, Free_Library_Public_Presentation::MAX_CATALOGUE_SUMMARY_LENGTH );
		if ( null === $summary ) {
			return self::invalid( 'summary', __( 'Describe the library in a sentence of up to 500 characters, in plain text without links.', 'free-library' ) );
		}
		if ( null !== $saved_summary && $summary !== $saved_summary ) {
			return self::invalid( 'summary', __( 'The setup went on with another description. Leave it out; it can be changed afterwards in Settings.', 'free-library' ) );
		}

		$fixed    = self::fixed_audience( $type );
		$audience = $answers['audience'] ?? null;
		$set      = $applied ? self::current_audience() : null;
		if ( null !== $audience && '' !== $audience && ( ! is_string( $audience ) || ! isset( self::AUDIENCES[ $audience ] ) ) ) {
			return self::invalid( 'audience', __( 'Say who can see it: everyone, readers_sign_in or members.', 'free-library' ) );
		}
		if ( null === $audience || '' === $audience ) {
			$audience = $fixed ?? $set;
			if ( null === $audience ) {
				return self::invalid( 'audience', __( 'Say who can see it: everyone, readers_sign_in or members.', 'free-library' ) );
			}
		} elseif ( null !== $fixed && $fixed !== $audience ) {
			return self::invalid( 'audience', __( 'This kind of library does not leave that choice. Leave the audience out.', 'free-library' ) );
		} elseif ( null !== $set && $set !== $audience ) {
			return self::invalid( 'audience', __( 'The setup already set who can see the library. Leave the audience out; it can be changed afterwards in Settings.', 'free-library' ) );
		}

		$page = self::chosen_page( $answers['page'] ?? null, $operation );
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		$roles = self::chosen_roles( $type, $answers['roles'] ?? array(), $operation );
		if ( is_wp_error( $roles ) ) {
			return $roles;
		}

		return array(
			'answers'   => array(
				'type'     => $type,
				'name'     => $name,
				'summary'  => $summary,
				'audience' => $audience,
				'page'     => $page,
				'roles'    => $roles,
			),
			'operation' => $operation,
			'state'     => $found['state'],
		);
	}

	/**
	 * A trimmed text that the public presentation takes, or null.
	 *
	 * @param mixed $value          Answer.
	 * @param int   $maximum_length Longest accepted text.
	 */
	private static function text( $value, int $maximum_length ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );
		return Free_Library_Public_Presentation::accepts_text( $value, $maximum_length ) ? $value : null;
	}

	/**
	 * The page as answered, as recorded already, or else the one that serves now.
	 *
	 * @param mixed                    $answer    `new`, a page number or nothing.
	 * @param array<string,mixed>|null $operation Active operation.
	 * @return int|string|WP_Error A page number or `new`.
	 */
	private static function chosen_page( $answer, ?array $operation ): int|string|WP_Error {
		$given = null !== $answer && '' !== $answer;
		if ( $given && 'new' !== $answer && ( ! is_int( $answer ) || ! self::shows_catalogue( $answer ) ) ) {
			return self::invalid( 'page', __( 'Give "new" or the number of a published page that shows the catalogue.', 'free-library' ) );
		}
		$recorded = $operation['catalogue_page'] ?? null;
		if ( null !== $recorded ) {
			$chosen = 'create_new' === $recorded['choice']['kind'] ? 'new' : (int) ( $recorded['page']['page_id'] ?? 0 );
			if ( $given && $chosen !== $answer ) {
				return self::invalid( 'page', __( 'The setup already chose the page. Leave it out; it can be changed afterwards in Settings.', 'free-library' ) );
			}
			return $chosen;
		}
		if ( ! $given ) {
			$current = Free_Library_Setup_Adoption_Page::read_option();
			if ( is_wp_error( $current ) ) {
				return $current;
			}
			if ( (int) $current['value'] > 0 && self::shows_catalogue( (int) $current['value'] ) ) {
				$answer = (int) $current['value'];
			} else {
				$candidates = Free_Library_Setup_Adoption_Page::candidates();
				if ( is_wp_error( $candidates ) ) {
					return $candidates;
				}
				$answer = $candidates['candidates'][0]['page_id'] ?? 'new';
			}
		}
		if ( 'new' === $answer && ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'publish_pages' ) ) ) {
			return self::invalid( 'page', __( 'You may not publish pages here. Give the number of a page that shows the catalogue.', 'free-library' ) );
		}
		return $answer;
	}

	/** Whether a page is published and shows the catalogue. */
	private static function shows_catalogue( int $page_id ): bool {
		$page = $page_id > 0 ? get_post( $page_id ) : null;
		return null !== $page && 'page' === $page->post_type && 'publish' === $page->post_status && has_shortcode( $page->post_content, 'free_library' );
	}

	/**
	 * A role for each assignment of the kind: the one answered, else the one recorded, else the suggested one.
	 *
	 * @param string                   $type      Kind of library.
	 * @param mixed                    $answer    Role by assignment.
	 * @param array<string,mixed>|null $operation Active operation.
	 * @return array<string,string>|WP_Error
	 */
	private static function chosen_roles( string $type, $answer, ?array $operation ): array|WP_Error {
		$candidates = Free_Library_Setup_Adoption_Service::role_candidates( $type );
		if ( is_wp_error( $candidates ) ) {
			return $candidates;
		}
		$usable = Free_Library_Setup_Adoption_Role_Capability::role_slugs();
		if ( is_wp_error( $usable ) ) {
			return $usable;
		}
		$recorded = array();
		foreach ( $operation['role_capability']['assignments'] ?? array() as $assignment ) {
			$recorded[ $assignment['assignment_key'] ] = $assignment['role_slug'];
		}
		if ( ! is_array( $answer ) ) {
			return self::invalid( 'roles', __( 'Give the roles as assignment and role.', 'free-library' ) );
		}
		$roles = array();
		foreach ( $candidates['assignments'] as $assignment ) {
			$key  = $assignment['assignment_key'];
			$role = $answer[ $key ] ?? $recorded[ $key ] ?? $assignment['suggested_role_slug'];
			if ( ! in_array( $role, $usable, true ) ) {
				/* translators: %s: what somebody does in the library, such as "managers". */
				return self::invalid( 'roles', sprintf( __( 'Choose a role that this site has for "%s".', 'free-library' ), $key ) );
			}
			if ( isset( $recorded[ $key ] ) && $recorded[ $key ] !== $role ) {
				return self::invalid( 'roles', __( 'The setup already gave the roles. Leave them out.', 'free-library' ) );
			}
			$roles[ $key ] = $role;
		}
		$unknown = array_diff( array_map( 'strval', array_keys( $answer ) ), array_keys( $roles ) );
		if ( array() !== $unknown ) {
			/* translators: %s: assignment names, separated by commas. */
			return self::invalid( 'roles', sprintf( __( 'This kind of library has no: %s.', 'free-library' ), implode( ', ', $unknown ) ) );
		}
		if ( count( array_unique( $roles ) ) !== count( $roles ) ) {
			return self::invalid( 'roles', __( 'Choose a different role for each.', 'free-library' ) );
		}
		return $roles;
	}

	/**
	 * Save the details, then plan and apply who can see the library.
	 *
	 * @param array{type:string,name:string,summary:string,audience:string,page:int|string,roles:array<string,string>} $answers Completed answers.
	 * @param array<string,mixed>                                                                                      $state   The setup state that the answers were checked against: when somebody changed it since, the run ends here.
	 * @return array<string,mixed>|WP_Error The operation.
	 */
	private static function begin( array $answers, array $state ): array|WP_Error {
		$preset = Free_Library_Preset_Contract::get_schema()['presets'][ $answers['type'] ];
		$state  = Free_Library_Setup_State::replace(
			array(
				'command'           => Free_Library_Setup_State::COMMAND_REPLACE,
				'command_version'   => Free_Library_Setup_State::COMMAND_VERSION,
				'expected_revision' => $state['revision'],
				'installation'      => array(
					'setup_status'          => 'configured',
					'compatibility_profile' => $preset['compatibility_profile'],
					'identity'              => array(
						'kind' => $preset['identity_kind'],
						'name' => $answers['name'],
						'slug' => $state['installation']['identity']['slug'],
					),
				),
			)
		);
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$presentation = Free_Library_Public_Presentation::read();
		if ( is_wp_error( $presentation ) ) {
			return $presentation;
		}
		$saved = Free_Library_Public_Presentation::replace(
			array(
				'command'           => Free_Library_Public_Presentation::COMMAND_REPLACE,
				'command_version'   => Free_Library_Public_Presentation::COMMAND_VERSION,
				'expected_revision' => $presentation['revision'],
				'presentation'      => array(
					'catalogue_name'    => $answers['name'],
					'catalogue_summary' => $answers['summary'],
				),
			)
		);
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		do_action( 'iarf_site_text_changed', Free_Library_Public_Presentation::SITE_TEXT_GROUP );

		$visibility = self::AUDIENCES[ $answers['audience'] ];
		$operation  = Free_Library_Setup_Adoption_Service::preview(
			array(
				'command'                 => Free_Library_Setup_Adoption_Service::COMMAND_PREVIEW,
				'command_version'         => Free_Library_Setup_Adoption_Service::COMMAND_VERSION,
				'expected_setup_revision' => $state['revision'],
				'preset_id'               => $answers['type'],
				'exposure_choices'        => null !== self::fixed_audience( $answers['type'] ) ? array() : array(
					'catalogue_visibility' => $visibility[0],
					'access_visibility'    => $visibility[1],
				),
			)
		);
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		$operation = self::confirmed( $operation, 'apply_visibility' );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		return self::visible( $operation ) && 'awaiting_next_step' === $operation['status'] ? $operation : self::stuck();
	}

	/**
	 * Give the roles their part, unless that was done.
	 *
	 * @param array<string,mixed>  $operation Operation with its visibility applied.
	 * @param array<string,string> $roles     Role by assignment.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function roles_stage( array $operation, array $roles ): array|WP_Error {
		if ( 'verified' === ( $operation['role_capability']['status'] ?? null ) ) {
			return $operation;
		}
		if ( ! isset( $operation['role_capability'] ) ) {
			$assignments = array();
			foreach ( $roles as $key => $role ) {
				$assignments[] = array(
					'assignment_key' => $key,
					'role_slug'      => $role,
				);
			}
			$operation = Free_Library_Setup_Adoption_Service::prepare_role_capabilities(
				self::command( Free_Library_Setup_Adoption_Service::COMMAND_PREPARE_ROLE_CAPABILITIES, $operation, array( 'role_assignments' => $assignments ) )
			);
			if ( is_wp_error( $operation ) ) {
				return $operation;
			}
		}
		$operation = self::confirmed( $operation, 'apply_role_capabilities' );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		return 'verified' === ( $operation['role_capability']['status'] ?? null ) ? $operation : self::stuck();
	}

	/**
	 * Make or choose the catalogue's page, unless that was done.
	 *
	 * @param array<string,mixed> $operation Operation with its roles applied.
	 * @param int|string          $page      A page number or `new`.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function page_stage( array $operation, int|string $page ): array|WP_Error {
		if ( 'verified' === ( $operation['catalogue_page']['status'] ?? null ) ) {
			return $operation;
		}
		if ( ! isset( $operation['catalogue_page'] ) ) {
			$choice    = is_int( $page ) ? array(
				'kind'    => 'use_existing',
				'page_id' => $page,
			) : array( 'kind' => 'create_new' );
			$operation = Free_Library_Setup_Adoption_Service::prepare_catalogue_page(
				self::command( Free_Library_Setup_Adoption_Service::COMMAND_PREPARE_CATALOGUE_PAGE, $operation, array( 'page_choice' => $choice ) )
			);
			if ( is_wp_error( $operation ) ) {
				return $operation;
			}
		}
		$operation = self::confirmed( $operation, 'apply_catalogue_page' );
		if ( is_wp_error( $operation ) ) {
			return $operation;
		}
		return 'verified' === ( $operation['catalogue_page']['status'] ?? null ) ? $operation : self::stuck();
	}

	/**
	 * Take a confirmation for one stage and use it at once.
	 *
	 * @param array<string,mixed> $operation Operation as the server last answered it.
	 * @param string              $action    apply_visibility, apply_role_capabilities or apply_catalogue_page.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function confirmed( array $operation, string $action ): array|WP_Error {
		$confirmation = Free_Library_Setup_Adoption_Service::confirm( self::command( 'installation_adoption.confirm', $operation, array( 'action' => $action ) ) );
		if ( is_wp_error( $confirmation ) ) {
			return $confirmation;
		}
		$command = self::command( 'installation_adoption.' . $action, $confirmation, array( 'confirmation_token' => $confirmation['confirmation_token'] ) );
		if ( 'apply_role_capabilities' === $action ) {
			$command['command_version'] = 3;
			return Free_Library_Setup_Adoption_Service::apply_role_capabilities( $command );
		}
		if ( 'apply_catalogue_page' === $action ) {
			$command['command_version'] = 2;
			return Free_Library_Setup_Adoption_Service::apply_catalogue_page( $command );
		}
		return Free_Library_Setup_Adoption_Service::apply_visibility( $command );
	}

	/**
	 * One command of the adoption service, bound to the operation's revisions.
	 *
	 * @param string              $name      Command name.
	 * @param array<string,mixed> $operation Operation as the server last answered it.
	 * @param array<string,mixed> $more      The fields of this command.
	 * @return array<string,mixed>
	 */
	private static function command( string $name, array $operation, array $more = array() ): array {
		return $more + array(
			'command'                     => $name,
			'command_version'             => 1,
			'expected_journal_revision'   => $operation['journal_revision'],
			'expected_operation_revision' => $operation['operation_revision'],
			'operation_id'                => $operation['operation_id'],
			'plan_fingerprint'            => $operation['plan_fingerprint'],
		);
	}

	/**
	 * Whether an operation can be given up without undoing anything.
	 *
	 * @param array<string,mixed> $operation Operation.
	 */
	private static function changed_nothing( array $operation ): bool {
		if ( ! in_array( $operation['status'], array( 'previewed', 'confirmation_issued' ), true ) || 'not_available' !== $operation['rollback']['status'] ) {
			return false;
		}
		foreach ( $operation['steps'] as $step ) {
			if ( 'planned' !== $step['status'] ) {
				return false;
			}
		}
		$page = $operation['catalogue_page'] ?? null;
		if ( null !== $page && ( 'planned' !== $page['status'] || 'not_available' !== $page['rollback']['status'] || 'not_started' !== $page['verification']['status'] ) ) {
			return false;
		}
		return 'planned' === ( $operation['role_capability']['status'] ?? 'planned' );
	}

	/**
	 * Whether who can see the library has been applied and not taken back.
	 *
	 * @param array<string,mixed>|null $operation Operation.
	 */
	private static function visible( ?array $operation ): bool {
		foreach ( $operation['steps'] ?? array() as $step ) {
			if ( 'exposure_visibility' === $step['step_id'] ) {
				return 'verified' === $step['status'] && 'rolled_back' !== $operation['rollback']['status'];
			}
		}
		return false;
	}

	/**
	 * Whether the operation is in a state that only the advanced screen can settle.
	 *
	 * @param array<string,mixed> $operation Operation.
	 */
	private static function is_stuck( array $operation ): bool {
		if ( ! in_array( $operation['preset_id'], self::TYPES, true ) || 2 === (int) $operation['command_version'] ) {
			return true;
		}
		if ( ! in_array( $operation['status'], array( 'previewed', 'confirmation_issued', 'awaiting_next_step' ), true ) ) {
			return true;
		}
		$page = $operation['catalogue_page'] ?? null;
		$role = $operation['role_capability'] ?? null;
		foreach ( array_merge( $operation['steps'], array( $page, $role ) ) as $stage ) {
			if ( in_array( $stage['status'] ?? null, array( 'failed', 'drifted', 'rolled_back' ), true ) ) {
				return true;
			}
		}
		if ( self::changed_nothing( $operation ) ) {
			return false;
		}
		// An undo that began can only go on, on the advanced screen. A page that was the catalogue already has nothing to take back.
		if ( ! self::visible( $operation ) || ( null !== $page && 'verified' !== $page['status'] && 'rolled_back' === $page['rollback']['status'] ) ) {
			return true;
		}
		if ( 'confirmation_issued' !== $operation['status'] ) {
			return false;
		}
		return ! str_starts_with( (string) ( $operation['issued_action'] ?? '' ), 'apply_' );
	}

	/** Who can see the library of this kind, or null when that is asked. */
	private static function fixed_audience( string $type ): ?string {
		$intent = Free_Library_Preset_Contract::get_schema()['presets'][ $type ]['exposure_intent'];
		return 'explicit_default' === $intent['kind'] ? self::audience( $intent['catalogue_visibility'], $intent['access_visibility'] ) : null;
	}

	/**
	 * The audience of the two visibility settings, or null.
	 *
	 * @param mixed $catalogue Catalogue visibility.
	 * @param mixed $access    Access visibility.
	 */
	private static function audience( $catalogue, $access ): ?string {
		$audience = array_search( array( $catalogue, $access ), self::AUDIENCES, true );
		return false === $audience ? null : $audience;
	}

	/** Who can see the library now. */
	private static function current_audience(): ?string {
		return self::audience( get_option( 'free_library_catalogue_visibility' ), get_option( 'free_library_access_visibility' ) );
	}

	/**
	 * The name as the setup state holds it.
	 *
	 * @param array<string,mixed> $state Setup state.
	 */
	private static function saved_name( array $state ): string {
		return (string) ( $state['installation']['identity']['name'] ?? '' );
	}

	/**
	 * The catalogue's page as it is set, or null.
	 *
	 * @return array{id:int,title:string,url:string}|null
	 */
	private static function current_page(): ?array {
		$current = Free_Library_Setup_Adoption_Page::read_option();
		$page    = is_wp_error( $current ) || (int) $current['value'] < 1 ? null : get_post( (int) $current['value'] );
		if ( null === $page || 'publish' !== $page->post_status ) {
			return null;
		}
		return array(
			'id'    => (int) $page->ID,
			'title' => Free_Library_Setup_Adoption_Page::bounded_title( $page->post_title ),
			'url'   => (string) get_permalink( $page ),
		);
	}

	/**
	 * What can be answered here, and the page that is taken without an answer.
	 *
	 * @param array<string,mixed>|null $operation Active operation.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function choices( ?array $operation ): array|WP_Error {
		$pages = Free_Library_Setup_Adoption_Page::candidates();
		if ( is_wp_error( $pages ) ) {
			return $pages;
		}
		$page = self::chosen_page( null, $operation );
		$page = is_int( $page ) ? get_post( $page ) : null;
		$types = array();
		$roles = array();
		foreach ( self::TYPES as $type ) {
			$fixed      = self::fixed_audience( $type );
			$types[]    = array(
				'type'           => $type,
				'audience_fixed' => null !== $fixed,
				'audience'       => $fixed,
			);
			$candidates = Free_Library_Setup_Adoption_Service::role_candidates( $type );
			if ( is_wp_error( $candidates ) ) {
				return $candidates;
			}
			foreach ( $candidates['assignments'] as $assignment ) {
				$roles[ $type ][] = array(
					'assignment' => $assignment['assignment_key'],
					'suggested'  => $assignment['suggested_role_slug'],
					'roles'      => array_map(
						static fn( array $role ): array => array(
							'slug' => $role['role_slug'],
							'name' => $role['role_name'],
						),
						$assignment['roles']
					),
				);
			}
		}
		return array(
			'types' => $types,
			'page'  => null === $page ? null : array(
				'id'    => (int) $page->ID,
				'title' => Free_Library_Setup_Adoption_Page::bounded_title( $page->post_title ),
			),
			'pages' => array_map(
				static fn( array $page ): array => array(
					'id'    => $page['page_id'],
					'title' => $page['title'],
				),
				$pages['candidates']
			),
			'roles' => $roles,
		);
	}

	/** The refusal that goes with a status, or null where the setup can be run. */
	private static function refused_for( string $status ): ?WP_Error {
		if ( self::STATUS_FINISHED === $status ) {
			return new WP_Error( 'free_library_setup_finished', __( 'This library is set up already. Change it in Settings.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( self::STATUS_UNAVAILABLE === $status ) {
			return new WP_Error( 'free_library_setup_unavailable', __( 'The setup is not available on this site.', 'free-library' ), array( 'status' => 409 ) );
		}
		return self::STATUS_STUCK === $status ? self::stuck() : null;
	}

	/**
	 * The refusal for a state that this routine has no answer to.
	 *
	 * @param string $message What to say instead of the usual sentence.
	 */
	private static function stuck( string $message = '' ): WP_Error {
		return new WP_Error(
			'free_library_setup_stuck',
			'' === $message ? __( 'The setup stopped in a state that cannot be continued from here. Settle it on the advanced setup screen.', 'free-library' ) : $message,
			array( 'status' => 409 )
		);
	}

	/** The refusal for somebody who may not set the library up. */
	private static function forbidden(): WP_Error {
		return new WP_Error( 'free_library_setup_forbidden', __( 'Only an administrator of the site can set up the library.', 'free-library' ), array( 'status' => 403 ) );
	}

	/** The refusal for one answer. */
	private static function invalid( string $field, string $message ): WP_Error {
		return new WP_Error(
			'free_library_setup_invalid_answer',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}
}
