<?php
namespace TalhaUmairDev\StockCover;
if ( PHP_SAPI !== 'cli' ) {
    exit;
}
define( 'ABSPATH', __DIR__ );
define( 'DAY_IN_SECONDS', 86400 );
function add_action() {}
require dirname( __DIR__ ) . '/woo-stock-cover.php';

function check( $condition, $label ) {
    if ( ! $condition ) {
        throw new \RuntimeException( $label );
    }
    echo "PASS $label\n";
}
check( estimate( 8, 60, 14 ) === [ 'days' => 4.0, 'order' => 20 ], 'Two sales per day' );
check( estimate( 0, 1, 14 )['order'] === 1, 'Round up slow demand' );
check( estimate( 14, 30, 14 )['order'] === 0, 'Exactly on target' );
check( estimate( -2, 30, 7 )['order'] === 9, 'Include backorders' );
check( net_units( 3, -1 ) === 2.0, 'Partial refund' );
check( net_units( 1, -2 ) === 0.0, 'Clamp excess refunds' );
check( csv_cell( ' =1' ) === "' =1", 'Escape formula titles' );
check( csv_cell( -2 ) === -2, 'Preserve numeric stock' );

// Two variations on separate order pages share one parent stock pool.
class Fixture {
    public function get_items() { return [ 1 => $this ]; }
    public function get_product() { return $this; }
    public function managing_stock() { return true; }
    public function get_stock_managed_by_id() { return 42; }
    public function get_quantity() { return 16; }
    public function get_qty_refunded_for_item( $id ) { return -1; }
    public function get_stock_quantity() { return 4; }
    public function get_name() { return 'Tote'; }
    public function get_sku() { return 'BAG'; }
}
function wc_get_product( $id ) { return new Fixture(); }
function wc_get_orders( $args ) {
    return (object) [
        'total' => 2, 'max_num_pages' => 2, 'orders' => [ new Fixture() ],
    ];
}
check( report( 14 ) === [ [ 42, 'BAG', 'Tote', 4, 30.0, 4.0, 10 ] ], 'Aggregate parent stock across pages' );
check( report( 3 ) === [], 'Filter well-stocked products' );
