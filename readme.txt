=== Routable ===
Tags: woocommerce, payments, credit card, checkout, payment gateway
Requires at least: 6.5
Tested up to: 6.8
Requires PHP: 8.2
Stable tag: 0.1.8
WC requires at least: 8.5
WC tested up to: 10.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take card payments in WooCommerce with Routable: a hosted payment page, or inline right on your checkout.

== Description ==

Routable connects your WooCommerce store to your Routable account. Payments follow the routing you set up in Routable.

= Two ways to take payments =

* **Redirect**: the customer places the order and pays on a Routable payment page, then comes back to your store.
* **Inline** (Pro accounts): the customer enters the card on your checkout page. The fields are served by Routable in a secure frame, so card numbers never reach your server.

= Features =

* Works with the Checkout block and the classic `[woocommerce_checkout]` shortcode, and on the order-pay page.
* Setup wizard: enter your API endpoint and keys, pick a routing profile and a checkout brand, and the webhook is set up for you.
* Your own checkout label, with the payment logos you choose before or after it.
* Payment methods at checkout: shoppers choose on the payment page, or from a list on your checkout (Card, PayPal, Klarna, Afterpay / Clearpay, Affirm, Amazon Pay, Cash App Pay, Kakao Pay, iDEAL | Wero, Bancontact, P24, Trustly, Multibanco, Crypto) in your order, each with your own label and icon. A method the shopper picks goes straight to its page. Kakao Pay shows only in Korean won and Multibanco only in euros.
* Multibanco orders wait On hold while the customer pays their reference, with the details on the order: no email is sent for it.
* The billing address the shop collects goes with each payment, so Klarna and Trustly don't ask for the country again, and Afterpay and Affirm get the whole address.
* Inline appearance: automatic, light or dark theme, with your own colours for each.
* Checkout language: English, Spanish, Simplified Chinese, Portuguese, French or Hebrew, fixed or following your site's language.
* 3-D Secure: customers who need to confirm their card are sent to their bank, then back to a confirming page.
* Each order is charged once, even if the customer clicks Place order twice or the connection drops.
* Order items, shipping, fees, tax and discounts are sent with the payment when they add up to the order total (you can turn this off).
* Refunds from the WooCommerce order screen, full or partial.
* Refunds made in your Routable dashboard update the order's refunded amount and status.
* Setting an order to Refunded by hand returns no money; the order gets a note saying so.
* Order statuses stay up to date through webhooks.
* Compatible with High-Performance Order Storage (HPOS).

= Requirements =

* A Routable account, with a secret key (`sk_`) and, for Inline, a public key (`pk_`).
* WooCommerce 8.5 or later, PHP 8.2 or later.
* Your store served over HTTPS.

== Installation ==

1. Upload the plugin and activate it. WooCommerce must be active.
2. The setup wizard opens. Enter your API endpoint (for example `api.example.com`) and your secret key. On a Pro account, you can then enter your public key for Inline.
3. Choose a routing profile and a checkout brand, or keep your account's defaults.
4. Choose Redirect or Inline. Inline is available on Pro accounts.
5. Finish the wizard. The webhook endpoint is created for you.

You can change everything later in WooCommerce > Settings > Payments > Routable.

== Frequently Asked Questions ==

= Where do I find my API endpoint and keys? =

In your Routable dashboard, under Developers > Keys.

= Why can't I choose Inline? =

Inline is available on Pro accounts. On other accounts customers pay on the payment page.

= Does the plugin store card details? =

No. Card details are entered on the Routable payment page or in Routable's inline fields. Your store only receives the payment result.

= Can I capture payments later? =

No. Payments are captured when they are approved.

= Can customers save their cards? =

Not yet.

= Can I test without real money? =

Yes. Use your test keys (`sk_test_` and `pk_test_`) with your sandbox API endpoint.

= What happens if the customer closes the browser after paying? =

The order is updated by the webhook, so it is marked paid even if the customer never comes back to your store.

= What if the connection drops while a card is being charged? =

The plugin saves the payment request on the order before sending it. The next try for that order sends the same request again, so the card is charged once. If a second payment for an order still succeeds, the order gets a note saying which payment to refund in your Routable dashboard.

= What if the order total changes after a payment was started? =

An order is only marked paid by a payment for its current total and currency. A payment that succeeded for an earlier total leaves the order unpaid and adds a note saying which payment to refund in your Routable dashboard; the customer can then pay the new total. While a payment for an earlier total is still being processed, the customer is asked to wait a moment and try again, so the card is never charged twice.

= How do I see what happened to a payment? =

Each paid order shows the Routable payment ID as its transaction ID. Every failed call to Routable is logged in WooCommerce > Status > Logs, with its request ID for your dashboard's Request logs. The Advanced tab can add each payment step, all requests, all responses (background payment checks included) and webhook activity. Lines from one checkout or webhook share a `trace` ID.

Card data, tokens, keys, payment page and 3-D Secure links, and customer names, emails, phone numbers, addresses and IP addresses are never logged, and webhooks are logged as a summary, never their raw body. WooCommerce deletes old logs by its own retention setting.

== External services ==

This plugin connects to Routable to take payments. Nothing is sent until you enter your API endpoint and keys.

* **Routable API** (the endpoint you enter, for example `https://api.example.com`): your keys are checked during setup, and payments, refunds and the webhook endpoint are created there. The order amount, currency, order number, order items when sent, and the return address of your store are sent with each payment.
* **Routable inline fields and payment page** (`https://pay.` followed by your endpoint's domain): with Inline, the customer's browser loads the fields' script from there and sends the card details straight to Routable. With Redirect, the customer is sent there to pay.
* **Webhooks**: Routable sends payment and refund updates to `/wp-json/routable/v1/webhook` on your store. Each update is signed and checked.

== Changelog ==

= 0.1.8 =
* A customer who left PayPal, Klarna, their bank's check or another method's page, came back to the shop and picked a different way to pay now gets a new payment for it. Before, they were sent back to the first one. The first payment is cancelled where it still can be, and a note on the order says which. If the customer still pays both, the order stays paid by one and a note names the other for you to refund in your Routable dashboard: nothing is refunded by itself.
* Picking the same way to pay again still goes back to the open payment. A payment already being decided, approved or part paid in crypto is still never paid next to.
* The "Confirming your order" page has a heading, and asks the customer to keep the page open while it checks.
* While the card is checked on the checkout and the order's pay page, the form shows WooCommerce's own loading overlay, so Place order can't be pressed twice.

= 0.1.7 =
* Hebrew is a checkout language: the payment page and card fields, right to left.

= 0.1.6 =
* A customer who goes back to the shop from PayPal, Klarna or their bank's check and pays again is taken back to that payment, where they can finish it or choose another way to pay. Before, they saw "A payment for this order is still in progress" and couldn't pay.

= 0.1.5 =
* One Routable entry in WooCommerce's payments list: PayPal, Klarna and the rest no longer have entries of their own. Orders already paid with one keep their refunds and updates.
* "Show methods at checkout" lists the methods you pick inside the Routable option, card last, in the Checkout block and the shortcode checkout. With Inline, card's form is right there. The order says which one was picked.
* Pick methods from a searchable list with logos, drag them into order, and give each your own label and icon.
* The "Payment methods" and "Checkout language" settings are saved. Before, choices in them were lost.

= 0.1.4 =
* Crypto under "Choose methods", with its logo, and in the payment logos you can pick. WooCommerce no longer cancels an unpaid crypto order after its "Hold stock" minutes: it's kept for a day, so coins have time to confirm.
* An order whose crypto payment came short waits On hold, with a private note of how much arrived and how much is left, and another when more arrives. The customer can pay the rest on the payment page for 3 days from the first coins, and the order is paid once it arrives. No new payment can be started on it meanwhile.
* Money that reaches a payment after it was closed is noted on the order, so you can ship it or refund the money.
* Your webhook is updated by itself, within a day, to hear about both.
* Needs Routable PHP SDK 0.3.0, included in the plugin.

= 0.1.3 =
* Afterpay / Clearpay, Affirm, Amazon Pay, Cash App Pay, Kakao Pay and Multibanco under "Choose methods", each with its logo, and in the payment logos you can pick.
* Kakao Pay shows at checkout only in Korean won, and Multibanco only in euros, the only currencies they're paid in. On an order's pay page, the order's currency decides.
* Multibanco: the customer gets a reference to pay later, at a cash machine or in their bank's app. The order waits On hold, with a private note of the entity, reference, amount and pay-by date, and the details show on the customer's order page and on the order's admin page. No email is sent for it: WooCommerce's On hold email is off for these orders. The order is paid when the customer pays, or fails when the time to pay runs out, with its stock put back.
* WooCommerce no longer cancels an unpaid Multibanco order after its "Hold stock" minutes: it's kept for the 11 days the customer has to pay.
* The iDEAL | Wero logo is the payment page's own.
* Needs Routable PHP SDK 0.2.2, included in the plugin.

= 0.1.2 =
* Guests' email, name and phone go with their payment, only those the order has, with no customer kept, so the payment page fills them in for the shopper to check.
* Signed-in shoppers always become customers: the "Save customers" setting is removed. A shopper already saved sends their customer ID alone.
* Needs Routable PHP SDK 0.1.5, included in the plugin.

= 0.1.1 =
* Payment methods at checkout: "Choose methods" shows each ticked method as its own option, with its logo, in the Checkout block and the shortcode checkout. Card keeps the inline fields (Pro), or goes to a payment page with the card form only; every other method goes to the payment page, which starts it at once. "One option" stays the default.
* The order's billing address is sent with every payment: only the fields the shop collects and the shopper filled in, none without a country.
* An order whose method isn't set up in Routable says so, and asks the shopper to choose another.

= 0.1.0 =
* First release: Redirect and Inline, Checkout block and shortcode checkout, setup wizard, webhooks, refunds, HPOS.
* Logging: every API error, optional logs of all requests, all responses and webhook activity, and a trace ID on every line.
* Checkout label defaults to "Online Card Payment", and payment logos can show beside it.
* Signed-in shoppers are saved as customers, unless turned off on the Checkout tab.
* A refund over what's left on the Routable payment says how much can still be refunded.
* Deleting the plugin removes its webhook from Routable and deletes its settings, secret keys and saved customer IDs. Choose to keep that data when deactivating, or on the Advanced tab.

== Upgrade Notice ==

= 0.1.0 =
First release.
