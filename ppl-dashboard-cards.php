<?php
/**
 * Plugin Name:       PPL Dashboard Cards
 * Plugin URI:        https://ppl-ds.com/wordpress/plugins/ppl-insight-suite/
 * Description:       View 30-day revenue, top products by line revenue, stock counts, and order queues under WooCommerce > Store Snapshot.
 * Version:           1.1.1
 * Author:            Pawel Pliousnin Digital Solutions
 * Text Domain:       ppl-dashboard-cards
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * WC requires at least: 8.2
 * WC tested up to:   11.2.1
 * Requires Plugins:  woocommerce
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Ppl\InsightSuite\Directory
 */

defined( 'ABSPATH' ) || exit;

define( 'PPL_INSIGHT_DIRECTORY_VERSION', '1.1.1' );
define( 'PPL_INSIGHT_DIRECTORY_PAGE', 'ppl-dashboard-cards' );

add_action( 'admin_menu', 'ppl_insight_directory_admin_menu' );
add_action( 'admin_post_ppl_insight_directory_export', 'ppl_insight_directory_export' );
add_action( 'before_woocommerce_init', 'ppl_insight_directory_declare_compatibility' );

/** Declare compatibility with WooCommerce custom order tables. */
function ppl_insight_directory_declare_compatibility(): void {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}

/** Register the administrator-only snapshot page. */
function ppl_insight_directory_admin_menu(): void {
	add_submenu_page(
		'woocommerce',
		__( 'PPL Dashboard Cards', 'ppl-dashboard-cards' ),
		__( 'Store Snapshot', 'ppl-dashboard-cards' ),
		'manage_options',
		PPL_INSIGHT_DIRECTORY_PAGE,
		'ppl_insight_directory_render_page'
	);
}

/**
 * Current-period length. Copied from the existing created_30_days window.
 */
function ppl_insight_directory_period_days(): int {
	return 30;
}

/**
 * Order page size. Copied from wordpress-org Order Tools CSV export.
 */
function ppl_insight_directory_scan_page(): int {
	return 200;
}

/**
 * Paid-order scan cap. Copied from Order Tools bulk batch max.
 */
function ppl_insight_directory_scan_cap(): int {
	return 500;
}

/**
 * Top SKU rows shown. Copied from Action Widget evidence_limit default.
 */
function ppl_insight_directory_top_sku_limit(): int {
	return 5;
}

/**
 * Return the total from a paginated WooCommerce query result.
 *
 * @param mixed $result WooCommerce query result.
 */
function ppl_insight_directory_paginated_total( $result ): int {
	return is_object( $result ) && isset( $result->total ) ? max( 0, (int) $result->total ) : 0;
}

/**
 * Count products through the WooCommerce data-store API.
 *
 * @param array<string,mixed> $args Query arguments.
 */
function ppl_insight_directory_product_total( array $args ): int {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return 0;
	}

	$args['limit']    = 1;
	$args['paginate'] = true;
	$args['return']   = 'ids';

	return ppl_insight_directory_paginated_total( wc_get_products( $args ) );
}

/**
 * Count orders through the WooCommerce data-store API.
 *
 * @param array<string,mixed> $args Query arguments.
 */
function ppl_insight_directory_order_total( array $args ): int {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return 0;
	}

	$args['limit']    = 1;
	$args['paginate'] = true;
	$args['return']   = 'ids';

	return ppl_insight_directory_paginated_total( wc_get_orders( $args ) );
}

/**
 * Paid statuses. Copied from WooCommerce wc_get_is_paid_statuses().
 *
 * @return array<int,string>
 */
function ppl_insight_directory_paid_statuses(): array {
	if ( function_exists( 'wc_get_is_paid_statuses' ) ) {
		return wc_get_is_paid_statuses();
	}
	return array( 'processing', 'completed' );
}

/**
 * WooCommerce orders screen URL for one status.
 *
 * @param string $status Status slug with or without wc- prefix.
 */
function ppl_insight_directory_orders_url( string $status ): string {
	$util = '\\Automattic\\WooCommerce\\Utilities\\OrderUtil';
	if ( class_exists( $util ) && $util::custom_orders_table_usage_is_enabled() ) {
		return admin_url( 'admin.php?page=wc-orders&status=' . $status );
	}
	return admin_url( 'edit.php?post_type=shop_order&post_status=' . $status );
}

/**
 * Product list URL for one stock status.
 *
 * @param string $stock Stock status.
 */
function ppl_insight_directory_products_url( string $stock ): string {
	return admin_url( 'edit.php?post_type=product&stock_status=' . $stock );
}

/**
 * Scan the current period once: revenue total and top SKUs. Never hydrates the whole shop.
 *
 * @return array{revenue:array<string,mixed>,top_skus:array<int,array<string,mixed>>}
 */
function ppl_insight_directory_period_views(): array {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		return array(
			'revenue'  => array(
				'period_days' => ppl_insight_directory_period_days(),
				'currencies'  => (object) array(),
				'orders'      => 0,
				'truncated'   => false,
			),
			'top_skus' => array(),
		);
	}

	$revenue   = array();
	$order_n   = 0;
	$skus      = array();
	$truncated = false;
	$since     = gmdate( 'Y-m-d H:i:s', time() - ( ppl_insight_directory_period_days() * DAY_IN_SECONDS ) );
	$page      = 1;
	$cap       = ppl_insight_directory_scan_cap();
	$size      = ppl_insight_directory_scan_page();
	$max       = 1;
	do {
		$fetched = wc_get_orders(
			array(
				'status'       => ppl_insight_directory_paid_statuses(),
				'type'         => 'shop_order',
				'limit'        => $size,
				'page'         => $page,
				'paginate'     => true,
				'return'       => 'objects',
				'date_created' => '>=' . $since,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		$batch   = array();
		if ( is_object( $fetched ) && isset( $fetched->orders ) ) {
			$batch = (array) $fetched->orders;
			$max   = max( 1, (int) $fetched->max_num_pages );
			if ( (int) $fetched->total > $cap ) {
				$truncated = true;
			}
		} elseif ( is_array( $fetched ) ) {
			$batch = $fetched;
			$max   = $page;
		}
		foreach ( $batch as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			if ( $order_n >= $cap ) {
				$truncated = true;
				break 2;
			}
			$currency = (string) $order->get_currency();
			if ( ! isset( $revenue[ $currency ] ) ) {
				$revenue[ $currency ] = array( 'total' => 0.0, 'orders' => 0 );
			}
			$revenue[ $currency ]['total'] += (float) $order->get_total();
			++$revenue[ $currency ]['orders'];
			++$order_n;
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof WC_Order_Item_Product ) {
					continue;
				}
				$line_product = $item->get_product();
				$sku          = ( $line_product instanceof WC_Product ) ? (string) $line_product->get_sku() : '';
				if ( '' === $sku ) {
					$sku = '#' . (int) $item->get_product_id();
				}
				if ( ! isset( $skus[ $currency ][ $sku ] ) ) {
					$skus[ $currency ][ $sku ] = array(
						'currency' => $currency,
						'sku'      => $sku,
						'qty'      => 0.0,
						'revenue'  => 0.0,
					);
				}
				$skus[ $currency ][ $sku ]['qty']     += (float) $item->get_quantity();
				$skus[ $currency ][ $sku ]['revenue'] += (float) $item->get_total();
			}
		}
		++$page;
	} while ( $page <= $max && $order_n < $cap );

	ksort( $revenue, SORT_STRING );
	ksort( $skus, SORT_STRING );
	$top_skus = array();
	foreach ( $skus as $currency_skus ) {
		uasort(
			$currency_skus,
			static function ( array $left, array $right ): int {
				return $right['revenue'] <=> $left['revenue'];
			}
		);
		$top_skus = array_merge(
			$top_skus,
			array_slice( array_values( $currency_skus ), 0, ppl_insight_directory_top_sku_limit() )
		);
	}

	return array(
		'revenue'  => array(
			'period_days' => ppl_insight_directory_period_days(),
			'currencies'  => (object) $revenue,
			'orders'      => $order_n,
			'truncated'   => $truncated,
		),
		'top_skus' => $top_skus,
	);
}

/**
 * Action cards for the current queue and stock. No premium lock.
 *
 * @return array<int,array<string,mixed>>
 */
function ppl_insight_directory_actions(): array {
	$processing = ppl_insight_directory_order_total( array( 'status' => array( 'wc-processing' ) ) );
	$on_hold    = ppl_insight_directory_order_total( array( 'status' => array( 'wc-on-hold' ) ) );
	$pending    = ppl_insight_directory_order_total( array( 'status' => array( 'wc-pending' ) ) );
	$oos        = ppl_insight_directory_product_total(
		array(
			'status'       => 'publish',
			'stock_status' => 'outofstock',
		)
	);

	return array(
		array(
			'code'    => 'processing',
			'label'   => __( 'Orders waiting to be fulfilled', 'ppl-dashboard-cards' ),
			'count'   => $processing,
			'cta_url' => ppl_insight_directory_orders_url( 'wc-processing' ),
		),
		array(
			'code'    => 'on_hold',
			'label'   => __( 'Orders on hold', 'ppl-dashboard-cards' ),
			'count'   => $on_hold,
			'cta_url' => ppl_insight_directory_orders_url( 'wc-on-hold' ),
		),
		array(
			'code'    => 'pending_payment',
			'label'   => __( 'Orders pending payment', 'ppl-dashboard-cards' ),
			'count'   => $pending,
			'cta_url' => ppl_insight_directory_orders_url( 'wc-pending' ),
		),
		array(
			'code'    => 'out_of_stock',
			'label'   => __( 'Published products out of stock', 'ppl-dashboard-cards' ),
			'count'   => $oos,
			'cta_url' => ppl_insight_directory_products_url( 'outofstock' ),
		),
	);
}

/**
 * Build the aggregate, customer-data-free store snapshot.
 *
 * @return array<string,mixed>
 */
function ppl_insight_directory_report(): array {
	$since  = gmdate( 'Y-m-d H:i:s', time() - ( ppl_insight_directory_period_days() * DAY_IN_SECONDS ) );
	$period = ppl_insight_directory_period_views();

	return array(
		'generated_at' => gmdate( 'c' ),
		'environment'  => array(
			'wordpress'   => get_bloginfo( 'version' ),
			'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'php'         => PHP_VERSION,
			'multisite'   => is_multisite(),
		),
		'products'     => array(
			'published'    => ppl_insight_directory_product_total( array( 'status' => 'publish' ) ),
			'drafts'       => ppl_insight_directory_product_total( array( 'status' => 'draft' ) ),
			'out_of_stock' => ppl_insight_directory_product_total(
				array(
					'status'       => 'publish',
					'stock_status' => 'outofstock',
				)
			),
			'on_backorder' => ppl_insight_directory_product_total(
				array(
					'status'       => 'publish',
					'stock_status' => 'onbackorder',
				)
			),
		),
		'orders'       => array(
			'processing'      => ppl_insight_directory_order_total( array( 'status' => array( 'wc-processing' ) ) ),
			'on_hold'         => ppl_insight_directory_order_total( array( 'status' => array( 'wc-on-hold' ) ) ),
			'pending_payment' => ppl_insight_directory_order_total( array( 'status' => array( 'wc-pending' ) ) ),
			'created_30_days' => ppl_insight_directory_order_total( array( 'date_created' => '>=' . $since ) ),
		),
		'revenue'      => $period['revenue'],
		'top_skus'     => $period['top_skus'],
		'actions'      => ppl_insight_directory_actions(),
	);
}

/** Download the current aggregate snapshot as JSON. */
function ppl_insight_directory_export(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to export the store snapshot.', 'ppl-dashboard-cards' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'ppl_insight_directory_export' );

	nocache_headers();
	header( 'Content-Type: application/json; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="ppl-store-snapshot-' . gmdate( 'Ymd-His' ) . '.json"' );
	echo wp_json_encode( ppl_insight_directory_report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download response.
	exit;
}

/**
 * Render one metric table.
 *
 * @param string            $title  Section title.
 * @param array<string,int> $values Metric values.
 */
function ppl_insight_directory_render_metrics( string $title, array $values ): void {
	$labels = array(
		'published'       => __( 'Published products', 'ppl-dashboard-cards' ),
		'drafts'          => __( 'Draft products', 'ppl-dashboard-cards' ),
		'out_of_stock'    => __( 'Out-of-stock products', 'ppl-dashboard-cards' ),
		'on_backorder'    => __( 'Products on backorder', 'ppl-dashboard-cards' ),
		'processing'      => __( 'Processing orders', 'ppl-dashboard-cards' ),
		'on_hold'         => __( 'Orders on hold', 'ppl-dashboard-cards' ),
		'pending_payment' => __( 'Orders pending payment', 'ppl-dashboard-cards' ),
		'created_30_days' => __( 'Orders created in the last 30 days', 'ppl-dashboard-cards' ),
	);
	?>
	<h2><?php echo esc_html( $title ); ?></h2>
	<table class="widefat striped" style="max-width:760px">
		<tbody>
		<?php foreach ( $values as $key => $value ) : ?>
			<tr><th scope="row"><?php echo esc_html( $labels[ $key ] ?? $key ); ?></th><td><?php echo esc_html( number_format_i18n( $value ) ); ?></td></tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Format a monetary amount in its order currency.
 *
 * @param float  $amount Amount in the order currency.
 * @param string $currency WooCommerce order currency code.
 */
function ppl_insight_directory_format_amount( float $amount, string $currency ): string {
	if ( '' === $currency ) {
		return number_format_i18n( $amount, 2 );
	}

	return wp_strip_all_tags( wc_price( $amount, array( 'currency' => $currency ) ) );
}

/**
 * Render current-period revenue.
 *
 * @param array<string,mixed> $revenue Revenue view.
 */
function ppl_insight_directory_render_revenue( array $revenue ): void {
	$currencies = (array) $revenue['currencies'];
	?>
	<h2><?php esc_html_e( 'Current-period revenue', 'ppl-dashboard-cards' ); ?></h2>
	<table class="widefat striped" style="max-width:760px">
		<tbody>
			<tr><th scope="row"><?php esc_html_e( 'Period', 'ppl-dashboard-cards' ); ?></th><td><?php echo esc_html( sprintf( /* translators: %d: days. */ __( 'Last %d days', 'ppl-dashboard-cards' ), (int) ( $revenue['period_days'] ?? 30 ) ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Paid orders scanned', 'ppl-dashboard-cards' ); ?></th><td><?php echo esc_html( number_format_i18n( (int) ( $revenue['orders'] ?? 0 ) ) ); ?></td></tr>
			<?php foreach ( $currencies as $code => $group ) : ?>
				<?php $currency = (string) $code; ?>
				<tr>
					<th scope="row"><?php echo esc_html( '' !== $currency ? $currency : __( 'Unspecified currency', 'ppl-dashboard-cards' ) ); ?></th>
					<td><?php echo esc_html( ppl_insight_directory_format_amount( (float) $group['total'], $currency ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	if ( array() === $currencies ) {
		echo '<p class="description">' . esc_html__( 'No paid orders in the current period.', 'ppl-dashboard-cards' ) . '</p>';
	}
	if ( ! empty( $revenue['truncated'] ) ) {
		echo '<p class="description">' . esc_html__( 'These revenue totals are based on a capped scan of recent paid orders, not the entire history.', 'ppl-dashboard-cards' ) . '</p>';
	}
}

/**
 * Render top SKUs.
 *
 * @param array<int,array<string,mixed>> $rows SKU rows.
 */
function ppl_insight_directory_render_top_skus( array $rows ): void {
	?>
	<h2><?php esc_html_e( 'Top SKUs', 'ppl-dashboard-cards' ); ?></h2>
	<table class="widefat striped" style="max-width:760px">
		<thead><tr><th><?php esc_html_e( 'SKU', 'ppl-dashboard-cards' ); ?></th><th><?php esc_html_e( 'Currency', 'ppl-dashboard-cards' ); ?></th><th><?php esc_html_e( 'Quantity', 'ppl-dashboard-cards' ); ?></th><th><?php esc_html_e( 'Line revenue', 'ppl-dashboard-cards' ); ?></th></tr></thead>
		<tbody>
		<?php if ( array() === $rows ) : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No paid line items in the current period.', 'ppl-dashboard-cards' ); ?></td></tr>
		<?php else : ?>
			<?php foreach ( $rows as $row ) : ?>
				<?php $currency = (string) $row['currency']; ?>
				<tr>
					<td><?php echo esc_html( (string) $row['sku'] ); ?></td>
					<td><?php echo esc_html( '' !== $currency ? $currency : __( 'Unspecified currency', 'ppl-dashboard-cards' ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (float) ( $row['qty'] ?? 0 ), 2 ) ); ?></td>
					<td><?php echo esc_html( ppl_insight_directory_format_amount( (float) $row['revenue'], $currency ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>
	<?php
}

/**
 * Render action cards.
 *
 * @param array<int,array<string,mixed>> $actions Action rows.
 */
function ppl_insight_directory_render_actions( array $actions ): void {
	?>
	<h2><?php esc_html_e( 'Actions', 'ppl-dashboard-cards' ); ?></h2>
	<table class="widefat striped" style="max-width:760px">
		<thead><tr><th><?php esc_html_e( 'Action', 'ppl-dashboard-cards' ); ?></th><th><?php esc_html_e( 'Count', 'ppl-dashboard-cards' ); ?></th><th><?php esc_html_e( 'Open', 'ppl-dashboard-cards' ); ?></th></tr></thead>
		<tbody>
		<?php foreach ( $actions as $action ) : ?>
			<tr>
				<td><?php echo esc_html( (string) ( $action['label'] ?? '' ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (int) ( $action['count'] ?? 0 ) ) ); ?></td>
				<td><a href="<?php echo esc_url( (string) ( $action['cta_url'] ?? '' ) ); ?>"><?php esc_html_e( 'Open in WooCommerce', 'ppl-dashboard-cards' ); ?></a></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
}

/** Render the WooCommerce operations snapshot. */
function ppl_insight_directory_render_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'PPL Store Snapshot', 'ppl-dashboard-cards' ); ?></h1>
		<p><?php esc_html_e( 'View 30-day revenue, top products by line revenue, and current stock and order counts. Refresh the page to recalculate the snapshot.', 'ppl-dashboard-cards' ); ?></p>
		<?php
		if ( ! function_exists( 'wc_get_products' ) || ! function_exists( 'wc_get_orders' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'WooCommerce must be active to build the store snapshot.', 'ppl-dashboard-cards' ) . '</p></div></div>';
			return;
		}
		?>
		<?php $report = ppl_insight_directory_report(); ?>
		<?php ppl_insight_directory_render_revenue( (array) ( $report['revenue'] ?? array() ) ); ?>
		<?php ppl_insight_directory_render_top_skus( (array) ( $report['top_skus'] ?? array() ) ); ?>
		<?php ppl_insight_directory_render_actions( (array) ( $report['actions'] ?? array() ) ); ?>
		<?php ppl_insight_directory_render_metrics( __( 'Products', 'ppl-dashboard-cards' ), $report['products'] ); ?>
		<?php ppl_insight_directory_render_metrics( __( 'Orders', 'ppl-dashboard-cards' ), $report['orders'] ); ?>
		<p class="description"><?php echo esc_html( sprintf( /* translators: %s: UTC timestamp. */ __( 'Generated at %s UTC. The JSON includes the snapshot, SKU or product IDs, scan and environment details, and links to your WooCommerce admin screens.', 'ppl-dashboard-cards' ), $report['generated_at'] ) ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="ppl_insight_directory_export" />
			<?php wp_nonce_field( 'ppl_insight_directory_export' ); ?>
			<?php submit_button( __( 'Export snapshot as JSON', 'ppl-dashboard-cards' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}
