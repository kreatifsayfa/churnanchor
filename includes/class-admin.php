<?php
/**
 * Admin page: dashboard and settings (WooCommerce → ChurnAnchor).
 *
 * @package ChurnAnchor
 */

namespace ChurnAnchor;

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class Admin {

	const SLUG = 'churnanchor';

	const HIDE_REGISTER = 'churnanchor_hide_register';

	/**
	 * Admin page hook suffix returned by add_submenu_page().
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_churnanchor_save_settings', array( $this, 'save' ) );
		add_action( 'admin_post_churnanchor_hide_register', array( $this, 'hide_register' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CHURNANCHOR_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Menu item under WooCommerce.
	 */
	public function menu() {
		$this->hook = (string) add_submenu_page( 'woocommerce', __( 'ChurnAnchor', 'churnanchor' ), __( 'ChurnAnchor', 'churnanchor' ), 'manage_woocommerce', self::SLUG, array( $this, 'page' ) );
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Dashboard & settings', 'churnanchor' ) . '</a>' );
		if ( ! self::has_pro() ) {
			$links[] = '<a href="' . esc_url( self::pro_url( 'plugin_row' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pro add-on', 'churnanchor' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'churnanchor' ) . '</span></a>';
		}
		return $links;
	}

	/**
	 * Whether ChurnAnchor Pro is active.
	 *
	 * @return bool
	 */
	private static function has_pro() {
		return defined( 'CHURNANCHOR_PRO_VERSION' );
	}

	/**
	 * Link to the Pro page, tagged with where it was clicked. No request is made by the plugin.
	 *
	 * @param string $placement Where the link is shown.
	 * @return string
	 */
	private static function pro_url( $placement ) {
		return add_query_arg(
			array(
				'utm_source'   => 'churnanchor-free',
				'utm_medium'   => 'plugin',
				'utm_campaign' => 'pro',
				'utm_content'  => $placement,
			),
			'https://churnanchor.marul.co/pricing/'
		);
	}

	/**
	 * Optional store registration box: a link to a form on our site. Nothing is sent unless the
	 * store owner clicks and fills in the form themselves. Each admin can hide it for good.
	 */
	private function register_box() {
		if ( get_user_meta( get_current_user_id(), self::HIDE_REGISTER, true ) ) {
			return;
		}
		$url  = add_query_arg(
			array(
				'utm_source'   => 'churnanchor-free',
				'utm_medium'   => 'plugin',
				'utm_campaign' => 'register',
				'utm_content'  => 'dashboard',
			),
			'https://churnanchor.marul.co/register/'
		);
		$hide = wp_nonce_url( admin_url( 'admin-post.php?action=churnanchor_hide_register' ), 'churnanchor_hide_register' );
		?>
		<section class="ca-panel ca-register" aria-labelledby="ca-register-title">
			<h2 id="ca-register-title"><?php esc_html_e( 'Free setup help', 'churnanchor' ); ?></h2>
			<p><?php esc_html_e( 'Using ChurnAnchor on a live store? Register it and the developer will help you choose reasons and offers and test the flow on staging.', 'churnanchor' ); ?></p>
			<p class="ca-register-actions">
				<a class="button" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Register your store', 'churnanchor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'churnanchor' ); ?></span></a>
				<a class="ca-register-hide" href="<?php echo esc_url( $hide ); ?>"><?php esc_html_e( 'Hide this', 'churnanchor' ); ?></a>
			</p>
			<p class="ca-muted"><?php esc_html_e( 'The form opens on churnanchor.marul.co. The plugin itself sends nothing.', 'churnanchor' ); ?></p>
		</section>
		<?php
	}

	/**
	 * Hide the registration box.
	 */
	public function hide_register() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'churnanchor' ) );
		}
		check_admin_referer( 'churnanchor_hide_register' );
		update_user_meta( get_current_user_id(), self::HIDE_REGISTER, 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * "What Pro adds" panel, led by what the store's own data shows. Only on this page, only without Pro.
	 *
	 * @param array $stats Dashboard stats.
	 * @param int   $days  Range in days.
	 */
	private function pro_panel( $stats, $days ) {
		if ( self::has_pro() ) {
			return;
		}
		$expensive = 0;
		foreach ( $stats['reasons'] as $r ) {
			if ( 'too_expensive' === $r->reason_key ) {
				$expensive = (int) $r->n;
				break;
			}
		}
		$cancelled = (int) $stats['cancelled'];
		if ( $expensive > 0 ) {
			$lead = sprintf(
				/* translators: 1: number of customers, 2: number of days */
				_n( '%1$s customer said it is too expensive in the last %2$s days.', '%1$s customers said it is too expensive in the last %2$s days.', $expensive, 'churnanchor' ),
				number_format_i18n( $expensive ),
				number_format_i18n( $days )
			);
			$lead .= ' ' . __( 'Pro can offer them a one-time discount on the next renewal instead of losing them.', 'churnanchor' );
		} elseif ( $cancelled > 0 ) {
			$lead = sprintf(
				/* translators: 1: number of customers, 2: number of days */
				_n( '%1$s customer cancelled in the last %2$s days.', '%1$s customers cancelled in the last %2$s days.', $cancelled, 'churnanchor' ),
				number_format_i18n( $cancelled ),
				number_format_i18n( $days )
			);
			$lead .= ' ' . __( 'Pro can send them a win-back email after they leave, with an optional comeback coupon.', 'churnanchor' );
		} else {
			$lead = __( 'Pro adds more ways to keep customers who are about to leave.', 'churnanchor' );
		}
		?>
		<section class="ca-panel ca-pro" aria-labelledby="ca-pro-title">
			<h2 id="ca-pro-title"><?php esc_html_e( 'ChurnAnchor Pro', 'churnanchor' ); ?></h2>
			<p class="ca-pro-lead"><?php echo esc_html( $lead ); ?></p>
			<ul class="ca-pro-list">
				<li><?php esc_html_e( 'One-time renewal discount, a longer pause, and an "ask the store to fix it" option', 'churnanchor' ); ?></li>
				<li><?php esc_html_e( 'Win-back emails after a cancellation and reminders before renewals', 'churnanchor' ); ?></li>
				<li><?php esc_html_e( 'Auto-renewal consent recorded at checkout', 'churnanchor' ); ?></li>
				<li><?php esc_html_e( 'Rules per product category and a report for each offer', 'churnanchor' ); ?></li>
			</ul>
			<p><a class="button" href="<?php echo esc_url( self::pro_url( 'dashboard' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'See what Pro adds', 'churnanchor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'churnanchor' ); ?></span></a></p>
		</section>
		<?php
	}

	/**
	 * Format minor units.
	 *
	 * @param int    $cents    Amount ×100.
	 * @param string $currency Currency code.
	 * @return string
	 */
	private function money( $cents, $currency ) {
		if ( ! function_exists( 'wc_price' ) ) {
			return number_format_i18n( $cents / 100, 2 ) . ' ' . $currency;
		}
		return wp_strip_all_tags( wc_price( $cents / 100, array( 'currency' => $currency ) ) );
	}

	/**
	 * Names of enabled subscription payment methods that cannot change payment dates.
	 *
	 * @return string[]
	 */
	private static function gateways_without_date_changes() {
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return array();
		}
		$names = array();
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( 'yes' === $gateway->enabled && $gateway->supports( 'subscriptions' ) && ! $gateway->supports( 'subscription_date_changes' ) ) {
				$names[] = wp_strip_all_tags( $gateway->get_title() );
			}
		}
		return $names;
	}

	/**
	 * Enqueue admin styles on our page only.
	 *
	 * @param string $hook Admin page hook.
	 */
	public function assets( $hook ) {
		if ( $this->hook && $this->hook === $hook ) {
			wp_enqueue_style( 'churnanchor-admin', CHURNANCHOR_URL . 'assets/admin.css', array(), CHURNANCHOR_VERSION );
		}
	}

	/**
	 * Render page.
	 */
	public function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only view parameters.
		$days = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30;
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;
		$saved_notice = isset( $_GET['updated'] );
		// phpcs:enable

		$settings = Settings::all();
		$stats    = DB::stats( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		$reasons  = $settings['reasons'];

		$by_currency = array();
		foreach ( $stats['money'] as $m ) {
			$by_currency[ $m->currency ][ $m->status ] = (int) $m->mrr;
		}
		$rate     = $stats['attempts'] > 0 ? round( 100 * $stats['accepted'] / $stats['attempts'] ) : 0;
		$max_r    = 0;
		$total_r  = 0;
		foreach ( $stats['reasons'] as $r ) {
			$max_r = max( $max_r, (int) $r->n );
		}
		$total_r  = (int) $stats['reasons_total'];
		$comments = DB::recent_comments( gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );
		$no_dates = self::gateways_without_date_changes();
		$is_empty = 0 === $stats['attempts'] && 0 === $stats['accepted'] && 0 === $stats['cancelled'] && empty( $stats['money'] );
		$base_url = admin_url( 'admin.php?page=' . self::SLUG );
		?>
		<div class="wrap churnanchor-admin">
			<header class="ca-head">
				<h1><?php esc_html_e( 'ChurnAnchor', 'churnanchor' ); ?></h1>
				<nav class="ca-range" aria-label="<?php esc_attr_e( 'Date range', 'churnanchor' ); ?>">
					<?php foreach ( array( 7, 30, 90 ) as $d ) : ?>
						<a href="<?php echo esc_url( add_query_arg( 'range', $d, $base_url ) ); ?>" <?php echo $d === $days ? 'aria-current="page"' : ''; ?>>
							<?php
							/* translators: %d: number of days */
							echo esc_html( sprintf( __( '%d days', 'churnanchor' ), $d ) );
							?>
						</a>
					<?php endforeach; ?>
				</nav>
			</header>

			<?php if ( $saved_notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'churnanchor' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! Plugin::subscriptions_available() ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'WooCommerce Subscriptions was not detected. Activate it to use the cancellation flow.', 'churnanchor' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $no_dates && Plugin::subscriptions_available() ) : ?>
				<div class="notice notice-info inline"><p>
					<?php
					/* translators: %s: payment method names */
					echo esc_html( sprintf( __( 'Skip and pause move the next payment date, which these enabled payment methods do not support: %s. Customers who pay with them still see the reason step and can cancel, but get no offer.', 'churnanchor' ), implode( ', ', $no_dates ) ) );
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( $is_empty ) : ?>
				<section class="ca-panel ca-empty">
					<h2><?php esc_html_e( 'No cancellations in this period yet', 'churnanchor' ); ?></h2>
					<p><?php esc_html_e( 'When a customer clicks "Cancel" on a subscription in My Account, they now see the ChurnAnchor flow. Their reasons and any offers they accept will appear here.', 'churnanchor' ); ?></p>
					<p><?php esc_html_e( 'To see the flow yourself, log in as a customer with an active subscription and click "Cancel" on it.', 'churnanchor' ); ?></p>
				</section>
			<?php else : ?>
				<section class="ca-kpis" aria-label="<?php esc_attr_e( 'Summary', 'churnanchor' ); ?>">
					<div class="ca-kpi">
						<p class="ca-kpi-label"><?php esc_html_e( 'Started to cancel', 'churnanchor' ); ?></p>
						<p class="ca-kpi-value"><?php echo esc_html( number_format_i18n( $stats['attempts'] ) ); ?></p>
						<p class="ca-kpi-sub"><?php esc_html_e( 'customers who opened the flow and acted', 'churnanchor' ); ?></p>
					</div>
					<div class="ca-kpi">
						<p class="ca-kpi-label"><?php esc_html_e( 'Took an offer', 'churnanchor' ); ?></p>
						<p class="ca-kpi-value"><?php echo esc_html( number_format_i18n( $stats['accepted'] ) ); ?> <span><?php echo esc_html( $rate . '%' ); ?></span></p>
						<p class="ca-kpi-sub"><?php esc_html_e( 'skipped or paused instead of cancelling', 'churnanchor' ); ?></p>
					</div>
					<div class="ca-kpi">
						<p class="ca-kpi-label"><?php esc_html_e( 'Cancelled', 'churnanchor' ); ?></p>
						<p class="ca-kpi-value"><?php echo esc_html( number_format_i18n( $stats['cancelled'] ) ); ?></p>
						<p class="ca-kpi-sub"><?php esc_html_e( 'completed a cancellation', 'churnanchor' ); ?></p>
					</div>
				</section>

				<section class="ca-panel">
					<h2><?php esc_html_e( 'Monthly revenue kept', 'churnanchor' ); ?></h2>
					<?php if ( ! $by_currency ) : ?>
						<p class="ca-muted"><?php esc_html_e( 'No offers accepted in this period.', 'churnanchor' ); ?></p>
					<?php endif; ?>
					<?php foreach ( $by_currency as $currency => $s ) : ?>
						<table class="ca-ledger">
							<caption class="screen-reader-text"><?php echo esc_html( $currency ); ?></caption>
							<tbody>
								<tr class="is-verified">
									<th scope="row"><?php esc_html_e( 'Verified', 'churnanchor' ); ?> <span><?php esc_html_e( 'renewal paid after the offer', 'churnanchor' ); ?></span></th>
									<td><?php echo esc_html( $this->money( isset( $s['verified'] ) ? $s['verified'] : 0, $currency ) ); ?></td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Pending', 'churnanchor' ); ?> <span><?php esc_html_e( 'next renewal not due or not paid yet', 'churnanchor' ); ?></span></th>
									<td><?php echo esc_html( $this->money( isset( $s['pending'] ) ? $s['pending'] : 0, $currency ) ); ?></td>
								</tr>
								<tr class="is-lost">
									<th scope="row"><?php esc_html_e( 'Lost later', 'churnanchor' ); ?> <span><?php esc_html_e( 'cancelled before paying again', 'churnanchor' ); ?></span></th>
									<td><?php echo esc_html( $this->money( isset( $s['clawed_back'] ) ? $s['clawed_back'] : 0, $currency ) ); ?></td>
								</tr>
							</tbody>
						</table>
					<?php endforeach; ?>
					<p class="ca-muted"><?php esc_html_e( 'Per month, excluding tax and shipping. A save only counts as verified once the customer pays the next renewal.', 'churnanchor' ); ?></p>
				</section>

				<?php if ( $stats['reasons'] ) : ?>
					<section class="ca-panel">
						<h2><?php esc_html_e( 'Why customers cancel', 'churnanchor' ); ?></h2>
						<ol class="ca-bars">
							<?php foreach ( $stats['reasons'] as $r ) : ?>
								<?php
								$label = isset( $reasons[ $r->reason_key ]['label'] ) ? $reasons[ $r->reason_key ]['label'] : $r->reason_key;
								$share = $total_r ? round( 100 * (int) $r->n / $total_r ) : 0;
								$width = $max_r ? round( 100 * (int) $r->n / $max_r ) : 0;
								?>
								<li>
									<span class="ca-bar-label"><?php echo esc_html( $label ); ?></span>
									<span class="ca-bar-track" aria-hidden="true"><span class="ca-bar-fill" style="width: <?php echo esc_attr( (string) $width ); ?>%"></span></span>
									<span class="ca-bar-num"><?php echo esc_html( number_format_i18n( (int) $r->n ) . ' · ' . $share . '%' ); ?></span>
								</li>
							<?php endforeach; ?>
						</ol>
					</section>
				<?php endif; ?>

				<?php if ( $comments ) : ?>
					<section class="ca-panel">
						<h2><?php esc_html_e( 'What customers wrote', 'churnanchor' ); ?></h2>
						<ul class="ca-comments">
							<?php foreach ( $comments as $c ) : ?>
								<?php
								$label = isset( $reasons[ $c->reason_key ]['label'] ) ? $reasons[ $c->reason_key ]['label'] : '';
								$sub   = (int) $c->subscription_id > 0 && function_exists( 'wcs_get_subscription' ) ? wcs_get_subscription( (int) $c->subscription_id ) : false;
								?>
								<li>
									<p class="ca-comment-text"><?php echo esc_html( $c->reason_text ); ?></p>
									<p class="ca-muted">
										<?php
										echo esc_html( wp_date( get_option( 'date_format' ), (int) strtotime( $c->created_at . ' UTC' ) ) );
										if ( $label ) {
											echo ' · ' . esc_html( $label );
										}
										if ( $sub ) {
											/* translators: %s: subscription number */
											echo ' · <a href="' . esc_url( $sub->get_edit_order_url() ) . '">' . esc_html( sprintf( __( 'Subscription #%s', 'churnanchor' ), $sub->get_order_number() ) ) . '</a>';
										}
										?>
									</p>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>
				<?php $this->pro_panel( $stats, $days ); ?>
			<?php endif; ?>

			<?php $this->register_box(); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ca-panel ca-settings">
				<h2><?php esc_html_e( 'Settings', 'churnanchor' ); ?></h2>
				<input type="hidden" name="action" value="churnanchor_save_settings" />
				<?php wp_nonce_field( 'churnanchor_save_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Cancellation flow', 'churnanchor' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="yes" <?php checked( 'yes', $settings['enabled'] ); ?> /> <?php esc_html_e( 'Show the flow when customers click "Cancel"', 'churnanchor' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Offers', 'churnanchor' ); ?></th>
						<td>
							<fieldset>
								<label><input type="checkbox" name="offer_skip" value="yes" <?php checked( 'yes', $settings['offer_skip'] ); ?> /> <?php esc_html_e( 'Skip the next renewal', 'churnanchor' ); ?></label><br />
								<label><input type="checkbox" name="offer_pause" value="yes" <?php checked( 'yes', $settings['offer_pause'] ); ?> /> <?php esc_html_e( 'Pause for', 'churnanchor' ); ?></label>
								<select name="pause_max_months" aria-label="<?php esc_attr_e( 'Pause length', 'churnanchor' ); ?>">
									<?php foreach ( array( 1, 2, 3 ) as $m ) : ?>
										<option value="<?php echo esc_attr( (string) $m ); ?>" <?php selected( $m, (int) $settings['pause_max_months'] ); ?>>
											<?php
											/* translators: %d: months */
											echo esc_html( sprintf( _n( '%d month', '%d months', $m, 'churnanchor' ), $m ) );
											?>
										</option>
									<?php endforeach; ?>
								</select>
							</fieldset>
							<p class="description"><?php esc_html_e( 'Both move the next payment date; the subscription stays active. Offers only appear when the payment method supports date changes. A customer can accept one offer per paid renewal, and cancelling afterwards still ends access when the paid period ends.', 'churnanchor' ); ?></p>
							<?php if ( ! self::has_pro() ) : ?>
								<p class="description">
									<?php esc_html_e( 'ChurnAnchor Pro adds a one-time renewal discount, a longer pause and an "ask the store to fix it" option.', 'churnanchor' ); ?>
									<a href="<?php echo esc_url( self::pro_url( 'settings_offers' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'churnanchor' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'churnanchor' ); ?></span></a>
								</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="churnanchor_cooldown"><?php esc_html_e( 'Offer cooldown', 'churnanchor' ); ?></label></th>
						<td><input id="churnanchor_cooldown" type="number" min="0" max="365" name="cooldown_days" value="<?php echo esc_attr( (string) $settings['cooldown_days'] ); ?>" class="small-text" /> <?php esc_html_e( 'days', 'churnanchor' ); ?>
						<p class="description"><?php esc_html_e( 'After accepting an offer, a customer will not see another one for this many days.', 'churnanchor' ); ?></p></td>
					</tr>
					<tr>
						<th scope="row"><label for="churnanchor_reasons"><?php esc_html_e( 'Reasons', 'churnanchor' ); ?></label></th>
						<td>
							<textarea id="churnanchor_reasons" name="reasons" rows="7" class="large-text code"><?php
							foreach ( $reasons as $k => $r ) {
								echo esc_textarea( $k . ' | ' . $r['label'] . ' | ' . $r['offer'] ) . "\n";
							}
							?></textarea>
							<p class="description"><?php esc_html_e( 'One per line: key | label | offer. Offer is skip, pause, or empty for none.', 'churnanchor' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'churnanchor' ); ?></th>
						<td><label><input type="checkbox" name="delete_data" value="yes" <?php checked( 'yes', $settings['delete_data'] ); ?> /> <?php esc_html_e( 'Delete all ChurnAnchor data when the plugin is deleted', 'churnanchor' ); ?></label></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'churnanchor' ) ); ?>
			</form>
			<p class="ca-muted ca-legal"><?php esc_html_e( 'ChurnAnchor helps you run a fair cancellation flow. It is not legal advice; check the subscription rules that apply to your store.', 'churnanchor' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Save settings.
	 */
	public function save() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'churnanchor' ) );
		}
		check_admin_referer( 'churnanchor_save_settings' );

		$yes = static function ( $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
			return isset( $_POST[ $key ] ) && 'yes' === sanitize_key( wp_unslash( $_POST[ $key ] ) ) ? 'yes' : 'no';
		};

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$reasons = array();
		$raw     = isset( $_POST['reasons'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reasons'] ) ) : '';
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$key   = sanitize_key( isset( $parts[0] ) ? $parts[0] : '' );
			$label = sanitize_text_field( isset( $parts[1] ) ? $parts[1] : '' );
			$offer = isset( $parts[2] ) && in_array( $parts[2], array( 'skip', 'pause' ), true ) ? $parts[2] : '';
			if ( $key && $label && count( $reasons ) < 12 ) {
				$reasons[ $key ] = array(
					'label' => $label,
					'offer' => $offer,
				);
			}
		}

		$settings = array(
			'enabled'          => $yes( 'enabled' ),
			'offer_skip'       => $yes( 'offer_skip' ),
			'offer_pause'      => $yes( 'offer_pause' ),
			'pause_max_months' => isset( $_POST['pause_max_months'] ) ? max( 1, min( 3, absint( $_POST['pause_max_months'] ) ) ) : 1,
			'cooldown_days'    => isset( $_POST['cooldown_days'] ) ? min( 365, absint( $_POST['cooldown_days'] ) ) : 90,
			'delete_data'      => $yes( 'delete_data' ),
			'reasons'          => $reasons ? $reasons : Settings::default_reasons(),
		);
		// phpcs:enable

		update_option( Settings::OPTION, $settings, true );
		wp_safe_redirect( add_query_arg( 'updated', '1', admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}
}
