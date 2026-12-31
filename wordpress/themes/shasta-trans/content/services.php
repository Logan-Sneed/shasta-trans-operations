<?php
/**
 * Starting content of the services page. After install, edit the page in WordPress.
 *
 * @package ShastaTrans
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="title"><h1>Freight services</h1><p>Compare dry freight, full truckload and shared trailer space.</p></section>
<section><div class="cards">
<article class="card"><img src="{{assets}}/card-dry.webp" alt="" width="600" height="360"><div><h3>Interstate Dry Freight</h3><p>Enclosed trailers protect dry goods between pickup and delivery.</p><a class="btn" href="{{page:interstate-dry-freight}}">Learn more<span class="sr"> about Interstate Dry Freight</span></a></div></article>
<article class="card"><img src="{{assets}}/card-ftl.webp" alt="" width="600" height="360"><div><h3>Full Truckload</h3><p>One shipment uses the whole trailer.</p><a class="btn" href="{{page:full-truckload}}">Learn more<span class="sr"> about Full Truckload</span></a></div></article>
<article class="card"><img src="{{assets}}/card-ltl.webp" alt="" width="600" height="360"><div><h3>Less-than-Truckload</h3><p>Several smaller shipments share trailer space.</p><a class="btn" href="{{page:less-than-truckload}}">Learn more<span class="sr"> about Less-than-Truckload</span></a></div></article>
</div></section><section class="band"><div><h2>Plan a shipment</h2><p>Start with the lane, pallet count and weight.</p></div><a class="btn" href="{{page:quote}}">Request a quote &rarr;</a></section>
