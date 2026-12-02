<?php
/**
 * Centralized, strictly inherited authorization.
 *
 * @package FileWarden
 */

namespace FileWarden;

/**
 * PermissionService implementation.
 */
final class PermissionService {
	/**
	 * Service state.
	 *
	 * @var callable
	 */
	private $folder_lookup;

	/**
	 * Initialize service dependencies.
	 *
	 * @param callable $folder_lookup folder lookup value.
	 * @return mixed Operation result.
	 */
	public function __construct( callable $folder_lookup ) {
		$this->folder_lookup = $folder_lookup;
	}

	/**
	 * Evaluate the object and every ancestor policy.
	 *
	 * @param array $record object value.
	 * @param mixed $user user value.
	 * @return mixed Operation result.
	 */
	public function can_read( array $record, $user ) {
		if ( ! empty( $record['trashed_at'] ) || ! empty( $record['purging'] ) ) {
			return false; }
		// Unfiled content is a management-only recovery collection, never public.
		if ( isset( $record['folder_id'] ) && 0 === (int) $record['folder_id'] && ! ( $user->has_cap( 'filewarden_manage_settings' ) && $user->has_cap( 'filewarden_manage_permissions' ) ) ) {
			return false; }
		try {
			$policies = $this->rules( $record );
		} catch ( \DomainException $error ) {
			return false;
		}
		if ( $user->has_cap( 'filewarden_read_all_files' ) || ( $user instanceof \WP_User && Delegations::allows( 'read_all', $user ) ) ) {
			return true;
		}
		foreach ( $policies as $policy ) {
			if ( ! Policy::allows( $policy, $user->exists(), $user->roles ) ) {
				return false;
			}
		}
		return true;
	}

	/** Resolve the authoritative chain, shared with access explanations.
	 *
	 * @param array $record Document or folder.
	 * @return array Ordered policies.
	 * @throws \DomainException For malformed rules or ancestry.
	 */
	public function rules( array $record ) {
		$policies = array_merge( array( $record['policy'] ?? null ), is_array( $record['retained_rules'] ?? null ) ? $record['retained_rules'] : ( empty( $record['retained_rules'] ) ? array() : array( null ) ) );
		$parent   = (int) ( $record['folder_id'] ?? $record['parent_id'] ?? 0 );
		$seen     = array();
		while ( $parent ) {
			if ( isset( $seen[ $parent ] ) || count( $seen ) >= 100 ) {
				throw new \DomainException( 'Invalid ancestry.' );
			}
			$seen[ $parent ] = true;
			$folder          = ( $this->folder_lookup )( $parent );
			if ( ! $folder ) {
				throw new \DomainException( 'Missing ancestor.' );
			}
			$policies[] = $folder['policy'] ?? null;
			$parent     = (int) $folder['parent_id'];
		}
		foreach ( $policies as $policy ) {
			try {
				Policy::validate( $policy, is_array( $policy['roles'] ?? null ) ? $policy['roles'] : array(), true );
			} catch ( \InvalidArgumentException $error ) {
				throw new \DomainException( 'Invalid access rule.' );
			}
		}
		return $policies;
	}
}
