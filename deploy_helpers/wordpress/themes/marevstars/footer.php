<?php
$en = (marevstars_lang() === 'en');
$assets = get_template_directory_uri() . '/assets';
?>
<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-brand">
            <a class="logo-wrap" href="<?php echo esc_url(home_url('/')); ?>">
                <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="" class="logo-img" width="44" height="44">
                <span class="logo-text"><?php echo $en ? 'MAREV STARS FC' : 'ФК МАРЕВ СТАРС'; ?><small><?php echo $en ? 'VARNA · BULGARIA' : 'ВАРНА · БЪЛГАРИЯ'; ?></small></span>
            </a>
            <p>
                <?php echo $en
                    ? 'Studentska Sports Ground (Zhechka Karamfilova Pitch) & ul. Fernando Magellan, Varna.'
                    : 'СК „Студентска“ (игрище „Жечка Карамфилова“) и ул. „Фернандо Магелан“, Варна.'; ?>
            </p>
            <p class="footer-legal-id">
                <?php echo $en
                    ? 'Association "Football Club Marev Stars" · UIC: 177117526<br>Seat: 4 Baucher St., 9000 Varna, Bulgaria<br>Email: <a href="mailto:support@marevstars.com">support@marevstars.com</a>'
                    : 'Сдружение „Футболен клуб Марев Старс“ · ЕИК: 177117526<br>Седалище: гр. Варна, п.к. 9000, ул. „Баучер“ № 4<br>Имейл: <a href="mailto:support@marevstars.com">support@marevstars.com</a>'; ?>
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
            </div>
            <?php if (function_exists('ms_render_mypos_badge')) { ms_render_mypos_badge(true); } ?>
            <div class="card-schemes-row" aria-label="<?php echo $en ? 'Accepted payment methods' : 'Приемани методи за плащане'; ?>">
                <span class="card-scheme-badge scheme-visa" title="Visa"><span>VISA</span></span>
                <span class="card-scheme-badge scheme-mc" title="Mastercard"><span class="mc-dots" aria-hidden="true"><i></i><i></i></span><span>Mastercard</span></span>
                <span class="card-scheme-badge scheme-apple" title="Apple Pay"><svg class="scheme-svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M16.365 1.43c0 1.14-.493 2.27-1.177 3.08-.744.9-1.99 1.57-2.987 1.57-.12 0-.23-.02-.3-.03-.01-.06-.04-.22-.04-.39 0-1.15.572-2.27 1.206-2.98.804-.94 2.142-1.64 3.248-1.68.03.13.05.28.05.43zm4.565 15.71c-.03.07-.463 1.58-1.518 3.12-.945 1.34-1.94 2.71-3.43 2.71-1.517 0-1.9-.88-3.63-.88-1.698 0-2.302.91-3.67.91-1.377 0-2.332-1.26-3.428-2.8-1.287-1.82-2.323-4.63-2.323-7.28 0-4.28 2.797-6.55 5.552-6.55 1.448 0 2.675.95 3.6.95.865 0 2.222-1.01 3.902-1.01.613 0 2.886.06 4.374 2.19-.13.09-2.383 1.37-2.383 4.19 0 3.26 2.854 4.42 2.955 4.45z"/></svg><span>Apple Pay</span></span>
                <span class="card-scheme-badge scheme-gpay" title="Google Pay"><svg class="scheme-svg" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z"/></svg><span>Google Pay</span></span>
            </div>
        </div>

        <p class="copyright">© <?php echo date('Y'); ?> <?php echo $en ? 'Marev Stars FC · Varna' : 'ФК Марев Старс · Варна'; ?></p>
    </div>
</footer>
<?php wp_footer(); ?>
</body>
</html>
