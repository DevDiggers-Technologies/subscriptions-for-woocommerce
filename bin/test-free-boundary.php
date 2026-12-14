<?php
/**
 * Free/Pro boundary check. Run: php bin/test-free-boundary.php
 * Fails when Pro files, Pro-only symbols or remote/licence code come back into the Free build.
 *
 * @package DevDiggers Subscriptions for WooCommerce
 */

$root  = dirname( __DIR__ );
$fails = [];

// 1. Pro-only files must be absent.
$pro_files = [
	'helper/dashboard/reports-helper.php', 'helper/migration', 'helper/portal', 'helper/rule',
	'includes/admin/migration-hooks.php', 'includes/emails/summary-email.php', 'includes/rest',
	'includes/integrations/loyalty-integration.php', 'includes/integrations/mcp-integration.php',
	'includes/integrations/returns-integration.php', 'includes/integrations/wallet-integration.php',
	'includes/payments/adapters/mollie-adapter.php', 'includes/payments/adapters/razorpay-adapter.php',
	'includes/payments/adapters/square-adapter.php', 'includes/payments/adapters/wallet-adapter.php',
	'src/reports', 'src/admin/migration.js', 'assets/js/reports.js', 'templates/admin/migration', 'templates/admin/rule',
	'templates/admin/subscription/add-subscription-template.php', 'templates/admin/configuration/integration-template.php',
	'templates/emails/summary.php', 'templates/front/portal-login.php', 'templates/front/portal-header.php',
	'templates/front/switch.php', 'templates/front/action-confirm.php', 'templates/front/razorpay-mandate.php',
];
foreach ( $pro_files as $f ) {
	if ( file_exists( "$root/$f" ) ) {
		$fails[] = "Pro file present: $f";
	}
}

// 2. Pro-only symbols, remote/licence code and version constants must not appear in shipped PHP/JS.
$banned = [
	'ddwcsub_pro_enabled', 'Portal_Helper', 'Rule_Helper', 'Migration_Helper', 'Reports_Helper', 'register_rest_route',
	'wp_unschedule_hook', 'DDWCSUB_VERSION', 'DDWCSUB_DB_VERSION', 'license_key', 'ddwcsub_license', 'pre_set_site_transient_update_plugins',
	'->add_one_time(', 'apply_switch', 'magic_link', "'ddwcsub_portal'", 'save_rule', 'ddwcsub_create_subscription',
];
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$path = substr( $file->getPathname(), strlen( $root ) + 1 );
	if ( ! preg_match( '/\.(php|js)$/', $path ) || preg_match( '#^(node_modules|devdiggers-framework|bin|tests|dev|src)/#', $path ) ) {
		continue;
	}
	$code = file_get_contents( $file->getPathname() );
	foreach ( $banned as $needle ) {
		if ( false !== strpos( $code, $needle ) ) {
			$fails[] = "Banned \"$needle\" in $path";
		}
	}
	if ( preg_match( '#/index\.php$|^index\.php$#', $path ) && "<?php // Silence is golden.\n" !== $code ) {
		$fails[] = "Index stub not standard: $path";
	}
}

// 3. No disabled "Pro" controls (wp.org guideline 5): Pro features are upgrade cards, never a locked field.
foreach ( [ 'ddfw_locked_field(', 'self::locked(', 'get_avatar(' ] as $needle ) {
	if ( false !== strpos( implode( '', array_map( 'file_get_contents', glob( "$root/{includes,helper,templates}/{,*/,*/*/}*.php", GLOB_BRACE ) ) ), $needle ) ) {
		$fails[] = "Locked control or Gravatar in Free: $needle";
	}
}

// 4. Only one AJAX action (email toggle) ships.
preg_match_all( "/add_action\(\s*'wp_ajax_(nopriv_)?([a-z_]+)'/", implode( '', array_map( 'file_get_contents', glob( "$root/includes/{,*/}*.php", GLOB_BRACE ) ) ), $m );
$ajax = array_unique( $m[2] );
if ( count( $ajax ) > 1 ) {
	$fails[] = 'Unexpected AJAX actions: ' . implode( ', ', $ajax );
}

// 5. One plan per product, as its own data (wp.org guideline 5): Free never reads or caps a list of plans.
$plan_code = implode( '', array_map( 'file_get_contents', array_merge( glob( "$root/{includes,helper,templates}/{,*/,*/*/}*.php", GLOB_BRACE ), glob( "$root/src/{,*/}*.js", GLOB_BRACE ) ) ) );
foreach ( [ '_ddwcsub_plans', 'get_plans(', 'MAX_PLANS', 'ddwcsub-plan-add' ] as $needle ) {
	if ( false !== strpos( $plan_code, $needle ) ) {
		$fails[] = "Multi-plan code in Free: $needle";
	}
}

// 6. Coupons discount the first payment or every renewal (a count of renewals is Pro); no switch proration maths; the
// dashboard date filter stays on (every range is Free); editing a subscription's products is Pro; pause, retry schedules, LTV, renewal health and the dashboard CSV are Pro.
foreach ( [ 'renewals_count', 'consume_adjustments', "'limited'", 'function prorate(', 'function add_fee(', "'show_date_filter' => false", 'function weights_join(', 'function share_sql(', "'cancel_continue'", 'name="ddwcsub_channel"', 'Magic-link', 'passwordless portal', 'ddwcsub-pro-product-features', 'ddfw_activation_redirect_', "'add_item'", "'remove_item'", 'function change_quantity(', 'function delete_item(', "=> 'allow_pause'", "configuration['max_pause_cycles']", "configuration['cutoff_days']", "'ddwcsub_allow_pause'", 'ddwcsub_cycles', 'function get_ltv(', 'function get_arps(', 'function get_renewal_health(', 'function get_csv_rows(', 'ddwcsub_export_dashboard', 'function pause(', 'function resume(', 'resume_paused', "'retry_schedule'", '_prepaid_cycles', '_offer_discount', "'-locked-'", 'disabled="disabled"', 'queue_retries', 'ddwcsub_retry_renewal', 'function next_retry(', "add_filter( 'the_title'", 'next_retry_gmt', 'onclick=', "'_gift'", "'ddwcsub-sig'", "'ddwcsub_tokens'" ] as $needle ) {
	if ( false !== strpos( $plan_code, $needle ) ) {
		$fails[] = "Pro-only code in Free: $needle";
	}
}

// 7. Shipped framework: human readable source for every compiled file, and no license or locked-field code in it.
$fw = "$root/devdiggers-framework";
foreach ( [ 'src/framework/index.js', 'src/dashboard/analytics/index.js', 'src/setup-wizard/index.js', 'src/mcp/index.js', 'src/review-notice/index.js', 'webpack.config.js', 'package.json' ] as $file ) {
	if ( ! file_exists( "$fw/$file" ) ) {
		$fails[] = "Framework source missing: devdiggers-framework/$file";
	}
}
$fw_code = '';
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fw, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( preg_match( '/\.(php|js|less|css)$/', $file ) && false === strpos( (string) $file, '/node_modules/' ) && ! preg_match( '#/assets/js/(chart|select2)\.js$#', (string) $file ) ) {
		$fw_code .= file_get_contents( $file );
	}
}
foreach ( [ 'function ddfw_locked_field', 'check-license', 'ddfw_verify_license', 'ddfwCheckLicense', 'licenseInterval', 'ddfw-license', 'class-ddfw-plugin-updater', "'_' . str_replace(", '<script type="speculationrules">' ] as $needle ) {
	if ( false !== strpos( $fw_code, $needle ) ) {
		$fails[] = "License or lock code in the shipped framework: $needle";
	}
}
foreach ( [ 'ddwcsub-tool-locked', 'ddwcsub-locked-row', 'ddfw-upgrade-to-pro-tag-wrapper' ] as $needle ) {
	if ( false !== strpos( $plan_code, $needle ) ) {
		$fails[] = "Pro teaser styled as a control: $needle";
	}
}

echo $fails ? "FAIL\n - " . implode( "\n - ", $fails ) . "\n" : "PASS: free boundary intact\n";
exit( $fails ? 1 : 0 );
