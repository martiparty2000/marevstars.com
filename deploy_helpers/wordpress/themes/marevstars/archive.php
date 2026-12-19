<?php
/**
 * News & custom post archive template.
 */
get_header();
$is_en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
<main class="site-main">
    <div class="wrap">
        <header class="page-heading">
            <p class="eyebrow"><?php echo $is_en ? 'Club Archive · Varna' : 'Архив на клуба · Варна'; ?></p>
            <h1><?php echo esc_html(post_type_archive_title('', false) ?: single_cat_title('', false)); ?></h1>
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
                <p><?php echo $is_en ? 'No entries published yet.' : 'Все още няма публикации.'; ?></p>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php get_footer(); ?>
