<?php
/**
 * Idempotent WP-CLI seed script for Marev Stars FC.
 * Run via: wp eval-file seed_marevstars_wp.php --allow-root
 */

if (!defined('ABSPATH')) {
    exit(1);
}

echo "[seed] Starting Marev Stars WordPress seed...\n";

// 1. Setup Polylang languages (BG default + EN)
if (function_exists('PLL') && isset(PLL()->model)) {
    $model = PLL()->model;
    $existing_langs = wp_list_pluck($model->get_languages_list(), 'slug');
    if (!in_array('bg', $existing_langs, true)) {
        $model->add_language([
            'name'       => 'Български',
            'slug'       => 'bg',
            'locale'     => 'bg_BG',
            'rtl'        => 0,
            'flag'       => 'bg',
            'term_group' => 1,
        ]);
    }
    if (!in_array('en', $existing_langs, true)) {
        $model->add_language([
            'name'       => 'English',
            'slug'       => 'en',
            'locale'     => 'en_US',
            'rtl'        => 0,
            'flag'       => 'gb',
            'term_group' => 2,
        ]);
    }
    $pll_opts = get_option('polylang', []);
    if (is_array($pll_opts)) {
        $pll_opts['default_lang'] = 'bg';
        $pll_opts['rewrite'] = 1;
        $pll_opts['hide_default'] = 1;
        if (!isset($pll_opts['post_types']) || !is_array($pll_opts['post_types'])) {
            $pll_opts['post_types'] = [];
        }
        foreach (['post', 'page'] as $pt) {
            if (!in_array($pt, $pll_opts['post_types'], true)) {
                $pll_opts['post_types'][] = $pt;
            }
        }
        update_option('polylang', $pll_opts);
    }
    echo "[seed] Polylang languages ready (bg default, en).\n";
}

/**
 * Helper to create or update a page idempotently.
 */
function ms_upsert_page($slug, $title, $content, $lang = 'bg') {
    $existing = get_page_by_path($slug, OBJECT, 'page');
    $data = [
        'post_title'   => $title,
        'post_name'    => $slug,
        'post_content' => $content,
        'post_status'  => 'publish',
        'post_type'    => 'page',
        'post_author'  => 1,
    ];
    if ($existing) {
        $data['ID'] = $existing->ID;
        $id = wp_update_post($data);
    } else {
        $id = wp_insert_post($data);
    }
    if ($id && !is_wp_error($id) && function_exists('pll_set_post_language')) {
        pll_set_post_language($id, $lang);
    }
    return (int) $id;
}

function ms_link_translations($bg_id, $en_id) {
    if ($bg_id && $en_id && function_exists('pll_save_post_translations')) {
        pll_save_post_translations([
            'bg' => $bg_id,
            'en' => $en_id,
        ]);
    }
}

// 2. Bilingual Club Pages
$pages = [
    'home' => [
        'bg' => ['nachalo', 'Начало', '<!-- Фронт страницата се зарежда от front-page.php -->'],
        'en' => ['home', 'Home', '<!-- Front page rendered via front-page.php -->'],
    ],
    'training' => [
        'bg' => ['trenirovki', 'Тренировки и график', '[marevstars_schedule]'],
        'en' => ['training', 'Training & Schedule', '[marevstars_schedule]'],
    ],
    'players' => [
        'bg' => ['igrachi', 'Играчи', '[marevstars_players]'],
        'en' => ['players', 'Players', '[marevstars_players]'],
    ],
    'coaches' => [
        'bg' => ['trenyori', 'Треньори', '[marevstars_coaches]'],
        'en' => ['coaches', 'Coaches', '[marevstars_coaches]'],
    ],
    'fixtures' => [
        'bg' => ['programa-u15', 'Програма U15', '[marevstars_fixtures]'],
        'en' => ['u15-fixtures', 'U15 Fixtures', '[marevstars_fixtures]'],
    ],
    'news' => [
        'bg' => ['novini', 'Новини', ''],
        'en' => ['news', 'News', ''],
    ],
    'contact' => [
        'bg' => ['kontakti', 'Контакти', '[marevstars_contact]'],
        'en' => ['contact', 'Contact', '[marevstars_contact]'],
    ],
    'trial' => [
        'bg' => ['probna-trenirovka', 'Пробна тренировка', '[marevstars_free_trial]'],
        'en' => ['free-trial', 'Free Trial', '[marevstars_free_trial]'],
    ],
    'terms' => [
        'bg' => [
            'obshti-usloviya',
            'Общи условия и политика за плащания',
            '<p class="legal-updated">Последна актуализация: 13 декември 2026 г.</p><h2>1. Данни за клуба</h2><p>Сайтът и клубният портал се управляват от <strong>Сдружение „Футболен клуб Марев Старс“</strong>, ЕИК (БУЛСТАТ): <strong>177117526</strong>, седалище и адрес на управление: гр. Варна, п.к. 9000, р-н Приморски, ул. „Баучер“ № 4, вх. В, ет. 8, ап. 44, представлявано от Благовест Марев (Председател на УС), телефон: <a href="tel:+359899173417">+359 899 173 417</a>, имейл: <a href="mailto:support@marevstars.com">support@marevstars.com</a>.</p><h2>2. Профили и тренировки</h2><p>Профилите на родители и членове в портала се създават от администрацията и треньорския екип на клуба след записване. За непълнолетни състезатели записването, комуникацията и плащанията се извършват от родител или законен настойник.</p><h2>3. Месечна такса и плащане</h2><p>Стандартната месечна тренировъчна такса е <strong>65,00 € (EUR)</strong> (освен при приложен валиден промо код за отстъпка) и покрива участието в груповите тренировки за текущия календарен месец. Към момента месечната такса се заплаща <strong>в брой на терена</strong> при треньора на клуба.</p><h2>4. Политика за отказ и възстановяване на суми</h2><p>Груповите тренировки се провеждат по фиксиран седмичен график за конкретен календарен месец (услуга с определен период на изпълнение по чл. 57, т. 12 от ЗЗП). При отказ в 14-дневен срок от плащането, при условие че детето <strong>не е присъствало на нито една тренировка</strong> през съответния месец, както и при погрешно дублирано плащане, клубът възстановява <strong>100% от платената сума</strong>. След като детето започне посещения на тренировки за платения месец, таксата не подлежи на възстановяване, освен при документирано отсъствие по медицински причини над 14 дни (по преценка на клуба като кредит за следващ период). Всички одобрени суми се възстановяват в законоустановения срок до <strong>14 календарни дни</strong>.</p><h2>5. Авторски права и промени</h2><p>Всички текстове, снимки и материали в сайта са за лично, нетърговско ползване. Клубът си запазва правото да актуализира графика и тези условия при необходимост, като актуалната версия е достъпна на тази страница.</p><h2>6. Контакти, рекламации и потребителски спорове</h2><p>За въпроси, откази, сигнали за дублирано плащане или заявки за възстановяване се свържете с нас на <a href="tel:+359899173417">+359 899 173 417</a>, имейл <a href="mailto:support@marevstars.com">support@marevstars.com</a> или чрез <a href="/kontakti/">Контакти</a>. При нерешен спор потребителите имат право да подадат жалба чрез <a href="https://kzp.bg/" target="_blank" rel="noopener noreferrer">Комисията за защита на потребителите (КЗП)</a>.</p>',
        ],
        'en' => [
            'terms',
            'Terms, Payments & Refund Policy',
            '<p class="legal-updated">Last updated: December 13, 2026</p><h2>1. Club identification</h2><p>Operated by <strong>Association "Football Club Marev Stars"</strong>, UIC (EIK): <strong>177117526</strong>, registered seat: 4 Baucher St., Entr. B, Fl. 8, Apt. 44, Primorski District, 9000 Varna, Bulgaria, represented by Blagovest Marev (Chairman), phone: <a href="tel:+359899173417">+359 899 173 417</a>, email: <a href="mailto:support@marevstars.com">support@marevstars.com</a>.</p><h2>2. Training &amp; club portal accounts</h2><p>Member and parent accounts are created by the club administration after enrollment. For minors, registration, communication, and fee payments must be carried out by a parent or legal guardian.</p><h2>3. Monthly Fee &amp; Payment</h2><p>The standard monthly training fee is <strong>65.00 EUR</strong> (unless a valid promo code discount applies) and covers access to scheduled group sessions for the current calendar month. At this time, the monthly fee is paid <strong>in cash on the pitch</strong> to the club coach.</p><h2>4. Cancellation &amp; refund policy</h2><p>Group training sessions run on a fixed schedule for a specific calendar month (time-bound sports/leisure service under Art. 57(12) of the Bulgarian Consumer Protection Act). A <strong>100% refund</strong> is available within 14 days of payment provided the player has <strong>not attended any training session</strong> during the paid month, or in the event of an accidental duplicate or erroneous payment. Once the player attends a session in the paid month, the fee is non-refundable except for documented medical absence over 14 days (credited at club discretion). Approved refunds are completed within <strong>14 calendar days</strong>.</p><h2>5. Content &amp; updates</h2><p>All texts, photos, and club materials are intended for personal, non-commercial use. The active version of these terms is always published on this page.</p><h2>6. Contact &amp; consumer disputes</h2><p>For questions or refund requests contact <a href="tel:+359899173417">+359 899 173 417</a>, email <a href="mailto:support@marevstars.com">support@marevstars.com</a>, or use the <a href="/en/contact/">Contact page</a>. Consumers can also reach the <a href="https://kzp.bg/" target="_blank" rel="noopener noreferrer">Commission for Consumer Protection (KZP)</a>.</p>',
        ],
    ],
    'privacy' => [
        'bg' => [
            'poveritelnost',
            'Политика за поверителност (GDPR)',
            '<p class="legal-updated">Последна актуализация: 13 декември 2026 г.</p><h2>1. Администратор на лични данни</h2><p><strong>Сдружение „Футболен клуб Марев Старс“</strong>, ЕИК (БУЛСТАТ): <strong>177117526</strong>, седалище и адрес на управление: гр. Варна, п.к. 9000, р-н Приморски, ул. „Баучер“ № 4, вх. В, ет. 8, ап. 44, представлявано от Благовест Марев, телефон: <a href="tel:+359899173417">+359 899 173 417</a>, имейл: <a href="mailto:support@marevstars.com">support@marevstars.com</a>.</p><h2>2. Какви лични данни обработваме</h2><p>За целите на обучението в школата, защитения вход с двуфакторно потвърждение (2FA) и отчитането на месечните такси обработваме: имена на родителя/члена, име на детето, възрастова група, имейл адрес, телефон за връзка и данни за отчетени такси (номер, месец, сума, статус и дата).</p><h2>3. Цел и основание за обработка</h2><p>Данните се използват единствено за администриране на тренировките (договорно/членско основание), изпращане на кодове за сигурен вход, електронни разписки и спазване на законовите счетоводни изисквания.</p><h2>4. Данни на деца</h2><p>Тренировките са предназначени за деца и юноши от 7 до 16 години. Предоставянето на данни и управлението на профила се извършва единствено от родител или законен настойник.</p><h2>5. Споделяне, сигурност и срок на съхранение</h2><p>Не продаваме лични данни и не ги използваме за маркетинг. Достъп имат само упълномощените треньори и администратори на клуба, както и техническите доставчици за доставка на имейли и защита от ботове (Cloudflare Turnstile). Профилните данни се съхраняват за срока на активното участие в школата, а отчетните и счетоводни записи - до 5 години съгласно Закона за счетоводството и ДОПК.</p><h2>6. Вашите права по GDPR</h2><p>Можете да поискате достъп, корекция, преносимост или изтриване на личните си данни на телефон <a href="tel:+359899173417">+359 899 173 417</a> или имейл <a href="mailto:support@marevstars.com">support@marevstars.com</a>. Имате право на жалба до <a href="https://cpdp.bg/" target="_blank" rel="noopener noreferrer">Комисията за защита на личните данни (КЗЛД)</a>.</p>',
        ],
        'en' => [
            'privacy',
            'Privacy policy (GDPR)',
            '<p class="legal-updated">Last updated: December 13, 2026</p><h2>1. Data controller</h2><p><strong>Association "Football Club Marev Stars"</strong>, UIC (EIK): <strong>177117526</strong>, registered seat: 4 Baucher St., Entr. B, Fl. 8, Apt. 44, Primorski District, 9000 Varna, Bulgaria, represented by Blagovest Marev, phone: <a href="tel:+359899173417">+359 899 173 417</a>, email: <a href="mailto:support@marevstars.com">support@marevstars.com</a>.</p><h2>2. What personal data we collect</h2><p>For club enrollment, 2FA portal login, and fee tracking, we process: parent/member name, child name, age group, email address, phone number, and fee records (record number, billing month, amount, status, timestamp).</p><h2>3. Purpose &amp; legal basis</h2><p>Data is processed strictly to organize youth football training, secure account login via 2-step email verification, issue fee confirmations, and comply with Bulgarian accounting laws.</p><h2>4. Children\'s data</h2><p>Because training is for children aged 7-16, all portal profiles and fee records are managed strictly by a parent or legal guardian.</p><h2>5. Sharing, security &amp; retention period</h2><p>We do not sell personal data or share it for marketing. Access is restricted to authorized coaches/administrators and essential email and bot-protection providers (Cloudflare Turnstile). Account records are retained during active club membership, and accounting records are kept up to 5 years under Bulgarian accounting legislation.</p><h2>6. Your GDPR rights</h2><p>You may request access, correction, portability, or deletion of personal data via <a href="tel:+359899173417">+359 899 173 417</a> or <a href="mailto:support@marevstars.com">support@marevstars.com</a>, or file a complaint with the <a href="https://cpdp.bg/" target="_blank" rel="noopener noreferrer">Commission for Personal Data Protection (CPDP)</a>.</p>',
        ],
    ],
    'cookies' => [
        'bg' => [
            'biskvitki',
            'Политика за бисквитките',
            '<p class="legal-updated">Последна актуализация: 13 декември 2026 г.</p><h2>1. Какво са бисквитките</h2><p>Бисквитките са малки текстови файлове, които браузърът запазва, за да може даден сайт да работи правилно или да запомни настройки като избрания език (BG/EN).</p><h2>2. Какво използва сайтът</h2><p>Сайтът не използва рекламни, аналитични или маркетингови бисквитки. Използват се единствено строго необходими технически бисквитки за избрания език (BG/EN), избрания месец за такса, защита срещу автоматизирани атаки при вход и плащане (Cloudflare Turnstile) и за сигурност на сесията в портала на членовете и екипа (включително двуфакторна защита и „Запомни ме“).</p><h2>3. Вашият избор</h2><p>Можете да управлявате или изтривате бисквитки от настройките на браузъра си. Имайте предвид, че блокирането на необходими технически бисквитки може да попречи на достъпа до защитени части на сайта.</p><h2>4. Промени</h2><p>Ако в бъдеще добавим услуги, които използват незадължителни бисквитки, ще актуализираме тази страница и ще поискаме съгласие, когато това е необходимо.</p>',
        ],
        'en' => [
            'cookies',
            'Cookies Policy',
            '<p class="legal-updated">Last updated: December 13, 2026</p><h2>1. What are cookies?</h2><p>Cookies are small text files saved by your browser so a website can work properly or remember preferences such as your chosen language (BG/EN).</p><h2>2. Cookies we use</h2><p>This website does not use advertising, analytics, or marketing cookies. Only strictly necessary technical cookies are used to remember your selected language (BG/EN), selected fee month, bot protection at login and checkout (Cloudflare Turnstile), and keep member and staff portal sessions (including 2-step verification and "Remember me") secure.</p><h2>3. Your choice</h2><p>You can manage or delete cookies in your browser settings at any time.</p><h2>4. Updates</h2><p>If we introduce optional cookies in the future, we will update this page accordingly.</p>',
        ],
    ],
];

$created_ids = [];
foreach ($pages as $key => $pair) {
    $bg_id = ms_upsert_page($pair['bg'][0], $pair['bg'][1], $pair['bg'][2], 'bg');
    $en_id = ms_upsert_page($pair['en'][0], $pair['en'][1], $pair['en'][2], 'en');
    ms_link_translations($bg_id, $en_id);
    $created_ids[$key] = ['bg' => $bg_id, 'en' => $en_id];
}

// 3. WooCommerce Core Pages (BG + EN translations)
$shop_bg     = ms_upsert_page('magazin', 'Магазин', '', 'bg');
$shop_en     = ms_upsert_page('shop', 'Shop', '', 'en');
ms_link_translations($shop_bg, $shop_en);

$cart_bg     = ms_upsert_page('kolichka', 'Количка', '[woocommerce_cart]', 'bg');
$cart_en     = ms_upsert_page('cart', 'Cart', '[woocommerce_cart]', 'en');
ms_link_translations($cart_bg, $cart_en);

$checkout_bg = ms_upsert_page('porachka', 'Поръчка', '[woocommerce_checkout]', 'bg');
$checkout_en = ms_upsert_page('checkout', 'Checkout', '[woocommerce_checkout]', 'en');
ms_link_translations($checkout_bg, $checkout_en);

$account_bg  = ms_upsert_page('moyat-profil', 'Моят профил', '[woocommerce_my_account]', 'bg');
$account_en  = ms_upsert_page('my-account', 'My Account', '[woocommerce_my_account]', 'en');
ms_link_translations($account_bg, $account_en);

$admin_bg    = ms_upsert_page('admin-portal', 'Админ панел', '[marevstars_admin_portal]', 'bg');
$admin_en    = ms_upsert_page('admin-panel', 'Admin Panel', '[marevstars_admin_portal]', 'en');
ms_link_translations($admin_bg, $admin_en);

update_option('show_on_front', 'page');
update_option('page_on_front', $created_ids['home']['bg']);
update_option('page_for_posts', $created_ids['news']['bg']);

update_option('woocommerce_shop_page_id', $shop_bg);
update_option('woocommerce_cart_page_id', $cart_bg);
update_option('woocommerce_checkout_page_id', $checkout_bg);
update_option('woocommerce_myaccount_page_id', $account_bg);
update_option('woocommerce_terms_page_id', $created_ids['terms']['bg']);

echo "[seed] Pages & translations linked.\n";

// 4. WooCommerce Store Settings & Cash Gateway
update_option('woocommerce_coming_soon', 'no');
update_option('woocommerce_store_pages_only', 'no');
update_option('woocommerce_currency', 'EUR');
update_option('woocommerce_currency_pos', 'right_space');
update_option('woocommerce_price_thousand_sep', ' ');
update_option('woocommerce_price_decimal_sep', ',');
update_option('woocommerce_default_country', 'BG');
update_option('woocommerce_enable_myaccount_registration', 'no');
update_option('woocommerce_enable_signup_and_login_from_checkout', 'no');
update_option('woocommerce_cod_settings', [
    'enabled'            => 'yes',
    'title'              => 'Плащане в брой на терена',
    'description'        => 'Заплащане директно на треньора на терена (65,00 € месечна тренировъчна такса).',
    'instructions'       => 'Таксата се отчита в брой на Благовест Марев преди тренировка.',
    'enable_for_methods' => [],
    'enable_for_virtual' => 'yes',
]);

// Email Branding: Plain white card, NO header logo/blue box, NO WooCommerce congrats/app promos
update_option('admin_email', 'support@marevstars.com');
update_option('new_admin_email', 'support@marevstars.com');
update_option('woocommerce_email_from_name', 'Marev Stars FC');
update_option('woocommerce_email_from_address', 'support@marevstars.com');
update_option('woocommerce_email_header_image', '');
update_option('woocommerce_email_footer_text', 'Marev Stars FC · Varna, Bulgaria · support@marevstars.com · +359 899 173 417');
update_option('woocommerce_email_base_color', '#144d7e');
update_option('woocommerce_email_background_color', '#ffffff');
update_option('woocommerce_email_body_background_color', '#ffffff');
update_option('woocommerce_email_text_color', '#111827');
update_option('woocommerce_feature_email_improvements_enabled', 'no');

foreach (['woocommerce_new_order_settings', 'woocommerce_customer_processing_order_settings', 'woocommerce_customer_completed_order_settings', 'woocommerce_customer_on_hold_order_settings'] as $em_opt_key) {
    $em_opt = get_option($em_opt_key, []);
    if (!is_array($em_opt)) $em_opt = [];
    $em_opt['additional_content'] = '';
    if ($em_opt_key === 'woocommerce_new_order_settings') {
        $em_opt['recipient'] = 'support@marevstars.com';
    }
    update_option($em_opt_key, $em_opt);
}

// Helper to sideload club asset image into Media Library once
function ms_attach_theme_image($filename) {
    $existing = get_posts([
        'post_type'      => 'attachment',
        'meta_key'       => '_ms_asset_file',
        'meta_value'     => $filename,
        'posts_per_page' => 1,
        'fields'         => 'ids',
    ]);
    if (!empty($existing)) {
        return (int) $existing[0];
    }
    $src = get_template_directory() . '/assets/' . $filename;
    if (!file_exists($src)) {
        return 0;
    }
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $upload_dir = wp_upload_dir();
    $dest = trailingslashit($upload_dir['path']) . wp_unique_filename($upload_dir['path'], $filename);
    if (!@copy($src, $dest)) {
        return 0;
    }
    $filetype = wp_check_filetype(basename($dest), null);
    $attach_id = wp_insert_attachment([
        'guid'           => trailingslashit($upload_dir['url']) . basename($dest),
        'post_mime_type' => $filetype['type'],
        'post_title'     => pathinfo($filename, PATHINFO_FILENAME),
        'post_content'   => '',
        'post_status'    => 'inherit',
    ], $dest);
    if (!is_wp_error($attach_id) && $attach_id) {
        $meta = wp_generate_attachment_metadata($attach_id, $dest);
        wp_update_attachment_metadata($attach_id, $meta);
        update_post_meta($attach_id, '_ms_asset_file', $filename);
        return (int) $attach_id;
    }
    return 0;
}

if (class_exists('WC_Product_Simple') && class_exists('WC_Product_Variable')) {
    // Product 1: Monthly Training Fee 65 EUR (virtual, NO crest/logo icon)
    $existing_fee_id = wc_get_product_id_by_sku('MS-FEE-65');
    if (!$existing_fee_id) {
        $fee = new WC_Product_Simple();
        $fee->set_name('Месечна тренировъчна такса');
        $fee->set_slug('mesechna-taksa-65');
        $fee->set_sku('MS-FEE-65');
        $fee->set_regular_price('65');
        $fee->set_virtual(true);
        $fee->set_sold_individually(true);
        $fee->set_menu_order(1);
        $fee->set_short_description('Месечна такса за тренировки във ФК Марев Старс (групи 7-12 и 13-16 г.).');
        $fee->set_description('Стандартна месечна тренировъчна такса за избрания календарен месец. Моля посочете трите имена на детето и възрастовата група в бележката към поръчката.');
        $fee->set_status('publish');
        $fee_id = $fee->save();
        if (function_exists('pll_set_post_language')) {
            pll_set_post_language($fee_id, 'bg');
        }
    } else {
        wp_update_post([
            'ID'         => $existing_fee_id,
            'post_title' => 'Месечна тренировъчна такса',
        ]);
        delete_post_thumbnail($existing_fee_id);
        delete_post_meta($existing_fee_id, '_thumbnail_id');
    }

    // Unpublish Kits & Tracksuits for now (only Monthly Fee is active)
    foreach (['MS-KIT-HOME', 'MS-TRACK-01'] as $hide_sku) {
        $pid = wc_get_product_id_by_sku($hide_sku);
        if ($pid) {
            wp_update_post([
                'ID'          => $pid,
                'post_status' => 'draft',
            ]);
        }
    }

    // Ensure at least one Bulgaria shipping/pickup method exists cleanly in WooCommerce
    if (class_exists('WC_Shipping_Zones') && class_exists('WC_Shipping_Zone') && empty(WC_Shipping_Zones::get_zones())) {
        $zone = new WC_Shipping_Zone();
        $zone->set_zone_name('България');
        $zone->set_zone_order(1);
        $zone->add_location('BG', 'country');
        $zone->save();
        $instance_id = $zone->add_shipping_method('local_pickup');
        if ($instance_id) {
            update_option('woocommerce_local_pickup_' . $instance_id . '_settings', [
                'title'      => 'Взимане от терена при тренировка',
                'tax_status' => 'none',
                'cost'       => '0',
            ]);
        }
    }
    echo "[seed] WooCommerce fee ready (no kits, no crest icon).\n";
}

// 5. Idempotently upsert BFU U15 (2026/27) & U14 (2025/26) Fixtures
$ms_upsert_fixture = function ($age_group, $season, $round, $date, $title, $venue, $score) {
    $existing = get_posts([
        'post_type'      => 'club_fixture',
        'posts_per_page' => 1,
        'post_status'    => 'any',
        'fields'         => 'ids',
        'meta_query'     => [
            ['key' => '_ms_round', 'value' => (string) $round],
            $age_group === 'u15'
                ? [
                    'relation' => 'OR',
                    ['key' => '_ms_age_group', 'value' => 'u15'],
                    ['key' => '_ms_age_group', 'compare' => 'NOT EXISTS'],
                ]
                : ['key' => '_ms_age_group', 'value' => $age_group],
        ],
    ]);
    if (!empty($existing)) {
        $fid = (int) $existing[0];
        wp_update_post(['ID' => $fid, 'post_title' => $title]);
    } else {
        $fid = wp_insert_post([
            'post_type'   => 'club_fixture',
            'post_status' => 'publish',
            'post_title'  => $title,
            'post_author' => 1,
        ]);
    }
    if ($fid && !is_wp_error($fid)) {
        update_post_meta($fid, '_ms_age_group', $age_group);
        update_post_meta($fid, '_ms_season', $season);
        update_post_meta($fid, '_ms_round', $round);
        update_post_meta($fid, '_ms_date', $date);
        update_post_meta($fid, '_ms_venue', $venue);
        update_post_meta($fid, '_ms_score', $score);
    }
};

$fixtures_u15_2627 = [
    [1, '2026-09-13 10:00', 'ДФК „Юнак“ (U15) - ФК Марев Старс (U15)', 'Стадион „Цоньо Василев“', '3 : 0'],
    [2, '2026-09-20 13:00', 'ФК Марев Старс (U15) - ФК „Волов - Шумен 2007“ (U15)', 'Спортпалас', '0 : 1'],
    [3, '2026-09-27 10:00', 'ФК Фратрия (U15) - ФК Марев Старс (U15)', 'Градски стадион Суворово', '6 : 0'],
    [4, '2026-10-04 10:00', 'ФК Марев Старс (U15) - ПФК Черно море (U15)', 'Спортпалас', '0 : 2'],
    [5, '2026-10-11 10:00', 'ФК Добруджа 1919 (U15) - ФК Марев Старс (U15)', 'Дружба Изкуствен', '5 : 1'],
    [6, '2026-10-18 13:00', 'ФК Марев Старс (U15) - ФК Дунав от Русе (U15)', 'Спортпалас', '0 : 2'],
    [7, '2026-11-18 16:00', 'ПФК Лудогорец 1945 (U15) - ФК Марев Старс (U15)', 'Стадион „Гнездо на орли“', '5 : 1'],
    [8, '2027-03-07 12:00', 'ФК Марев Старс (U15) - ФК Аксаково (U15)', 'Спортпалас', 'Отложен · 07.03'],
    [9, '2026-11-08 13:00', 'ФК „Светкавица - 2014“ (U15) - ФК Марев Старс (U15)', 'Стадион „Неделчо Камов“', '4 : 0'],
    [10, '2026-11-15 09:00', 'ФК Марев Старс (U15) - ФК Спартак 1918 (U15)', 'Спортпалас', '1 : 0'],
    [11, '2026-11-22 10:00', 'ФК Олимпик (U15) - ФК Марев Старс (U15)', 'Спортпалас', '0 : 2'],
    [12, '2027-03-14 10:00', 'ФК Марев Старс (U15) - ДФК „Юнак“ (U15)', 'Спортпалас', ''],
    [13, '2027-03-21 10:00', 'ФК „Волов - Шумен 2007“ (U15) - ФК Марев Старс (U15)', 'Шумен', ''],
    [14, '2027-03-28 10:00', 'ФК Марев Старс (U15) - ФК Фратрия (U15)', 'Спортпалас', ''],
    [15, '2027-04-04 10:00', 'ПФК Черно море (U15) - ФК Марев Старс (U15)', 'Варна', ''],
    [16, '2027-04-11 10:00', 'ФК Марев Старс (U15) - ФК Добруджа 1919 (U15)', 'Спортпалас', ''],
    [17, '2027-04-18 11:00', 'ФК Дунав от Русе (U15) - ФК Марев Старс (U15)', 'Русе', ''],
    [18, '2027-04-25 10:00', 'ФК Марев Старс (U15) - ПФК Лудогорец 1945 (U15)', 'Спортпалас', ''],
    [19, '2027-05-09 10:00', 'ФК Аксаково (U15) - ФК Марев Старс (U15)', 'Аксаково', ''],
    [20, '2027-05-16 12:30', 'ФК Марев Старс (U15) - ФК „Светкавица - 2014“ (U15)', 'Спортпалас', ''],
    [21, '2027-05-23 10:00', 'ФК Спартак 1918 (U15) - ФК Марев Старс (U15)', 'Стадион „Локомотив“', ''],
    [22, '2027-05-30 12:30', 'ФК Марев Старс (U15) - ФК Олимпик (U15)', 'Спортпалас', ''],
];
foreach ($fixtures_u15_2627 as $f) {
    $ms_upsert_fixture('u15', '2026/27', $f[0], $f[1], $f[2], $f[3], $f[4]);
}

$fixtures_u14_2526 = [
    [1, '2025-09-13 15:00', 'ФК Спартак 1918 (U14) - ФК Марев Старс (U14)', 'Стадион „Локомотив“', '2 : 0'],
    [2, '2025-12-06 14:00', 'ФК Марев Старс (U14) - ФК Добруджа 1919 (U14)', 'Спортпалас', '1 : 0'],
    [3, '2025-09-27 13:00', 'ФК „Волов - Шумен 2007“ (U14) - ФК Марев Старс (U14)', 'Стадион „Панайот Волов“', '6 : 1'],
    [4, '2025-10-04 13:00', 'ФК Марев Старс (U14) - МФК Спартак 2012 (U14)', 'Спортпалас', '0 : 0'],
    [5, '2025-10-11 10:00', 'ФК Атлетик-Провадия (U14) - ФК Марев Старс (U14)', 'Провадия', '1 : 10'],
    [6, '2025-10-18 13:00', 'ФК Марев Старс (U14) - ДФК „Юнак“ (U14)', 'Спортпалас', '0 : 2'],
    [7, '2025-12-07 14:00', 'ФК Рилци (U14) - ФК Марев Старс (U14)', 'Стадион „Рилци“', '1 : 3'],
    [8, '2025-10-25 15:00', 'ФК Марев Старс (U14) - ПФК Черно море (U14)', 'Спортпалас', '2 : 5'],
    [9, '2025-10-31 11:00', 'ПФК Лудогорец 1945 (U14) - ФК Марев Старс (U14)', 'Стадион „Гнездо на орли“', '4 : 0'],
    [10, '2025-11-08 13:00', 'ФК Марев Старс (U14) - ФК Реал Омуртаг (U14)', 'Спортпалас', 'Отказал се'],
    [11, '2025-11-16 13:00', 'ФК Олимпик (U14) - ФК Марев Старс (U14)', 'Спортпалас', '0 : 4'],
    [12, '2025-11-23 14:30', 'ФК Марев Старс (U14) - ФК „Светкавица - 2014“ (U14)', 'Спортпалас', '1 : 1'],
    [13, '2026-02-28 11:00', 'ФК Дунав от Русе (U14) - ФК Марев Старс (U14)', 'Стадион „Дунав“', '3 : 0'],
    [14, '2026-03-07 10:00', 'ФК Марев Старс (U14) - ФК Спартак 1918 (U14)', 'Спортпалас', '0 : 2'],
    [15, '2026-03-14 11:00', 'ФК Добруджа 1919 (U14) - ФК Марев Старс (U14)', 'Дружба Изкуствен', '0 : 0'],
    [16, '2026-03-21 16:00', 'ФК Марев Старс (U14) - ФК „Волов - Шумен 2007“ (U14)', 'Спортпалас', '2 : 2'],
    [17, '2026-03-28 10:00', 'МФК Спартак 2012 (U14) - ФК Марев Старс (U14)', 'Варна', '0 : 3 (сл.)'],
    [18, '2026-04-03 15:00', 'ФК Марев Старс (U14) - ФК Атлетик-Провадия (U14)', 'Спортпалас', '8 : 0'],
    [19, '2026-05-20 12:00', 'ДФК „Юнак“ (U14) - ФК Марев Старс (U14)', 'Стадион „Цоньо Василев“', '1 : 1'],
    [20, '2026-04-26 10:00', 'ФК Марев Старс (U14) - ФК Рилци (U14)', 'Спортпалас', '3 : 3'],
    [21, '2026-05-01 11:00', 'ПФК Черно море (U14) - ФК Марев Старс (U14)', 'Стадион „Корабостроител“', '3 : 0'],
    [22, '2026-05-06 11:00', 'ФК Марев Старс (U14) - ПФК Лудогорец 1945 (U14)', 'Спортпалас', '0 : 1'],
    [23, '2026-05-09 10:00', 'ФК Реал Омуртаг (U14) - ФК Марев Старс (U14)', 'Омуртаг', 'Отказал се'],
    [24, '2026-05-16 12:00', 'ФК Марев Старс (U14) - ФК Олимпик (U14)', 'Спортпалас', '4 : 1'],
    [25, '2026-05-23 11:00', 'ФК „Светкавица - 2014“ (U14) - ФК Марев Старс (U14)', 'Стадион „Неделчо Камов“', '1 : 1'],
    [26, '2026-05-30 12:30', 'ФК Марев Старс (U14) - ФК Дунав от Русе (U14)', 'Спортпалас', '2 : 2'],
];
foreach ($fixtures_u14_2526 as $f) {
    $ms_upsert_fixture('u14', '2025/26', $f[0], $f[1], $f[2], $f[3], $f[4]);
}
echo "[seed] U15 (2026/27) & U14 (2025/26) fixtures synced.\n";

// 5b. Remove old imageless synthetic starters & idempotently sync recent public Facebook posts (last month)
foreach (get_posts(['post_type' => 'post', 'post_status' => 'publish', 'name' => 'hello-world', 'posts_per_page' => 5]) as $hw) {
    wp_trash_post($hw->ID);
}
$old_starter_titles = [
    'Две поредни победи за ФК Марев Старс U15 срещу Спартак 1918 и Олимпик',
    'Прием за нови деца (7-16 г.) с безплатна първа тренировка',
];
foreach (get_posts(['post_type' => 'post', 'post_status' => ['publish', 'draft'], 'posts_per_page' => 20]) as $sp) {
    if (in_array($sp->post_title, $old_starter_titles, true) && !get_post_meta($sp->ID, '_ms_fb_id', true)) {
        wp_trash_post($sp->ID);
    }
}

if (function_exists('ms_upsert_facebook_news_post')) {
    $fb_recent_posts = [
        [
            'fb_id'        => 'fb_1828938542566061',
            'title'        => 'Маревстарс 2016г ❤️❤️❤️⚽⚽⚽',
            'message'      => 'Маревстарс 2016г ❤️❤️❤️⚽⚽⚽',
            'fb_url'       => 'https://www.facebook.com/marevstars/posts/pfbid0bxq6cdTqfEexvpHH1r8cETwX8VoCwcTWv8uSXH2iWYzV74mekfMHK7LrAaJsjof9l',
            'asset_image'  => 'fb-2026-12-14.jpg',
            'created_time' => '2026-12-14 17:30:00',
            'category'     => 'Facebook',
            'is_video'     => false,
        ],
        [
            'fb_id'        => 'fb_reel_2343606609759437',
            'title'        => 'Видео от тренировка и турнир · 09.12.2026',
            'message'      => 'Кратко видео от заниманията и срещите на Детски Футболен Клуб Звездите на Марев - Marev Stars във Варна.',
            'fb_url'       => 'https://www.facebook.com/reel/2343606609759437/',
            'asset_image'  => 'fb-2026-12-09.jpg',
            'created_time' => '2026-12-09 11:37:00',
            'category'     => 'Видео',
            'is_video'     => true,
        ],
        [
            'fb_id'        => 'fb_reel_1180657444427053',
            'title'        => 'Marevstars ❤️❤️❤️⚽⚽⚽',
            'message'      => 'Marevstars ❤️❤️❤️⚽⚽⚽ - видео публикация на Детски Футболен Клуб Звездите на Марев.',
            'fb_url'       => 'https://www.facebook.com/reel/1180657444427053/',
            'asset_image'  => 'fb-2026-12-08.jpg',
            'created_time' => '2026-12-08 10:25:00',
            'category'     => 'Видео',
            'is_video'     => true,
        ],
        [
            'fb_id'        => 'fb_1817582867034962',
            'title'        => 'Отборът на Марев Старс проведе двустранна игра, въпреки снеговалежа',
            'message'      => 'Отборът на ФК Марев Старс проведе двустранна игра на спортен комплекс „Жечка“, въпреки снеговалежа. (Спортен кадър: Варна Спорт, 05.12.2026 г.)',
            'fb_url'       => 'https://www.facebook.com/marevstars/posts/pfbid0iAMEop3urRuQwtBddU51PVDnYgRiw8PYm4o1EUE3wmyZt6Ujs85JfvFx1RP7Z8ngl',
            'asset_image'  => 'fb-2026-12-05.jpg',
            'created_time' => '2026-12-05 14:50:00',
            'category'     => 'Facebook',
            'is_video'     => false,
        ],
    ];
    foreach ($fb_recent_posts as $fb_item) {
        ms_upsert_facebook_news_post($fb_item);
    }

    // 5c. Idempotently sync all 25 YouTube videos from @marevstars published in the past 2 years (Dec 2024 - Dec 2026)
    $yt_videos_2y = [
        ['0iSHqGD3zI4', 'Friday', '2025-09-06 12:46:06'],
        ['FAOM-VxwfTM', '30 август 2025 г.', '2025-08-29 21:43:11'],
        ['lM-lDdo4HxQ', 'Ticha Cup - Varna - 2025', '2025-08-26 05:08:53'],
        ['98ksqLJiyiM', '24 август 2025 г.', '2025-08-24 04:06:15'],
        ['6-3Tc0QAozk', '21 август 2025 г.', '2025-08-21 19:21:36'],
        ['lsZ0E2Nh7ns', '„Si no haces lo que puedes, estás perdiendo tiempo”', '2025-08-14 03:37:22'],
        ['P4lh7r7B44Q', '23 юли 2025 г. Марев Старс', '2025-07-27 04:06:44'],
        ['nwbNBk7AVwY', 'Футбол 9, U12, Дунав Русе - Марев Старс, 18 май 2025 г.', '2025-05-18 13:37:49'],
        ['rZTRuWOv7dA', 'БФС кръг, Черноморец Балчик - Марев Старс, 15.05.2025 (highlights)', '2025-05-16 03:50:01'],
        ['pG3jtfcIYmE', 'U14, Черноморец Балчик - Марев Старс, 15.05.2025', '2025-05-15 18:34:51'],
        ['nQaoUpW43NY', '4 май 2025 г.', '2025-05-04 20:52:02'],
        ['bwIBkGH680c', 'Футбол 11, гр. Обзор, 3 май 2025 г.', '2025-05-04 17:24:36'],
        ['_89zL8-oA_Y', 'U12, Ф9, 27 април 2025 г. · ФК Марев Старс', '2025-04-27 17:16:12'],
        ['J5p7X9ygT1I', 'Тренировка с Тодор Марев, 18 април 2025 г.', '2025-04-18 21:05:15'],
        ['VJ-JAF4RZp4', 'U12 Marev Stars - Ludogorets, Football 9', '2025-04-14 03:57:00'],
        ['NZ9axQ7a0x4', 'U14, Марев Старс - Фратрия, 12 април 2025 г.', '2025-04-12 15:00:00'],
        ['RFHtqOQ9AE0', '29 март 2025 г.', '2025-03-29 15:00:00'],
        ['Dfw6QiczlYE', 'U12, Футбол 9, Марев Старс - Добруджа, 23 март 2025 г.', '2025-03-23 15:00:00'],
        ['LDzbM2S3BS8', 'Футбол 11 ЗГ Варна U14 (кръг 14, Спортпалас): Марев Старс - Атлетик Шумен', '2025-03-15 12:00:00'],
        ['dvf2x1jtJzg', 'Търговище, Футбол 11, 8 март 2025 г.', '2025-03-08 15:00:00'],
        ['6oI7IrSlsJ4', '1 март 2025 г. · Варна, Ф11, Марев Старс - Гранд Про', '2025-03-01 15:00:00'],
        ['-nMPFQa1OXQ', '14 февруари 2025 г.', '2025-02-14 15:00:00'],
        ['5AafzSnfkw4', '2 февруари 2025 г.', '2025-02-02 15:00:00'],
        ['c5N6ufIjx74', '19 декември 2024 г.', '2024-12-19 18:38:15'],
        ['vV9BJPw_QWs', 'Детски Футболен Клуб Звездите на Марев - Marev Stars', '2024-12-12 07:52:54'],
    ];
    foreach ($yt_videos_2y as $yv) {
        ms_upsert_facebook_news_post([
            'yt_id'        => $yv[0],
            'yt_url'       => 'https://www.youtube.com/watch?v=' . $yv[0],
            'title'        => $yv[1],
            'message'      => $yv[1] . ' - видео от официалния YouTube канал на ФК Марев Старс (@marevstars).',
            'image_url'    => 'https://i.ytimg.com/vi/' . $yv[0] . '/hqdefault.jpg',
            'created_time' => $yv[2],
            'category'     => 'YouTube',
            'is_video'     => true,
        ]);
    }
    echo "[seed] Recent Facebook (" . count($fb_recent_posts) . ") & YouTube 2-year videos (" . count($yt_videos_2y) . ") synced.\n";
}

// 6. Create Primary & Footer Navigation Menus (BG & EN)
function ms_build_menu($menu_name, $items) {
    $menu_obj = wp_get_nav_menu_object($menu_name);
    if ($menu_obj) {
        wp_delete_nav_menu($menu_obj->term_id);
    }
    $menu_id = wp_create_nav_menu($menu_name);
    if (is_wp_error($menu_id)) {
        return 0;
    }
    foreach ($items as $item) {
        wp_update_nav_menu_item($menu_id, 0, [
            'menu-item-title'     => $item['title'],
            'menu-item-object-id' => $item['page_id'],
            'menu-item-object'    => 'page',
            'menu-item-type'      => 'post_type',
            'menu-item-status'    => 'publish',
        ]);
    }
    return (int) $menu_id;
}

$bg_primary_menu = ms_build_menu('Primary BG', [
    ['title' => 'Начало', 'page_id' => $created_ids['home']['bg']],
    ['title' => 'Тренировки', 'page_id' => $created_ids['training']['bg']],
    ['title' => 'Пробна тренировка', 'page_id' => $created_ids['trial']['bg']],
    ['title' => 'Играчи', 'page_id' => $created_ids['players']['bg']],
    ['title' => 'Треньори', 'page_id' => $created_ids['coaches']['bg']],
    ['title' => 'Мачове U15', 'page_id' => $created_ids['fixtures']['bg']],
    ['title' => 'Новини', 'page_id' => $created_ids['news']['bg']],
    ['title' => 'Контакти', 'page_id' => $created_ids['contact']['bg']],
    ['title' => 'Профил и такса', 'page_id' => $account_bg],
    ['title' => 'Админ панел', 'page_id' => $admin_bg],
]);

$en_primary_menu = ms_build_menu('Primary EN', [
    ['title' => 'Home', 'page_id' => $created_ids['home']['en']],
    ['title' => 'Training', 'page_id' => $created_ids['training']['en']],
    ['title' => 'Free Trial', 'page_id' => $created_ids['trial']['en']],
    ['title' => 'Players', 'page_id' => $created_ids['players']['en']],
    ['title' => 'Coaches', 'page_id' => $created_ids['coaches']['en']],
    ['title' => 'U15 Fixtures', 'page_id' => $created_ids['fixtures']['en']],
    ['title' => 'News', 'page_id' => $created_ids['news']['en']],
    ['title' => 'Contact', 'page_id' => $created_ids['contact']['en']],
    ['title' => 'Profile & Fee', 'page_id' => $account_en],
    ['title' => 'Admin Panel', 'page_id' => $admin_en],
]);

$bg_footer_menu = ms_build_menu('Footer BG', [
    ['title' => 'Тренировки', 'page_id' => $created_ids['training']['bg']],
    ['title' => 'Треньори', 'page_id' => $created_ids['coaches']['bg']],
    ['title' => 'Новини', 'page_id' => $created_ids['news']['bg']],
    ['title' => 'Контакти', 'page_id' => $created_ids['contact']['bg']],
    ['title' => 'Общи условия', 'page_id' => $created_ids['terms']['bg']],
    ['title' => 'Поверителност', 'page_id' => $created_ids['privacy']['bg']],
    ['title' => 'Бисквитки', 'page_id' => $created_ids['cookies']['bg']],
]);

$en_footer_menu = ms_build_menu('Footer EN', [
    ['title' => 'Training', 'page_id' => $created_ids['training']['en']],
    ['title' => 'Coaches', 'page_id' => $created_ids['coaches']['en']],
    ['title' => 'News', 'page_id' => $created_ids['news']['en']],
    ['title' => 'Contact', 'page_id' => $created_ids['contact']['en']],
    ['title' => 'Terms & Refunds', 'page_id' => $created_ids['terms']['en']],
    ['title' => 'Privacy Policy', 'page_id' => $created_ids['privacy']['en']],
    ['title' => 'Cookies Policy', 'page_id' => $created_ids['cookies']['en']],
]);

set_theme_mod('nav_menu_locations', [
    'primary' => $bg_primary_menu,
    'footer'  => $bg_footer_menu,
]);

$pll_opts = get_option('polylang', []);
if (is_array($pll_opts)) {
    $theme_slug = get_stylesheet();
    $pll_opts['nav_menus'][$theme_slug]['primary'] = ['bg' => $bg_primary_menu, 'en' => $en_primary_menu];
    $pll_opts['nav_menus'][$theme_slug]['footer']  = ['bg' => $bg_footer_menu, 'en' => $en_footer_menu];
    update_option('polylang', $pll_opts);
}

// 7. Configure WP Mail SMTP from VPS env (Resend SMTP)
$email_host = getenv('EMAIL_HOST') ?: '';
$email_port = (int) (getenv('EMAIL_PORT') ?: 587);
$email_user = getenv('EMAIL_HOST_USER') ?: '';
$email_pass = getenv('EMAIL_HOST_PASSWORD') ?: '';
$from_email = getenv('DEFAULT_FROM_EMAIL') ?: 'support@marevstars.com';
if (preg_match('/<([^>]+)>/', $from_email, $m)) {
    $from_email = $m[1];
}
if ($email_host !== '' && $email_pass !== '') {
    update_option('wp_mail_smtp', [
        'mail' => [
            'from_email'       => 'support@marevstars.com',
            'from_name'        => 'Marev Stars FC',
            'mailer'           => 'smtp',
            'from_email_force' => true,
            'from_name_force'  => true,
        ],
        'smtp' => [
            'host'       => $email_host,
            'port'       => $email_port,
            'encryption' => ($email_port === 465 ? 'ssl' : 'tls'),
            'autotls'    => true,
            'auth'       => true,
            'user'       => $email_user,
        ],
    ]);
    echo "[seed] WP Mail SMTP configured (" . $email_host . ":" . $email_port . ").\n";
}

// 8. Configure Simple Cloudflare Turnstile if keys exist in .env
$ts_key    = trim((string) (getenv('TURNSTILE_SITEKEY') ?: ''));
$ts_secret = trim((string) (getenv('TURNSTILE_SECRET') ?: ''));
if ($ts_key !== '' && $ts_secret !== '') {
    update_option('cfturnstile_key', $ts_key);
    update_option('cfturnstile_secret', $ts_secret);
    update_option('cfturnstile_tested', 'yes');
    update_option('cfturnstile_guest_only', 0);
    update_option('cfturnstile_login', 1);
    update_option('cfturnstile_woo_login', 1);
    update_option('cfturnstile_woo_reset', 1);
    update_option('cfturnstile_woo_checkout', 1);
    update_option('cfturnstile_woo_account', 0);
    update_option('cfturnstile_theme', 'dark');
    echo "[seed] Cloudflare Turnstile enabled on Login & Checkout (tested=yes, guest_only=0).\n";
} else {
    echo "[seed] WARN: TURNSTILE_SITEKEY / TURNSTILE_SECRET not found in environment.\n";
}

// 9. Pre-configure Nashenski Commerce (Bulgarian Ordinance N-18 XML & myPOS mapping, keeping Checkout clean)
if (class_exists('Nashenski\\Core\\Settings')) {
    $nc_modules = array_replace((array) get_option('nashenski_modules', []), [
        'econt'       => 'no',
        'speedy'      => 'no',
        'boxnow'      => 'no',
        'pigeon'      => 'no',
        'documents'   => 'yes',
        'quick_order' => 'no',
        'carts'       => 'no',
        'coupons'     => 'no',
        'language'    => 'bg',
    ]);
    update_option('nashenski_modules', $nc_modules, true);

    $nc_checks = array_replace((array) get_option('nashenski_checks', []), [
        'nekorekten'    => 'no',
        'connectix'     => 'no',
        'nepostop'      => 'no',
        'orders_column' => 'no',
        'at_checkout'   => 'no',
    ]);
    update_option('nashenski_checks', $nc_checks, true);

    $nc_checkout = array_replace((array) get_option('nashenski_checkout', []), [
        'countries'              => 'woocommerce',
        'latin_addresses'        => 'off',
        'classic_order_comments' => 'default',
    ]);
    update_option('nashenski_checkout', $nc_checkout, true);

    $nc_store_existing = (array) get_option('nashenski_store', []);
    $nc_store_defaults = [
        'company_name'     => 'Сдружение „Футболен клуб Марев Старс“',
        'manager'          => 'Благовест Тодоров Марев',
        'company_id'       => '177117526',
        'vat_exempt_113_9' => 'yes',
        'phone'            => '+359 899 173 417',
        'town'             => 'Варна',
        'address'          => 'гр. Варна, п.к. 9000, р-н Приморски, ул. „Баучер“ № 4, вх. В, ет. 8, ап. 44',
        'email'            => 'support@marevstars.com',
        'domain'           => 'https://marevstars.com',
    ];
    foreach ($nc_store_defaults as $k => $v) {
        if (!isset($nc_store_existing[$k]) || trim((string) $nc_store_existing[$k]) === '') {
            $nc_store_existing[$k] = $v;
        }
    }
    update_option('nashenski_store', $nc_store_existing, true);

    $nc_docs_existing = (array) get_option('nashenski_documents', []);
    $nc_docs_defaults = [
        'invoices'     => 'no',
        'invoice_mode' => 'request_nra',
        'issue_on'     => 'order_completed',
        'due_days'     => '0',
        'amount_words' => 'yes',
    ];
    foreach ($nc_docs_defaults as $k => $v) {
        if (!isset($nc_docs_existing[$k]) || $nc_docs_existing[$k] === '') {
            $nc_docs_existing[$k] = $v;
        }
    }
    update_option('nashenski_documents', $nc_docs_existing, true);

    $nc_nra_existing = (array) get_option('nashenski_nra', []);
    $nc_nra_defaults = [
        'audit_file'            => 'yes',
        'vat_group'             => 'a',
        'refund_method'         => '2',
        'monthly_email'         => 'no',
        'payment_mypos_virtual' => '2',
        'refund_mypos_virtual'  => '2',
        'payment_cod'           => '5',
        'refund_cod'            => '3',
    ];
    foreach ($nc_nra_defaults as $k => $v) {
        if (!isset($nc_nra_existing[$k]) || $nc_nra_existing[$k] === '') {
            $nc_nra_existing[$k] = $v;
        }
    }
    update_option('nashenski_nra', $nc_nra_existing, true);

    if (!get_option('nashenski_counter_invoice')) {
        update_option('nashenski_counter_invoice', '1', false);
    }
    echo "[seed] Nashenski Commerce (N-18 XML & myPOS NRA mapping) configured.\n";
}

// 10. General WordPress Polish (Permalinks + Bulgaria timezone)
update_option('blogname', 'ФК Марев Старс');
update_option('blogdescription', 'Детско-юношеска футболна школа Варна');
update_option('timezone_string', 'Europe/Sofia');
update_option('permalink_structure', '/%postname%/');
flush_rewrite_rules();

echo "[seed] Complete!\n";
