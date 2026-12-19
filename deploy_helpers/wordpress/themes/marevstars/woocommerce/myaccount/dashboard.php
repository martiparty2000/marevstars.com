<?php
/**
 * Custom Member Dashboard template with Stat Strip, 65 EUR Fee Pass & Quick Links.
 */
if (!defined('ABSPATH')) {
    exit;
}

$en       = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$user     = wp_get_current_user();
$name     = $user->display_name ?: $user->user_login;
$is_staff = function_exists('ms_user_is_staff') && ms_user_is_staff();
$pay_url  = add_query_arg('ms_pay_fee', '1', home_url('/'));
$admin_portal_url = $en ? home_url('/en/admin-panel/') : home_url('/admin-portal/');
$orders_url  = wc_get_account_endpoint_url('orders');
$address_url = wc_get_account_endpoint_url('edit-address');
$account_url = wc_get_account_endpoint_url('edit-account');
$logout_url  = wc_logout_url();

$mo_data             = function_exists('ms_get_user_current_month_order') ? ms_get_user_current_month_order() : ['state' => 'due', 'order' => null, 'info' => [], 'paid_count' => 0];
$info                = $mo_data['info'];
$month_label         = !empty($info['label']) ? $info['label'] : date('F Y');
$next_month_label    = !empty($info['next_label']) ? $info['next_label'] : '';
$next_open_date      = !empty($info['next_date']) ? $info['next_date'] : '';
$paid_count          = (int) ($mo_data['paid_count'] ?? 0);
$current_month_state = $mo_data['state'] ?? 'due';
?>

<div class="ms-account-welcome">
    <div>
        <p class="eyebrow"><?php echo $is_staff ? ($en ? 'Club Staff Profile' : 'Служебен клубен профил') : ($en ? 'Member Portal' : 'Клубен профил'); ?></p>
        <h2><?php echo $en ? 'Welcome, ' : 'Здравейте, '; ?><?php echo esc_html($name); ?></h2>
    </div>
    <a class="text-link" href="<?php echo esc_url($logout_url); ?>">
        <?php echo $en ? 'Log out' : 'Изход от профила'; ?> →
    </a>
</div>

<section class="club-stat-strip" aria-label="<?php echo $en ? 'Profile summary' : 'Обобщение на профила'; ?>">
    <div class="club-stat-cell">
        <span><?php echo esc_html($month_label); ?></span>
        <?php if ($is_staff) : ?>
            <strong class="is-ok"><?php echo $en ? 'Exempt (Staff)' : 'Освободен'; ?></strong>
            <small><?php echo $en ? 'Coach / Admin account' : 'Треньор / Ръководство'; ?></small>
        <?php elseif ($current_month_state === 'paid') : ?>
            <strong class="is-ok"><?php echo $en ? 'Paid' : 'Платено'; ?></strong>
            <small><?php echo $en ? 'Settled for this month' : 'Отчетена месечна такса'; ?></small>
        <?php elseif ($current_month_state === 'processing') : ?>
            <strong class="is-due"><?php echo $en ? 'In progress' : 'Обработва се'; ?></strong>
            <small><?php echo $en ? 'Submitted, awaiting final confirmation' : 'Заявено, очаква финално приключване'; ?></small>
        <?php elseif ($current_month_state === 'on_hold') : ?>
            <strong class="is-due"><?php echo $en ? 'On hold' : 'Задържана'; ?></strong>
            <small><?php echo $en ? 'Request is temporarily on hold' : 'Заявката изчаква потвърждение'; ?></small>
        <?php else : ?>
            <strong class="is-due"><?php echo $en ? 'Due' : 'Предстои'; ?></strong>
            <small><?php echo (defined('MS_CARD_PAYMENTS_LIVE') && MS_CARD_PAYMENTS_LIVE)
                ? ($en ? 'Card (myPOS) or cash at pitch' : 'Плащане онлайн или на терена')
                : ($en ? 'Cash at the pitch' : 'В брой на терена'); ?></small>
        <?php endif; ?>
    </div>
    <div class="club-stat-cell">
        <span><?php echo $en ? 'Monthly fee' : 'Месечна такса'; ?></span>
        <?php if ($is_staff) : ?>
            <strong>0,00 &euro;</strong>
            <small><?php echo $en ? 'Coaches do not pay fees' : 'Треньорите не заплащат такса'; ?></small>
        <?php else : ?>
            <strong>65,00 &euro;</strong>
            <small><?php echo $en ? 'Standard academy fee' : 'Стандартна месечна такса'; ?></small>
        <?php endif; ?>
    </div>
    <div class="club-stat-cell">
        <?php if ($is_staff) : ?>
            <span><?php echo $en ? 'Management' : 'Управление'; ?></span>
            <strong><?php echo $en ? 'Club Panel' : 'Админ панел'; ?></strong>
            <small><?php echo $en ? 'Fees check, Inbox & News' : 'Проверка на такси, поща и новини'; ?></small>
        <?php else : ?>
            <span><?php echo $en ? 'Recorded payments' : 'Отчетени плащания'; ?></span>
            <strong><?php echo intval($paid_count); ?></strong>
            <small><?php echo $en ? 'Total settled fees' : 'Платени месеци'; ?></small>
        <?php endif; ?>
    </div>
</section>

<?php if ($is_staff) : ?>
<div class="fee-pass-card">
    <div class="fee-pass-meta">
        <p class="eyebrow"><?php echo $en ? 'Coach & Management Access' : 'Треньор и управление'; ?></p>
        <h3><?php echo $en ? 'Staff accounts have no monthly fee' : 'Служебен профил (без месечна такса)'; ?></h3>
        <p>
            <?php echo $en
                ? 'Manage member accounts, monthly fee tracking, support inbox emails, and club news directly from the Admin Panel.'
                : 'Управлявайте профилите, месечната проверка на плащанията, входящите имейли и новините директно в админ панела.'; ?>
        </p>
    </div>
    <div class="fee-pass-action">
        <a class="button" href="<?php echo esc_url($admin_portal_url); ?>">
            <?php echo $en ? 'Open Admin Panel' : 'Отвори Админ панел'; ?> →
        </a>
        <a class="text-link" href="<?php echo esc_url($pay_url); ?>" style="font-size:.82rem;">
            <?php echo $en ? 'Test checkout flow' : 'Тест на поръчка (само за админ)'; ?> →
        </a>
    </div>
</div>
<?php else :
$ms_lock_on = defined('MS_ENFORCE_MONTHLY_COOLDOWN') && MS_ENFORCE_MONTHLY_COOLDOWN;
?>
<div class="fee-pass-card">
    <div class="fee-pass-meta">
        <p class="eyebrow"><?php echo $en ? 'Monthly Academy Pass' : 'Месечен тренировъчен абонамент'; ?></p>
        <h3><?php echo $en ? 'Monthly Training Fee · ' . esc_html($month_label) : 'Месечна тренировъчна такса · ' . esc_html($month_label); ?></h3>
        <?php if ($ms_lock_on && $current_month_state === 'paid') : ?>
            <p>
                <?php echo $en
                    ? 'Your fee for ' . esc_html($month_label) . ' is settled. Payment for ' . esc_html($next_month_label) . ' unlocks automatically on ' . esc_html($next_open_date) . '.'
                    : 'Таксата за ' . esc_html($month_label) . ' е платена и отчетена. Следващият месец (' . esc_html($next_month_label) . ') се отключва на ' . esc_html($next_open_date) . ' г.'; ?>
            </p>
        <?php elseif ($ms_lock_on && ($current_month_state === 'processing' || $current_month_state === 'on_hold')) : ?>
            <p>
                <?php echo $en
                    ? 'Your payment for ' . esc_html($month_label) . ' is submitted and currently awaiting final confirmation. Payment for ' . esc_html($next_month_label) . ' opens on ' . esc_html($next_open_date) . '.'
                    : 'Заявката за ' . esc_html($month_label) . ' вече е подадена и се обработва. Плащането за ' . esc_html($next_month_label) . ' се отключва на ' . esc_html($next_open_date) . ' г.'; ?>
            </p>
        <?php else : ?>
            <p>
                <?php echo (defined('MS_CARD_PAYMENTS_LIVE') && MS_CARD_PAYMENTS_LIVE)
                    ? ($en ? 'Enter player details on the next step (ages 7-12 or 13-16) and pay cleanly with myPOS or cash at the pitch.' : 'Попълнете данните на състезателя на следващата стъпка (група 7-12 или 13-16 г.) и платете онлайн с myPOS или в брой на терена.')
                    : ($en ? 'Register player details on the next step (ages 7-12 or 13-16) for cash payment on the pitch.' : 'Попълнете данните на състезателя на следващата стъпка (група 7-12 или 13-16 г.) за отчитане на таксата в брой на терена.'); ?>
            </p>
        <?php endif; ?>
    </div>
    <div class="fee-pass-action">
        <div class="fee-pass-price">65,00 &euro; <small>/ <?php echo $en ? 'month' : 'месец'; ?></small></div>
        <?php if ($ms_lock_on && $current_month_state === 'paid') : ?>
            <span class="fee-locked-badge is-paid">&#10003; <?php echo $en ? 'Paid for ' . esc_html($month_label) : 'Платено за ' . esc_html($month_label); ?></span>
            <small class="fee-next-note">&#128274; <?php echo esc_html($next_month_label); ?>: <?php echo $en ? 'Opens ' . esc_html($next_open_date) : 'от ' . esc_html($next_open_date) . ' г.'; ?></small>
        <?php elseif ($ms_lock_on && ($current_month_state === 'processing' || $current_month_state === 'on_hold')) : ?>
            <a class="button button-outline" href="<?php echo esc_url($orders_url); ?>">
                <?php echo $en ? 'In progress · View status' : 'Обработва се · Виж статус'; ?> →
            </a>
        <?php else : ?>
            <a class="button" href="<?php echo esc_url($pay_url); ?>">
                <?php echo $en ? 'Pay ' . esc_html($month_label) : 'Плати за ' . esc_html($month_label); ?> →
            </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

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
