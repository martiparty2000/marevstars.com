<?php
/**
 * Front page template for Marev Stars FC.
 */
get_header();

$lang    = function_exists('marevstars_lang') ? marevstars_lang() : 'bg';
$is_en   = ($lang === 'en');
$assets  = get_template_directory_uri() . '/assets';
$shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/shop/');
$contact_slug = $is_en ? '/en/contact/' : '/контакти/';
?>

<section class="hero-band">
    <div class="wrap">
        <div class="hero-grid">
            <div class="hero-copy">
                <span class="eyebrow"><?php echo $is_en ? 'Varna Youth Academy • Ages 7-16' : 'Детско-юношеска школа Варна • 7-16 г.'; ?></span>
                <h1><?php echo $is_en ? 'Football built on discipline, effort, and team spirit.' : 'Футбол с дисциплина, характер и реална игра.'; ?></h1>
                <p class="hero-lead">
                    <?php echo $is_en
                        ? 'Group sessions in Varna for ages 7-12 and 13-16, U15 BFU league competition, online monthly fee checkout, and club match kits.'
                        : 'Тренировки във Варна за възрасти 7-12 и 13-16 г., участие в първенството на БФС U15, онлайн такса и клубни екипи.'; ?>
                </p>
                <div class="hero-actions">
                    <a class="button" href="<?php echo esc_url($shop_url); ?>">
                        <?php echo $is_en ? 'Fee & Club Shop' : 'Такса и екипировка'; ?>
                    </a>
                    <a class="button button-outline" href="tel:+359899173417">
                        <?php echo $is_en ? 'Call Coach: 089 917 3417' : 'Обади се: 089 917 3417'; ?>
                    </a>
                </div>
            </div>
            <div class="hero-crest-box">
                <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс Варна">
                <strong><?php echo $is_en ? 'First training is free' : 'Първата тренировка е безплатна'; ?></strong>
                <span><?php echo $is_en ? 'Coach Blagovest Marev' : 'Треньор Благовест Марев'; ?></span>
            </div>
        </div>
    </div>
</section>

<section class="hero-strip">
    <div class="wrap">
        <div class="hero-strip-grid">
            <div>
                <small><?php echo $is_en ? 'Age Groups' : 'Възрасти'; ?></small>
                <strong>7-12 &amp; 13-16</strong>
            </div>
            <div>
                <small><?php echo $is_en ? 'Monthly Fee' : 'Месечна такса'; ?></small>
                <strong>65 &euro; / <?php echo $is_en ? 'month' : 'месец'; ?></strong>
            </div>
            <div>
                <small><?php echo $is_en ? 'Pitches' : 'Терени'; ?></small>
                <strong><?php echo $is_en ? 'Studentska & Mladost' : 'Студентска и Младост'; ?></strong>
            </div>
            <div>
                <small><?php echo $is_en ? 'Payments' : 'Плащане'; ?></small>
                <strong><?php echo $is_en ? 'Card (myPOS) / Cash' : 'Карта (myPOS) / В брой'; ?></strong>
            </div>
        </div>
    </div>
</section>

<?php if (class_exists('WooCommerce')) :
    $products = wc_get_products([
        'status'  => 'publish',
        'limit'   => 6,
        'orderby' => 'menu_order',
        'order'   => 'ASC',
    ]);
    if (!empty($products)) : ?>
<section class="club-band">
    <div class="wrap">
        <div class="section-head">
            <div>
                <span class="eyebrow"><?php echo $is_en ? 'Academy Payments & Kits' : 'Клубен магазин и такси'; ?></span>
                <h2><?php echo $is_en ? 'Monthly Fee &amp; Official Kits' : 'Месечна такса и официална екипировка'; ?></h2>
            </div>
            <a class="button button-outline" href="<?php echo esc_url($shop_url); ?>">
                <?php echo $is_en ? 'View all products' : 'Към магазина'; ?>
            </a>
        </div>
        <div class="card-grid-3">
            <?php foreach ($products as $product) :
                $pid = $product->get_id();
                $img = wp_get_attachment_image_url($product->get_image_id(), 'medium');
                if (!$img) {
                    $img = $assets . '/logo.png';
                }
            ?>
            <article class="club-card">
                <a href="<?php echo esc_url(get_permalink($pid)); ?>">
                    <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" style="width:100%;height:200px;object-fit:contain;border-radius:10px;background:#07131f;margin-bottom:14px;">
                </a>
                <h3><?php echo esc_html($product->get_name()); ?></h3>
                <p style="color:var(--gold);font-weight:700;font-size:1.15rem;margin:6px 0 12px;">
                    <?php echo wp_kses_post($product->get_price_html()); ?>
                </p>
                <a class="button" href="<?php echo esc_url(get_permalink($pid)); ?>" style="width:100%;justify-content:center;">
                    <?php echo $product->is_type('variable')
                        ? ($is_en ? 'Select size' : 'Избери размер')
                        : ($is_en ? 'Pay / Order' : 'Поръчай / Плати'); ?>
                </a>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; endif; ?>

<section class="club-band club-band-alt">
    <div class="wrap">
        <div class="section-head">
            <div>
                <span class="eyebrow"><?php echo $is_en ? 'Training Structure' : 'Тренировъчни групи'; ?></span>
                <h2><?php echo $is_en ? 'Two focused age groups in Varna' : 'Две ясни възрастови групи'; ?></h2>
            </div>
        </div>
        <div class="card-grid-2">
            <article class="club-card">
                <span class="eyebrow"><?php echo $is_en ? 'Group 1' : 'Група 1'; ?></span>
                <h3><?php echo $is_en ? 'Ages 7-12' : 'Деца 7-12 години'; ?></h3>
                <p><?php echo $is_en
                    ? 'Ball control, first touch, coordination, speed, and small-sided games with calm coaching feedback.'
                    : 'Техника с топка, координация, първо докосване и игрова дисциплина без излишно напрежение.'; ?></p>
                <p><strong><?php echo $is_en ? 'Location:' : 'Локация:'; ?></strong> <?php echo $is_en ? 'Studentska Complex (Zhechka Karamfilova Pitch)' : 'СК „Студентска“ (игрище „Жечка Карамфилова“)'; ?></p>
            </article>
            <article class="club-card">
                <span class="eyebrow"><?php echo $is_en ? 'Group 2' : 'Група 2'; ?></span>
                <h3><?php echo $is_en ? 'Ages 13-16 (U15)' : 'Юноши 13-16 години (U15)'; ?></h3>
                <p><?php echo $is_en
                    ? 'Tactical positioning, physical conditioning, transitions, and official BFU Zonal U15 championship matches.'
                    : 'Тактическа грамотност, преходи, физическа подготовка и официални мачове в първенството на БФС U15.'; ?></p>
                <p><strong><?php echo $is_en ? 'Location:' : 'Локация:'; ?></strong> <?php echo $is_en ? 'Sportpalace / Fernando Magellan St., Varna' : 'Спортпалас / ул. „Фернандо Магелан“, Варна'; ?></p>
            </article>
        </div>
    </div>
</section>

<section class="club-band">
    <div class="wrap">
        <div class="section-head">
            <div>
                <span class="eyebrow"><?php echo $is_en ? 'BFU Championship' : 'Първенство БФС'; ?></span>
                <h2><?php echo $is_en ? 'U15 Fixtures &amp; Results' : 'Мачове и резултати U15'; ?></h2>
            </div>
        </div>
        <?php
        $fixtures_q = new WP_Query([
            'post_type'      => 'club_fixture',
            'posts_per_page' => 6,
            'meta_key'       => '_ms_round',
            'orderby'        => 'meta_value_num',
            'order'          => 'ASC',
        ]);
        if ($fixtures_q->have_posts()) : ?>
            <div class="card-grid-3">
                <?php while ($fixtures_q->have_posts()) : $fixtures_q->the_post();
                    $round = get_post_meta(get_the_ID(), '_ms_round', true);
                    $date  = get_post_meta(get_the_ID(), '_ms_date', true);
                    $venue = get_post_meta(get_the_ID(), '_ms_venue', true);
                    $score = get_post_meta(get_the_ID(), '_ms_score', true);
                ?>
                <article class="fixture-card">
                    <small style="color:var(--gold);text-transform:uppercase;letter-spacing:.08em;font-weight:700;">
                        <?php echo ($is_en ? 'Round ' : 'Кръг ') . esc_html($round ?: '-'); ?> &bull; <?php echo esc_html($date); ?>
                    </small>
                    <h3 style="margin:8px 0;"><?php the_title(); ?></h3>
                    <p style="margin:0 0 6px;color:var(--muted);"><?php echo esc_html($venue); ?></p>
                    <strong style="color:var(--text);font-size:1.1rem;"><?php echo esc_html($score ?: ($is_en ? 'Scheduled' : 'Предстои')); ?></strong>
                </article>
                <?php endwhile; wp_reset_postdata(); ?>
            </div>
        <?php else : ?>
            <p style="color:var(--muted);"><?php echo $is_en ? 'Fixtures will appear once published.' : 'Мачовете ще бъдат публикувани скоро.'; ?></p>
        <?php endif; ?>
    </div>
</section>

<section class="club-band club-band-alt">
    <div class="wrap">
        <div class="section-head">
            <div>
                <span class="eyebrow"><?php echo $is_en ? 'Technical Staff' : 'Треньорски щаб'; ?></span>
                <h2><?php echo $is_en ? 'Coaches on the pitch every day' : 'Треньори с дългогодишен опит'; ?></h2>
            </div>
        </div>
        <div class="card-grid-3">
            <article class="coach-card">
                <img src="<?php echo esc_url($assets . '/todor.png'); ?>" alt="Тодор Марев">
                <h3><?php echo $is_en ? 'Todor Marev' : 'Тодор Марев'; ?></h3>
                <p style="color:var(--gold);font-weight:700;margin-bottom:8px;"><?php echo $is_en ? 'Methodist & Club Legend' : 'Методист и почетен треньор'; ?></p>
                <p><?php echo $is_en
                    ? 'Record appearance holder of Cherno More Varna (over 420 matches), guiding youth development methodology.'
                    : 'Рекордьор по мачове за „Черно море“ (над 420 двубоя), отговарящ за методиката в школата.'; ?></p>
            </article>
            <article class="coach-card">
                <img src="<?php echo esc_url($assets . '/marev.png'); ?>" alt="Благовест Марев">
                <h3><?php echo $is_en ? 'Blagovest Marev' : 'Благовест Марев'; ?></h3>
                <p style="color:var(--gold);font-weight:700;margin-bottom:8px;"><?php echo $is_en ? 'Head Coach' : 'Главен треньор'; ?></p>
                <p><?php echo $is_en
                    ? 'Leads daily training groups (7-12 and 13-16) and coordinates new player trials and matches.'
                    : 'Ръководи ежедневните тренировки на групите 7-12 и 13-16 г. и приема нови деца за пробна тренировка.'; ?></p>
            </article>
            <article class="coach-card">
                <img src="<?php echo esc_url($assets . '/radev.png'); ?>" alt="Йордан Радев">
                <h3><?php echo $is_en ? 'Yordan Radev' : 'Йордан Радев'; ?></h3>
                <p style="color:var(--gold);font-weight:700;margin-bottom:8px;"><?php echo $is_en ? 'Academy Coach' : 'Треньор ДЮШ'; ?></p>
                <p><?php echo $is_en
                    ? 'Focused on individual technique, movement without the ball, and goalkeeper coordination.'
                    : 'Работи с подрастващите върху техниката, скоростта с топка и отборната подредба.'; ?></p>
            </article>
        </div>
    </div>
</section>

<section class="club-band">
    <div class="wrap">
        <div class="card-grid-2">
            <div class="club-card">
                <span class="eyebrow"><?php echo $is_en ? 'Try a free session' : 'Пробна тренировка'; ?></span>
                <h2><?php echo $is_en ? 'Speak directly with Blagovest Marev' : 'Свържете се с Благовест Марев'; ?></h2>
                <p><?php echo $is_en
                    ? 'Call to pick the right group (7-12 or 13-16) and book a free first training session.'
                    : 'Обадете се да уговорим безплатната първа тренировка за вашата възрастова група.'; ?></p>
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:16px;">
                    <a class="button" href="tel:+359899173417">089 917 3417</a>
                    <a class="button button-outline" href="mailto:support@marevstars.com">support@marevstars.com</a>
                </div>
            </div>
            <div class="club-card">
                <img src="<?php echo esc_url($assets . '/privateteren.png'); ?>" alt="Терен ФК Марев Старс Варна" style="width:100%;height:240px;object-fit:cover;border-radius:10px;">
            </div>
        </div>
    </div>
</section>

<?php get_footer(); ?>
