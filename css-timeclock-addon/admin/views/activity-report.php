<?php
/**
 * USOTC → Activity report.
 *
 * Expects $report, $range, $csv_url, $error, $current.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$css_tc_ar_base = Css_Tc_Reports::url( array( 'report' => 'activity' ) );
?>
<div class="css-tc-activity">
	<?php if ( '' !== $error ) : ?>
		<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
	<?php endif; ?>
	<p>
		<?php echo esc_html__( 'Every punch, timecard edit, time off entry, failed PIN and lockout, and each employee\'s daily and range totals (decimal hours). All times are Eastern.', 'css-timeclock-addon' ); ?>
	</p>
	<form method="get" action="<?php echo esc_url( admin_url( Css_Tc_Plugin::aio_is_active() ? 'admin.php' : 'options-general.php' ) ); ?>" style="margin:1em 0">
		<input type="hidden" name="page" value="<?php echo esc_attr( isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : Css_Tc_Reports::PAGE_SLUG ); ?>" /> <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<input type="hidden" name="report" value="activity" />
		<label><?php echo esc_html__( 'From', 'css-timeclock-addon' ); ?> <input type="date" name="from" value="<?php echo esc_attr( $range['from'] ); ?>" /></label>
		<label><?php echo esc_html__( 'To', 'css-timeclock-addon' ); ?> <input type="date" name="to" value="<?php echo esc_attr( $range['to'] ); ?>" /></label>
		<button class="button"><?php echo esc_html__( 'Show', 'css-timeclock-addon' ); ?></button>
		<a class="button" href="<?php echo esc_url( add_query_arg( 'range', 'yesterday', $css_tc_ar_base ) ); ?>"><?php echo esc_html__( 'Yesterday', 'css-timeclock-addon' ); ?></a>
		<label><?php echo esc_html__( 'Pay period', 'css-timeclock-addon' ); ?>
			<select name="activity_period" onchange="this.form.elements['from'].value='';this.form.elements['to'].value='';this.form.submit();">
				<option value=""><?php echo esc_html__( 'Choose a pay period', 'css-timeclock-addon' ); ?></option>
				<?php foreach ( $periods as $css_tc_p ) : ?>
					<option value="<?php echo esc_attr( $css_tc_p['start'] ); ?>" <?php selected( $range['from'] === $css_tc_p['start'] && $range['to'] === $css_tc_p['end'] ); ?>><?php echo esc_html( $css_tc_p['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<a class="button" href="<?php echo esc_url( add_query_arg( 'range', 'current', $css_tc_ar_base ) ); ?>"><?php echo esc_html__( 'Current pay period', 'css-timeclock-addon' ); ?></a>
		<a class="button" href="<?php echo esc_url( add_query_arg( 'range', 'previous', $css_tc_ar_base ) ); ?>"><?php echo esc_html__( 'Previous pay period', 'css-timeclock-addon' ); ?></a>
		<a class="button button-primary" href="<?php echo esc_url( $csv_url ); ?>"><?php echo esc_html__( 'Download CSV', 'css-timeclock-addon' ); ?></a>
	</form>
	<h2><?php echo esc_html( sprintf( /* translators: 1: from date, 2: to date */ __( '%1$s to %2$s', 'css-timeclock-addon' ), $range['from'], $range['to'] ) ); ?></h2>

	<h3><?php echo esc_html__( 'Punches', 'css-timeclock-addon' ); ?> (<?php echo (int) count( $report['punches'] ); ?>)</h3>
	<table class="widefat striped">
		<thead><tr><th><?php echo esc_html__( 'Time (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Employee', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Punch', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Shift', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Source IP', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Location', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Worked in', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Source', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Flags', 'css-timeclock-addon' ); ?></th></tr></thead>
		<tbody>
		<?php if ( empty( $report['punches'] ) ) : ?><tr><td colspan="9"><?php echo esc_html__( 'No punches in this range.', 'css-timeclock-addon' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $report['punches'] as $p ) : ?>
			<tr>
				<td><?php echo esc_html( $p['time'] ); ?></td>
				<td><?php echo esc_html( $p['employee'] ); ?></td>
				<td><?php echo esc_html( 'Clock ' . $p['punch'] ); ?></td>
				<td><?php echo (int) $p['shift_id']; ?></td>
				<td><code><?php echo esc_html( $p['ip'] ); ?></code></td>
				<td><?php echo esc_html( $p['location'] ); ?></td>
				<td><?php echo esc_html( $p['worked_in'] ); ?></td>
				<td><?php echo esc_html( $p['source'] ); ?></td>
				<td><?php echo esc_html( trim( $p['flags'] . ( 'yes' === $p['edited'] ? ' edited/corrected' : '' ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h3><?php echo esc_html__( 'Timecard edits', 'css-timeclock-addon' ); ?> (<?php echo (int) count( $report['edits'] ); ?>)</h3>
	<table class="widefat striped">
		<thead><tr><th><?php echo esc_html__( 'Edit', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Employee', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Work date', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Original in / out (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'New in / out (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Edited by', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Edited at (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Status', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Note', 'css-timeclock-addon' ); ?></th></tr></thead>
		<tbody>
		<?php if ( empty( $report['edits'] ) ) : ?><tr><td colspan="9"><?php echo esc_html__( 'No timecard edits in this range.', 'css-timeclock-addon' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $report['edits'] as $e ) : ?>
			<tr>
				<td><?php echo esc_html( $e['kind'] ); ?></td>
				<td><?php echo esc_html( $e['employee'] ); ?></td>
				<td><?php echo esc_html( $e['work_date'] ); ?></td>
				<td><?php echo esc_html( trim( $e['original_in'] . ' / ' . $e['original_out'], ' /' ) ); ?></td>
				<td><?php echo esc_html( trim( $e['new_in'] . ' / ' . $e['new_out'], ' /' ) ); ?></td>
				<td><?php echo esc_html( '' !== $e['edited_by'] ? $e['edited_by'] : $e['submitted_by'] ); ?></td>
				<td><?php echo esc_html( '' !== $e['edited_at'] ? $e['edited_at'] : $e['submitted_at'] ); ?></td>
				<td><?php echo esc_html( $e['status'] ); ?></td>
				<td><?php echo esc_html( $e['note'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h3><?php echo esc_html__( 'Time off', 'css-timeclock-addon' ); ?> (<?php echo (int) count( $report['time_off'] ); ?>)</h3>
	<table class="widefat striped">
		<thead><tr><th><?php echo esc_html__( 'Leave date', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Employee', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Type', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Hours', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Status', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Requested by / at (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Decided by / at (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Note', 'css-timeclock-addon' ); ?></th></tr></thead>
		<tbody>
		<?php if ( empty( $report['time_off'] ) ) : ?><tr><td colspan="8"><?php echo esc_html__( 'No time off in this range.', 'css-timeclock-addon' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $report['time_off'] as $t ) : ?>
			<tr>
				<td><?php echo esc_html( $t['leave_date'] ); ?></td>
				<td><?php echo esc_html( $t['employee'] ); ?></td>
				<td><?php echo esc_html( $t['type'] ); ?></td>
				<td><?php echo esc_html( $t['hours'] ); ?></td>
				<td><?php echo esc_html( $t['status'] ); ?></td>
				<td><?php echo esc_html( trim( $t['requested_by'] . ' ' . $t['requested_at'] ) ); ?></td>
				<td><?php echo esc_html( trim( $t['decided_by'] . ' ' . $t['decided_at'] ) ); ?></td>
				<td><?php echo esc_html( $t['note'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h3><?php echo esc_html__( 'Failed PINs, lockouts and blocked attempts', 'css-timeclock-addon' ); ?> (<?php echo (int) count( $report['attempts'] ); ?>)</h3>
	<table class="widefat striped">
		<thead><tr><th><?php echo esc_html__( 'Time (ET)', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'IP', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Type', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Request', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Detail', 'css-timeclock-addon' ); ?></th></tr></thead>
		<tbody>
		<?php if ( empty( $report['attempts'] ) ) : ?><tr><td colspan="5"><?php echo esc_html__( 'No attempts in this range.', 'css-timeclock-addon' ); ?></td></tr><?php endif; ?>
		<?php foreach ( $report['attempts'] as $a ) : ?>
			<tr>
				<td><?php echo esc_html( $a['time'] ); ?></td>
				<td><code><?php echo esc_html( $a['ip'] ); ?></code></td>
				<td><?php echo esc_html( $a['kind'] ); ?></td>
				<td><code><?php echo esc_html( $a['action'] ); ?></code></td>
				<td><?php echo esc_html( $a['detail'] ); ?></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p class="description"><?php echo esc_html__( 'The kiosk attempt log keeps only the latest 300 attempts, so older attempts may no longer appear.', 'css-timeclock-addon' ); ?></p>

	<h3><?php echo esc_html__( 'Daily totals (decimal hours)', 'css-timeclock-addon' ); ?></h3>
	<table class="widefat striped">
		<thead><tr><th><?php echo esc_html__( 'Employee', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Date', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Regular', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Holiday', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'PTO', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Sick', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Total paid', 'css-timeclock-addon' ); ?></th><th><?php echo esc_html__( 'Flags', 'css-timeclock-addon' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $report['totals'] as $emp ) : ?>
			<?php foreach ( $emp['daily'] as $date => $v ) : $tot = $v['regular'] + $v['holiday'] + $v['pto'] + $v['sick']; ?>
				<tr>
					<td><?php echo esc_html( $emp['employee'] ); ?></td>
					<td><?php echo esc_html( $date ); ?></td>
					<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $v['regular'] ) ); ?></td>
					<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $v['holiday'] ) ); ?></td>
					<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $v['pto'] ) ); ?></td>
					<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $v['sick'] ) ); ?></td>
					<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $tot ) ); ?></td>
					<td><?php echo esc_html( implode( '; ', array_unique( $v['flags'] ) ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php $tt = $emp['total']; ?>
			<tr style="font-weight:600">
				<td><?php echo esc_html( $emp['employee'] ); ?></td>
				<td><?php echo esc_html__( 'Range total', 'css-timeclock-addon' ); ?></td>
				<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $tt['regular'] ) ); ?></td>
				<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $tt['holiday'] ) ); ?></td>
				<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $tt['pto'] ) ); ?></td>
				<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $tt['sick'] ) ); ?></td>
				<td><?php echo esc_html( Css_Tc_Time::decimal_from_seconds( $tt['regular'] + $tt['holiday'] + $tt['pto'] + $tt['sick'] ) ); ?></td>
				<td></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
</div>
