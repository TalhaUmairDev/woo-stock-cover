<?php
/**
 * Plugin Name: Stock Cover for WooCommerce
 * Description: Estimate replenishment needs from 30 days of order activity.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */
namespace TalhaUmairDev\StockCover;

defined( 'ABSPATH' ) || exit;

function estimate( float $stock, float $sold, int $target ): array {
    if ( $sold <= 0 || $target < 1 ) {
        throw new \InvalidArgumentException( 'Positive demand and target required.' );
    }
    return [
        'days'  => round( 30 * max( 0, $stock ) / $sold, 1 ),
        'order' => max( 0, (int) ceil( $sold * $target / 30 - $stock ) ),
    ];
}

function net_units( float $quantity, float $refund ): float {
    return max( 0, $quantity - abs( $refund ) );
}

function report( int $target ): array {
    $sold = [];
    $since = time() - 30 * DAY_IN_SECONDS;
    $page = 1;
    do {
        $result = wc_get_orders( [
            'date_created' => '>=' . $since,
            'status'       => [ 'wc-processing', 'wc-completed' ],
            'limit'        => 50,
            'page'         => $page,
            'paginate'     => true,
            'orderby'      => 'ID',
            'order'        => 'ASC',
        ] );
        if ( $result->total > 500 ) {
            throw new \RuntimeException( 'More than 500 eligible orders. This dashboard is intended for smaller stores.' );
        }
        foreach ( $result->orders as $order ) {
            foreach ( $order->get_items() as $key => $item ) {
                $product = $item->get_product();
                if ( ! $product || ! $product->managing_stock() ) {
                    continue;
                }
                // Variations can draw from a shared parent stock pool.
                $id = $product->get_stock_managed_by_id();
                $units = net_units( $item->get_quantity(), $order->get_qty_refunded_for_item( $key ) );
                $sold[ $id ] = ( $sold[ $id ] ?? 0 ) + $units;
            }
        }
        ++$page;
    } while ( $page <= $result->max_num_pages );

    $rows = [];
    foreach ( $sold as $id => $units ) {
        $product = wc_get_product( $id );
        if ( ! $product || $units <= 0 || null === $product->get_stock_quantity() ) {
            continue;
        }
        $stock = $product->get_stock_quantity();
        $plan = estimate( $stock, $units, $target );
        if ( $plan['order'] > 0 ) {
            $rows[] = [ $id, $product->get_sku(), $product->get_name(), $stock, $units, $plan['days'], $plan['order'] ];
        }
    }
    usort( $rows, static function ( $a, $b ) {
        return [ $a[5], $a[0] ] <=> [ $b[5], $b[0] ];
    } );
    return $rows;
}

function csv_cell( $value ) {
    if ( is_string( $value ) && preg_match( '/^[\s\p{Z}]*[=+@-]/u', $value ) ) {
        return "'" . $value;
    }
    return $value;
}

function screen(): void {
    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( 'Access denied.' );
    }
    $target = 14;
    $rows = null;
    if ( isset( $_POST['tud_days'] ) ) {
        check_admin_referer( 'tud_cover' );
        $target = filter_var( $_POST['tud_days'], FILTER_VALIDATE_INT );
        if ( $target < 1 || $target > 90 ) {
            wp_die( 'Choose a target between 1 and 90 days.' );
        }
        try {
            $rows = report( $target );
        } catch ( \RuntimeException $error ) {
            wp_die( esc_html( $error->getMessage() ) );
        }
    }
    ?>
    <div class="wrap">
        <h1>Stock cover</h1>
        <p>Reorder suggestions based on net units in processing and completed orders created over the last 30 days.</p>
        <form method="post">
            <?php wp_nonce_field( 'tud_cover' ); ?>
            <label>Target days <input type="number" name="tud_days" min="1" max="90" required value="<?php echo esc_attr( $target ); ?>"></label>
            <button class="button button-primary">Run report</button>
        </form>
    <?php
    if ( null === $rows ) {
        echo '</div>';
        return;
    }
    if ( ! $rows ) {
        echo '<p>No qualifying stock items below target.</p></div>';
        return;
    }
    $headers = [ 'ID', 'SKU', 'Product', 'Stock', 'Net units', 'Days left', 'Reorder units' ];
    $stream = fopen( 'php://temp', 'w+' );
    fputcsv( $stream, $headers, ',', '"', '' );
    echo '<table class="widefat striped"><thead><tr>';
    foreach ( $headers as $label ) {
        echo '<th scope="col">' . esc_html( $label ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ( $rows as $row ) {
        fputcsv( $stream, array_map( __NAMESPACE__ . '\\csv_cell', $row ), ',', '"', '' );
        echo '<tr>';
        foreach ( $row as $value ) {
            echo '<td>' . esc_html( $value ) . '</td>';
        }
        echo '</tr>';
    }
    rewind( $stream );
    $csv = base64_encode( stream_get_contents( $stream ) );
    fclose( $stream );
    echo '</tbody></table><p><a class="button" download="reorder.csv" href="data:text/csv;base64,' . esc_attr( $csv ) . '">Download CSV</a></p></div>';
}

add_action( 'admin_menu', static function (): void {
    if ( function_exists( 'wc_get_orders' ) ) {
        add_submenu_page( 'woocommerce', 'Stock cover', 'Stock cover', 'manage_woocommerce', 'tud-cover', __NAMESPACE__ . '\\screen' );
    }
}, 99 );
