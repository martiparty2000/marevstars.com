<?php
/**
 * Marev Stars FC — Frontend Admin & Coach Portal + Support Inbound Email Webhook.
 * Enables coaches/admins to manage Support Tickets, compose/reply as support@marevstars.com,
 * publish Club News with photos, and mark Cash Monthly Fees paid right on /admin-portal/.
 */

if (!defined('ABSPATH')) {
    exit;
}

function ms_user_is_staff() {
    return is_user_logged_in() && (
        current_user_can('manage_options') ||
        current_user_can('manage_woocommerce') ||
        in_array('ms_coach', (array) wp_get_current_user()->roles, true)
    );
}

/* Create Support Ticket tables cleanly once */
add_action('init', function () {
    global $wpdb;
    $ver = '1.0';
    if (get_option('ms_support_db_ver') === $ver) {
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset = $wpdb->get_charset_collate();
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';

    dbDelta("CREATE TABLE {$t_tickets} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        sender_name VARCHAR(160) NOT NULL DEFAULT '',
        sender_email VARCHAR(200) NOT NULL DEFAULT '',
        subject VARCHAR(255) NOT NULL DEFAULT '',
        status VARCHAR(32) NOT NULL DEFAULT 'waiting',
        email_message_id VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY status_idx (status)
    ) {$charset};");

    dbDelta("CREATE TABLE {$t_msgs} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        ticket_id BIGINT UNSIGNED NOT NULL,
        author_label VARCHAR(160) NOT NULL DEFAULT '',
        is_staff TINYINT(1) NOT NULL DEFAULT 0,
        body LONGTEXT NOT NULL,
        email_message_id VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY ticket_idx (ticket_id)
    ) {$charset};");

    update_option('ms_support_db_ver', $ver);
});

/* Helper: send plain clean white/black support email (threaded when replying) */
function ms_send_support_email($to_email, $subject, $plain_body, $in_reply_to = '') {
    $headers = [
        'Content-Type: text/plain; charset=UTF-8',
        'From: Marev Stars FC <support@marevstars.com>',
        'Reply-To: Marev Stars FC <support@marevstars.com>',
    ];
    if ($in_reply_to !== '') {
        $clean_ref = trim(str_replace(["\r", "\n"], '', $in_reply_to));
        $headers[] = 'In-Reply-To: ' . $clean_ref;
        $headers[] = 'References: ' . $clean_ref;
    }
    return wp_mail($to_email, $subject, $plain_body, $headers);
}

/* Inbound Email Webhook from Cloudflare Email Worker: POST https://marevstars.com/support/inbound-email/ */
add_action('init', function () {
    $req_uri = $_SERVER['REQUEST_URI'] ?? '';
    $path    = trim((string) parse_url($req_uri, PHP_URL_PATH), '/');
    if ($path !== 'support/inbound-email') {
        return;
    }

    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET' || $method === 'HEAD') {
        wp_safe_redirect(home_url('/admin-portal/'));
        exit;
    }
    if ($method !== 'POST') {
        status_header(405);
        exit('Method Not Allowed');
    }

    $expected = defined('SUPPORT_WEBHOOK_SECRET') ? (string) SUPPORT_WEBHOOK_SECRET : '';
    $provided = (string) ($_SERVER['HTTP_X_SUPPORT_WEBHOOK_SECRET'] ?? '');
    if ($expected === '' || !hash_equals($expected, $provided)) {
        status_header(403);
        header('Content-Type: application/json');
        echo wp_json_encode(['ok' => false, 'error' => 'forbidden']);
        exit;
    }

    $raw  = file_get_contents('php://input');
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        status_header(400);
        header('Content-Type: application/json');
        echo wp_json_encode(['ok' => false, 'error' => 'invalid_json']);
        exit;
    }

    $from_raw   = trim((string) ($data['from_email'] ?? ''));
    $subject    = trim((string) ($data['subject'] ?? 'Ново запитване'));
    $body_text  = trim((string) ($data['text'] ?? ''));
    $msg_id     = trim((string) ($data['message_id'] ?? ''));
    $in_reply   = trim((string) ($data['in_reply_to'] ?? ''));
    $references = trim((string) ($data['references'] ?? ''));

    $sender_name  = '';
    $sender_email = $from_raw;
    if (preg_match('/^(.*)<([^>]+)>/', $from_raw, $m)) {
        $sender_name  = trim(trim($m[1]), "\"' ");
        $sender_email = trim($m[2]);
    }
    $sender_email = sanitize_email($sender_email);
    if (!$sender_email || stripos($sender_email, '@marevstars.com') !== false) {
        header('Content-Type: application/json');
        echo wp_json_encode(['ok' => true, 'ignored' => true]);
        exit;
    }
    if ($sender_name === '') {
        $sender_name = $sender_email;
    }

    global $wpdb;
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';
    $now       = current_time('mysql');

    // Match existing ticket by [#ID] in subject or matching email thread
    $ticket = null;
    if (preg_match('/#(\d+)/', $subject, $tm)) {
        $tid = (int) $tm[1];
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t_tickets} WHERE id = %d", $tid));
    }
    if (!$ticket && $sender_email !== '') {
        if ($in_reply !== '' || $references !== '') {
            $ticket = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$t_tickets} WHERE sender_email = %s ORDER BY id DESC LIMIT 1",
                $sender_email
            ));
        }
    }

    if ($ticket) {
        $wpdb->insert($t_msgs, [
            'ticket_id'        => (int) $ticket->id,
            'author_label'     => $sender_name,
            'is_staff'         => 0,
            'body'             => $body_text,
            'email_message_id' => $msg_id,
            'created_at'       => $now,
        ]);

        if ($ticket->status === 'archived') {
            $closed_reply = "Здравейте,\n\nЗапитването ви с номер #{$ticket->id} е вече приключено и архивирано.\nАко имате нов въпрос, моля пишете с нова тема на support@marevstars.com или се обадете на 089 917 3417.\n\nПоздрави,\nФК Марев Старс";
            ms_send_support_email($sender_email, "Re: {$subject} [#{$ticket->id}]", $closed_reply, $msg_id);
        } else {
            $wpdb->update($t_tickets, [
                'status'           => 'waiting',
                'email_message_id' => $msg_id ?: $ticket->email_message_id,
                'updated_at'       => $now,
            ], ['id' => (int) $ticket->id]);
        }

        header('Content-Type: application/json');
        echo wp_json_encode(['ok' => true, 'ticket_id' => (int) $ticket->id]);
        exit;
    }

    // Create new ticket + send clean plain acknowledgment email
    $wpdb->insert($t_tickets, [
        'sender_name'      => $sender_name,
        'sender_email'     => $sender_email,
        'subject'          => mb_substr($subject, 0, 240),
        'status'           => 'waiting',
        'email_message_id' => $msg_id,
        'created_at'       => $now,
        'updated_at'       => $now,
    ]);
    $new_id = (int) $wpdb->insert_id;

    $wpdb->insert($t_msgs, [
        'ticket_id'        => $new_id,
        'author_label'     => $sender_name,
        'is_staff'         => 0,
        'body'             => $body_text,
        'email_message_id' => $msg_id,
        'created_at'       => $now,
    ]);

    $ack = "Здравейте,\n\nПолучихме вашето съобщение (запитване #{$new_id}) и ще ви отговорим възможно най-скоро.\nПри спешен въпрос можете да се свържете с треньора Благовест Марев на 089 917 3417.\n\nПоздрави,\nФК Марев Старс\nhttps://marevstars.com";
    ms_send_support_email($sender_email, "Re: {$subject} [#{$new_id}]", $ack, $msg_id);

    header('Content-Type: application/json');
    echo wp_json_encode(['ok' => true, 'ticket_id' => $new_id]);
    exit;
}, 1);

/* Handle Staff Portal POST actions before template output */
add_action('template_redirect', function () {
    if (!ms_user_is_staff() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || empty($_POST['ms_portal_action'])) {
        return;
    }
    if (!isset($_POST['ms_portal_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_portal_nonce'])), 'ms_portal_act')) {
        wp_die('Invalid security token.');
    }

    global $wpdb;
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';
    $act       = sanitize_key($_POST['ms_portal_action']);
    $user      = wp_get_current_user();
    $staff_lbl = $user->display_name ?: $user->user_login;
    $now       = current_time('mysql');
    $redir     = strtok(home_url($_SERVER['REQUEST_URI'] ?? '/admin-portal/'), '?');

    if ($act === 'reply_ticket') {
        $tid  = (int) ($_POST['ticket_id'] ?? 0);
        $body = trim((string) wp_unslash($_POST['reply_body'] ?? ''));
        $row  = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t_tickets} WHERE id = %d", $tid));
        if ($row && $body !== '') {
            $wpdb->insert($t_msgs, [
                'ticket_id'    => $tid,
                'author_label' => $staff_lbl,
                'is_staff'     => 1,
                'body'         => $body,
                'created_at'   => $now,
            ]);
            $wpdb->update($t_tickets, ['status' => 'in_progress', 'updated_at' => $now], ['id' => $tid]);
            $subj = (strpos($row->subject, "#{$tid}") !== false) ? "Re: {$row->subject}" : "Re: {$row->subject} [#{$tid}]";
            ms_send_support_email($row->sender_email, $subj, $body . "\n\n--\nФК Марев Старс · support@marevstars.com · 089 917 3417", $row->email_message_id);
        }
        wp_safe_redirect($redir . '?tab=support&notice=replied#ticket-' . $tid);
        exit;
    }

    if ($act === 'ticket_status') {
        $tid    = (int) ($_POST['ticket_id'] ?? 0);
        $status = sanitize_key($_POST['new_status'] ?? 'archived');
        if (in_array($status, ['waiting', 'in_progress', 'archived'], true)) {
            $wpdb->update($t_tickets, ['status' => $status, 'updated_at' => $now], ['id' => $tid]);
        }
        wp_safe_redirect($redir . '?tab=support&notice=status#ticket-' . $tid);
        exit;
    }

    if ($act === 'compose_email') {
        $to_raw  = sanitize_email(wp_unslash($_POST['to_email'] ?? ''));
        $subject = sanitize_text_field(wp_unslash($_POST['email_subject'] ?? ''));
        $body    = trim((string) wp_unslash($_POST['email_body'] ?? ''));
        if ($to_raw && $subject !== '' && $body !== '') {
            ms_send_support_email($to_raw, $subject, $body . "\n\n--\nФК Марев Старс · support@marevstars.com · 089 917 3417");
            $wpdb->insert($t_tickets, [
                'sender_name'  => $to_raw,
                'sender_email' => $to_raw,
                'subject'      => $subject,
                'status'       => 'in_progress',
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
            $new_id = (int) $wpdb->insert_id;
            $wpdb->insert($t_msgs, [
                'ticket_id'    => $new_id,
                'author_label' => $staff_lbl . ' (Изходящ имейл)',
                'is_staff'     => 1,
                'body'         => $body,
                'created_at'   => $now,
            ]);
            wp_safe_redirect($redir . '?tab=support&notice=sent');
            exit;
        }
        wp_safe_redirect($redir . '?tab=support&notice=err');
        exit;
    }

    if ($act === 'add_news') {
        $title   = sanitize_text_field(wp_unslash($_POST['news_title'] ?? ''));
        $content = wp_kses_post(wp_unslash($_POST['news_body'] ?? ''));
        if ($title !== '' && $content !== '') {
            $post_id = wp_insert_post([
                'post_type'    => 'post',
                'post_status'  => 'publish',
                'post_title'   => $title,
                'post_content' => $content,
                'post_author'  => get_current_user_id(),
            ]);
            if ($post_id && !is_wp_error($post_id) && !empty($_FILES['news_image']['name'])) {
                require_once ABSPATH . 'wp-admin/includes/image.php';
                require_once ABSPATH . 'wp-admin/includes/file.php';
                require_once ABSPATH . 'wp-admin/includes/media.php';
                $att_id = media_handle_upload('news_image', $post_id);
                if (!is_wp_error($att_id)) {
                    set_post_thumbnail($post_id, $att_id);
                }
            }
            if (function_exists('pll_set_post_language')) {
                pll_set_post_language($post_id, 'bg');
            }
        }
        wp_safe_redirect($redir . '?tab=news&notice=published');
        exit;
    }

    if ($act === 'delete_news') {
        $pid = (int) ($_POST['post_id'] ?? 0);
        if ($pid > 0 && get_post_type($pid) === 'post') {
            wp_trash_post($pid);
        }
        wp_safe_redirect($redir . '?tab=news&notice=deleted');
        exit;
    }

    if ($act === 'mark_paid') {
        $oid = (int) ($_POST['order_id'] ?? 0);
        $order = function_exists('wc_get_order') ? wc_get_order($oid) : null;
        if ($order) {
            $order->update_status('completed', 'Отбелязано като платено от ' . $staff_lbl);
        }
        wp_safe_redirect($redir . '?tab=fees&notice=paid');
        exit;
    }
});

/* Shortcode: [marevstars_admin_portal] */
add_shortcode('marevstars_admin_portal', function () {
    if (!ms_user_is_staff()) {
        $login = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : wp_login_url();
        return '<div class="entry-card"><h2>Админ панел (само за треньори и ръководство)</h2><p style="margin:12px 0 18px;color:var(--muted);">Влезте с вашия служебен профил.</p><a class="button" href="' . esc_url($login) . '">Вход в профил →</a></div>';
    }

    try {
    global $wpdb;
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';
    $tab       = sanitize_key($_GET['tab'] ?? 'support');
    $notice    = sanitize_key($_GET['notice'] ?? '');
    $base_url  = get_permalink();

    $tickets = $wpdb->get_results("SELECT * FROM {$t_tickets} ORDER BY updated_at DESC LIMIT 60");
    if (!is_array($tickets)) {
        $tickets = [];
    }
    $grouped = ['waiting' => [], 'in_progress' => [], 'archived' => []];
    foreach ($tickets as $tk) {
        $st = isset($grouped[$tk->status]) ? $tk->status : 'waiting';
        $grouped[$st][] = $tk;
    }

    $recent_orders = function_exists('wc_get_orders') ? wc_get_orders(['type' => 'shop_order', 'limit' => 25, 'orderby' => 'date', 'order' => 'DESC']) : [];
    if (!is_array($recent_orders)) {
        $recent_orders = [];
    }
    $parent_emails = [];
    foreach ($recent_orders as $ro) {
        if (!is_object($ro) || !method_exists($ro, 'get_billing_email')) {
            continue;
        }
        $em = $ro->get_billing_email();
        if ($em) {
            $parent_emails[$em] = trim($ro->get_formatted_billing_full_name() . ' (' . $em . ')');
        }
    }

    ob_start();
    ?>
    <header class="page-heading">
        <p class="eyebrow">ФК Марев Старс · Управление</p>
        <h1>Админ панел</h1>
    </header>

    <?php if ($notice) : ?>
        <div class="woocommerce-message" style="margin-bottom:20px;">
            <?php
            $msgs_map = [
                'replied'   => 'Отговорът беше изпратен от support@marevstars.com.',
                'sent'      => 'Имейлът беше изпратен успешно от support@marevstars.com.',
                'status'    => 'Статусът на запитването е обновен.',
                'published' => 'Новината беше публикувана на сайта.',
                'deleted'   => 'Новината беше премахната.',
                'paid'      => 'Месечната такса е отбелязана като платена.',
                'err'       => 'Моля попълнете валиден имейл, тема и текст.',
            ];
            echo esc_html($msgs_map[$notice] ?? 'Запазено.');
            ?>
        </div>
    <?php endif; ?>

    <nav class="ms-portal-tabs">
        <a class="<?php echo $tab === 'support' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'support', $base_url)); ?>">
            Поддръжка и имейли (<?php echo count($grouped['waiting']); ?> чакащи)
        </a>
        <a class="<?php echo $tab === 'news' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'news', $base_url)); ?>">
            Новини (Добави / Списък)
        </a>
        <a class="<?php echo $tab === 'fees' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'fees', $base_url)); ?>">
            Плащания и такси
        </a>
        <a href="<?php echo esc_url(admin_url()); ?>">WP Админ (Играчи / Мачове) ↗</a>
    </nav>

    <?php if ($tab === 'support') : ?>
        <div class="ms-portal-card" style="margin-bottom:28px;">
            <p class="eyebrow">Директен имейл от support@marevstars.com</p>
            <h2 style="margin-bottom:14px;">Изпрати нов имейл (до родител / за поръчка)</h2>
            <form method="post" class="ms-portal-form">
                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                <input type="hidden" name="ms_portal_action" value="compose_email">
                <div class="ms-portal-row2">
                    <div>
                        <label>До (Имейл на получател)</label>
                        <input type="email" name="to_email" list="ms-parent-emails" required placeholder="parent@example.com">
                        <datalist id="ms-parent-emails">
                            <?php foreach ($parent_emails as $em => $lbl) : ?>
                                <option value="<?php echo esc_attr($em); ?>"><?php echo esc_html($lbl); ?></option>
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div>
                        <label>Тема (Относно)</label>
                        <input type="text" name="email_subject" required placeholder="Напр. Информация за месечна такса / тренировка">
                    </div>
                </div>
                <div style="margin-top:12px;">
                    <label>Съобщение</label>
                    <textarea name="email_body" rows="4" required placeholder="Здравейте,..."></textarea>
                </div>
                <button class="button" type="submit" style="margin-top:14px;">Изпрати от support@marevstars.com →</button>
            </form>
        </div>

        <?php
        $sections = [
            'waiting'     => ['Чака отговор', 'badge-wait'],
            'in_progress' => ['В обработка (Отговорени)', 'badge-prog'],
            'archived'    => ['Архивирани / Приключени', 'badge-arch'],
        ];
        foreach ($sections as $st_key => $st_info) : ?>
            <section class="ms-ticket-section">
                <h2 style="margin:26px 0 14px;"><?php echo esc_html($st_info[0]); ?> (<?php echo count($grouped[$st_key]); ?>)</h2>
                <?php if (empty($grouped[$st_key])) : ?>
                    <p style="color:var(--muted);">Няма запитвания в тази секция.</p>
                <?php else : ?>
                    <div class="ms-ticket-list">
                        <?php foreach ($grouped[$st_key] as $tk) :
                            $msgs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t_msgs} WHERE ticket_id = %d ORDER BY id ASC", (int) $tk->id));
                        ?>
                        <article class="ms-ticket-card" id="ticket-<?php echo (int) $tk->id; ?>">
                            <div class="ms-ticket-head">
                                <div>
                                    <span class="eyebrow">#<?php echo (int) $tk->id; ?> · <?php echo esc_html($tk->sender_email); ?></span>
                                    <h3><?php echo esc_html($tk->subject); ?></h3>
                                    <small style="color:var(--muted);">От: <?php echo esc_html($tk->sender_name); ?> · <?php echo esc_html($tk->updated_at); ?></small>
                                </div>
                                <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;">
                                    <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                    <input type="hidden" name="ms_portal_action" value="ticket_status">
                                    <input type="hidden" name="ticket_id" value="<?php echo (int) $tk->id; ?>">
                                    <?php if ($st_key !== 'archived') : ?>
                                        <button class="button button-outline" type="submit" name="new_status" value="archived" style="min-height:36px;padding:6px 12px;">Архивирай (Приключи)</button>
                                    <?php else : ?>
                                        <button class="button button-outline" type="submit" name="new_status" value="waiting" style="min-height:36px;padding:6px 12px;">Отвори отново</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                            <div class="ms-ticket-thread">
                                <?php foreach ($msgs as $m) : ?>
                                    <div class="ms-msg <?php echo $m->is_staff ? 'is-staff' : 'is-user'; ?>">
                                        <strong><?php echo esc_html($m->author_label); ?> <small>(<?php echo esc_html($m->created_at); ?>)</small></strong>
                                        <p><?php echo nl2br(esc_html($m->body)); ?></p>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($st_key !== 'archived') : ?>
                                <form method="post" class="ms-reply-form">
                                    <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                    <input type="hidden" name="ms_portal_action" value="reply_ticket">
                                    <input type="hidden" name="ticket_id" value="<?php echo (int) $tk->id; ?>">
                                    <textarea name="reply_body" rows="3" required placeholder="Напишете отговор до <?php echo esc_attr($tk->sender_email); ?>..."></textarea>
                                    <button class="button" type="submit" style="margin-top:10px;">Изпрати отговор →</button>
                                </form>
                            <?php endif; ?>
                        </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>

    <?php elseif ($tab === 'news') : ?>
        <div class="ms-portal-card" style="margin-bottom:28px;">
            <p class="eyebrow">Новини и турнири</p>
            <h2 style="margin-bottom:14px;">Публикувай нова новина</h2>
            <form method="post" enctype="multipart/form-data" class="ms-portal-form">
                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                <input type="hidden" name="ms_portal_action" value="add_news">
                <div class="ms-portal-row2">
                    <div>
                        <label>Заглавие на новината</label>
                        <input type="text" name="news_title" required placeholder="Напр. Победа за Марев Старс U15">
                    </div>
                    <div>
                        <label>Снимка (по избор)</label>
                        <input type="file" name="news_image" accept="image/*">
                    </div>
                </div>
                <div style="margin-top:12px;">
                    <label>Текст на новината</label>
                    <textarea name="news_body" rows="5" required placeholder="Въведете текста тук..."></textarea>
                </div>
                <button class="button" type="submit" style="margin-top:14px;">Публикувай новина →</button>
            </form>
        </div>

        <?php $posts = get_posts(['post_type' => 'post', 'posts_per_page' => 20, 'post_status' => 'publish']); ?>
        <div class="ms-portal-card">
            <h2 style="margin-bottom:14px;">Публикувани новини (<?php echo count($posts); ?>)</h2>
            <?php if (empty($posts)) : ?>
                <p style="color:var(--muted);">Все още няма публикации.</p>
            <?php else : ?>
                <div class="ms-admin-list">
                    <?php foreach ($posts as $p) : ?>
                        <div class="ms-admin-list-row">
                            <div>
                                <strong><a href="<?php echo esc_url(get_permalink($p)); ?>" style="color:#fff;text-decoration:none;"><?php echo esc_html($p->post_title); ?></a></strong>
                                <small style="display:block;color:var(--muted);"><?php echo esc_html(get_the_date('d.m.Y H:i', $p)); ?></small>
                            </div>
                            <form method="post">
                                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                <input type="hidden" name="ms_portal_action" value="delete_news">
                                <input type="hidden" name="post_id" value="<?php echo (int) $p->ID; ?>">
                                <button class="button button-outline" type="submit" style="min-height:36px;padding:6px 12px;">Изтрий</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif ($tab === 'fees') : ?>
        <div class="ms-portal-card">
            <p class="eyebrow">Месечни такси (65,00 €)</p>
            <h2 style="margin-bottom:14px;">Последни поръчки и плащания</h2>
            <?php if (empty($recent_orders)) : ?>
                <p style="color:var(--muted);">Все още няма поръчки.</p>
            <?php else : ?>
                <div style="overflow-x:auto;">
                    <table class="shop_table" style="width:100%;">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Месец / Дете / Група</th>
                                <th>Родител</th>
                                <th>Сума</th>
                                <th>Статус</th>
                                <th>Действие</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_orders as $ord) :
                                if (!is_object($ord) || !method_exists($ord, 'get_order_number')) {
                                    continue;
                                }
                                $st = $ord->get_status();
                                $paid = in_array($st, ['completed', 'processing'], true);
                            ?>
                            <tr>
                                <td><strong>#<?php echo esc_html($ord->get_order_number()); ?></strong></td>
                                <td><?php echo esc_html($ord->get_customer_note() ?: '—'); ?></td>
                                <td><?php echo esc_html($ord->get_formatted_billing_full_name()); ?><br><small style="color:var(--muted);"><?php echo esc_html($ord->get_billing_email()); ?></small></td>
                                <td><strong><?php echo wp_kses_post($ord->get_formatted_order_total()); ?></strong></td>
                                <td><?php echo esc_html(wc_get_order_status_name($st)); ?></td>
                                <td>
                                    <?php if (!$paid) : ?>
                                        <form method="post">
                                            <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                            <input type="hidden" name="ms_portal_action" value="mark_paid">
                                            <input type="hidden" name="order_id" value="<?php echo (int) $ord->get_id(); ?>">
                                            <button class="button" type="submit" style="min-height:34px;padding:6px 12px;">Отбележи Платено</button>
                                        </form>
                                    <?php else : ?>
                                        <span style="color:var(--pitch-soft);font-weight:700;">Платено</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php
    return ob_get_clean();
    } catch (\Throwable $e) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        return '<div class="entry-card"><h2>Админ панел — грешка при зареждане</h2><p>' . esc_html($e->getMessage()) . '</p></div>';
    }
});
