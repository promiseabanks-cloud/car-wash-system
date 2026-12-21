# Chowdeck at the Café Counter

Chowdeck order events reach `/wp-json/c1904/v1/chowdeck`. WordPress checks the signature and saves the order reference before acknowledging the event. The worker then fetches the latest order from the Merchant API. The two-minute Café reconciliation catches missed events and status changes made in Chowdeck.

## Counter and prep

- **Café → Chowdeck** shows incoming orders. The Counter banner and the Chowdeck navigation badge show orders that need attention.
- For a manual lookup, tap **Chowdeck** under **Paid by** on the Counter, or **Find Chowdeck order** on the Chowdeck tab. Enter the full Chowdeck order number or reference. Review the original items and total, choose the prep time, and accept it from the queue. This needs an internet connection. The lookup uses the same order reference as automatic sync, so it does not add another sale.
- Select a preparation time and choose **Accept and send to prep**. If someone confirms the order directly in Chowdeck, 1904 picks up the confirmation automatically. A confirmed order gets its own Café order with payment source **Chowdeck**.
- Existing kitchen and barista rules split the order by menu item. An order already waiting for a rider or in delivery does not create a new prep ticket. Provider rejections close the local order and remove it from active prep.
- If the queue shows a menu match error, check that the product reference or the exact product name matches the Café menu. The sync retries in the background. Resolve payment corrections and cancellations on Chowdeck.

## Finance

**Finance → Revenue** has a Chowdeck breakdown. The Café total counts each synced order once at its Merchant API item subtotal. The subtotal excludes customer delivery charges and is separate from the money Chowdeck settles. **Recorded payouts** are actual values reconciled in the Chowdeck sales report. **Estimated payouts** use the configured commission once when an actual payout has not been entered.

## Release checks

- Verify the staff site's database version upgrade and the `c1904_cdo_reconcile` cron event. The site runs WordPress cron externally. A signed order event also requests an immediate cron run.
- Review **Café → Chowdeck**, **Finance → Revenue**, and the kitchen and barista queues on the next real order. Compare its reference and item subtotal with the Chowdeck merchant dashboard.
- Use the existing Chowdeck report for historical rows. The release cutoff keeps orders dating from before the new integration out of the prep queue.

[Chowdeck webhook documentation](https://chowdeck-api.readme.io/docs/overview) · [Merchant order lifecycle](https://chowdeck-api.readme.io/docs/receiving-managing-orders)
