=== Davipay plugin for WooCommerce ===
Contributors: Davipay Team
Donate link: https://davipay.com/
Tags: payments, checkout, woocommerce, davipay, gateway
Requires at least: 5.5
Tested up to: 7.1
Stable tag: 9.0.2
Requires PHP: 7.4
License: GNU General Public License v3.0
License URI: http://www.gnu.org/licenses/gpl-3.0.html

**The official Davipay plugin for WooCommerce allows seamless payment processing for your online store.**

== Description ==

The official Davipay plugin enables seamless payment processing for your online store, allowing customers to complete their purchases using their preferred payment methods.

Installation is **straightforward and requires no technical expertise**, so you can start selling immediately.

== Method Payments ==

Davipay accepts Visa, MasterCard, American Express, Diners Club, SEPA, PSE (Bank Transfer), Cash (Efecty, Gana, Punto Red, Red Servi, Su Red, Paga todo, Acertemos, Gana Gana, Su Chance, Jer, La Perla), Daviplata, PayPal, SafetyPay, Davipuntos, Puntos Colombia (Coming soon) and more directly on your store with the Davipay plugin for WooCommerce, allowing payments for mobile and desktop. Also, Davipay supports 3D-Secure v 2.2.

== Why Choose Davipay? ==

* Davipay has no setup fees, no hidden costs: you only get charged when you earn money! Earnings are transferred to you quickly.
* Easily convert your product prices between Colombian pesos and U.S. dollars.
* Offer installment payments and highlight current promotions.
* Test your store in our Sandbox environment before going live.
* Receive your sales revenue on the same day.
* **Davipay customers can use their stored cards** for quick and easy checkout without re-entering card details.
* Focus on selling while **we handle security with our advanced fraud prevention and analysis tools.**

== Sell more with the paid market ==

**[Leave your details](https://davipay.com/contacto/)** to talk to our team of experts (currently available only for Colombia).

== Screenshots ==


== Frequently Asked Questions ==

= I had a question during setup, where can I check the documentation? =
In our developer website you will find the step by step guide on [how to integrate the Davipay Plugin](https://github.com/davipay/Plugin_Davipay_WooCommerce?tab=readme-ov-file#requisitos) in your online store.

= I reviewed the documentation and these FAQs but still have problems in my store, what can I do? =
If you have already reviewed the documentation and have not found a solution, you can contact our support team through their [contact form](https://davipay.com/contacto/). Please note that we guarantee a response as soon as possible.

= Are you required to use an SSL certificate? =
Yes. It is advisable to use an SSL certificate as it is crucial for browser security.


== Installation ==

= Automatic Installation =

Automatic installation is super easy because WordPress takes care of the file transfers for you, so you don't even need to leave your web browser. To automatically install the Davipay plugin for WooCommerce, just log in to your WordPress dashboard, go to the Plugins menu, and click Add New.

In the search field, type "Davipay plugin for Woocommerce" and hit Search Plugins. Once you find our plugin, you can check out details like the version, rating, and description. The best part? You can install it with a simple click on "Install Now" and then "Activate".

= Manual Installation =

1. Download the [zip](https://github.com/epayco/Plugin_ePayco_WooCommerce?tab=readme-ov-file#requisitos) or from the [WordPress Module Directory](https://wordpress.org/plugins/davipay-gateway/).
2. Go to the "Plugins" module and click on "Upload Plugin".
3. Upload the file, install, and activate the plugin.

Done!

= Installing this plugin won't slow down your store at all! =

If everything went smoothly, you'll find it in your list of "Installed Plugins" in the WordPress dashboard. Just enable it and then move on to integrating and setting up your Davipay account.

= Davipay Integration =

Log in to the Davipay dashboard with your credentials.

Next, go to the settings module, click on configuration-customizations, and finally, select the "Secret Keys" category.

Approve your account to go to production and receive real payments.

= Configuration =

1. Log in to the Davipay dashboard with your credentials.
2. Go to **Settings > Customizations > Secret Keys**.
3. Enter the **P_CUST_ID_CLIENTE, P_KEY, PUBLIC_KEY, PRIVATE_KEY**.
4. Test the store with sandbox credentials.
5. Approve your account to receive real payments.

== Changelog ==
= 9.0.3 =
* New verification of keys utilizing the services of apify. 
= 9.0.2 =
* Compatibility verified with WordPress 7.1 and WooCommerce 11.3.
* SDK-1430: a payment retry that becomes Accepted after previous declines now reduces stock only once (using WooCommerce's native, idempotent stock reduction).
* A subsequent decline restores stock only if it had been reduced; subsequent declines do not change inventory.
* A delayed decline webhook no longer cancels an order that has already been paid.
* Pending order synchronization reuses the apify token (10-minute cache) and no longer logs in for every order.
* Hotfix (SDK-1435, SDK-1434): production transactions are no longer marked as tests ("Processing Test"); test mode is interpreted using Davipay's encoding (testMode 1 = test, 2 = production); the synchronization cron and the admin order lookup query apiflow first and then apify, and use each transaction's mode rather than the mode from the latest confirmation received.
* SDK-1434: test and production orders always appear in the order list and search, regardless of the mode of the latest confirmation.
* SDK-1434: an approved payment reaches its final status with the first confirmation, even if the buyer does not return to the store (it previously remained "On hold").
* SDK-1434: a payment approved after "Davipay Payment Cancelled" or "Davipay Payment Failed" is recorded as paid (payment date and note).
* SDK-1434: simultaneous confirmations and returns for the same order are processed one at a time: the payment is recorded once and stock is reduced once.
* SDK-1434: if the Davipay lookup fails when the buyer returns to the store, an already-paid order is sent to the order-received page instead of the payment page.

= 9.0.1 =
* Hotfix: payment confirmation verified against Davipay (apiflow) with a Bearer token; order linked to the Davipay invoice; single-use ref_payco.
* Cron order synchronization: one login per run with a reused token and batches of 20 pending orders.

= 8.4.7 =
* Security hardening for the public callback: strict validation of required parameters, signature verification before processing, and safe prepared queries for the plugin table.

= 8.4.6 =
* upload release

= 8.4.5 =
* upload release

= 8.4.4 =
* upload release

= 8.4.3 =
* upload release

= 8.4.2 =
* upload release

= 8.4.1 =
* upload release

= 8.4.0 =
* upload release

= 8.2.3 =
* upload release

= 8.2.2 =
* upload release

= 8.2.1 =
* upload release

= 8.1.1 =
* upload release

= 8.1.0 =
* upload release

== Additional Info ==
Contribute to the repository on GitHub: [Visit the GitHub repository](https://github.com/epayco/Plugin_ePayco_WooCommerce)
