<?php
/**
 * Login-only Member Portal form (Registration disabled).
 */
if (!defined('ABSPATH')) {
    exit;
}

$en     = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$assets = get_template_directory_uri() . '/assets';

do_action('woocommerce_before_customer_login_form');
?>

<div class="ms-login-shell">
    <div class="ms-login-card">
        <div class="ms-login-head">
            <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="Marev Stars FC" width="52" height="52">
            <div>
                <p class="eyebrow"><?php echo $en ? 'Member Portal · Varna' : 'Клубен портал · Варна'; ?></p>
                <h2><?php echo $en ? 'Sign in to your account' : 'Вход в профила'; ?></h2>
            </div>
        </div>

        <form class="woocommerce-form woocommerce-form-login login" method="post">
            <?php do_action('woocommerce_login_form_start'); ?>

            <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                <label for="username"><?php echo $en ? 'Username or email address' : 'Потребителско име или имейл'; ?> <span class="required">*</span></label>
                <input type="text" class="woocommerce-Input woocommerce-Input--text input-text" name="username" id="username" autocomplete="username" value="<?php echo (!empty($_POST['username'])) ? esc_attr(wp_unslash($_POST['username'])) : ''; ?>" />
            </p>
            <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                <label for="password"><?php echo $en ? 'Password' : 'Парола'; ?> <span class="required">*</span></label>
                <span class="password-input">
                    <input class="woocommerce-Input woocommerce-Input--text input-text" type="password" name="password" id="password" autocomplete="current-password" />
                </span>
            </p>

            <?php do_action('woocommerce_login_form'); ?>

            <div class="ms-login-meta">
                <label class="woocommerce-form__label woocommerce-form__label-for-checkbox woocommerce-form-login__rememberme">
                    <input class="woocommerce-form__input woocommerce-form__input-checkbox" name="rememberme" type="checkbox" id="rememberme" value="forever" />
                    <span><?php echo $en ? 'Remember me' : 'Запомни ме'; ?></span>
                </label>
                <a class="woocommerce-LostPassword lost_password" href="<?php echo esc_url(wp_lostpassword_url()); ?>">
                    <?php echo $en ? 'Forgot password?' : 'Забравена парола?'; ?>
                </a>
            </div>

            <?php wp_nonce_field('woocommerce-login', 'woocommerce-login-nonce'); ?>
            <button type="submit" class="button woocommerce-button woocommerce-form-login__submit ms-login-submit" name="login" value="<?php echo esc_attr($en ? 'Log in' : 'Вход'); ?>">
                <?php echo $en ? 'Sign in' : 'Вход в профила'; ?> →
            </button>

            <?php do_action('woocommerce_login_form_end'); ?>
        </form>

        <p class="ms-login-help">
            <?php echo $en
                ? 'Accounts are issued by the club administration. Need access? Call <a href="tel:+359899173417">089 917 3417</a>.'
                : 'Профилите се издават от ръководството на школата. За достъп се обадете на <a href="tel:+359899173417">089 917 3417</a>.'; ?>
        </p>
    </div>
</div>

<?php do_action('woocommerce_after_customer_login_form'); ?>
