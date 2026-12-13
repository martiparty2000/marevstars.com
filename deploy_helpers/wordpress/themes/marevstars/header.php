<?php
$lang = marevstars_lang();
$en = ($lang === 'en');
$assets = get_template_directory_uri() . '/assets';
$cart_count = (function_exists('WC') && WC()->cart) ? WC()->cart->get_cart_contents_count() : 0;
$cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/cart/');
$account_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : wp_login_url();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" href="<?php echo esc_url($assets . '/favicon.ico.png'); ?>">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<header class="site-header">
    <div class="club-topbar">
        <div class="club-topbar-inner">
            <span><?php echo $en ? 'Varna · Youth Football Academy (7-16 yrs)' : 'Варна · Детско-юношеска футболна школа (7-16 г.)'; ?></span>
            <a href="tel:+359899173417">089 917 3417</a>
        </div>
    </div>
    <nav class="site-nav" aria-label="Main navigation">
        <a class="logo-wrap" href="<?php echo esc_url(home_url('/')); ?>">
            <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс" class="logo-img" width="46" height="46">
            <span class="logo-text">
                <?php echo $en ? 'MAREV STARS FC' : 'ФК МАРЕВ СТАРС'; ?>
                <small><?php echo $en ? 'FOOTBALL ACADEMY · VARNA' : 'ФУТБОЛНА ШКОЛА · ВАРНА'; ?></small>
            </span>
        </a>
        <div class="nav-controls">
            <?php if (is_user_logged_in() && $cart_count > 0) : ?>
                <a class="header-pill-btn" href="<?php echo esc_url($cart_url); ?>">
                    <?php echo $en ? 'Cart' : 'Количка'; ?> (<?php echo intval($cart_count); ?>)
                </a>
            <?php endif; ?>
            <a class="header-pill-btn" href="<?php echo esc_url($account_url); ?>">
                <?php echo is_user_logged_in() ? ($en ? 'Profile' : 'Профил') : ($en ? 'Login' : 'Вход'); ?>
            </a>
            <?php if (function_exists('ms_user_is_staff') && ms_user_is_staff()) : ?>
                <a class="header-pill-btn" href="<?php echo esc_url($en ? home_url('/en/admin-panel/') : home_url('/admin-portal/')); ?>">
                    <?php echo $en ? 'Admin' : 'Админ панел'; ?>
                </a>
            <?php endif; ?>
            <?php if (function_exists('pll_the_languages')) : ?>
                <div class="lang-switch" aria-label="Language">
                    <?php
                    $langs = pll_the_languages(['raw' => 1]);
                    if (is_array($langs)) {
                        foreach ($langs as $slug => $item) {
                            $cls = !empty($item['current_lang']) ? 'is-current' : '';
                            echo '<a class="' . esc_attr($cls) . '" href="' . esc_url($item['url']) . '">' . esc_html(strtoupper($slug)) . '</a>';
                        }
                    }
                    ?>
                </div>
            <?php endif; ?>
            <button class="nav-toggle" type="button" aria-expanded="false" aria-controls="ms-nav-drawer" aria-label="<?php echo $en ? 'Menu' : 'Меню'; ?>">
                <span class="nav-toggle-bars" aria-hidden="true"><span></span><span></span><span></span></span>
                <span class="nav-toggle-label"><?php echo $en ? 'Menu' : 'Меню'; ?></span>
            </button>
        </div>
        <div class="nav-drawer" id="ms-nav-drawer">
            <?php
            wp_nav_menu([
                'theme_location' => 'primary',
                'container'      => false,
                'fallback_cb'    => function () use ($en, $account_url) {
                    echo '<ul>';
                    echo '<li><a href="' . esc_url(home_url('/')) . '">' . ($en ? 'Home' : 'Начало') . '</a></li>';
                    echo '<li><a href="' . esc_url(home_url('/shop/')) . '">' . ($en ? 'Shop & Fees' : 'Магазин и такса') . '</a></li>';
                    echo '<li><a href="' . esc_url($account_url) . '">' . ($en ? 'My Account' : 'Профил и поръчки') . '</a></li>';
                    echo '</ul>';
                },
            ]);
            ?>
        </div>
    </nav>
</header>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const btn = document.querySelector('.nav-toggle');
  const drawer = document.getElementById('ms-nav-drawer');
  if (!btn || !drawer) return;
  btn.addEventListener('click', (e) => {
    e.stopPropagation();
    const open = btn.getAttribute('aria-expanded') === 'true';
    btn.setAttribute('aria-expanded', String(!open));
    drawer.classList.toggle('is-open', !open);
  });
  document.addEventListener('click', (e) => {
    if (drawer.classList.contains('is-open') && !drawer.contains(e.target) && !btn.contains(e.target)) {
      btn.setAttribute('aria-expanded', 'false');
      drawer.classList.remove('is-open');
    }
  });
});
</script>
