<?php
if (!defined('ABSPATH')) {
    exit;
}
$en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
do_action('woocommerce_email_header', $email_heading, $email);
echo ms_render_receipt_email_card($order, 'processing', $en);
do_action('woocommerce_email_footer', $email);
