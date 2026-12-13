<?php
/**
 * Front page template matching the original Marev Stars FC layout + WooCommerce shop showcase.
 */
get_header();

$lang    = function_exists('marevstars_lang') ? marevstars_lang() : 'bg';
$is_en   = ($lang === 'en');
$assets  = get_template_directory_uri() . '/assets';
$shop_url     = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/magazin/');
$schedule_url = $is_en ? home_url('/en/training/') : home_url('/trenirovki/');
$fixtures_url = $is_en ? home_url('/en/u15-fixtures/') : home_url('/programa-u15/');
$coaches_url  = $is_en ? home_url('/en/coaches/') : home_url('/trenyori/');
$news_url     = $is_en ? home_url('/en/news/') : home_url('/novini/');
?>

<main class="site-main-full">
<section class="hero-band" aria-labelledby="home-title">
    <div class="wrap hero-grid">
        <div class="hero-copy-block">
            <p class="club-kicker"><?php echo $is_en ? 'Varna · Football Academy for Ages 7-16' : 'Варна · Футболна школа за деца и юноши (7-16 г.)'; ?></p>
            <h1 id="home-title">
                <?php echo $is_en ? 'Marev Stars <span>Football Club</span>' : 'ФК Марев <span>Старс</span>'; ?>
            </h1>
            <p class="hero-lead">
                <?php echo $is_en
                    ? 'Real football and goalkeeper training in Varna with coaches who have played in Cherno More and Bulgaria’s national futsal team. The first session is free.'
                    : 'Истински футболни и вратарски тренировки във Варна с треньори, минали през „Черно море“ и националния отбор по футзал. Първата тренировка е безплатна.'; ?>
            </p>
            <div class="actions">
                <a class="button" href="tel:+359899173417">
                    <?php echo $is_en ? 'Call to join: 089 917 3417' : 'Записване: 089 917 3417'; ?>
                </a>
                <a class="button button-outline" href="<?php echo esc_url($shop_url); ?>">
                    <?php echo $is_en ? 'Fee & Club Shop' : 'Такса и екипировка'; ?> →
                </a>
            </div>
        </div>
        <div class="hero-crest-stage" aria-hidden="true">
            <div class="crest-frame">
                <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="" width="210" height="210">
            </div>
        </div>
    </div>
    <div class="hero-strip">
        <div class="wrap hero-strip-grid">
            <div>
                <span><?php echo $is_en ? 'Age groups' : 'Възрастови групи'; ?></span>
                <strong>7-12 &amp; 13-16 <?php echo $is_en ? 'years' : 'години'; ?></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'Main pitch' : 'Основен терен'; ?></span>
                <strong><?php echo $is_en ? 'Studentska Sports Ground' : 'СК „Студентска“ · „Ж. Карамфилова“'; ?></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'First session' : 'Пробна тренировка'; ?></span>
                <strong class="pitch-highlight"><i class="pitch-dot" aria-hidden="true"></i><?php echo $is_en ? 'Free of charge' : 'Безплатна'; ?></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'Monthly fee' : 'Месечна такса'; ?></span>
                <strong>65 &euro; (<?php echo $is_en ? 'card / cash' : 'карта / в брой'; ?>)</strong>
            </div>
        </div>
    </div>
</section>

<section class="band band-matches" aria-labelledby="home-matches-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <p class="eyebrow eyebrow-pitch"><?php echo $is_en ? 'BFU Championship · Season 2026/27 · U15' : 'Първенство на БФС · Сезон 2026/27 · U15'; ?></p>
                <h2 id="home-matches-title"><?php echo $is_en ? 'U15 Championship Fixtures' : 'Мачове от сезона (U15)'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($fixtures_url); ?>"><?php echo $is_en ? 'Full match schedule' : 'Виж цялата програма'; ?> →</a>
        </div>
        <?php if (function_exists('marevstars_render_fixture_cards')) { echo marevstars_render_fixture_cards(4); } ?>
    </div>
</section>

<section class="band band-offer" aria-labelledby="offer-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'On the pitch' : 'На терена'; ?></p>
                <h2 id="offer-title"><?php echo $is_en ? 'How we train' : 'Как тренираме при нас'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($schedule_url); ?>"><?php echo $is_en ? 'Full weekly schedule' : 'Виж пълния график'; ?> →</a>
        </div>
        <div class="offer-grid">
            <article class="offer-item">
                <div class="offer-badge-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7l3 2.2-1.1 3.5h-3.8L9 9.2 12 7zM12 3v4M20.6 9.5l-5.6 0M17.3 19.3l-3.4-6.6M6.7 19.3l3.4-6.6M3.4 9.5l5.6 0"/></svg>
                </div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'Mon · Wed · Thu · 18:00–19:00' : 'Пон · Сря · Четв · 18:00–19:00'; ?></div>
                    <h3><?php echo $is_en ? 'Children’s group (7-12 yrs)' : 'Детска група (7-12 години)'; ?></h3>
                    <p><?php echo $is_en ? 'Loads of touches on the ball, passing, coordination, and small-sided matches on Zhechka Karamfilova Pitch.' : 'Много работа с топка, подаване, координация и двустранни игри на игрище „Жечка Карамфилова“.'; ?></p>
                </div>
            </article>

            <article class="offer-item offer-item-blue">
                <div class="offer-badge-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                </div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'Mon · Wed · Fri · 20:00–21:00' : 'Пон · Сря · Пет · 20:00–21:00'; ?></div>
                    <h3><?php echo $is_en ? 'Youth group (13–16 yrs)' : 'Юношеска група (13–16 години)'; ?></h3>
                    <p><?php echo $is_en ? 'Higher tempo, proper 1v1 duels, smart positioning, and real match discipline - built for teenagers who actually want to compete.' : 'Тук темпото се вдига: здрави единоборства 1 на 1, тактическа дисциплина, позициониране и характер за момчета, които искат истински футбол.'; ?></p>
                </div>
            </article>

            <article class="offer-item offer-item-blue">
                <div class="offer-badge-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
                </div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'Included in both age groups' : 'Включено в двете групи'; ?></div>
                    <h3><?php echo $is_en ? 'Goalkeeper training' : 'Вратарска подготовка'; ?></h3>
                    <p><?php echo $is_en ? 'For the brave ones who don’t mind diving for the ball - reflexes, handling, positioning, and distribution built right into group sessions.' : 'За смелите, които не се притесняват да се хвърлят за топката - рефлекси, позициониране и игра с крака директно по време на груповите занимания.'; ?></p>
                </div>
            </article>

            <article class="offer-item">
                <div class="offer-badge-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><line x1="12" y1="3" x2="12" y2="5"/><line x1="12" y1="19" x2="12" y2="21"/><line x1="3" y1="12" x2="5" y2="12"/><line x1="19" y1="12" x2="21" y2="12"/></svg>
                </div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'By appointment · ul. Fernando Magellan' : 'По уговорка · ул. „Фернандо Магелан“'; ?></div>
                    <h3><?php echo $is_en ? 'Individual 1-on-1 sessions' : 'Индивидуални тренировки'; ?></h3>
                    <p><?php echo $is_en ? 'Just the player, the ball, and the coach on ul. Fernando Magellan - sharpening first touch, finishing, and weak-foot confidence.' : 'Когато искате да изчистим точно удара, спирането или слабия крак - само играчът, топката и треньорът на ул. „Фернандо Магелан“.'; ?></p>
                </div>
            </article>
        </div>
    </div>
</section>

<?php if (class_exists('WooCommerce')) :
    $products = wc_get_products([
        'status'  => 'publish',
        'limit'   => 3,
        'orderby' => 'menu_order',
        'order'   => 'ASC',
    ]);
    if (!empty($products)) : ?>
<section class="band band-navy" aria-labelledby="home-shop-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'Academy Payments & Kits' : 'Клубен магазин и такси'; ?></p>
                <h2 id="home-shop-title"><?php echo $is_en ? 'Monthly Fee &amp; Official Kits' : 'Месечна такса и официална екипировка'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($shop_url); ?>"><?php echo $is_en ? 'Open full shop' : 'Към магазина'; ?> →</a>
        </div>
        <div class="card-grid-3">
            <?php foreach ($products as $product) :
                $pid = $product->get_id();
                $img = wp_get_attachment_image_url($product->get_image_id(), 'medium') ?: ($assets . '/logo.png');
            ?>
            <article class="club-card">
                <a href="<?php echo esc_url(get_permalink($pid)); ?>">
                    <img src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" style="width:100%;height:200px;object-fit:contain;border-radius:6px;background:#07131f;margin-bottom:14px;">
                </a>
                <h3><?php echo esc_html($product->get_name()); ?></h3>
                <p style="color:var(--gold);font-weight:800;font-size:1.15rem;margin:6px 0 8px;">
                    <?php echo wp_kses_post($product->get_price_html()); ?>
                </p>
                <div class="club-card-cta">
                    <a class="button" href="<?php echo esc_url(get_permalink($pid)); ?>" style="width:100%;">
                        <?php echo $product->is_type('variable')
                            ? ($is_en ? 'Select size' : 'Избери размер')
                            : ($is_en ? 'Pay / Order' : 'Поръчай / Плати'); ?>
                    </a>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; endif; ?>

<section class="band" aria-labelledby="pitches-title">
    <div class="wrap pitch-showcase">
        <figure class="pitch-photo">
            <img src="<?php echo esc_url($assets . '/privateteren.png'); ?>" alt="Игрището на ул. Фернандо Магелан във Варна" loading="lazy">
            <figcaption><?php echo $is_en ? 'ul. “Fernando Magellan”, Varna - individual training pitch' : 'ул. „Фернандо Магелан“, Варна - терен за индивидуални тренировки'; ?></figcaption>
        </figure>
        <div class="pitch-copy">
            <p class="eyebrow"><?php echo $is_en ? 'Starting at the club' : 'Първа тренировка и бази'; ?></p>
            <h2 id="pitches-title"><?php echo $is_en ? 'How to join &amp; what to bring' : 'Как да започнете с нас'; ?></h2>
            <ul class="club-checklist">
                <li>
                    <strong><?php echo $is_en ? 'Two Varna locations' : 'Две бази във Варна'; ?></strong>
                    <span><?php echo $is_en ? 'Group sessions are at Studentska Sports Ground (Zhechka Karamfilova Pitch); 1-on-1 training on ul. Fernando Magellan.' : 'Груповите тренировки са на СК „Студентска“ (игр. „Жечка Карамфилова“), а индивидуалните - на ул. „Фернандо Магелан“. Без излишно обикаляне из града.'; ?></span>
                </li>
                <li>
                    <strong><?php echo $is_en ? 'No prior experience needed' : 'Без изискване за предишен опит'; ?></strong>
                    <span><?php echo $is_en ? 'No prior football training is needed, and children can join at any time of the month.' : 'Не е нужен предишен опит и децата могат да се включат по всяко време на месеца.'; ?></span>
                </li>
                <li>
                    <strong><?php echo $is_en ? 'Gear for the first session' : 'Какво да носите на терена'; ?></strong>
                    <span><?php echo $is_en ? 'Sportswear, football socks, water bottle, and goalkeeper gloves if playing in goal.' : 'Спортни дрехи, калци, вода и вратарски ръкавици, ако детето пази на вратата.'; ?></span>
                </li>
            </ul>
            <div class="actions">
                <a class="button" href="<?php echo esc_url($schedule_url); ?>"><?php echo $is_en ? 'Schedule &amp; FAQ' : 'График и въпроси'; ?> →</a>
            </div>
        </div>
    </div>
</section>

<section class="band band-slate" aria-labelledby="coaches-home-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'Coaching staff' : 'Треньорски щаб'; ?></p>
                <h2 id="coaches-home-title"><?php echo $is_en ? 'Club coaches' : 'Треньорите на ФК Марев Старс'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($coaches_url); ?>"><?php echo $is_en ? 'Full biographies' : 'Пълни биографии'; ?> →</a>
        </div>
        <div class="coach-grid">
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/todor.png'); ?>" alt="Тодор Марев" loading="lazy">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Senior Coach' : 'Старши треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Todor Marev' : 'Тодор Марев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? '530 appearances for Cherno More · Club all-time record' : '530 мача за ПФК „Черно море“ · №1 в историята на клуба'; ?></p>
                    <p><?php echo $is_en ? 'Former defender and long-serving Cherno More player, with deep experience in youth development.' : 'Бивш защитник и дългогодишен капитан на „Черно море“, с богат опит в клубната школа и женския футбол.'; ?></p>
                </div>
            </article>
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/marev.png'); ?>" alt="Благовест Марев" loading="lazy">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Head Coach' : 'Главен треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Blagovest Marev' : 'Благовест Марев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? 'Maltese champion & Bulgaria futsal international' : 'Шампион на Малта и национал по футзал · Юноша на „Черно море“'; ?></p>
                    <p><?php echo $is_en ? 'Cherno More academy graduate with an accomplished career in football and futsal in Bulgaria and abroad.' : 'Юноша на „Черно море“ с дългогодишна кариера във футбола и футзала в България и чужбина.'; ?></p>
                </div>
            </article>
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/radev.png'); ?>" alt="Йордан Радев" loading="lazy">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Coach' : 'Треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Yordan Radev' : 'Йордан Радев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? 'Bulgarian U19 Champion & Cherno More Captain (2018)' : 'Шампион на България U19 и капитан на „Черно море“ (2018)'; ?></p>
                    <p><?php echo $is_en ? 'Central defender, Cherno More U19 national champion, with senior experience in Bulgaria’s Second and Third Leagues.' : 'Централен защитник, юноша и шампион на България с „Черно море“ U19, с опит във Втора и Трета лига.'; ?></p>
                </div>
            </article>
        </div>
    </div>
</section>

<?php
$news_q = new WP_Query(['post_type' => 'post', 'posts_per_page' => 3, 'post_status' => 'publish']);
if ($news_q->have_posts()) : ?>
<section class="band band-news-home" aria-labelledby="home-news-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'From the club' : 'От клуба'; ?></p>
                <h2 id="home-news-title"><?php echo $is_en ? 'Latest news &amp; tournaments' : 'Последни новини и турнири'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($news_url); ?>"><?php echo $is_en ? 'All news' : 'Всички новини'; ?> →</a>
        </div>
        <div class="news-grid">
            <?php while ($news_q->have_posts()) : $news_q->the_post();
                $thumb = get_the_post_thumbnail_url(get_the_ID(), 'medium_large') ?: ($assets . '/privateteren.png');
            ?>
            <article class="news-card">
                <a class="news-card-media" href="<?php the_permalink(); ?>">
                    <img src="<?php echo esc_url($thumb); ?>" alt="<?php the_title_attribute(); ?>" loading="lazy">
                </a>
                <div class="news-card-body">
                    <small style="color:var(--gold);font-weight:700;"><?php echo esc_html(get_the_date('d.m.Y')); ?></small>
                    <h3><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                    <p><?php echo esc_html(wp_trim_words(get_the_excerpt(), 18)); ?></p>
                    <a class="text-link" href="<?php the_permalink(); ?>"><?php echo $is_en ? 'Read more' : 'Прочети'; ?> →</a>
                </div>
            </article>
            <?php endwhile; wp_reset_postdata(); ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="band band-cta-pitch" aria-label="<?php echo $is_en ? 'Join a session' : 'Записване за тренировка'; ?>">
    <div class="wrap contact-banner-clean">
        <div>
            <p class="eyebrow eyebrow-pitch"><?php echo $is_en ? 'Direct contact · Varna' : 'Директна връзка · Варна'; ?></p>
            <h2><?php echo $is_en ? 'Ready to hit the pitch? Book a free trial' : 'Готови ли сте да излезем на терена?'; ?></h2>
            <p><?php echo $is_en ? 'Call Head Coach Blagovest Marev directly to pick the right group and schedule a first session.' : 'Свържете се директно с главния треньор Благовест Марев за избор на група и първа тренировка.'; ?></p>
        </div>
        <a class="button" href="tel:+359899173417">089 917 3417 <span aria-hidden="true">↗</span></a>
    </div>
</section>
</main>

<?php get_footer(); ?>
