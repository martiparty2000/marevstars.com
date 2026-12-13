<?php
/**
 * Custom WooCommerce Completed Order Email:
 * Clean confirmation that the monthly training fee payment is completed & settled.
 */
if (!defined('ABSPATH')) {
    exit;
}

$en     = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$name   = $order->get_billing_first_name() ?: ($order->get_formatted_billing_full_name() ?: ($en ? 'Member' : 'родител'));
$num    = $order->get_order_number();
$month  = $order->get_meta('_ms_billing_month');
$player = $order->get_meta('_ms_player_name');
$group  = $order->get_meta('_ms_age_group');
$total  = wp_strip_all_tags($order->get_formatted_order_total());
$method = $order->get_payment_method_title();

do_action('woocommerce_email_header', $email_heading, $email);
?>

<p><?php echo esc_html(($en ? 'Hello ' : 'Здравейте, ') . $name . ','); ?></p>

<p>
<?php
if ($en) {
    echo esc_html("Your monthly training fee payment (#{$num}) has been verified and marked as completed.");
} else {
    echo esc_html("Вашето плащане за месечна тренировъчна такса (№{$num}) беше проверено и приключено успешно.");
}
?>
</p>

<table cellspacing="0" cellpadding="0" border="0" style="width:100%;margin:16px 0 18px;border:1px solid #e2e8f0;border-radius:6px;background-color:#f8fafc;">
    <tbody>
        <tr>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;width:42%;"><?php echo $en ? 'Order' : 'Поръчка'; ?></td>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-weight:700;font-size:14px;">#<?php echo esc_html($num); ?></td>
        </tr>
        <?php if ($month) : ?>
        <tr>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;"><?php echo $en ? 'Month' : 'Месец'; ?></td>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-weight:700;font-size:14px;"><?php echo esc_html($month); ?></td>
        </tr>
        <?php endif; ?>
        <?php if ($player) : ?>
        <tr>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;"><?php echo $en ? 'Player' : 'Състезател'; ?></td>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-weight:700;font-size:14px;">
                <?php echo esc_html($player . ($group ? ' (' . $group . ($en ? ' yrs' : ' г.') . ')' : '')); ?>
            </td>
        </tr>
        <?php endif; ?>
        <tr>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;"><?php echo $en ? 'Amount paid' : 'Отчетена сума'; ?></td>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-weight:700;font-size:14px;"><?php echo esc_html($total); ?></td>
        </tr>
        <?php if ($method) : ?>
        <tr>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;"><?php echo $en ? 'Method' : 'Начин на плащане'; ?></td>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-size:14px;"><?php echo esc_html($method); ?></td>
        </tr>
        <?php endif; ?>
        <tr>
            <td style="padding:10px 14px;color:#475569;font-size:13px;"><?php echo $en ? 'Status' : 'Статус'; ?></td>
            <td style="padding:10px 14px;color:#15803d;font-weight:700;font-size:14px;"><?php echo $en ? 'Completed' : 'Приключена'; ?></td>
        </tr>
    </tbody>
</table>

<p>
<?php
if ($en) {
    echo 'This payment is now recorded as completed in your account. No further action is required.';
} else {
    echo 'Плащането е отчетено и записано в профила ви. Не е нужно да предприемате нищо повече.';
}
?>
</p>

<?php
do_action('woocommerce_email_footer', $email);
