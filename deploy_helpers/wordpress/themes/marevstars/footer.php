<?php
$en = (marevstars_lang() === 'en');
$assets = get_template_directory_uri() . '/assets';
?>
<footer class="site-footer">
    <div class="wrap footer-grid">
        <div>
            <a class="logo-wrap" href="<?php echo esc_url(home_url('/')); ?>">
                <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс" class="logo-img" width="42" height="42">
                <span class="logo-text"><?php echo $en ? 'MAREV STARS FC' : 'ФК МАРЕВ СТАРС'; ?><small><?php echo $en ? 'VARNA · BULGARIA' : 'ВАРНА · БЪЛГАРИЯ'; ?></small></span>
            </a>
            <p style="margin-top:12px;">
                <?php echo $en
                    ? 'Studentska Sports Ground (Zhechka Karamfilova Pitch) & ul. Fernando Magellan, Varna.'
                    : 'СК „Студентска“ (игрище „Жечка Карамфилова“) и ул. „Фернандо Магелан“, Варна.'; ?>
            </p>
        </div>
        <div class="footer-links">
            <strong style="color:#ffffff;"><?php echo $en ? 'Club & Shop' : 'Клуб и магазин'; ?></strong>
            <?php
            wp_nav_menu([
                'theme_location' => 'footer',
                'container'      => false,
                'menu_class'     => 'footer-links',
                'fallback_cb'    => false,
            ]);
            ?>
        </div>
        <div class="footer-links">
            <strong style="color:#ffffff;"><?php echo $en ? 'Contact' : 'Контакти'; ?></strong>
            <a href="tel:+359899173417">089 917 3417</a>
            <a href="mailto:support@marevstars.com">support@marevstars.com</a>
            <a href="https://www.facebook.com/marevstars/?locale=bg_BG" target="_blank" rel="noopener noreferrer">Facebook ↗</a>
            <a href="https://www.youtube.com/@marevstars" target="_blank" rel="noopener noreferrer">YouTube ↗</a>
        </div>
    </div>
    <div class="wrap" style="margin-top:24px;padding-top:16px;border-top:1px solid #1b3449;font-size:.8rem;">
        © <?php echo date('Y'); ?> <?php echo $en ? 'Marev Stars FC · Varna' : 'ФК Марев Старс · Варна'; ?>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
