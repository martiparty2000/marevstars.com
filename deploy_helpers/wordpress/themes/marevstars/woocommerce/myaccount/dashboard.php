<?php
/**
 * Custom Member Dashboard template with Stat Strip, 65 EUR Fee Pass & Quick Links.
 */
if (!defined('ABSPATH')) {
    exit;
}

$en      = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$user    = wp_get_current_user();
$name    = $user->display_name ?: $user->user_login;
$pay_url = add_query_arg('ms_pay_fee', '1', home_url('/'));
$orders_url  = wc_get_account_endpoint_url('orders');
$address_url = wc_get_account_endpoint_url('edit-address');
$account_url = wc_get_account_endpoint_url('edit-account');
$logout_url  = wc_logout_url();

$customer_orders = wc_get_orders([
    'customer_id' => get_current_user_id(),
    'limit'       => 20,
    'status'      => ['wc-completed', 'wc-processing', 'wc-on-hold'],
]);
$paid_count = 0;
$current_month_paid = false;
$cur_ym = date('Y-m');
foreach ($customer_orders as $co) {
    if (in_array($co->get_status(), ['completed', 'processing'], true)) {
        $paid_count++;
        if ($co->get_date_created() && $co->get_date_created()->date('Y-m') === $cur_ym) {
            $current_month_paid = true;
        }
    }
}

$months_bg = [1 => 'Януари', 2 => 'Февруари', 3 => 'Март', 4 => 'Април', 5 => 'Май', 6 => 'Юни', 7 => 'Юли', 8 => 'Август', 9 => 'Септември', 10 => 'Октомври', 11 => 'Ноември', 12 => 'Декември'];
$month_label = $en ? date('F Y') : ($months_bg[(int) date('n')] . ' ' . date('Y'));
?>

<div class="ms-account-welcome">
    <div>
        <p class="eyebrow"><?php echo $en ? 'Member Portal' : 'Клубен профил'; ?></p>
        <h2><?php echo $en ? 'Welcome, ' : 'Здравейте, '; ?><?php echo esc_html($name); ?></h2>
    </div>
    <a class="text-link" href="<?php echo esc_url($logout_url); ?>">
        <?php echo $en ? 'Log out' : 'Изход от профила'; ?> →
    </a>
</div>

<section class="club-stat-strip" aria-label="<?php echo $en ? 'Profile summary' : 'Обобщение на профила'; ?>">
    <div class="club-stat-cell">
        <span><?php echo esc_html($month_label); ?></span>
        <?php if ($current_month_paid) : ?>
            <strong class="is-ok"><?php echo $en ? 'Paid' : 'Платено'; ?></strong>
            <small><?php echo $en ? 'Settled for this month' : 'Отчетена месечна такса'; ?></small>
        <?php else : ?>
            <strong class="is-due"><?php echo $en ? 'Due' : 'Предстои'; ?></strong>
            <small><?php echo $en ? 'Card (myPOS) or cash at pitch' : 'Плащане онлайн или на терена'; ?></small>
        <?php endif; ?>
    </div>
    <div class="club-stat-cell">
        <span><?php echo $en ? 'Monthly fee' : 'Месечна такса'; ?></span>
        <strong>65,00 &euro;</strong>
        <small><?php echo $en ? 'Standard academy fee' : 'Стандартна месечна такса'; ?></small>
    </div>
    <div class="club-stat-cell">
        <span><?php echo $en ? 'Recorded payments' : 'Отчетени плащания'; ?></span>
        <strong><?php echo intval($paid_count); ?></strong>
        <small><?php echo $en ? 'Total settled fees' : 'Платени месеци'; ?></small>
    </div>
</section>

<div class="fee-pass-card">
    <div class="fee-pass-meta">
        <p class="eyebrow"><?php echo $en ? 'Monthly Academy Pass' : 'Месечен тренировъчен абонамент'; ?></p>
        <h3><?php echo $en ? 'Monthly Training Fee' : 'Месечна тренировъчна такса'; ?></h3>
        <p>
            <?php echo $en
                ? 'Choose the month and enter player details on checkout (ages 7-12 or 13-16) at Studentska Sports Ground.'
                : 'Изберете месец и посочете данни за състезателя на следващата стъпка (група 7-12 или 13-16 г.).'; ?>
        </p>
    </div>
    <div class="fee-pass-action">
        <div class="fee-pass-price">65,00 &euro; <small>/ <?php echo $en ? 'month' : 'месец'; ?></small></div>
        <a class="button" href="<?php echo esc_url($pay_url); ?>">
            <?php echo $en ? 'Select month & Pay' : 'Избери месец и плати'; ?> →
        </a>
    </div>
</div>

<div class="ms-account-shortcuts">
    <a class="ms-shortcut-tile" href="<?php echo esc_url($orders_url); ?>">
        <strong><?php echo $en ? 'My Payments' : 'Моите плащания'; ?></strong>
        <span><?php echo $en ? 'View paid months & order status' : 'История на платените такси и статус'; ?></span>
    </a>
    <a class="ms-shortcut-tile" href="<?php echo esc_url($address_url); ?>">
        <strong><?php echo $en ? 'Billing Info' : 'Данни за контакт'; ?></strong>
        <span><?php echo $en ? 'Parent name, phone & city' : 'Име на родител, телефон и град'; ?></span>
    </a>
    <a class="ms-shortcut-tile" href="<?php echo esc_url($account_url); ?>">
        <strong><?php echo $en ? 'Profile & Password' : 'Настройки и парола'; ?></strong>
        <span><?php echo $en ? 'Edit display name, email or password' : 'Промяна на име, имейл или парола'; ?></span>
    </a>
</div>
