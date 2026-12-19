<?php
/**
 * Login-only Member Portal form (Registration disabled).
 */
if (!defined('ABSPATH')) {
    exit;
}

$en     = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
$assets = get_template_directory_uri() . '/assets';

$tfa_token = isset($_GET['ms_2fa']) ? sanitize_text_field(wp_unslash($_GET['ms_2fa'])) : '';
$tfa_err   = isset($_GET['ms_2fa_err']) ? sanitize_key($_GET['ms_2fa_err']) : '';
$tfa_sent  = !empty($_GET['ms_2fa_resent']);
$tfa_state = ($tfa_token !== '') ? get_transient('ms_2fa_' . $tfa_token) : false;
$acct_def  = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/moyat-profil/');
$raw_redir = isset($_REQUEST['redirect_to']) ? wp_unslash($_REQUEST['redirect_to']) : (isset($_POST['redirect']) ? wp_unslash($_POST['redirect']) : '');
$redir_to  = $raw_redir !== '' ? wp_validate_redirect((string) $raw_redir, '') : '';

do_action('woocommerce_before_customer_login_form');
?>

<div class="ms-login-shell">
    <div class="ms-login-card">
        <div class="ms-login-head">
            <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="Marev Stars FC" width="52" height="52">
            <div>
                <p class="eyebrow"><?php echo $en ? 'Member Portal · Varna' : 'Клубен портал · Варна'; ?></p>
                <h1>
                    <?php
                    if ($tfa_state && is_array($tfa_state)) {
                        echo $en ? 'Email Verification' : 'Потвърждение на входа';
                    } else {
                        echo $en ? 'Sign in to your account' : 'Вход в профила';
                    }
                    ?>
                </h1>
            </div>
        </div>

        <?php if ($tfa_err === 'expired') : ?>
            <div class="woocommerce-error" style="margin-bottom:18px;">
                <?php echo $en ? 'Verification code expired. Please sign in again.' : 'Кодът за потвърждение изтече. Влезте отново.'; ?>
            </div>
        <?php endif; ?>

        <?php if ($tfa_state && is_array($tfa_state)) :
            $u_tfa   = get_userdata((int) $tfa_state['user_id']);
            $em_raw  = $u_tfa ? $u_tfa->user_email : '';
            $em_mask = $em_raw ? preg_replace('/^(.)([^@]{1,})(@.*)$/', '$1***$3', $em_raw) : '';
            $acct    = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/moyat-profil/');
        ?>
            <?php if ($tfa_err === 'invalid') : ?>
                <div class="woocommerce-error" style="margin-bottom:16px;">
                    <?php echo $en ? 'Incorrect 6-digit code. Please check your inbox and try again.' : 'Грешен 6-цифрен код. Проверете пощата си и опитайте отново.'; ?>
                </div>
            <?php elseif ($tfa_sent) : ?>
                <div class="woocommerce-message" style="margin-bottom:16px;">
                    <?php echo $en ? 'A new verification code was sent to your email.' : 'Изпратихме нов код на вашия имейл.'; ?>
                </div>
            <?php endif; ?>

            <p style="margin:0 0 18px;color:var(--muted);font-size:.94rem;line-height:1.55;">
                <?php
                echo $en
                    ? 'Enter the 6-digit security code sent from support@marevstars.com to ' . esc_html($em_mask) . '.'
                    : 'Въведете 6-цифрения код за сигурност, изпратен от support@marevstars.com до <strong style="color:#fff;">' . esc_html($em_mask) . '</strong>.';
                ?>
            </p>

            <form method="post" autocomplete="one-time-code">
                <?php wp_nonce_field('ms_2fa_act', 'ms_2fa_nonce'); ?>
                <input type="hidden" name="ms_2fa_action" value="verify">
                <input type="hidden" name="ms_2fa_token" value="<?php echo esc_attr($tfa_token); ?>">

                <p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
                    <label for="ms_2fa_code"><?php echo $en ? '6-Digit Verification Code' : '6-цифрен код'; ?> <span class="required">*</span></label>
                    <input type="text" id="ms_2fa_code" name="ms_2fa_code" class="ms-2fa-input" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="••••••" autofocus required />
                </p>

                <button type="submit" class="button ms-login-submit" style="margin-top:8px;">
                    <?php echo $en ? 'Verify & Sign In' : 'Потвърди и влез'; ?> →
                </button>
            </form>

            <div class="ms-2fa-actions">
                <form method="post" style="margin:0;">
                    <?php wp_nonce_field('ms_2fa_act', 'ms_2fa_nonce'); ?>
                    <input type="hidden" name="ms_2fa_action" value="resend">
                    <input type="hidden" name="ms_2fa_token" value="<?php echo esc_attr($tfa_token); ?>">
                    <button type="submit" class="button button-outline" style="min-height:38px;padding:7px 14px;font-size:.82rem;">
                        <?php echo $en ? 'Resend code' : 'Изпрати нов код'; ?>
                    </button>
                </form>
                <a class="text-link" href="<?php echo esc_url($acct); ?>">← <?php echo $en ? 'Back to login' : 'Обратно към входа'; ?></a>
            </div>
        <?php else : ?>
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
                <?php if ($redir_to !== '') : ?>
                    <input type="hidden" name="redirect" value="<?php echo esc_attr($redir_to); ?>" />
                <?php endif; ?>
                <button type="submit" class="button woocommerce-button woocommerce-form-login__submit ms-login-submit" name="login" value="<?php echo esc_attr($en ? 'Log in' : 'Вход'); ?>">
                    <?php echo $en ? 'Sign in' : 'Вход в профила'; ?> →
                </button>

                <?php do_action('woocommerce_login_form_end'); ?>
            </form>
        <?php endif; ?>

        <p class="ms-login-help">
            <?php echo $en
                ? 'Accounts are issued by the club administration. Need access? Call <a href="tel:+359899173417">089 917 3417</a>.'
                : 'Профилите се издават от ръководството на школата. За достъп се обадете на <a href="tel:+359899173417">089 917 3417</a>.'; ?>
        </p>
    </div>
</div>

<?php do_action('woocommerce_after_customer_login_form'); ?>
