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
= 9.0.2 =
* Compatibilidad verificada con WordPress 7.1 y WooCommerce 11.3.
* SDK-1430: un reintento de pago que pasa a Aceptado después de rechazos ahora descuenta el stock una sola vez (reducción nativa de WooCommerce, idempotente).
* Un rechazo posterior restaura el stock solo si estaba descontado; los rechazos sucesivos no alteran el inventario.
* Un webhook tardío de rechazo ya no cancela un pedido ya pagado.
* La sincronización de pendientes reutiliza el token de apify (caché de 10 min) y no hace login por cada orden.
* Hotfix (SDK-1435, SDK-1434): las transacciones de producción ya no quedan como prueba ("Procesando Prueba"); el modo de prueba se interpreta con la codificación de ePayco (testMode 1 = prueba, 2 = producción); el cron de sincronización y la consulta del pedido en el admin consultan primero apiflow y después apify, y toman el modo de cada transacción y no de la última confirmación recibida.
* SDK-1434: los pedidos de prueba y de producción se ven siempre en el listado y la búsqueda de pedidos, sin importar el modo de la última confirmación.
* SDK-1434: un pago aprobado pasa al estado final con la primera confirmación, aunque el comprador no vuelva a la tienda (antes quedaba "En espera").
* SDK-1434: un pago aprobado después de "Davipay Pago Cancelado" o "Davipay Pago Fallido" queda registrado como pagado (fecha de pago y nota).
* SDK-1434: confirmaciones y retornos simultáneos del mismo pedido se procesan de a uno: el pago se registra una sola vez y el stock se descuenta una sola vez.
* SDK-1434: si la consulta a ePayco falla en el retorno a la tienda, un pedido ya pagado va a la página de pedido recibido y no a la de pagar.

= 9.0.1 =
* Hotfix: confirmación de pago verificada contra ePayco (apiflow) con token Bearer; orden atada a la factura de ePayco; ref_payco de uso único.
* Sincronización de órdenes por cron: un login por corrida con token reutilizado y lotes de 20 pendientes.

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