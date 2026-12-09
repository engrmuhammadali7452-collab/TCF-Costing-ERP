<?php
/** Solar - Existing Schools: the list of existing schools / e-compounds with their solar, awarded amount and bills. Every section can open it;
 *  the person who receives bills adds a bill on an awarded school here. (Editing the schools stays on "Existing Schools - edit / upload".) */
ob_start(); ?>
<p class="muted" style="font-size:12px;margin:0 0 4px">Schools with an Awarded Amount show <b>+ Add bill</b> (for the person who receives bills) or <b>Bills (n)</b> once a bill exists. The awarded amount is typed by Section F on "Existing Schools — edit / upload".</p>
<?php $XPAGE = 'solar_existing'; require __DIR__ . '/_solar_existing_part.php';
render_page('Solar — Existing Schools', ob_get_clean(), 'Existing schools / e-compounds: solar status, awarded amount and bills');
