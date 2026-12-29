=== Assisthub Checkout Failure Monitor - Failed Order Alert for WooCommerce ===
Contributors: jahidcse
Tags: checkout failure, failed orders, checkout errors, payment gateway, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Checkout failure monitor for WooCommerce. Log failed orders, payment failures and checkout errors, and get an email alert when they spike.

== Description ==

A broken checkout rarely announces itself. A plugin update can stop payments at 2 AM, and you may only find out when a customer complains or sales look low.

Assisthub Checkout Failure Monitor keeps a record of what goes wrong during checkout. You can see the problem, how much payment value it touched, and what changed on your site just before it started. When problems reach the threshold you set, you get a failed order alert by email.

It needs no account and no outside service. Everything runs inside your own WordPress site.

= What this checkout monitor tracks =

* **Failed orders and payments:** each WooCommerce failed order with its gateway, amount and reason.
* **Payment gateway failures:** success and failure rates for each gateway, such as Stripe or PayPal.
* **Checkout errors:** PHP fatal errors and JavaScript errors on the cart and checkout pages, plus order creation and payment errors.
* **Failed order emails:** WooCommerce emails that your mail system rejected, and the order each one belongs to.
* **Site updates:** plugin, theme and WordPress changes, with problem counts before and after each one.

It works with the classic checkout, the block checkout and High-Performance Order Storage (HPOS).

= Failed order alert by email =

Set a threshold in Settings. When the number of problems in an hour reaches it, you get one email. You get at most one alert every 6 hours, so a bad night does not fill your inbox. Use the Send test alert button to check that your site can send the email.

= When it helps =

* **After an update:** see if checkout failures went up after a plugin, theme or WordPress change.
* **When one gateway has trouble:** compare gateways to see if failed payments come from only one of them.
* **When a customer says "I could not pay":** look up the failed order and the reason the gateway gave.
* **When order emails go missing:** check if your mail system rejected the email.
* **When you look after client stores:** find out about checkout errors before the client calls.

= Good to know =

* **Failed payment value is not lost revenue.** Some customers try again and succeed, so the number shows the value of failed attempts.
* **An increase after an update is a clue, not proof.** The timeline shows timing, and you still need to confirm the cause.
* **"Accepted" email is not "delivered" email.** The plugin knows when your mail system rejects an email. It cannot see whether the email reached the customer's inbox.
* **Alerts depend on your site.** They use WP-Cron and your site's email setup. If your whole site is down, or it cannot send email, the alert cannot be sent.
* **History is kept for 7 days.** Older records are deleted automatically to keep your database small.

= Privacy =

All data stays in your own WordPress database. The plugin sends nothing to any outside service.

The plugin removes email addresses, long numbers such as card numbers, URL query strings and PHP stack traces before saving an error. It stores order IDs, but no customer names, addresses or IP addresses. To limit abuse, the error reporter keeps a salted hash of the visitor's IP address for one minute.

Gateway failure reasons can still contain text that the plugin cannot recognize as personal data. Include the plugin in your own privacy review if you need to.

== Installation ==

1. Install and activate WooCommerce.
2. Go to Plugins > Add New, search for "Assisthub Checkout Failure Monitor", then install and activate it.
3. Open WooCommerce > Checkout Monitor.
4. In Settings, check the alert email address and click Send test alert.

Monitoring starts when you activate the plugin, so earlier problems are not shown.

== Frequently Asked Questions ==

= Why are my WooCommerce orders failing? =

Open the Failed Payments tab to see the reason your gateway gave for each order. Then use Gateway health to see if one gateway is affected, and the Update Timeline to see if the failures started after a change.

= How do I get an alert for failed orders in WooCommerce? =

Open WooCommerce > Checkout Monitor, go to Settings, then check the alert email address and set your threshold. You get an email when problems in an hour reach that threshold.

= Will I get an email for every failed order? =

No. You get one email when your threshold is reached, and at most one every 6 hours. Every recorded failure is still listed in the plugin.

= How do I know if my WooCommerce checkout is broken? =

The plugin records failed payments and checkout errors, and emails you when they reach your threshold. It only sees problems from real customer visits, so it does not test your checkout on its own.

= Where can I see WooCommerce checkout errors? =

Open the checkout error log under WooCommerce > Checkout Monitor. It lists PHP and JavaScript errors from the cart and checkout pages, plus order creation and payment errors.

= Can it show which update broke my checkout? =

It can point you in the right direction. The Update Timeline shows problem counts before and after each plugin, theme and WordPress change. Treat an increase as a clue and confirm the cause yourself.

= Does it slow down my checkout? =

The plugin adds one small script to the cart and checkout pages. It sends data only when an error happens. You can turn it off in Settings. Server-side tracking runs only when an order or email changes status.

= Does it work with my payment gateway? =

It reads WooCommerce order statuses, so it works with gateways that mark unsuccessful orders as "Failed". A gateway that leaves such orders as "Pending" will not appear as a failed payment.

= Does it work with the block checkout and HPOS? =

Yes. It supports the classic checkout, the block checkout and High-Performance Order Storage.

= Do I need an account or a paid service? =

No. The plugin works inside your own site and sends nothing to any outside service.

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

= 1.0.2 =
* Updated the plugin name, description and FAQ.

= 1.0.1 =
* Added: WordPress 7.2 Compatibility Check

= 1.0.0 =
* First release.