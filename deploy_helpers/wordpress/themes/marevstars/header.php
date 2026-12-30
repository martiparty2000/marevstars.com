<?php
$lang = marevstars_lang();
$en = ($lang === 'en');
$assets = get_template_directory_uri() . '/assets';
$account_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : wp_login_url();
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo('charset'); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url(add_query_arg('v', 'xmas4', marevstars_logo_url('tab'))); ?>">
    <link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url(add_query_arg('v', 'xmas4', marevstars_logo_url('dark'))); ?>">
    <link rel="apple-touch-icon" href="<?php echo esc_url(add_query_arg('v', 'xmas4', marevstars_logo_url('dark'))); ?>">
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php
$ms_banner = function_exists('ms_get_pinned_banner') ? ms_get_pinned_banner() : ['enabled' => false];
if (!empty($ms_banner['enabled']) && $ms_banner['text'] !== '') :
    $b_txt = ($en && !empty($ms_banner['text_en'])) ? $ms_banner['text_en'] : $ms_banner['text'];
    $b_lnk = ($en && !empty($ms_banner['link_text_en'])) ? $ms_banner['link_text_en'] : ($ms_banner['link_text'] ?: ($en ? 'See more' : 'Вижте тук'));
    $b_cls = 'ms-pinned-bar is-' . esc_attr($ms_banner['style']);
?>
<div class="<?php echo $b_cls; ?>" role="region" aria-label="<?php echo esc_attr($en ? 'Club announcement' : 'Клубно известие'); ?>">
    <div class="ms-pinned-inner">
        <span class="ms-pinned-msg"><?php echo esc_html($b_txt); ?></span>
        <?php if (!empty($ms_banner['link_url'])) : ?>
            <span class="ms-pinned-sep" aria-hidden="true">|</span>
            <a class="ms-pinned-link" href="<?php echo esc_url($ms_banner['link_url']); ?>"><?php echo esc_html($b_lnk); ?></a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
<header class="site-header">
    <div class="club-topbar">
        <div class="club-topbar-inner">
            <span><?php echo $en ? 'Varna · Academy (7-16 yrs)' : 'Варна · Футболна школа (7-16 г.)'; ?></span>
            <a href="tel:+359899173417">089 917 3417</a>
        </div>
    </div>
    <nav class="site-nav" aria-label="Main navigation">
        <a class="logo-wrap" href="<?php echo esc_url(home_url('/')); ?>">
            <img src="<?php echo esc_url(marevstars_logo_url('sm')); ?>" alt="ФК Марев Старс" class="logo-img" width="46" height="46" decoding="async">
            <span class="logo-text">
                <?php echo $en ? 'MAREV STARS FC' : 'ФК МАРЕВ СТАРС'; ?>
                <small><?php echo $en ? 'FOOTBALL ACADEMY · VARNA' : 'ФУТБОЛНА ШКОЛА · ВАРНА'; ?></small>
            </span>
        </a>
        <div class="nav-controls">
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
                            echo '<a class="' . esc_attr($cls) . '" data-lang="' . esc_attr($slug) . '" href="' . esc_url($item['url']) . '">' . esc_html(strtoupper($slug)) . '</a>';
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
                    echo '<li><a href="' . esc_url($account_url) . '">' . ($en ? 'My Account' : 'Профил и плащания') . '</a></li>';
                    echo '</ul>';
                },
            ]);
            ?>
        </div>
    </nav>
</header>
<script>
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.lang-switch a[data-lang]').forEach((a) => {
    a.addEventListener('click', () => {
      document.cookie = 'ms_lang_pref=' + encodeURIComponent(a.getAttribute('data-lang')) + ';path=/;max-age=604800;SameSite=Lax';
    });
  });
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
