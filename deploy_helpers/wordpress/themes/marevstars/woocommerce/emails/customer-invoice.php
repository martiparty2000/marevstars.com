<?php
if (!defined('ABSPATH')) {
    exit;
}
$en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$st = ($order && is_object($order) && method_exists($order, 'get_status')) ? $order->get_status() : 'processing';
do_action('woocommerce_email_header', $email_heading, $email);
echo ms_render_receipt_email_card($order, $st, $en);
do_action('woocommerce_email_footer', $email);
