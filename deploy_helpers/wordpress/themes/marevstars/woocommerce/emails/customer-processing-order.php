<?php
/**
 * Custom WooCommerce Processing Order Email (Обработва се):
 * Concise confirmation that the payment/request is received and being processed.
 */
if (!defined('ABSPATH')) {
    exit;
}

$en     = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$name   = $order->get_billing_first_name() ?: ($order->get_formatted_billing_full_name() ?: ($en ? 'Member' : 'родител'));
$num    = $order->get_order_number();
$month  = $order->get_meta('_ms_billing_month');
$player = $order->get_meta('_ms_player_name');
$total  = wp_strip_all_tags($order->get_formatted_order_total());

do_action('woocommerce_email_header', $email_heading, $email);
?>

<p><?php echo esc_html(($en ? 'Hello ' : 'Здравейте, ') . $name . ','); ?></p>

<p>
<?php
if ($en) {
    echo esc_html("Your monthly training fee payment (#{$num}) has been received and is now being processed.");
} else {
    echo esc_html("Плащането ви за месечна тренировъчна такса (№{$num}) беше получено и в момента се обработва.");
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
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-weight:700;font-size:14px;"><?php echo esc_html($player); ?></td>
        </tr>
        <?php endif; ?>
        <tr>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#475569;font-size:13px;"><?php echo $en ? 'Amount' : 'Сума'; ?></td>
            <td style="padding:10px 14px;border-bottom:1px solid #e2e8f0;color:#111827;font-weight:700;font-size:14px;"><?php echo esc_html($total); ?></td>
        </tr>
        <tr>
            <td style="padding:10px 14px;color:#475569;font-size:13px;"><?php echo $en ? 'Status' : 'Статус'; ?></td>
            <td style="padding:10px 14px;color:#144d7e;font-weight:700;font-size:14px;"><?php echo $en ? 'Processing' : 'Обработва се'; ?></td>
        </tr>
    </tbody>
</table>

<p>
<?php
if ($en) {
    echo 'You will receive a final confirmation email once the club completes the entry.';
} else {
    echo 'Ще получите финален имейл за потвърждение веднага след приключване на записа от клуба.';
}
?>
</p>

<?php
do_action('woocommerce_email_footer', $email);
