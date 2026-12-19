<?php
/** Administrator-only temporary blocking settings.
 *
 * @package FileWarden
 */

namespace FileWarden;

/** Independent settings form inside Storage and security. */
final class AttemptSettings {
	/** External form owners avoid nesting forms in the settings console. */
	public static function forms() {
		if ( ! Delegations::admin() ) {
			return;
		}
		foreach ( array( 'rule', 'release' ) as $op ) {
			echo '<form method="post" id="fw-attempt-' . esc_attr( $op ) . '" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="filewarden_attempt_settings"><input type="hidden" name="operation" value="' . esc_attr( $op ) . '">';
			wp_nonce_field( 'fw-attempt-' . $op );
			echo '</form>';
		}
	}

	/** Display only the current page of live restrictions. */
	public static function panel() {
		if ( ! Delegations::admin() ) {
			return;
		}
		global $wpdb;
		$rule = AttemptGuard::rule();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
		$page = max( 1, absint( $_GET['fw_block_page'] ?? 1 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read only active scoped records; cursor expires at the stored deadline.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM $wpdb->options WHERE option_name LIKE %s AND JSON_EXTRACT(option_value,'$.blocked')=true AND CAST(JSON_UNQUOTE(JSON_EXTRACT(option_value,'$.until')) AS UNSIGNED)>%d ORDER BY option_id DESC LIMIT 26 OFFSET %d", $wpdb->esc_like( AttemptGuard::PREFIX ) . '%', time(), ( $page - 1 ) * 25 ), ARRAY_A );
		$flash = 'filewarden_attempt_notice_' . get_current_user_id();
		if ( get_transient( $flash ) ) {
			delete_transient( $flash );
			Notice::show( __( 'Changes saved.', 'filewarden' ), 'success' );
		}
		echo '<section class="fw-attempt-panel"><h3><span class="fw-action-icon fw-icon-shield-check" aria-hidden="true"></span> ' . esc_html__( 'Repeated attempt protection', 'filewarden' ) . '</h3><label class="fw-attempt-switch"><span class="fw-attempt-label"><strong>' . esc_html__( 'Enable temporary IP blocking', 'filewarden' ) . '</strong><small>' . esc_html__( 'Protects access to documents, Send links and Receive deposits.', 'filewarden' ) . '</small></span><span class="fw-attempt-pill yes">' . esc_html__( 'Enabled', 'filewarden' ) . '</span><span class="fw-attempt-pill no">' . esc_html__( 'Disabled', 'filewarden' ) . '</span><input role="switch" type="checkbox" name="enabled" form="fw-attempt-rule"' . checked( $rule['enabled'], true, false ) . '></label><div class="fw-attempt-fields">';
		$labels = array(
			'limit'    => __( 'Failure threshold', 'filewarden' ),
			'window'   => __( 'Observation period', 'filewarden' ),
			'duration' => __( 'Block duration', 'filewarden' ),
		);
		foreach ( $labels as $key => $label ) {
			echo '<label>' . esc_html( $label ) . '<span class="fw-interval"><input form="fw-attempt-rule" type="number" required min="1" max="' . esc_attr( 'limit' === $key ? 100 : 1440 ) . '" name="' . esc_attr( $key ) . '" value="' . esc_attr( $rule[ $key ] ) . '">' . ( 'limit' === $key ? '' : '<span class="fw-attempt-unit">' . esc_html__( 'min', 'filewarden' ) . '</span>' ) . '</span></label>';
		}
		echo '</div><p data-attempt-summary data-template="' . esc_attr__( 'After {limit} failed attempts in {window} min, access is suspended for {duration} min.', 'filewarden' ) . '">' . esc_html__( 'Protects access to documents, Send links and Receive deposits.', 'filewarden' ) . '</p><button class="button button-primary" form="fw-attempt-rule">' . esc_html__( 'Save settings', 'filewarden' ) . '</button>';
		echo '<hr><h4><span class="fw-action-icon fw-attempt-list" aria-hidden="true"></span> ' . esc_html__( 'Active blocks', 'filewarden' ) . '</h4>';
		if ( $rows ) {
			echo '<div class="fw-attempt-scroll"><table class="widefat"><thead><tr>';
			foreach ( array( __( 'IP address', 'filewarden' ), __( 'Reason', 'filewarden' ), __( 'Start', 'filewarden' ), __( 'Expires', 'filewarden' ), __( 'Actions', 'filewarden' ) ) as $label ) {
				echo '<th scope="col">' . esc_html( $label ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( array_slice( $rows, 0, 25 ) as $entry ) {
				$row     = json_decode( $entry['option_value'], true );
				$id      = substr( $entry['option_name'], strlen( AttemptGuard::PREFIX ) );
				$address = '1' === get_option( 'filewarden_audit_collect_ip', '0' ) ? $row['ip'] : '';
				$feature = str_starts_with( $row['reason'], 'send_' ) ? 'Send' : 'Receive';
				$reason  = str_ends_with( $row['reason'], '_password' ) ? __( 'Incorrect password', 'filewarden' ) : __( 'Invalid sharing key', 'filewarden' );
				echo '<tr><td>' . esc_html( $address ? $address : '—' ) . '</td><td>' . esc_html( $feature ) . '<small>' . esc_html( $reason ) . '</small></td><td>' . esc_html( wp_date( 'd/m H:i', $row['start'] ) ) . '</td><td>' . esc_html( wp_date( 'd/m H:i', $row['until'] ) ) . '</td><td><button class="button fw-secondary" form="fw-attempt-release" name="block" value="' . esc_attr( $id . ':' . $row['start'] ) . '"><span class="dashicons dashicons-unlock" aria-hidden="true"></span> ' . esc_html__( 'Unblock', 'filewarden' ) . '</button></td></tr>';
			}
			echo '</tbody></table></div>';
		} else {
			echo '<p>' . esc_html__( 'No active blocks.', 'filewarden' ) . '</p>';
		}
		if ( '1' !== get_option( 'filewarden_audit_collect_ip', '0' ) ) {
			echo '<small>' . esc_html__( 'IP collection is off. Each block is identified by its reference.', 'filewarden' ) . '</small>';
		}
		foreach ( array(
			-1 => __( 'Previous', 'filewarden' ),
			1  => __( 'Next', 'filewarden' ),
		) as $step => $label ) {
			if ( ( -1 === $step && $page > 1 ) || ( 1 === $step && count( $rows ) > 25 ) ) {
				echo '<a class="button" href="' . esc_url(
					add_query_arg(
						array(
							'page'          => 'filewarden-settings',
							'fw_block_page' => $page + $step,
						),
						admin_url( 'admin.php' )
					) . '#fw-settings-storage'
				) . '">' . esc_html( $label ) . '</a>';
			}
		}
		echo '</section>';
	}

	/** Change the rule or lift a specific live block.
	 *
	 * @throws \DomainException On an invalid rule or action.
	 */
	public static function submit() {
		if ( ! Delegations::admin() || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( '', '', 403 );
		}
		$op = sanitize_key( wp_unslash( $_POST['operation'] ?? '' ) );
		check_admin_referer( 'fw-attempt-' . $op );
		$repo = new Repository();
		$lock = $repo->lock( 'attempt-guard' );
		global $wpdb;
		try {
			if ( 'release' === $op ) {
				$block = sanitize_text_field( wp_unslash( $_POST['block'] ?? '' ) );
				if ( ! preg_match( '/^([a-f0-9]{64}):([0-9]{1,12})$/D', $block, $parts ) ) {
					throw new \DomainException();
				}
				LibraryActions::options_transaction(
					array(),
					static function () use ( $wpdb, $parts ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bind the action to the original block, not a later restriction on the same origin.
						$ok = $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name=%s AND JSON_EXTRACT(option_value,'$.start')=%d AND JSON_EXTRACT(option_value,'$.until')>%d", AttemptGuard::PREFIX . $parts[1], $parts[2], time() ) );
						if ( 1 !== $ok ) {
							throw new \RuntimeException();
						}
						( new AuditService() )->record( 'origin_released' );
					}
				);
			} elseif ( 'rule' === $op ) {
				$rule = array( 'enabled' => isset( $_POST['enabled'] ) );
				foreach ( array(
					'limit'    => 100,
					'window'   => 1440,
					'duration' => 1440,
				) as $key => $max ) {
					$value = filter_var( wp_unslash( $_POST[ $key ] ?? '' ), FILTER_VALIDATE_INT );
					if ( false === $value || $value < 1 || $value > $max ) {
						throw new \DomainException();
					}
					$rule[ $key ] = $value;
				}
				LibraryActions::options_transaction(
					array( AttemptGuard::RULE ),
					static function () use ( $rule, $wpdb ) {
						if ( ! update_option( AttemptGuard::RULE, $rule, false ) && get_option( AttemptGuard::RULE ) !== $rule ) {
							throw new \RuntimeException();
						}
						if ( ! $rule['enabled'] ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Turning off the policy releases its temporary state.
							if ( false === $wpdb->query( $wpdb->prepare( "DELETE FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( AttemptGuard::PREFIX ) . '%' ) ) ) {
								throw new \RuntimeException();
							}
						}
						( new AuditService() )->record( 'attempt_rule_changed' );
					}
				);
			} else {
				throw new \DomainException();
			}
		} catch ( \Throwable $error ) {
			wp_die( esc_html__( 'The change could not be saved.', 'filewarden' ), '', 400 );
		} finally {
			$repo->unlock( $lock );
		}
		set_transient( 'filewarden_attempt_notice_' . get_current_user_id(), true, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=filewarden-settings#fw-settings-storage' ) );
		exit;
	}
}
