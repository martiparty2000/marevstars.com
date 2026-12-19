<?php
/**
 * Default blog index / fallback template.
 */
get_header();
$is_en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
<main class="site-main">
    <div class="wrap">
        <header class="page-heading">
            <p class="eyebrow"><?php echo $is_en ? 'From the club · Varna' : 'От клуба · Варна'; ?></p>
            <h1><?php echo $is_en ? 'Club News' : 'Клубни новини'; ?></h1>
            <p class="lead">
                <?php echo $is_en
                    ? 'Latest match updates, tournaments, and academy announcements from Marev Stars FC.'
                    : 'Актуални новини, резултати от турнири и съобщения за тренировките на ФК Марев Старс.'; ?>
            </p>
        </header>
        <?php if (have_posts()) : ?>
            <div class="card-grid-3">
                <?php while (have_posts()) : the_post(); ?>
                    <article class="club-card">
                        <?php if (has_post_thumbnail()) : ?>
                            <a href="<?php the_permalink(); ?>">
                                <?php the_post_thumbnail('medium', ['style' => 'width:100%;height:180px;object-fit:cover;border-radius:10px;margin-bottom:14px;']); ?>
                            </a>
                        <?php endif; ?>
                        <small style="color:var(--gold);font-weight:700;"><?php echo esc_html(get_the_date()); ?></small>
                        <h3 style="margin:6px 0 10px;"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h3>
                        <p><?php echo esc_html(wp_trim_words(get_the_excerpt(), 22)); ?></p>
                        <a class="button button-outline" href="<?php the_permalink(); ?>">
                            <?php echo $is_en ? 'Read more' : 'Прочети'; ?>
                        </a>
                    </article>
                <?php endwhile; ?>
            </div>
            <div style="margin-top:28px;"><?php the_posts_pagination(); ?></div>
        <?php else : ?>
            <div class="entry-card">
                <p><?php echo $is_en ? 'No news posts yet.' : 'Все още няма новини.'; ?></p>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
