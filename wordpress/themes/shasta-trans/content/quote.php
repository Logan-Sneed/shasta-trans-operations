<?php
/**
 * Starting content of the quote page. After install, edit the page in WordPress.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="title"><h1>Freight quote</h1><p>Enter the route, contact details and shipment size. Review the details in your browser before sharing them with a dispatcher.</p></section>
<section class="quote"><form id="quote" method="dialog">
<h2>Less-than-truckload shipment</h2>
<fieldset><legend>Route</legend><label>Pickup postal code<input type="text" required value="63101" autocomplete="off"></label><label>Pickup country<select><option>United States</option></select></label><label>Delivery postal code<input type="text" required value="80202" autocomplete="off"></label><label>Delivery country<select><option>United States</option></select></label></fieldset>
<fieldset><legend>Contact</legend><label>Full name<input type="text" required value="Nora Bennett" autocomplete="off"></label><label>Company<input type="text" required value="Cedar Bend Foods" autocomplete="off"></label><label>Email<input type="email" required value="nora@example.com" autocomplete="off"></label><label>Phone<input type="tel" required value="555-0100" autocomplete="off"></label></fieldset>
<fieldset><legend>Shipment</legend><label>Number of pallets<input type="number" required min="1" value="4" autocomplete="off"></label><label>Total weight<input type="number" required min="1" value="3200" autocomplete="off"></label><label>Weight unit<select><option>Pounds</option><option>Kilograms</option></select></label></fieldset>
<button class="btn" type="button" id="send">Review request</button>
<p id="result" role="status"></p>
</form></section>
