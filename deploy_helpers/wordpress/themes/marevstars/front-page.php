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
                <?php if (is_user_logged_in()) : ?>
                    <a class="button button-outline" href="<?php echo esc_url(add_query_arg('ms_pay_fee', '1', home_url('/'))); ?>">
                        <?php echo $is_en ? 'Pay Monthly Fee (65 €)' : 'Плати месечна такса (65 €)'; ?> →
                    </a>
                <?php else : ?>
                    <a class="button button-outline" href="<?php echo esc_url($schedule_url); ?>">
                        <?php echo $is_en ? 'Training schedule' : 'График и групи'; ?> →
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="hero-crest-stage" aria-hidden="true">
            <div class="crest-frame">
                <img src="<?php echo esc_url(marevstars_logo_url('hero')); ?>" alt="ФК Марев Старс" width="185" height="185" fetchpriority="high" decoding="async">
            </div>
        </div>
    </div>
    <div class="hero-strip">
        <div class="wrap hero-strip-grid">
            <div>
                <span><?php echo $is_en ? 'Age groups' : 'Възрастови групи'; ?></span>
                <strong><?php echo $is_en ? '7-12 &amp; 13-16 years' : '7-12 и 13-16 години'; ?></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'Main pitch' : 'Основен терен'; ?></span>
                <strong><?php echo $is_en ? 'Studentska Sports Ground' : 'СК „Студентска“ · „Ж. Карамфилова“'; ?></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'First session' : 'Първа тренировка'; ?></span>
                <strong class="pitch-highlight"><?php echo $is_en ? 'Free of charge' : 'Безплатна'; ?></strong>
            </div>
            <div>
                <span><?php echo $is_en ? 'Monthly fee' : 'Месечна такса'; ?></span>
                <strong><?php echo '65 &euro; (' . ($is_en ? 'cash at pitch' : 'в брой на терена') . ')'; ?></strong>
            </div>
        </div>
    </div>
</section>

<section class="band band-matches" aria-labelledby="home-matches-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <h2 id="home-matches-title"><?php echo $is_en ? 'Recent U15 Matches (2026/27)' : 'Последни мачове на ФК Марев Старс (U15)'; ?></h2>
                <p class="section-sub"><?php echo $is_en ? 'BFU Zone Varna · Season 2026/27' : 'Официално първенство на БФС · Зона Варна'; ?></p>
            </div>
            <div class="section-links-pair">
                <a class="text-link" href="<?php echo esc_url(add_query_arg('grp', 'u14', $fixtures_url)); ?>"><?php echo $is_en ? 'U14 (2025/26)' : 'Мачове U14 (2025/26)'; ?></a>
                <a class="text-link" href="<?php echo esc_url($fixtures_url); ?>"><?php echo $is_en ? 'Full schedule' : 'Цялата програма'; ?> →</a>
            </div>
        </div>
        <?php if (function_exists('marevstars_render_fixture_cards')) { echo marevstars_render_fixture_cards(4, 'DESC', 'u15', true); } ?>
    </div>
</section>

<section class="band band-offer" aria-labelledby="offer-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <h2 id="offer-title"><?php echo $is_en ? 'Training groups &amp; schedule' : 'Групи и тренировки'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($schedule_url); ?>"><?php echo $is_en ? 'Full weekly schedule' : 'Виж пълния график'; ?> →</a>
        </div>
        <div class="offer-grid">
            <article class="offer-item">
                <div class="offer-num" aria-hidden="true">01</div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'Mon · Wed · Thu · 18:00-19:00' : 'Пон · Сря · Четв · 18:00-19:00'; ?></div>
                    <h3><?php echo $is_en ? 'Children’s group (7-12 yrs)' : 'Детска група (7-12 години)'; ?></h3>
                    <p><?php echo $is_en ? 'Ball control, passing, coordination, small-sided matches and more on Zhechka Karamfilova Pitch.' : 'Работа с топка, подаване, координация, двустранни игри и др. на игрище „Жечка Карамфилова“.'; ?></p>
                </div>
            </article>

            <article class="offer-item offer-item-blue">
                <div class="offer-num" aria-hidden="true">02</div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'Mon · Wed · Fri · 20:00-21:00' : 'Пон · Сря · Пет · 20:00-21:00'; ?></div>
                    <h3><?php echo $is_en ? 'Youth group (13-16 yrs)' : 'Юношеска група (13-16 години)'; ?></h3>
                    <p><?php echo $is_en ? '1v1 duels, tactical discipline, positioning, match preparation and more.' : 'Единоборства 1 на 1, тактическа дисциплина, позициониране, подготовка за официалните мачове и др.'; ?></p>
                </div>
            </article>

            <article class="offer-item offer-item-blue">
                <div class="offer-num" aria-hidden="true">03</div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'Included in both age groups' : 'Включено в двете групи'; ?></div>
                    <h3><?php echo $is_en ? 'Goalkeeper training' : 'Вратарска подготовка'; ?></h3>
                    <p><?php echo $is_en ? 'Reflexes, handling, positioning, footwork and more during regular group training.' : 'Рефлекси, излизания, позициониране на вратата, игра с крака и др. по време на груповите тренировки.'; ?></p>
                </div>
            </article>

            <article class="offer-item">
                <div class="offer-num" aria-hidden="true">04</div>
                <div class="offer-body">
                    <div class="offer-meta"><?php echo $is_en ? 'By appointment · ul. Fernando Magellan' : 'По уговорка · ул. „Фернандо Магелан“'; ?></div>
                    <h3><?php echo $is_en ? 'Individual 1-on-1 sessions' : 'Индивидуални тренировки'; ?></h3>
                    <p><?php echo $is_en ? 'Personal work on first touch, finishing, weak foot and more on ul. Fernando Magellan.' : 'Персонална работа за техника, удар, спиране на топката, слаб крак и др. на ул. „Фернандо Магелан“.'; ?></p>
                </div>
            </article>
        </div>
    </div>
</section>

<section class="band" aria-labelledby="pitches-title">
    <div class="wrap pitch-showcase">
        <figure class="pitch-photo">
            <img src="<?php echo esc_url($assets . '/privateteren.jpg'); ?>" alt="<?php echo esc_attr($is_en ? 'Marev Stars FC training pitch on ul. Fernando Magellan, Varna' : 'Игрището на ул. Фернандо Магелан във Варна'); ?>" width="1202" height="501" loading="lazy" decoding="async">
            <figcaption><?php echo $is_en ? 'ul. “Fernando Magellan”, Varna - individual training pitch' : 'ул. „Фернандо Магелан“, Варна - терен за индивидуални тренировки'; ?></figcaption>
        </figure>
        <div class="pitch-copy">
            <h2 id="pitches-title"><?php echo $is_en ? 'How to join &amp; what to bring' : 'Как да се запишете'; ?></h2>
            <ul class="club-checklist">
                <li>
                    <strong><?php echo $is_en ? 'Two Varna pitches' : 'Две бази във Варна'; ?></strong>
                    <span><?php echo $is_en ? 'Group sessions at Studentska Sports Ground (Zhechka Karamfilova Pitch); 1-on-1 training on ul. Fernando Magellan.' : 'Груповите занимания са на СК „Студентска“ (игр. „Жечка Карамфилова“), а индивидуалните на ул. „Фернандо Магелан“.'; ?></span>
                </li>
                <li>
                    <strong><?php echo $is_en ? 'Join any time of the month' : 'Прием през цялата година'; ?></strong>
                    <span><?php echo $is_en ? 'No prior football experience is required, and children can start at any time of the month.' : 'Не се изисква предишен опит и децата могат да започнат по всяко време на месеца.'; ?></span>
                </li>
                <li>
                    <strong><?php echo $is_en ? 'For the first session' : 'Екипировка за първия път'; ?></strong>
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
                <h2 id="coaches-home-title"><?php echo $is_en ? 'Club coaches' : 'Треньорите на ФК Марев Старс'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($coaches_url); ?>"><?php echo $is_en ? 'Full biographies' : 'Пълни биографии'; ?> →</a>
        </div>
        <div class="coach-grid">
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/todor.jpg'); ?>" alt="<?php echo esc_attr($is_en ? 'Todor Marev' : 'Тодор Марев'); ?>" width="531" height="375" loading="lazy" decoding="async">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Senior Coach' : 'Старши треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Todor Marev' : 'Тодор Марев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? '530 appearances for Cherno More · Club all-time record' : '530 мача за ПФК „Черно море“ · №1 в историята на клуба'; ?></p>
                    <p><?php echo $is_en ? 'Former defender and long-serving Cherno More player, with deep experience in youth development.' : 'Бивш защитник и дългогодишен капитан на „Черно море“, с богат опит в клубната школа и женския футбол.'; ?></p>
                </div>
            </article>
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/marev.jpg'); ?>" alt="<?php echo esc_attr($is_en ? 'Blagovest Marev' : 'Благовест Марев'); ?>" width="760" height="475" loading="lazy" decoding="async">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Head Coach' : 'Главен треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Blagovest Marev' : 'Благовест Марев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? 'Maltese champion & Bulgaria futsal international' : 'Шампион на Малта и национал по футзал · Юноша на „Черно море“'; ?></p>
                    <p><?php echo $is_en ? 'Cherno More academy graduate with an accomplished career in football and futsal in Bulgaria and abroad.' : 'Юноша на „Черно море“ с дългогодишна кариера във футбола и футзала в България и чужбина.'; ?></p>
                </div>
            </article>
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/radev.jpg'); ?>" alt="<?php echo esc_attr($is_en ? 'Yordan Radev' : 'Йордан Радев'); ?>" width="740" height="987" loading="lazy" decoding="async">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Coach' : 'Треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Yordan Radev' : 'Йордан Радев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? 'Bulgarian U19 Champion & Cherno More Captain (2018)' : 'Шампион на България U19 и капитан на „Черно море“ (2018)'; ?></p>
                    <p><?php echo $is_en ? 'Central defender, Cherno More U19 national champion, with senior experience in Bulgaria’s Second and Third Leagues.' : 'Централен защитник, юноша и шампион на България с „Черно море“ U19, с опит във Втора и Трета лига.'; ?></p>
                </div>
            </article>
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/yonko.jpg'); ?>" alt="<?php echo esc_attr($is_en ? 'Yonko Penev' : 'Йонко Пенев'); ?>" width="600" height="480" loading="lazy" decoding="async">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Coach' : 'Треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Yonko Penev' : 'Йонко Пенев'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? 'PE Teacher · Varna BFU Referee & Youth Coach' : 'Учител по ФВС · Съдия към ЗС на БФС – Варна'; ?></p>
                    <p><?php echo $is_en ? 'Primary-school PE teacher at Dobri Chintulov School (Varna), Varna Cup medalist coach and former BFU regional referee.' : 'Учител по ФВС в ОУ „Добри Чинтулов“ (Варна), треньор на ученически отбори с призови места в „Купа Варна“ и бивш съдия на БФС.'; ?></p>
                </div>
            </article>
            <article class="coach-card">
                <img class="coach-image" src="<?php echo esc_url($assets . '/luben.jpg'); ?>" alt="<?php echo esc_attr($is_en ? 'Lyuben Lyubenov' : 'Любен Любенов'); ?>" width="560" height="434" loading="lazy" decoding="async">
                <div class="coach-copy">
                    <p class="eyebrow"><?php echo $is_en ? 'Coach' : 'Треньор'; ?></p>
                    <h3><?php echo $is_en ? 'Lyuben Lyubenov' : 'Любен Любенов'; ?></h3>
                    <p class="coach-highlight"><?php echo $is_en ? 'Former Chernomorets Balchik Midfielder' : 'Бивш полузащитник на „Черноморец“ (Балчик)'; ?></p>
                    <p><?php echo $is_en ? 'Former Chernomorets Balchik midfielder in Bulgaria’s Second League, now coaching children and youth players at Marev Stars.' : 'Бивш полузащитник на „Черноморец“ (Балчик) във Втора лига, работещ за развитието на децата и юношите в клуба.'; ?></p>
                </div>
            </article>
        </div>
    </div>
</section>

<?php
$news_q = new WP_Query(['post_type' => 'post', 'posts_per_page' => 3, 'post_status' => 'publish', 'lang' => '']);
if ($news_q->have_posts()) : ?>
<section class="band band-news-home" aria-labelledby="home-news-title">
    <div class="wrap">
        <div class="section-heading">
            <div>
                <h2 id="home-news-title"><?php echo $is_en ? 'News &amp; Videos' : 'Новини и видеа от клуба'; ?></h2>
            </div>
            <a class="text-link" href="<?php echo esc_url($news_url); ?>"><?php echo $is_en ? 'All news &amp; videos' : 'Всички новини и видеа'; ?> →</a>
        </div>
        <div class="news-grid">
            <?php while ($news_q->have_posts()) : $news_q->the_post();
                get_template_part('template-parts/news-card');
            endwhile; wp_reset_postdata(); ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="band ms-review-band" aria-labelledby="home-review-title">
    <div class="wrap">
        <div class="ms-review-strip">
            <div>
                <p class="eyebrow"><?php echo $is_en ? 'Google Business Profile' : 'Мнение от родители'; ?></p>
                <h2 id="home-review-title"><?php echo $is_en ? 'Training with Marev Stars? Leave us a Google review' : 'Тренирате при нас? Оставете отзив в Google'; ?></h2>
                <p><?php echo $is_en
                    ? 'Your feedback helps more families in Varna discover our youth football academy.'
                    : 'Вашата оценка помага на още семейства във Варна да открият школата.'; ?></p>
            </div>
            <a class="button" href="https://g.page/r/CR97zvIPSIMBEBM/review" target="_blank" rel="noopener noreferrer">
                ★ <?php echo $is_en ? 'Review us on Google' : 'Оценете ни в Google'; ?> ↗
            </a>
        </div>
    </div>
</section>

</main>

<?php get_footer(); ?>
