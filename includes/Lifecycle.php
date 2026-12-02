<?php
/**
 * Authorized document transfers and recoverable deletion.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Keep lifecycle operations independent of the interface. */
final class Lifecycle {
	/**
	 * Shared services.
	 *
	 * @var DocumentService
	 */
	private $service;

	/**
	 * Initialize shared services.
	 *
	 * @param DocumentService $service Shared services.
	 */
	public function __construct( DocumentService $service ) {
		$this->service = $service;
	}

	/**
	 * Authorize a target, including recovery of a trashed record.
	 *
	 * @param string $uuid Document UUID.
	 * @param bool   $trash Include trash.
	 * @return array Authorized record.
	 * @throws \DomainException If unavailable.
	 */
	public function record( $uuid, $trash = false ) {
		$row = $this->service->repository->document( $uuid, $trash );
		if ( ! $row || ! empty( $row['purging'] ) ) {
			throw new \DomainException( 'Document unavailable.' );
		}
		$visible = $row;
		unset( $visible['trashed_at'] );
		if ( ! $this->service->permissions->can_read( $visible, wp_get_current_user() ) ) {
			throw new \DomainException( 'Access denied.' );
		}
		return $row;
	}

	/**
	 * Describe destination permissions and bind confirmation to current rules.
	 *
	 * @param string $uuid Source UUID.
	 * @param int    $destination Destination ID.
	 * @return array Confirmation digest and prospective record.
	 * @throws \InvalidArgumentException For a recovery-collection destination.
	 */
	public function plan( $uuid, $destination ) {
		if ( ! Delegations::allows( 'move' ) ) {
			$this->service->require_capability( 'filewarden_manage_permissions' );
		}
		$row = $this->record( $uuid );
		if ( $destination < 0 ) {
			throw new \InvalidArgumentException( 'Choose a destination folder.' ); }
		if ( 0 === $destination ) {
			$this->service->require_capability( 'filewarden_manage_settings' );
		}
		$this->service->require_folder( $destination );
		$prospective              = $row;
		$prospective['folder_id'] = $destination;
		if ( 0 === $destination || ! current_user_can( 'filewarden_manage_permissions' ) ) {
			$prospective['retained_rules'] = AccessSummary::chain( $row, $this->service->repository );
		}
		$context = array( $row['uuid'], $row['folder_id'], $row['name'], $destination, AccessSummary::chain( $row, $this->service->repository ), AccessSummary::chain( $prospective, $this->service->repository ) );
		return array(
			'proof'  => wp_hash( wp_json_encode( $context ) ),
			'record' => $prospective,
		);
	}

	/**
	 * Move or independently copy bytes after reviewing the destination.
	 *
	 * @param string $operation Move or copy.
	 * @param string $uuid Source UUID.
	 * @param int    $destination Target folder.
	 * @param string $name Desired name.
	 * @param string $proof Reviewed policy digest.
	 * @return array Result metadata.
	 * @throws \InvalidArgumentException If the request or confirmation is invalid.
	 * @throws \UnexpectedValueException On name collision.
	 * Copy integrity and transaction failures propagate from their validators.
	 */
	public function transfer( $operation, $uuid, $destination, $name, $proof ) {
		if ( 'copy' === $operation ) {
			$this->service->require_capability( 'filewarden_manage_permissions' );
		}
		if ( 'copy' === $operation && 0 === $destination ) {
			throw new \InvalidArgumentException( 'Choose a destination folder.' ); }
		if ( ! in_array( $operation, array( 'move', 'copy' ), true ) ) {
			throw new \InvalidArgumentException( 'Invalid operation.' );
		}
		if ( 'move' !== $operation || ! Delegations::allows( 'move' ) ) {
			$this->service->require_capability( 'move' === $operation ? 'filewarden_edit_files' : 'filewarden_upload_files' );
		}
		$repo        = $this->service->repository;
		$rules_lock  = $repo->lock( 'access-rules' );
		$lock        = null;
		$folder_lock = null;
		$key         = null;
		try {
			$lock = $repo->lock( 'document:' . $uuid );
			$plan = $this->plan( $uuid, $destination );
			if ( ! hash_equals( $plan['proof'], $proof ) ) {
				throw new \InvalidArgumentException( 'Destination rules changed. Review again.' );
			}
			$row  = $this->record( $uuid );
			$name = sanitize_file_name( $name );
			if ( ! $name || strlen( $name ) > 255 || strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) !== strtolower( pathinfo( $row['name'], PATHINFO_EXTENSION ) ) ) {
				throw new \InvalidArgumentException( 'Invalid filename.' );
			}
			$folder_lock = $repo->lock( $destination );
			if ( $repo->duplicate( $destination, $name ) ) {
				throw new \UnexpectedValueException( 'Duplicate name.' );
			}
			$repo->require_transactions();
			LibraryActions::transaction(
				function () use ( $operation, &$row, $destination, $name, $repo, $plan, &$key, &$uuid ) {
					$this->service->audit->record( 'document_' . $operation . '_requested', (int) $row['id'] );
					if ( 'move' === $operation ) {
						$fields = array(
							'folder_id' => $destination,
							'name'      => $name,
						);
						if ( 0 === $destination || ! current_user_can( 'filewarden_manage_permissions' ) ) {
							$fields['retained_rules'] = wp_json_encode( $plan['record']['retained_rules'] );
						}
						$repo->update_document(
							(int) $row['id'],
							$fields
						);
					} else {
						$stream = $this->service->storage->open( $row['storage_key'], (int) $row['size'] );
						try {
							$path = stream_get_meta_data( $stream )['uri'];
							$key  = $this->service->storage->put( $path, (int) $row['size'] );
						} finally {
							// phpcs:ignore WordPress.WP.AlternativeFunctions -- Closing deletes the private decrypted temporary file.
							fclose( $stream );
						}
						$verification = $this->service->storage->open( $key, (int) $row['size'] );
						try {
							$hash = hash_init( 'sha256' );
							hash_update_stream( $hash, $verification );
							if ( ! hash_equals( $row['sha256'], hash_final( $hash ) ) ) {
								throw new \RuntimeException( 'Copy verification failed.' );
							}
						} finally {
							// phpcs:ignore WordPress.WP.AlternativeFunctions -- Close private verification stream.
							fclose( $verification );
						}
						unset( $row['id'], $row['created_by'], $row['created_at'] );
						$row['uuid']        = wp_generate_uuid4();
						$row['storage_key'] = $key;
						$row['folder_id']   = $destination;
						$row['name']        = $name;
						$row['id']          = $repo->insert( 'documents', $row );
						$uuid               = $row['uuid'];
					}
					$this->service->audit->record( 'document_' . $operation . '_completed', (int) $row['id'] );
				}
			);
			$key = null;
			return $this->service->metadata( $repo->document( $uuid ) );
		} finally {
			try {
				if ( null !== $key ) {
					global $wpdb;
					$persisted = $repo->document( $uuid, true );
					if ( ! $wpdb->last_error && ( ! $persisted || $persisted['storage_key'] !== $key ) ) {
						$this->service->storage->remove( $key );
					}
				}
			} finally {
				if ( $folder_lock ) {
					$repo->unlock( $folder_lock );
				}
				if ( $lock ) {
					$repo->unlock( $lock );
				}
				$repo->unlock( $rules_lock );
			}
		}
	}

	/**
	 * Trash or restore without removing the encrypted bytes.
	 *
	 * @param string   $uuid Document UUID.
	 * @param bool     $restore Restore instead of trash.
	 * @param int|null $destination Replacement folder when the original is unavailable.
	 * @return int Parent folder ID.
	 * @throws \UnexpectedValueException If restoration collides with an active name.
	 * @throws \InvalidArgumentException When a new restoration destination is required.
	 */
	public function trash( $uuid, $restore = false, $destination = null ) {
		if ( $restore || ! Delegations::allows( 'trash' ) ) {
			$this->service->require_capability( 'filewarden_delete_files' );
		}
		$repo        = $this->service->repository;
		$rules_lock  = $repo->lock( 'access-rules' );
		$lock        = null;
		$folder_lock = null;
		try {
			$lock   = $repo->lock( 'document:' . $uuid );
			$row    = $this->record( $uuid, true );
			$folder = (int) $row['folder_id'];
			if ( $restore && ( 0 === $folder || ! $repo->folder( $folder ) ) ) {
				if ( null === $destination || $destination < 1 ) {
					throw new \InvalidArgumentException( 'Choose a restoration folder.' ); }
				$this->service->require_capability( 'filewarden_manage_permissions' );
				$this->service->require_folder( $destination );
				$folder = $destination;
			}
			if ( empty( $row['trashed_at'] ) === $restore ) {
				return $folder;
			}
			$folder_lock = $repo->lock( $folder );
			if ( $restore && $repo->duplicate( $folder, $row['name'] ) ) {
				throw new \UnexpectedValueException( 'Duplicate name.' );
			}
			if ( $restore ) {
				$stream = $this->service->storage->open( $row['storage_key'], (int) $row['size'] );
				// phpcs:ignore WordPress.WP.AlternativeFunctions -- Close verified private stream before restoring metadata.
				fclose( $stream );
			}
			$repo->require_transactions();
			LibraryActions::transaction(
				function () use ( $restore, $row, $folder, $repo ) {
					$event = $restore ? 'document_restored' : 'document_trashed';
					$this->service->audit->record( $event . '_requested', (int) $row['id'] );
					$fields = array(
						'trashed_at' => $restore ? null : current_time( 'mysql', true ),
						'folder_id'  => $folder,
					);
					if ( $restore ) {
						$fields['trash_origin'] = null; }
					if ( ! $restore ) {
						$fields['trash_origin'] = wp_json_encode(
							array(
								'folder_id' => $folder,
								'path'      => DocumentCollection::path( $repo, $folder ),
							)
						);
					}
					$repo->update_document( (int) $row['id'], $fields );
					$this->service->audit->record( $event, (int) $row['id'] );
				}
			);
			return $folder;
		} finally {
			if ( $folder_lock ) {
				$repo->unlock( $folder_lock );
			}
			if ( $lock ) {
				$repo->unlock( $lock ); }
			$repo->unlock( $rules_lock );
		}
	}

	/** Purge expired trash in a retry-safe bounded cron batch. */
	public function cleanup() {
		$repo   = $this->service->repository;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) get_option( 'filewarden_trash_days', 30 ) ) * DAY_IN_SECONDS );
		foreach ( $repo->expired( $cutoff ) as $uuid ) {
			$rules_lock = null;
			$lock       = null;
			try {
				$rules_lock = $repo->lock( 'access-rules' );
				$lock       = $repo->lock( 'document:' . $uuid );
				$row        = $repo->document( $uuid, true );
				if ( ! $row || ( empty( $row['purging'] ) && ( empty( $row['trashed_at'] ) || $cutoff <= $row['trashed_at'] ) ) ) {
					continue;
				}
				$this->service->audit->record( 'document_purge_requested', (int) $row['id'] );
				$repo->update_document( (int) $row['id'], array( 'purging' => 1 ) );
				$this->service->storage->remove( $row['storage_key'] );
				$repo->delete_purged( (int) $row['id'] );
					$this->service->audit->record( 'document_purged', (int) $row['id'], $row );
			} catch ( \Throwable $error ) {
				// Leave the tombstone for the next cron run; never reactivate failed purges.
				break;
			} finally {
				if ( $lock ) {
					$repo->unlock( $lock );
				}
				if ( $rules_lock ) {
					$repo->unlock( $rules_lock ); }
			}
		}
	}
}
