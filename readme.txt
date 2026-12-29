=== Assisthub Checkout Failure Monitor ===
Contributors: jahidcse
Tags: failed orders, checkout errors, payment gateway, order email, woocommerce monitor
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 8.0
WC tested up to: 10.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Track failed WooCommerce orders, payment gateway failures, checkout errors and failed order emails, and get an alert when problems spike.

== Description ==

A broken checkout rarely announces itself. A plugin update can stop payments at 2 AM, and you may only find out when a customer complains or sales look low.

**AssistHub Checkout Failure Monitor** keeps a record of what goes wrong during checkout, so you can see the problem, how much payment value it touched, and what changed on your site just before it started.

= Features =

* **Failed order and payment tracking:** See each failed payment with its order, gateway, amount and reason.
* **Payment gateway health:** Compare success and failure rates for each gateway, such as Stripe or PayPal.
* **Checkout error log:** Record PHP fatal errors and JavaScript errors on the cart and checkout pages, plus order creation and payment errors. Works with the classic and block checkout.
* **Failed order email log:** See which WooCommerce emails your mail system rejected, and for which order.
* **Update timeline:** See plugin, theme and WordPress changes, with problem counts before and after each one.
* **Email alerts:** Get one email when problems reach your threshold in an hour, with at most one alert every 6 hours.
* **7-day history:** Older records are deleted automatically to keep your database small.

= Good to know =

* **Failed payment value is not lost revenue.** Some customers try again and succeed, so the number shows the value of failed attempts.
* **An increase after an update is a clue, not proof.** The timeline shows timing, and you still need to confirm the cause.
* **"Accepted" email is not "delivered" email.** The plugin knows when your mail system rejects an email. It cannot see whether the email reached the customer's inbox.
* **Alerts depend on your site.** They use WP-Cron and your site's email setup. If your whole site is down, or it cannot send email, the alert cannot be sent. Use the **Send test alert** button to check your email setup.

= Privacy =

All data stays in your own WordPress database. The plugin sends nothing to any outside service, and it needs no account.

The plugin removes email addresses, long numbers such as card numbers, URL query strings and PHP stack traces before saving an error. It stores order IDs, but no customer names, addresses or IP addresses. To limit abuse, the error reporter keeps a salted hash of the visitor's IP address for one minute.

Gateway failure reasons can still contain text that the plugin cannot recognize as personal data. Include the plugin in your own privacy review if you need to.

== Installation ==

1. Install and activate WooCommerce.
2. Go to **Plugins > Add New**, search for "AssistHub Checkout Failure Monitor", then install and activate it.
3. Go to **WooCommerce > Checkout Monitor**.
4. Open the **Settings** tab, check your alert email, and click **Send test alert**.

Monitoring starts on activation. Problems from before that time are not shown.

== Frequently Asked Questions ==

= Why are my WooCommerce orders failing? =

Open the **Failed Payments** tab to see the reason your gateway gave for each order. Then use **Gateway health** to see if one gateway is affected, and the **Update Timeline** to see if the failures started after a change.

= How do I know if my WooCommerce checkout is broken? =

The plugin records failed payments and checkout errors, and emails you when they reach your threshold. It only sees problems from real customer visits, so it does not test your checkout on its own.

= Does it slow down my checkout? =

The plugin adds one small script to the cart and checkout pages. It sends data only when an error happens. You can turn it off in **Settings**. Server-side tracking runs only when an order or email changes status.

= Does it work with my payment gateway? =

It reads WooCommerce order statuses, so it works with gateways that mark unsuccessful orders as "Failed". A gateway that leaves such orders as "Pending" will not appear as a failed payment.

= Does it work with the block checkout and HPOS? =

Yes. It supports the classic checkout, the block checkout and High-Performance Order Storage.

= Why don't I see manual order changes? =

Status changes made by hand in the order screen are ignored, because they are not payment attempts.

= What happens to my data if I delete the plugin? =

Deactivating keeps your data. Deleting the plugin removes its database table, settings and scheduled tasks.

== Screenshots ==

1. Overview with failed payments, failure rate, checkout errors and gateway health.
2. Failed payments with order, gateway, amount and reason.
3. Checkout error log with PHP and JavaScript errors.
4. Update timeline with problem counts before and after each change.
5. Alert settings.

== Changelog ==

= 1.0.1 =
* Added: WordPress 7.2 Compatibility Check

= 1.0.0 =
* First release.

== Upgrade Notice ==

= 1.0.0 =
First release.
