# Stock Cover for WooCommerce

A store manager can use **WooCommerce → Stock cover** to shortlist products for the next supplier order. The report estimates how long current stock might last at the last 30 days’ sales rate. It does not change stock or place orders.

## Example

With a 14-day target, a bag that sold 60 units in 30 days needs 28 units on hand. If eight remain, the report suggests ordering 20.

| SKU | Stock | Net units sold | Days left | Reorder units |
| --- | ---: | ---: | ---: | ---: |
| BAG | 8 | 60 | 4 | 20 |
| CAP | 9 | 30 | 9 | 5 |

## Quick start

1. Download the repository ZIP and install it via **Plugins → Add New → Upload Plugin** on a staging site with WooCommerce and PHP 7.4+.
2. Activate the plugin, open **WooCommerce → Stock cover**, choose a target from 1 to 90 days and run the report.
3. Review the shortest coverage first. **Download CSV** exports the displayed rows without a second database query.

## How the shortlist works

- The WooCommerce orders API reads processing and completed orders created in the last 30 days, in pages of 50. The report stops above 500 eligible orders to avoid returning incomplete estimates.
- Item quantity refunds reduce demand. Monetary adjustments without a refunded quantity have no effect. Variations sharing a parent stock pool are grouped under that parent.
- Suggested units equal the positive shortfall between target demand and available stock, rounded up. Negative inventory increases the shortfall. Unmanaged items and products without positive net sales are excluded.
- The report requires the `manage_woocommerce` capability and checks a WordPress nonce. CSV text cells starting with formula operators receive a leading apostrophe.

This is a simple trailing average. Stockouts, promotions, incoming deliveries and supplier lead times can distort the estimate. Check those before purchasing.

## Testing

Run `php tests/run.php` for arithmetic, refund handling, CSV handling and a simulated two-page order query. On staging, verify the example above, issue a quantity refund and compare the refreshed table with its downloaded CSV.
