<?php
// The customer service number is set in the admin under Configuration > My Store. If it is blank, only the contact form is offered.
$accessibility_phone = trim((string)(defined('STORE_TELEPHONE_CUSTSERVICE') ? STORE_TELEPHONE_CUSTSERVICE : ''));
?>
<p>We want everyone to be able to shop with us, and we are working to improve the accessibility of this site.</p>

<h2>Need help?</h2>
<p>If any part of this site is difficult to use, please contact us. We can help with product information, orders, your account and returns.</p>
<ul>
<?php if ($accessibility_phone !== '') { ?>
    <li>Phone: <?= zen_output_string_protected($accessibility_phone) ?></li>
<?php } ?>
    <li><a href="<?= zen_href_link(FILENAME_CONTACT_US, '', 'SSL') ?>">Send us a message</a></li>
</ul>

<h2>Report an accessibility problem</h2>
<p>Please tell us which page you were on, what you were trying to do, and any assistive technology you were using, such as a screen reader.</p>
