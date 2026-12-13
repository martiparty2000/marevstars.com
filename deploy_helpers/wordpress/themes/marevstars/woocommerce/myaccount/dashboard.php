<?php
/**
 * Custom Member Dashboard template replacing WooCommerce's default English intro.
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

<div class="fee-pass-card">
    <div class="fee-pass-meta">
        <p class="eyebrow"><?php echo $en ? 'Monthly Academy Pass' : 'Месечен тренировъчен абонамент'; ?></p>
        <h3><?php echo $en ? 'Monthly Training Fee' : 'Месечна тренировъчна такса'; ?></h3>
        <p>
            <?php echo $en
                ? 'Covers all scheduled group sessions for the selected month (ages 7-12 or 13-16) at Studentska Sports Ground.'
                : 'Покрива всички групови тренировки за избрания месец (група 7-12 г. или 13-16 г.) на СК „Студентска“.'; ?>
        </p>
    </div>
    <div class="fee-pass-action">
        <div class="fee-pass-price">65,00 &euro; <small>/ <?php echo $en ? 'month' : 'месец'; ?></small></div>
        <a class="button" href="<?php echo esc_url($pay_url); ?>">
            <?php echo $en ? 'Pay Monthly Fee' : 'Плати месечна такса'; ?> →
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
