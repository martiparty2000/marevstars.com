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
        'bg' => [
            'trenirovki',
            'Тренировки и график',
            '<h2>Възрастови групи</h2><p>ФК Марев Старс приема деца и юноши от <strong>7 до 16 години</strong>, разделени в две основни групи - <strong>7-12 г.</strong> и <strong>13-16 г.</strong></p><h2>Локации във Варна</h2><ul><li><strong>СК „Студентска“</strong> - игрище „Жечка Карамфилова“ (група 7-12 г.)</li><li><strong>Спортпалас / ул. „Фернандо Магелан“</strong> (група 13-16 г.)</li></ul><h2>Месечна такса</h2><p>Месечната тренировъчна такса е <strong>65 €</strong> (с карта през myPOS или в брой на терена). Първата пробна тренировка е безплатна - обадете се на <strong>089 917 3417</strong>.</p>',
        ],
        'en' => [
            'training',
            'Training & Schedule',
            '<h2>Age Groups</h2><p>Marev Stars FC welcomes boys and youth players aged <strong>7 to 16</strong> in two structured groups: <strong>7-12</strong> and <strong>13-16</strong>.</p><h2>Varna Pitches</h2><ul><li><strong>Studentska Sports Complex</strong> - Zhechka Karamfilova Pitch (Ages 7-12)</li><li><strong>Sportpalace / Fernando Magellan St.</strong> (Ages 13-16)</li></ul><h2>Monthly Fee</h2><p>The monthly training fee is <strong>65 &euro;</strong> (card via myPOS or cash on the pitch). First trial session is free - call <strong>+359 899 173 417</strong>.</p>',
        ],
    ],
    'players' => [
        'bg' => ['igrachi', 'Играчи', '<p>Картотека на състезателите на ФК Марев Старс.</p>[marevstars_players]'],
        'en' => ['players', 'Players', '<p>Marev Stars FC squad roster.</p>[marevstars_players]'],
    ],
    'coaches' => [
        'bg' => [
            'trenyori',
            'Треньори',
            '<div class="card-grid-3"><div class="club-card"><h3>Тодор Марев</h3><p><strong>Методист и почетен треньор</strong></p><p>Рекордьор по изиграни мачове за „Черно море“ (над 420 двубоя), отговарящ за методическата подготовка.</p></div><div class="club-card"><h3>Благовест Марев</h3><p><strong>Главен треньор</strong></p><p>Води ежедневните тренировки и приема нови деца на тел. 089 917 3417.</p></div><div class="club-card"><h3>Йордан Радев</h3><p><strong>Треньор ДЮШ</strong></p><p>Отговаря за техниката с топка, координацията и играта в преход.</p></div></div>',
        ],
        'en' => [
            'coaches',
            'Coaches',
            '<div class="card-grid-3"><div class="club-card"><h3>Todor Marev</h3><p><strong>Methodist &amp; Club Legend</strong></p><p>Cherno More Varna record appearance holder (420+ matches), overseeing youth methodology.</p></div><div class="club-card"><h3>Blagovest Marev</h3><p><strong>Head Coach</strong></p><p>Leads daily training sessions and welcomes trial players on +359 899 173 417.</p></div><div class="club-card"><h3>Yordan Radev</h3><p><strong>Youth Academy Coach</strong></p><p>Focuses on ball mastery, movement, and tactical positioning.</p></div></div>',
        ],
    ],
    'fixtures' => [
        'bg' => ['programa-u15', 'Програма U15', '<p>Мачове на ФК Марев Старс U15 в първенството на БФС.</p>[marevstars_fixtures]'],
        'en' => ['u15-fixtures', 'U15 Fixtures', '<p>Marev Stars FC U15 BFU Championship schedule and results.</p>[marevstars_fixtures]'],
    ],
    'news' => [
        'bg' => ['novini', 'Новини', ''],
        'en' => ['news', 'News', ''],
    ],
    'contact' => [
        'bg' => [
            'kontakti',
            'Контакти',
            '<div class="card-grid-2"><div class="club-card"><h3>Директна връзка</h3><p><strong>Благовест Марев</strong> - Главен треньор</p><p>Телефон: <a href="tel:+359899173417">089 917 3417</a></p><p>Имейл: <a href="mailto:support@marevstars.com">support@marevstars.com</a></p></div><div class="club-card"><h3>Тренировъчна база</h3><p>СК „Студентска“ (игрище „Жечка Карамфилова“)</p><p>Спортпалас / ул. „Фернандо Магелан“, гр. Варна</p></div></div>',
        ],
        'en' => [
            'contact',
            'Contact',
            '<div class="card-grid-2"><div class="club-card"><h3>Direct Contact</h3><p><strong>Blagovest Marev</strong> - Head Coach</p><p>Phone: <a href="tel:+359899173417">+359 899 173 417</a></p><p>Email: <a href="mailto:support@marevstars.com">support@marevstars.com</a></p></div><div class="club-card"><h3>Training Pitches</h3><p>Studentska Complex (Zhechka Karamfilova Pitch)</p><p>Sportpalace / Fernando Magellan St., Varna</p></div></div>',
        ],
    ],
    'terms' => [
        'bg' => [
            'obshti-usloviya',
            'Общи условия',
            '<p>Последна актуализация: 6 декември 2026 г.</p><h2>1. Данни за клуба</h2><p>Сайтът и клубният магазин се управляват от <strong>Футболен клуб „Марев Старс“</strong>, гр. Варна, телефон: <a href="tel:+359899173417">+359 899 173 417</a>, имейл: <a href="mailto:support@marevstars.com">support@marevstars.com</a>.</p><h2>2. Профили и тренировки</h2><p>Профилите на родители и членове се създават при поръчка или от администрацията на клуба. За непълнолетни състезатели записването, комуникацията и плащанията се извършват от родител или законен настойник.</p><h2>3. Месечна такса и онлайн картово плащане</h2><p>Стандартната месечна тренировъчна такса е <strong>65,00 € (EUR)</strong> и покрива участието в груповите тренировки за избрания календарен месец. Плащанията с карта се извършват сигурно в евро чрез <strong>myPOS Virtual Checkout</strong> (Visa, Mastercard, Apple Pay, Google Pay). Картовите данни не се съхраняват на сървърите на клуба.</p><h2>4. Политика за отказ и възстановяване на суми</h2><p>Родител може да се откаже и да получи <strong>100% възстановяване</strong> най-късно до 3 дни преди началото на платения календарен месец, в 14-дневен срок при непосетени тренировки или при дублирано/погрешно плащане. Одобрените суми се възстановяват единствено по същата банкова карта в срок от 5 до 14 работни дни.</p><h2>5. Контакти и спорове</h2><p>Въпроси и рекламации: <a href="tel:+359899173417">+359 899 173 417</a>, <a href="mailto:support@marevstars.com">support@marevstars.com</a>, както и <a href="https://kzp.bg/" target="_blank" rel="noopener noreferrer">КЗП</a>.</p>',
        ],
        'en' => [
            'terms',
            'Terms & Refund Policy',
            '<p>Last updated: December 6, 2026</p><h2>1. Club identification</h2><p>Operated by <strong>Football Club Marev Stars</strong>, Varna, Bulgaria, phone: <a href="tel:+359899173417">+359 899 173 417</a>, email: <a href="mailto:support@marevstars.com">support@marevstars.com</a>.</p><h2>2. Accounts &amp; Minors</h2><p>For minor athletes, registration, communication, and fee payments must be carried out by a parent or legal guardian.</p><h2>3. Monthly Fee &amp; Card Payments</h2><p>The standard monthly training fee is <strong>65.00 EUR</strong>. Card payments are processed securely in EUR via <strong>myPOS Virtual Checkout</strong> (Visa, Mastercard, Apple Pay, Google Pay). Card data is never stored on club servers.</p><h2>4. Refunds</h2><p>A 100% refund is available up to 3 days before the paid month begins, within 14 days if no sessions were attended, or for accidental duplicate charges. Approved refunds return strictly to the original card within 5 to 14 business days.</p>',
        ],
    ],
    'privacy' => [
        'bg' => [
            'poveritelnost',
            'Политика за поверителност',
            '<h2>1. Администратор на данни</h2><p>Футболен клуб „Марев Старс“, гр. Варна, имейл <a href="mailto:support@marevstars.com">support@marevstars.com</a>, тел. <a href="tel:+359899173417">+359 899 173 417</a>.</p><h2>2. Какви данни обработваме</h2><p>Данни за поръчки, плащания на месечни такси и доставка на клубна екипировка (име, имейл, телефон и адрес за доставка при поръчка на екип). Заявки за корекция или изтриване се приемат на support@marevstars.com.</p>',
        ],
        'en' => [
            'privacy',
            'Privacy Policy',
            '<h2>1. Data Controller</h2><p>Football Club Marev Stars, Varna, Bulgaria. Contact: <a href="mailto:support@marevstars.com">support@marevstars.com</a>, phone: <a href="tel:+359899173417">+359 899 173 417</a>.</p><h2>2. Data Processed</h2><p>Parent/customer details submitted when paying monthly training fees or ordering club kits. Deletion or update requests are handled via support@marevstars.com.</p>',
        ],
    ],
    'cookies' => [
        'bg' => [
            'biskvitki',
            'Политика за бисквитките',
            '<p>Последна актуализация: 6 декември 2026 г.</p><h2>1. Какво използва сайтът</h2><p>Използват се единствено строго необходими технически бисквитки за избрания език (BG/EN), количката в магазина и сигурността на потребителската сесия.</p>',
        ],
        'en' => [
            'cookies',
            'Cookies Policy',
            '<p>Last updated: December 6, 2026</p><h2>1. Cookies Used</h2><p>Only strictly necessary technical cookies are used for language preference (BG/EN), shopping cart state, and account session security.</p>',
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
update_option('woocommerce_currency', 'EUR');
update_option('woocommerce_currency_pos', 'right_space');
update_option('woocommerce_price_thousand_sep', ' ');
update_option('woocommerce_price_decimal_sep', ',');
update_option('woocommerce_default_country', 'BG');
update_option('woocommerce_enable_myaccount_registration', 'yes');
update_option('woocommerce_enable_signup_and_login_from_checkout', 'yes');
update_option('woocommerce_cod_settings', [
    'enabled'            => 'yes',
    'title'              => 'Плащане в брой на терена',
    'description'        => 'Заплащане директно на треньора на терена (65 € за месечна такса или при получаване на екип).',
    'instructions'       => 'Таксата се отчита в брой на Благовест Марев преди тренировка.',
    'enable_for_methods' => [],
    'enable_for_virtual' => 'yes',
]);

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
    $logo_img_id = ms_attach_theme_image('logo.png');

    // Product 1: Monthly Training Fee 65 EUR (virtual)
    if (!wc_get_product_id_by_sku('MS-FEE-65')) {
        $fee = new WC_Product_Simple();
        $fee->set_name('Месечна тренировъчна такса - 65 €');
        $fee->set_slug('mesechna-taksa-65');
        $fee->set_sku('MS-FEE-65');
        $fee->set_regular_price('65');
        $fee->set_virtual(true);
        $fee->set_sold_individually(true);
        $fee->set_menu_order(1);
        $fee->set_short_description('Месечна такса за тренировки във ФК Марев Старс (групи 7-12 и 13-16 г.).');
        $fee->set_description('Стандартна месечна тренировъчна такса за избрания календарен месец. Моля посочете трите имена на детето и възрастовата група в бележката към поръчката.');
        if ($logo_img_id) {
            $fee->set_image_id($logo_img_id);
        }
        $fee->set_status('publish');
        $fee_id = $fee->save();
        if (function_exists('pll_set_post_language')) {
            pll_set_post_language($fee_id, 'bg');
        }
    }

    // Helper for starter variable apparel products (Kit & Tracksuit)
    $apparel_specs = [
        [
            'sku'   => 'MS-KIT-HOME',
            'name'  => 'Мачов екип ФК Марев Старс',
            'slug'  => 'machov-ekip-marev-stars',
            'price' => '45',
            'order' => 2,
            'short' => 'Официален мачов екип на школата (тениска и гащета). Добавете желания размер по-долу.',
        ],
        [
            'sku'   => 'MS-TRACK-01',
            'name'  => 'Клубен анцуг ФК Марев Старс',
            'slug'  => 'kluben-ancug-marev-stars',
            'price' => '75',
            'order' => 3,
            'short' => 'Официален тренировъчен и представителен анцуг ФК Марев Старс.',
        ],
    ];

    $sizes = ['7-10 г.', '11-13 г.', '14-16 г.', 'S', 'M', 'L'];
    foreach ($apparel_specs as $spec) {
        if (wc_get_product_id_by_sku($spec['sku'])) {
            continue;
        }
        $prod = new WC_Product_Variable();
        $prod->set_name($spec['name']);
        $prod->set_slug($spec['slug']);
        $prod->set_sku($spec['sku']);
        $prod->set_menu_order($spec['order']);
        $prod->set_short_description($spec['short']);
        if ($logo_img_id) {
            $prod->set_image_id($logo_img_id);
        }

        $attr_name = 'Размер';
        $attr = new WC_Product_Attribute();
        $attr->set_name($attr_name);
        $attr->set_options($sizes);
        $attr->set_position(0);
        $attr->set_visible(true);
        $attr->set_variation(true);
        $prod->set_attributes([$attr]);
        $prod->set_status('publish');
        $parent_id = $prod->save();

        $attr_key = sanitize_title($attr_name);
        foreach ($sizes as $idx => $sz) {
            $var = new WC_Product_Variation();
            $var->set_parent_id($parent_id);
            $var->set_attributes([$attr_key => $sz]);
            $var->set_regular_price($spec['price']);
            $var->set_sku($spec['sku'] . '-' . ($idx + 1));
            $var->set_status('publish');
            $var->save();
        }
        if (function_exists('pll_set_post_language')) {
            pll_set_post_language($parent_id, 'bg');
        }
    }
    echo "[seed] WooCommerce settings & starter products created.\n";
}

// 5. Seed BFU U15 Fixtures (only if none exist)
$existing_fixtures = get_posts([
    'post_type'      => 'club_fixture',
    'posts_per_page' => 1,
    'post_status'    => 'any',
]);
if (empty($existing_fixtures)) {
    $fixtures_data = [
        [1, '2026-09-13 10:00', 'ДФК „Юнак“ (U15) - ФК Марев Старс (U15)', 'Стадион „Цоньо Василев“', '3 : 0'],
        [2, '2026-09-20 13:00', 'ФК Марев Старс (U15) - ФК „Волов - Шумен 2007“ (U15)', 'Спортпалас', '0 : 1'],
        [3, '2026-09-27 10:00', 'ФК Фратрия (U15) - ФК Марев Старс (U15)', 'Градски стадион Суворово', '6 : 0'],
        [4, '2026-10-04 10:00', 'ФК Марев Старс (U15) - ПФК Черно море (U15)', 'Спортпалас', '0 : 2'],
        [5, '2026-10-11 10:00', 'ФК Добруджа 1919 (U15) - ФК Марев Старс (U15)', 'Дружба Изкуствен', '5 : 1'],
        [6, '2026-10-18 13:00', 'ФК Марев Старс (U15) - ФК Дунав от Русе (U15)', 'Спортпалас', '0 : 2'],
        [7, '2026-11-18 16:00', 'ПФК Лудогорец 1945 (U15) - ФК Марев Старс (U15)', 'Стадион „Гнездо на орли“', '5 : 1'],
        [8, '2026-11-02 13:00', 'ФК Марев Старс (U15) - ФК Аксаково (U15)', 'Спортпалас', 'Предстои'],
        [9, '2026-11-08 13:00', 'ФК „Светкавица - 2014“ (U15) - ФК Марев Старс (U15)', 'Стадион „Неделчо Камов“', '4 : 0'],
        [10, '2026-11-15 09:00', 'ФК Марев Старс (U15) - ФК Спартак 1918 (U15)', 'Спортпалас', '1 : 0'],
        [11, '2026-11-22 10:00', 'ФК Олимпик (U15) - ФК Марев Старс (U15)', 'Спортпалас', '0 : 2'],
    ];
    foreach ($fixtures_data as $f) {
        $fid = wp_insert_post([
            'post_type'   => 'club_fixture',
            'post_status' => 'publish',
            'post_title'  => $f[2],
            'post_author' => 1,
        ]);
        if ($fid && !is_wp_error($fid)) {
            update_post_meta($fid, '_ms_round', $f[0]);
            update_post_meta($fid, '_ms_date', $f[1]);
            update_post_meta($fid, '_ms_venue', $f[3]);
            update_post_meta($fid, '_ms_score', $f[4]);
        }
    }
    echo "[seed] U15 fixtures seeded.\n";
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
    ['title' => 'Магазин и такси', 'page_id' => $shop_bg],
    ['title' => 'Тренировки', 'page_id' => $created_ids['training']['bg']],
    ['title' => 'Играчи', 'page_id' => $created_ids['players']['bg']],
    ['title' => 'Треньори', 'page_id' => $created_ids['coaches']['bg']],
    ['title' => 'Мачове U15', 'page_id' => $created_ids['fixtures']['bg']],
    ['title' => 'Новини', 'page_id' => $created_ids['news']['bg']],
    ['title' => 'Контакти', 'page_id' => $created_ids['contact']['bg']],
]);

$en_primary_menu = ms_build_menu('Primary EN', [
    ['title' => 'Home', 'page_id' => $created_ids['home']['en']],
    ['title' => 'Shop & Fees', 'page_id' => $shop_en],
    ['title' => 'Training', 'page_id' => $created_ids['training']['en']],
    ['title' => 'Players', 'page_id' => $created_ids['players']['en']],
    ['title' => 'Coaches', 'page_id' => $created_ids['coaches']['en']],
    ['title' => 'U15 Fixtures', 'page_id' => $created_ids['fixtures']['en']],
    ['title' => 'News', 'page_id' => $created_ids['news']['en']],
    ['title' => 'Contact', 'page_id' => $created_ids['contact']['en']],
]);

$bg_footer_menu = ms_build_menu('Footer BG', [
    ['title' => 'Магазин', 'page_id' => $shop_bg],
    ['title' => 'Общи условия', 'page_id' => $created_ids['terms']['bg']],
    ['title' => 'Поверителност', 'page_id' => $created_ids['privacy']['bg']],
    ['title' => 'Бисквитки', 'page_id' => $created_ids['cookies']['bg']],
]);

$en_footer_menu = ms_build_menu('Footer EN', [
    ['title' => 'Shop', 'page_id' => $shop_en],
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
            'from_email'       => $from_email,
            'from_name'        => 'ФК Марев Старс',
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
            'pass'       => $email_pass,
        ],
    ]);
    echo "[seed] WP Mail SMTP configured (" . $email_host . ":" . $email_port . ").\n";
}

// 8. Configure Simple Cloudflare Turnstile if keys exist in .env
$ts_key    = getenv('TURNSTILE_SITEKEY') ?: '';
$ts_secret = getenv('TURNSTILE_SECRET') ?: '';
if ($ts_key !== '' && $ts_secret !== '') {
    update_option('cfturnstile_key', $ts_key);
    update_option('cfturnstile_secret', $ts_secret);
    update_option('cfturnstile_login', 1);
    update_option('cfturnstile_woo_login', 1);
    update_option('cfturnstile_woo_register', 1);
    update_option('cfturnstile_woo_checkout', 1);
    update_option('cfturnstile_theme', 'dark');
    echo "[seed] Cloudflare Turnstile enabled on Login & Checkout.\n";
}

// 9. General WordPress Polish (Permalinks + Bulgaria timezone)
update_option('blogname', 'ФК Марев Старс');
update_option('blogdescription', 'Детско-юношеска футболна школа Варна');
update_option('timezone_string', 'Europe/Sofia');
update_option('permalink_structure', '/%postname%/');
flush_rewrite_rules();

echo "[seed] Complete!\n";
