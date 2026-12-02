<?php
/**
 * Lead widget: a tab pinned to the left edge and the request form behind it
 */

$lead_unit_id     = is_singular( 'unit' ) ? get_queried_object_id() : 0;
$lead_property_id = is_singular( 'property' ) ? get_queried_object_id() : 0;
$lead_campaign    = core_lead_campaign_params();
$lead_label       = __( 'Request a call', 'east-property' );
?>
<button type="button" class="lead-launcher" data-modal-open="lead-modal" data-lead-launcher
		aria-label="<?php echo esc_attr( $lead_label ); ?>">
	<img src="<?php echo esc_url( THEME_URL . '/assets/img/call.svg' ); ?>" width="24" height="24" alt=""/>
	<span><?php echo esc_html( $lead_label ); ?></span>
</button>

<div class="modal-wrapper lead-modal" data-modal-id="lead-modal">
	<div class="modal">
		<div class="modal-info">
			<div class="modal-title">
				<h3><?php esc_html_e( 'Request a call', 'east-property' ); ?></h3>
				<button class="modal-close" data-modal-close aria-label="<?php esc_attr_e( 'Close', 'east-property' ); ?>">
					<img src="<?php echo esc_url( THEME_URL . '/assets/img/close.svg' ); ?>" width="24" height="24"
						 alt=""/>
				</button>
			</div>
			<div class="modal-info-inner">
				<p><?php esc_html_e( 'Leave your contacts and a broker will call you back shortly.',
						'east-property' ); ?></p>

				<form class="lead-form" name="lead_form" novalidate>
					<div class="input-group">
						<label for="lead-name">
							<?php esc_html_e( 'Your name', 'east-property' ); ?>
							<span class="required">*</span>
							<input type="text" id="lead-name" name="lead_name" autocomplete="name"
								   maxlength="100" required>
						</label>
					</div>

					<div class="input-group">
						<label for="lead-phone">
							<?php esc_html_e( 'Phone number', 'east-property' ); ?>
							<span class="required">*</span>
							<input type="tel" id="lead-phone" name="lead_phone" autocomplete="tel" inputmode="tel"
								   placeholder="971 58 523 5351" maxlength="24" required data-lead-phone>
						</label>
					</div>

					<div class="input-group">
						<label for="lead-comment">
							<?php esc_html_e( 'Comment', 'east-property' ); ?>
							<textarea id="lead-comment" name="lead_comment" rows="3" maxlength="1000"></textarea>
						</label>
					</div>

					<div class="lead-form-trap" aria-hidden="true">
						<label for="lead-website"><?php esc_html_e( 'Website', 'east-property' ); ?></label>
						<input type="text" id="lead-website" name="lead_website" tabindex="-1" autocomplete="off">
					</div>

					<input type="hidden" name="lead_unit_id" value="<?php echo (int) $lead_unit_id; ?>">
					<input type="hidden" name="lead_property_id" value="<?php echo (int) $lead_property_id; ?>">
					<input type="hidden" name="lead_campaign"
						   value="<?php echo esc_attr( wp_json_encode( $lead_campaign ) ); ?>">
					<input type="hidden" name="lead_opened_at" value="" data-lead-opened-at>

					<p class="lead-form-consent">
						<?php
						printf(
							/* translators: %s: link to the privacy policy. */
							esc_html__( 'By sending the form you agree to our %s.', 'east-property' ),
							'<a href="' . esc_url( core_home_url( '/privacy-policy/' ) ) . '" target="_blank"'
							. ' rel="noopener noreferrer">' . esc_html__( 'privacy policy', 'east-property' ) . '</a>'
						);
						?>
					</p>

					<button class="button orange xl" type="submit">
						<span><?php esc_html_e( 'Send request', 'east-property' ); ?></span>
					</button>
				</form>
			</div>
		</div>
	</div>
</div>
