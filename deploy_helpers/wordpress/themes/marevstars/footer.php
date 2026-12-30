<?php
$en = (marevstars_lang() === 'en');
$assets = get_template_directory_uri() . '/assets';
?>
<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-brand">
            <a class="logo-wrap" href="<?php echo esc_url(home_url('/')); ?>">
                <img src="<?php echo esc_url(marevstars_logo_url('sm')); ?>" alt="" class="logo-img" width="44" height="44" loading="lazy" decoding="async">
                <span class="logo-text"><?php echo $en ? 'MAREV STARS FC' : 'ФК МАРЕВ СТАРС'; ?><small><?php echo $en ? 'VARNA · BULGARIA' : 'ВАРНА · БЪЛГАРИЯ'; ?></small></span>
            </a>
            <p>
                <?php echo $en
                    ? 'Studentska Sports Ground (Zhechka Karamfilova Pitch) & ul. Fernando Magellan, Varna.'
                    : 'СК „Студентска“ (игрище „Жечка Карамфилова“) и ул. „Фернандо Магелан“, Варна.'; ?>
            </p>
            <p class="footer-legal-id">
                <?php echo $en
                    ? 'Association "Football Club Marev Stars" · UIC: 177117526<br>Seat: 4 Baucher St., Entr. B, Fl. 8, Apt. 44, 9000 Varna, Bulgaria'
                    : 'Сдружение „Футболен клуб Марев Старс“ · ЕИК: 177117526<br>Седалище: гр. Варна, п.к. 9000, р-н Приморски, ул. „Баучер“ № 4, вх. В, ет. 8, ап. 44'; ?>
            </p>
        </div>

        <nav class="footer-legal" aria-label="<?php echo $en ? 'Club & legal links' : 'Навигация и правна информация'; ?>">
            <strong><?php echo $en ? 'Club' : 'Клуб'; ?></strong>
            <?php
            wp_nav_menu([
                'theme_location' => 'footer',
                'container'      => false,
                'fallback_cb'    => false,
            ]);
            ?>
        </nav>

        <div class="footer-contact">
            <strong><?php echo $en ? 'Contact' : 'Връзка'; ?></strong>
            <a href="tel:+359899173417">089 917 3417</a>
            <a href="mailto:support@marevstars.com">support@marevstars.com</a>
            <div class="social-links" aria-label="<?php echo $en ? 'Social links' : 'Социални мрежи'; ?>">
                <a href="https://www.facebook.com/marevstars/?locale=bg_BG" target="_blank" rel="noopener noreferrer">Facebook ↗</a>
                <a href="https://www.youtube.com/@marevstars" target="_blank" rel="noopener noreferrer">YouTube ↗</a>
                <a href="https://g.page/r/CR97zvIPSIMBEBM/review" target="_blank" rel="noopener noreferrer" style="color:var(--gold);"><?php echo $en ? 'Google Review ★' : 'Google Отзив ★'; ?></a>
            </div>
        </div>

        <p class="copyright">© <?php echo max(2027, (int) date('Y')); ?> <?php echo $en ? 'Marev Stars FC · Varna' : 'ФК Марев Старс · Варна'; ?></p>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
