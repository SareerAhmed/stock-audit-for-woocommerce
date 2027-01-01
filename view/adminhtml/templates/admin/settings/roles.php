<?php
/**
 * Roles section of the Stock Audit settings tab (BUILD-PLAN 5.26): every
 * role and the plugin's capabilities, one checkbox each. Rendered inside
 * WooCommerce's settings form, which carries its nonce and Save button.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See RolesSettings::render().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\RolesSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<input type="hidden" name="ext_sia_settings_section" value="<?php echo esc_attr( $data['section'] ); ?>" />
<?php if ( ! $data['can_edit'] ) : ?>
	<div class="notice notice-info inline"><p><?php esc_html_e( 'You can see these permissions but not change them: changing them needs the "Settings and tools" permission and the right to change users\' roles.', 'stock-audit-for-woocommerce' ); ?></p></div>
<?php endif; ?>
<table class="widefat striped ext-sia-roles">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Role', 'stock-audit-for-woocommerce' ); ?></th>
			<?php foreach ( $data['columns'] as $ext_sia_column ) : ?>
				<th scope="col" class="ext-sia-col-check"><?php echo esc_html( $ext_sia_column[0] ); ?><?php AdminUi::tip( $ext_sia_column[1] ); ?></th>
			<?php endforeach; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $data['rows'] as $ext_sia_row ) : ?>
			<tr>
				<th scope="row">
					<strong><?php echo esc_html( $ext_sia_row['name'] ); ?></strong>
					<?php if ( $ext_sia_row['plugin'] ) : ?>
						<span class="ext-sia-muted"><?php esc_html_e( '(Stock Audit)', 'stock-audit-for-woocommerce' ); ?></span>
					<?php endif; ?>
					<?php /* translators: %d: number of users with this role */ ?>
					<div class="ext-sia-muted"><?php echo esc_html( sprintf( _n( '%d user', '%d users', $ext_sia_row['users'], 'stock-audit-for-woocommerce' ), $ext_sia_row['users'] ) ); ?></div>
				</th>
				<?php foreach ( $data['columns'] as $ext_sia_cap => $ext_sia_column ) : ?>
					<?php
					$ext_sia_locked = RolesSettings::locked( $ext_sia_row['slug'], $ext_sia_cap );
					$ext_sia_name   = $data['section'] . '[' . $ext_sia_row['slug'] . '][' . $ext_sia_cap . ']';
					/* translators: 1: permission, 2: role name */
					$ext_sia_label = sprintf( __( '%1$s for %2$s', 'stock-audit-for-woocommerce' ), $ext_sia_column[0], $ext_sia_row['name'] );
					?>
					<td class="ext-sia-col-check">
						<input type="checkbox" name="<?php echo esc_attr( $ext_sia_name ); ?>" value="1" aria-label="<?php echo esc_attr( $ext_sia_label ); ?>" <?php checked( $ext_sia_row['caps'][ $ext_sia_cap ] ); ?> <?php disabled( $ext_sia_locked || ! $data['can_edit'] ); ?> />
					</td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<p class="description"><?php esc_html_e( 'Administrators always have every permission, and you cannot take "Settings and tools" away from your own role. Give a user a role on the Users screen.', 'stock-audit-for-woocommerce' ); ?> <a href="<?php echo esc_url( admin_url( 'users.php' ) ); ?>"><?php esc_html_e( 'Users', 'stock-audit-for-woocommerce' ); ?></a></p>
