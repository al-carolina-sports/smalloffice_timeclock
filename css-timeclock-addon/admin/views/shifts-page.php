<?php
/**
 * USOTC → Shifts. Recent shift posts in the site timezone.
 *
 * @package CssTimeclockAddon
 *
 * @var array<int,array<string,mixed>> $shifts
 * @var int                            $paged
 * @var int                            $total_pages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap css-tc-admin css-tc-shifts">
	<?php Css_Tc_Admin::render_brand_banner(); ?>
	<h1><?php echo esc_html__( 'Shifts', 'css-timeclock-addon' ); ?></h1>
	<p class="css-tc-lead"><?php echo esc_html__( 'Recent clock-in and clock-out records. Open a timecard to review or correct a day.', 'css-timeclock-addon' ); ?></p>
	<table class="widefat striped">
		<thead>
			<tr>
				<th><?php echo esc_html__( 'Employee', 'css-timeclock-addon' ); ?></th>
				<th><?php echo esc_html__( 'Clock in', 'css-timeclock-addon' ); ?></th>
				<th><?php echo esc_html__( 'Clock out', 'css-timeclock-addon' ); ?></th>
				<th><?php echo esc_html__( 'Timecard', 'css-timeclock-addon' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $shifts ) ) : ?>
				<tr>
					<td colspan="4"><?php echo esc_html__( 'No shifts yet.', 'css-timeclock-addon' ); ?></td>
				</tr>
			<?php else : ?>
				<?php foreach ( $shifts as $row ) : ?>
					<tr>
						<td><?php echo esc_html( (string) $row['name'] ); ?></td>
						<td><?php echo esc_html( (string) $row['clock_in'] ); ?></td>
						<td><?php echo esc_html( (string) $row['clock_out'] ); ?></td>
						<td><a href="<?php echo esc_url( (string) $row['timecard'] ); ?>"><?php echo esc_html__( 'Open timecard', 'css-timeclock-addon' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
	<?php if ( $total_pages > 1 ) : ?>
		<p class="css-tc-shifts__pages">
			<?php if ( $paged > 1 ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => Css_Tc_Admin::SHIFTS_SLUG, 'paged' => $paged - 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html__( 'Newer', 'css-timeclock-addon' ); ?></a>
			<?php endif; ?>
			<?php if ( $paged < $total_pages ) : ?>
				<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => Css_Tc_Admin::SHIFTS_SLUG, 'paged' => $paged + 1 ), admin_url( 'admin.php' ) ) ); ?>"><?php echo esc_html__( 'Older', 'css-timeclock-addon' ); ?></a>
			<?php endif; ?>
		</p>
	<?php endif; ?>
</div>
