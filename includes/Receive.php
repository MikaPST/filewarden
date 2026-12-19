<?php
/** Temporary, write-only document deposits.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Manage temporary, capacity-limited private inboxes. */
final class Receive {
	const PREFIX   = 'filewarden_receive_';
	const STANDARD = array( 'pdf', 'docx', 'xlsx', 'pptx', 'jpg', 'jpeg', 'png', 'zip' );
	const EXTRA    = array( 'odt', 'ods', 'odp', 'csv' );
	const HOURS    = array( 1, 24, 48, 72, 168, 336, 720 );

	/** Register management and anonymous deposit routes.
	 *
	 * @param DocumentService $service FileWarden services.
	 */
	public static function register( $service ) {
		add_action( 'admin_post_filewarden_receive_manage', static fn() => self::manage( $service ) );
		foreach ( array( 'admin_post_', 'admin_post_nopriv_' ) as $prefix ) {
			add_action( $prefix . 'filewarden_receive', static fn() => self::visit( $service ) );
		}
	}

	/** Check management access, including ownership for delegated accounts.
	 *
	 * @param array|null $box Existing deposit or null for creation.
	 */
	public static function can_manage( $box = null ) {
		return Delegations::admin() || ( Delegations::allows( 'receive' ) && ( null === $box || (int) ( $box['owner'] ?? 0 ) === get_current_user_id() ) );
	}

	/** Determine whether the inbox accepts submissions.
	 *
	 * @param array|null $box Deposit metadata.
	 */
	public static function active( $box ) {
		return is_array( $box ) && empty( $box['closed'] ) && $box['until'] > time();
	}

	/** Check the current authority behind an external deposit link.
	 *
	 * @param array $box Stored metadata; legacy deposits are administrator-owned.
	 */
	public static function owner_active( $box ) {
		if ( empty( $box['owner'] ) ) {
			return true;
		}
		$user = get_userdata( $box['owner'] );
		return $user && ( ( in_array( 'administrator', $user->roles, true ) && $user->has_cap( 'filewarden_manage_settings' ) ) || Delegations::allows( 'receive', $user ) );
	}

	/** Return the allowed outer file extensions.
	 *
	 * @param array|null $box Deposit metadata.
	 */
	public static function formats( $box ) {
		return empty( $box['extra'] ) ? self::STANDARD : array_merge( self::STANDARD, self::EXTRA );
	}

	/** Build the depositor URL.
	 *
	 * @param string     $id Deposit identifier.
	 * @param array|null $box Current deposit when already available.
	 */
	public static function link( $id, $box = null ) {
		$box ??= self::read( $id );
		if ( ! is_array( $box ) ) {
			return '';
		}
		return add_query_arg(
			array(
				'action' => 'filewarden_receive',
				'box'    => $id,
				'k'      => RecipientKeys::token( 'receive', $id, $box ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/** List inboxes for the authorized management screen.
	 */
	public static function boxes() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read current site inboxes.
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s ORDER BY option_id DESC', $wpdb->options, $wpdb->esc_like( self::PREFIX ) . '%' ), ARRAY_A );
		$result = array();
		foreach ( $rows as $row ) {
			$box = json_decode( $row['option_value'], true );
			if ( is_array( $box ) && self::can_manage( $box ) ) {
				$result[ substr( $row['option_name'], strlen( self::PREFIX ) ) ] = $box;
			}
		}
		return $result;
	}

	/** Read current inbox settings under the writer lock.
	 *
	 * @param string $id Deposit identifier.
	 */
	private static function read( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bypass stale option caches for quota and revocation.
		$box = json_decode( (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::PREFIX . $id ) ), true );
		if ( is_array( $box ) ) {
			$box['received_total'] ??= count( $box['files'] );
		}
		return $box;
	}

	/** Commit the inbox metadata and audit event together.
	 *
	 * @param string          $id Deposit identifier.
	 * @param array|null      $box Deposit metadata.
	 * @param DocumentService $service FileWarden services.
	 * @param string          $event Audit event.
	 * @param array|null      $transfer Optional document to insert atomically.
	 * @throws \RuntimeException On a failed storage or database operation.
	 */
	private static function save( $id, $box, $service, $event, $transfer = null ) {
		$name = self::PREFIX . $id;
		LibraryActions::options_transaction(
			array( $name ),
			static function () use ( $name, $box, $service, $event, $transfer ) {
				if ( $transfer ) {
					$document_id = $service->repository->insert( 'documents', $transfer );
					$service->audit->record( 'document_uploaded', $document_id );
				}
				$json = wp_json_encode( $box, JSON_THROW_ON_ERROR );
				if ( ! update_option( $name, $json, false ) && get_option( $name ) !== $json ) {
					throw new \RuntimeException();
				}
				$service->audit->record( $event, 0, array( 'context' => $box['title'] ) );
			}
		);
	}

	/** Adopt an existing private object into the library in the same transaction as inbox removal.
	 *
	 * @param DocumentService $service Document service.
	 * @param array           $file Validated deposit entry.
	 * @param int             $folder Destination folder.
	 * @throws \DomainException On an invalid destination or storage object.
	 */
	private static function transfer_record( $service, $file, $folder ) {
		if ( ( ! current_user_can( 'filewarden_upload_files' ) && ! Delegations::allows( $folder ? 'upload' : 'deposit' ) ) || $file['size'] > max( 1, (int) get_option( 'filewarden_upload_mb', 50 ) ) * MB_IN_BYTES ) {
			throw new \DomainException();
		}
		$service->require_folder( $folder );
		$name = $file['name'];
		if ( $service->repository->duplicate( $folder, $name ) ) {
			$name = ImportNames::available( $name, fn( $candidate ) => $service->repository->duplicate( $folder, $candidate ) );
		}
		$stream = $service->storage->open( $file['key'], $file['size'] );
		try {
			$hash = hash_init( 'sha256' );
			if ( hash_update_stream( $hash, $stream ) !== (int) $file['size'] ) {
				throw new \DomainException();
			}
			return array(
				'uuid'        => wp_generate_uuid4(),
				'folder_id'   => $folder,
				'name'        => $name,
				'description' => '',
				'storage_key' => $file['key'],
				'mime'        => FileValidator::MIMES[ strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ],
				'size'        => $file['size'],
				'sha256'      => hash_final( $hash ),
				'policy'      => array( 'type' => 'inherit' ),
			);
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions -- Release the verified private stream.
			fclose( $stream );
		}
	}

	/** Apply an authenticated management operation.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @throws \DomainException On invalid input or permissions.
	 */
	public static function manage( $service ) {
		if ( ! self::can_manage() || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( '', '', 403 );
		}
		$id = sanitize_text_field( wp_unslash( $_POST['box'] ?? '' ) );
		check_admin_referer( 'fw-receive-' . $id );
		$new = '' === $id;
		$id  = $new ? wp_generate_uuid4() : $id;
		if ( ! wp_is_uuid( $id, 4 ) ) {
			wp_die( '', '', 400 );
		}
		try {
			$lock = $service->repository->lock( 'receive:' . $id );
			try {
				$box = $new ? array(
					'link_seed'      => RecipientKeys::generate(),
					'owner'          => get_current_user_id(),
					'files'          => array(),
					'used'           => 0,
					'received_total' => 0,
					'closed'         => false,
					'password'       => '',
				) : self::read( $id );
				if ( ! $box || ! self::can_manage( $box ) ) {
					throw new \DomainException();
				}
				$previous = $box;
				$op       = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
				if ( ! empty( $box['deleting'] ) && 'delete' !== $op ) {
					throw new \DomainException();
				}
				if ( ! $new && 'download' === $op ) {
					$file = $box['files'][ sanitize_key( wp_unslash( $_POST['file'] ?? '' ) ) ] ?? null;
					if ( ! $file ) {
						throw new \DomainException();
					}
					$stream = $service->storage->open( $file['key'], $file['size'] );
					$service->audit->record( 'receive_download', 0, array( 'context' => $box['title'] ) );
					nocache_headers();
					header( 'X-Content-Type-Options: nosniff' );
					header( 'Content-Type: application/octet-stream' );
					header( "Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode( $file['name'] ) );
					fpassthru( $stream );
					// phpcs:ignore WordPress.WP.AlternativeFunctions -- Release the private storage handle.
					fclose( $stream );
					return;
				}
				$transfer = null;
				if ( ! $new && in_array( $op, array( 'transfer', 'remove_file' ), true ) ) {
					$file_id = sanitize_key( wp_unslash( $_POST['file'] ?? '' ) );
					$file    = $box['files'][ $file_id ] ?? null;
					if ( ! $file ) {
						throw new \DomainException();
					}
					if ( 'transfer' === $op ) {
						$folder = filter_var( wp_unslash( $_POST['destination'] ?? '' ), FILTER_VALIDATE_INT );
						if ( false === $folder || $folder < 0 ) {
							throw new \DomainException();
						}
						$rule = sanitize_key( wp_unslash( $_POST['transfer_rule'] ?? 'inherit' ) );
						if ( ! in_array( $rule, array( 'inherit', 'authenticated', 'private' ), true ) || ( 'inherit' !== $rule && ! current_user_can( 'filewarden_manage_permissions' ) && ! Delegations::allows( 'policy' ) ) ) {
							throw new \DomainException();
						}
						$transfer           = self::transfer_record( $service, $file, $folder );
						$transfer['policy'] = 'private' === $rule ? BackupComponents::private_policy() : array( 'type' => $rule );
					} else {
						$service->storage->remove( $file['key'] );
					}
					unset( $box['files'][ $file_id ] );
					$box['used'] -= $file['size'];
				} elseif ( ! $new && 'delete' === $op ) {
					$revision = sanitize_text_field( wp_unslash( $_POST['revision'] ?? '' ) );
					if ( ! $box['closed'] || ! hash_equals( hash( 'sha256', wp_json_encode( array_keys( $box['files'] ) ) ), $revision ) ) {
						throw new \DomainException();
					}
					if ( empty( $box['deleting'] ) ) {
						$box['deleting'] = true;
						self::save( $id, $box, $service, 'receive_delete_started' );
					}
					foreach ( $box['files'] as $entry ) {
						$service->storage->remove( $entry['key'] );
					}
					LibraryActions::options_transaction(
						array( self::PREFIX . $id ),
						static function () use ( $id, $service, $box ) {
							if ( ! delete_option( self::PREFIX . $id ) ) {
								throw new \RuntimeException();
							}
							$service->audit->record( 'receive_delete', 0, array( 'context' => $box['title'] ) );
						}
					);
				} elseif ( ! $new && 'close' === $op ) {
					$box['closed'] = true;
				} elseif ( in_array( $op, array( 'save', 'reopen' ), true ) ) {
					$title = sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) );
					$cap   = filter_var( wp_unslash( $_POST['cap'] ?? '' ), FILTER_VALIDATE_INT );
					$batch = filter_var( wp_unslash( $_POST['batch'] ?? '' ), FILTER_VALIDATE_INT );
					$hours = filter_var( wp_unslash( $_POST['hours'] ?? '' ), FILTER_VALIDATE_INT );
					if ( false === $hours || '' === $title || $cap < 1 || $cap > 1024 || $cap * MB_IN_BYTES - $box['used'] > self::available( $service ) || $cap * MB_IN_BYTES < $box['used'] || $batch < 1 || $batch > 20 ) {
						throw new \DomainException();
					}
					if ( in_array( $hours, self::HOURS, true ) ) {
						$box['until'] = time() + HOUR_IN_SECONDS * $hours;
					} elseif ( $new || 'reopen' === $op || 0 !== $hours ) {
						throw new \DomainException();
					}
					$box['owner']      ??= get_current_user_id();
					$box['notify']       = isset( $_POST['notify'] );
					$box['notify_email'] = '';
					if ( $box['notify'] && isset( $_POST['custom_recipient'] ) ) {
						$email = trim( sanitize_text_field( wp_unslash( $_POST['notify_email'] ?? '' ) ) );
						if ( ! is_email( $email ) || strlen( $email ) > 254 ) {
							throw new \DomainException();
						}
						$box['notify_email'] = $email;
					}
					$box['title']   = mb_substr( $title, 0, 100 );
					$box['message'] = mb_substr( sanitize_textarea_field( wp_unslash( $_POST['instructions'] ?? '' ) ), 0, 500 );
					$box['cap']     = $cap;
					$box['batch']   = $batch;
					$box['extra']   = isset( $_POST['extra'] );
					if ( 'reopen' === $op ) {
						$box['closed'] = false;
					}
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the exact password bytes before hashing.
					$key = wp_unslash( $_POST['password'] ?? '' );
					if ( ! isset( $_POST['protected'] ) ) {
						$box['password'] = '';
					} elseif ( is_string( $key ) && strlen( $key ) > 0 && strlen( $key ) <= 256 ) {
						$box['password'] = wp_hash_password( hash( 'sha256', $key ) );
					} elseif ( '' === $box['password'] || '' !== $key ) {
						throw new \DomainException();
					}
				} else {
					throw new \DomainException();
				}
				if ( 'delete' !== $op ) {
					$event = 'receive_' . $op;
					if ( 'save' === $op ) {
						$limits = array_flip( array( 'cap', 'batch', 'extra', 'password', 'until' ) );
						$event  = $new ? 'receive_created' : ( array_intersect_key( $previous, $limits ) !== array_intersect_key( $box, $limits ) ? 'receive_limits_changed' : 'receive_updated' );
					}
					self::save( $id, $box, $service, $event, $transfer );
				}
			} finally {
				$service->repository->unlock( $lock );
			}
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'Deposit settings could not be applied.', 'filewarden' ), '', 400 );
		}
		$receipt = wp_generate_uuid4();
		$url     = add_query_arg( 'fw_result', $receipt, admin_url( 'admin.php?page=filewarden-receive' ) );
		set_transient(
			'filewarden_flash_receive_' . get_current_user_id() . '_' . $receipt,
			array(
				'operation' => $op,
				'created'   => $new ? $id : '',
				'title'     => $box['title'],
			),
			MINUTE_IN_SECONDS
		);
		if ( isset( $_POST['fw_inline'] ) ) {
			wp_send_json_success( array( 'url' => $url ) );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/** Measure private storage after a 16 MiB reserve and encryption headroom.
	 *
	 * @param DocumentService $service Storage owner.
	 */
	public static function available( $service ) {
		try {
			$free = FileIO::attempt( fn() => disk_free_space( $service->storage->root() ) );
			if ( ! is_numeric( $free ) ) {
				return 0;
			}
			$quota = apply_filters( 'filewarden_receive_free_bytes', $free );
			return is_numeric( $quota ) ? max( 0, (int) floor( ( min( $free, $quota ) - 16 * MB_IN_BYTES ) / 1.05 ) ) : 0;
		} catch ( \Throwable $error ) {
			return 0;
		}
	}

	/** Render the deposit page or accept a submission.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @throws \DomainException On invalid input or permissions.
	 */
	public static function visit( $service ) {
		AttemptGuard::enforce();
		nocache_headers();
		header( 'Cache-Control: private, no-store' );
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'self' 'nonce-" . FrontendAppearance::nonce() . "'; script-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'" );
		$id      = sanitize_text_field( wp_unslash( $_GET['box'] ?? '' ) );
		$box     = null;
		$message = '';
		$locked  = true;
		try {
			if ( ! wp_is_uuid( $id, 4 ) || ! in_array( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ), array( 'GET', 'POST' ), true ) ) {
				throw new \DomainException();
			}
			$key  = RecipientKeys::submitted( 'receive' );
			$lock = $service->repository->lock( 'receive:' . $id );
			try {
				$record = self::read( $id );
				RecipientKeys::verify( 'receive', $id, $record, $key );
				$box = $record;
				if ( ! self::active( $box ) || ! self::owner_active( $box ) ) {
					$box = null;
					throw new \DomainException();
				}
				$locked = $box['password'] && ! RecipientPage::grant( 'receive', $id, $box );
				if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
					if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), 'fw-deposit-' . $id ) ) {
						$message = __( 'Refresh the page and submit your files again.', 'filewarden' );
						throw new \DomainException();
					}
					if ( $locked ) {
						// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate the exact password bytes before hashing.
						$pass     = wp_unslash( $_POST['password'] ?? '' );
						$throttle = 'filewarden_receive_fail_' . $id;
						$count    = max( (int) get_transient( $throttle ), (int) get_transient( 'fw_recv_' . $id ) );
						if ( $count >= 10 || ! is_string( $pass ) || strlen( $pass ) > 256 || ! wp_check_password( hash( 'sha256', $pass ), $box['password'] ) ) {
							$message = $count >= 10 ? __( 'Check the deposit password or try again later.', 'filewarden' ) : __( 'Incorrect password. Please try again.', 'filewarden' );
							if ( $count < 10 ) {
								set_transient( $throttle, $count + 1, 300 );
								AttemptGuard::failure( 'receive_password' );
							}
							throw new \DomainException();
						}
						delete_transient( $throttle );
						delete_transient( 'fw_recv_' . $id );
						$locked = false;
						RecipientPage::grant( 'receive', $id, $box, true );
					}
					if ( isset( $_POST['unlock'] ) ) {
						wp_safe_redirect( self::link( $id, $box ), 303 );
						return;
					}
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate provenance, structure and content inside deposit().
					$names   = self::deposit( $service, $id, $box, $_FILES['documents'] ?? array(), $message );
					$receipt = bin2hex( random_bytes( 20 ) );
					set_transient(
						'filewarden_receipt_' . $receipt,
						array(
							'id'    => $id,
							'names' => $names,
						),
						300
					);
					setcookie(
						'filewarden_receipt_' . $id,
						$receipt,
						array(
							'expires'  => time() + 300,
							'path'     => wp_parse_url( admin_url( 'admin-post.php' ), PHP_URL_PATH ),
							'secure'   => is_ssl(),
							'httponly' => true,
							'samesite' => 'Strict',
						)
					);
					wp_safe_redirect( add_query_arg( 'received', '1', self::link( $id, $box ) ), 303 );
					return;
				}
			} finally {
				$service->repository->unlock( $lock );
			}
		} catch ( \Throwable $error ) {
			status_header( self::active( $box ) ? 400 : 404 );
			$message = $message ? $message : __( 'Deposit refused. Check the password, file formats, number of files and available space.', 'filewarden' );
		}
		$names = array();
		if ( self::active( $box ) && isset( $_GET['received'] ) ) {
			$receipt = sanitize_key( wp_unslash( $_COOKIE[ 'filewarden_receipt_' . $id ] ?? '' ) );
			if ( preg_match( '/^[a-f0-9]{40}$/D', $receipt ) ) {
				$record = get_transient( 'filewarden_receipt_' . $receipt );
				if ( is_array( $record ) && $id === $record['id'] ) {
					$names = $record['names'];
					delete_transient( 'filewarden_receipt_' . $receipt );
				}
			}
		}
		if ( $locked && self::active( $box ) ) {
			RecipientPage::gate( self::link( $id, $box ), 'fw-deposit-' . $id, 'receive', $message );
			echo '<p class="fw-expiry">' . esc_html__( 'This link expires on', 'filewarden' ) . ' ' . esc_html( wp_date( __( 'd/m/Y H:i T', 'filewarden' ), $box['until'] ) ) . '</p></div></section></main></body></html>';
			exit;
		}
		ReceiveConsole::public_page( $id, $box, $message, $names, self::active( $box ) ? self::available( $service ) : 0 );
		exit;
	}

	/** Validate the entire submission before storing its files.
	 *
	 * @param DocumentService $service FileWarden services.
	 * @param string          $id Deposit identifier.
	 * @param array|null      $box Deposit metadata.
	 * @param array           $uploads PHP upload descriptors.
	 * @param string          $message Public submission feedback.
	 * @throws \DomainException On invalid input or permissions.
	 * @throws \Throwable When storage or metadata persistence fails.
	 */
	private static function deposit( $service, $id, $box, $uploads, &$message ) {
		$names = $uploads['name'] ?? null;
		if ( ! is_array( $names ) || ! $names || count( $names ) + $box['received_total'] > $box['batch'] ) {
			$message = __( 'Check the number of selected files and try again.', 'filewarden' );
			throw new \DomainException();
		}
		$limit   = min( wp_max_upload_size(), max( 1, (int) get_option( 'filewarden_upload_mb', 50 ) ) * MB_IN_BYTES );
		$pending = array();
		$ceiling = min( $box['cap'] * MB_IN_BYTES, $box['used'] + self::available( $service ) );
		foreach ( $names as $i => $name ) {
			$temp = $uploads['tmp_name'][ $i ] ?? '';
			if ( UPLOAD_ERR_OK !== ( $uploads['error'][ $i ] ?? null ) || ! is_uploaded_file( $temp ) ) {
				throw new \DomainException();
			}
			$size         = filesize( $temp );
			$name         = sanitize_file_name( $name );
			$ext          = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			$box['used'] += $size;
			if ( $size < 1 || $size > $limit || $box['used'] > $ceiling ) {
				$message = __( 'The files exceed the available space or the permitted file size.', 'filewarden' );
				throw new \DomainException();
			}
			$message = __( 'Check that each file uses an accepted format.', 'filewarden' );
			if ( ! in_array( $ext, self::formats( $box ), true ) ) {
				throw new \DomainException();
			}
			FileValidator::validate( $temp, $ext );
			$message   = '';
			$pending[] = compact( 'name', 'size', 'temp' );
		}
		$stored = array();
		try {
			foreach ( $pending as $file ) {
				$key                                 = $service->storage->put( $file['temp'], $file['size'] );
				$stored[]                            = $key;
				$box['files'][ wp_generate_uuid4() ] = array(
					'name' => $file['name'],
					'size' => $file['size'],
					'key'  => $key,
				);
			}
			$box['received_total'] += count( $pending );
			self::save( $id, $box, $service, 'receive_deposit' );

		} catch ( \Throwable $error ) {
			foreach ( $stored as $key ) {
				$service->storage->remove( $key );
			}
			throw $error;
		}
		Notifications::queue( 'receive.files_received', $id, $box, count( $pending ) );
		if ( $box['used'] === $box['cap'] * MB_IN_BYTES ) {
			Notifications::queue( 'receive.capacity_reached', $id, $box );
		}
		return array_column( $pending, 'name' );
	}
}
