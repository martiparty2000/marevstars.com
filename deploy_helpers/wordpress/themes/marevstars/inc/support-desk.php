<?php
/**
 * Marev Stars FC - Standalone Support Desk App
 * Accessible at https://marevstars.com/support-desk/ (and https://support.marevstars.com/ when DNS CNAME is pointed).
 * Isolated full-viewport helpdesk UI outside the public website theme.
 */

if (!defined('ABSPATH')) {
    exit;
}

function ms_is_support_desk_request() {
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === 'support.marevstars.com') {
        return true;
    }
    $path = trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
    return ($path === 'support-desk' || strpos($path, 'support-desk/') === 0);
}

function ms_support_desk_url($args = []) {
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    $base = ($host === 'support.marevstars.com')
        ? 'https://support.marevstars.com/'
        : home_url('/support-desk/');
    return empty($args) ? $base : add_query_arg($args, $base);
}

add_filter('allowed_redirect_hosts', function ($hosts) {
    $hosts[] = 'support.marevstars.com';
    return array_unique($hosts);
});

/* Handle POST actions for Support Desk (login + ticket actions) and render standalone HTML app */
add_action('template_redirect', function () {
    if (!ms_is_support_desk_request()) {
        return;
    }

    // Never index or cache the staff support desk
    header('X-Robots-Tag: noindex, nofollow', true);
    nocache_headers();

    $assets   = get_template_directory_uri() . '/assets';
    $acct_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/moyat-profil/');
    if (function_exists('marevstars_lang') && marevstars_lang() === 'en') {
        $acct_url = home_url('/moyat-profil/');
    }

    // 1. Always sign in via main website login (includes Cloudflare Turnstile + Club Email 2FA)
    if (!is_user_logged_in()) {
        $login_redir = add_query_arg('redirect_to', ms_support_desk_url(), $acct_url);
        wp_safe_redirect($login_redir);
        exit;
    }

    // 2. Render Access Denied screen if logged in as parent/non-staff
    if (!ms_user_is_staff()) {
        ms_render_support_desk_denied($assets, $acct_url);
        exit;
    }

    // 3. Handle Support Ticket / Compose POST Actions
    global $wpdb;
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';
    $user      = wp_get_current_user();
    $staff_lbl = $user->display_name ?: $user->user_login;
    $now       = current_time('mysql');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_POST['ms_sd_action'])) {
        if (!isset($_POST['ms_sd_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_sd_nonce'])), 'ms_sd_act')) {
            wp_die('Invalid security token.');
        }
        $act = sanitize_key($_POST['ms_sd_action']);

        if ($act === 'reply_ticket' || $act === 'reply_archive') {
            $tid          = (int) ($_POST['ticket_id'] ?? 0);
            $body         = trim((string) wp_unslash($_POST['reply_body'] ?? ''));
            $should_arch  = ($act === 'reply_archive' || !empty($_POST['archive_after']));
            $row          = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t_tickets} WHERE id = %d", $tid));
            $mail_ok      = false;
            $next_status  = $should_arch ? 'archived' : 'in_progress';
            if ($row && $body !== '') {
                $subj    = (strpos($row->subject, "#{$tid}") !== false) ? "Re: {$row->subject}" : "Re: {$row->subject} [#{$tid}]";
                $mail_ok = function_exists('ms_send_support_email')
                    ? ms_send_support_email($row->sender_email, ms_decode_mime_header($subj), $body . "\n\n--\nMarev Stars FC · support@marevstars.com · 089 917 3417", $row->email_message_id)
                    : wp_mail($row->sender_email, ms_decode_mime_header($subj), $body);
                $wpdb->insert($t_msgs, [
                    'ticket_id'    => $tid,
                    'author_label' => $staff_lbl,
                    'is_staff'     => 1,
                    'body'         => $body,
                    'created_at'   => $now,
                ]);
                $wpdb->update($t_tickets, ['status' => $next_status, 'updated_at' => $now], ['id' => $tid]);
            }
            $notice   = $mail_ok ? ($should_arch ? 'replied_arch' : 'replied') : 'mail_err';
            $from_box = sanitize_key($_POST['box'] ?? '');
            $dest_box = ($should_arch && in_array($from_box, ['waiting', 'in_progress', 'sent'], true)) ? $from_box : $next_status;
            $redir_args = ['box' => $dest_box, 'notice' => $notice];
            if (!$should_arch || $dest_box === $next_status) {
                $redir_args['tid'] = $tid;
            }
            wp_safe_redirect(ms_support_desk_url($redir_args));
            exit;
        }

        if ($act === 'ticket_status') {
            $tid      = (int) ($_POST['ticket_id'] ?? 0);
            $status   = sanitize_key($_POST['new_status'] ?? 'archived');
            $from_box = sanitize_key($_POST['box'] ?? '');
            if (in_array($status, ['waiting', 'in_progress', 'archived'], true)) {
                $wpdb->update($t_tickets, ['status' => $status, 'updated_at' => $now], ['id' => $tid]);
            }
            $dest_box   = ($status === 'archived' && in_array($from_box, ['waiting', 'in_progress', 'sent'], true)) ? $from_box : $status;
            $redir_args = [
                'box'    => $dest_box,
                'notice' => ($status === 'archived' ? 'archived' : 'status'),
            ];
            if ($status !== 'archived') {
                $row_after = $wpdb->get_row($wpdb->prepare("SELECT direction FROM {$t_tickets} WHERE id = %d", $tid));
                if ($row_after && ($row_after->direction ?? 'inbound') === 'outbound' && $from_box === 'archived') {
                    $redir_args['box'] = 'sent';
                }
                $redir_args['tid'] = $tid;
            }
            wp_safe_redirect(ms_support_desk_url($redir_args));
            exit;
        }

        if ($act === 'delete_ticket') {
            $tid = (int) ($_POST['ticket_id'] ?? 0);
            $box = sanitize_key($_POST['box'] ?? 'waiting');
            if ($tid > 0) {
                $wpdb->delete($t_msgs, ['ticket_id' => $tid]);
                $wpdb->delete($t_tickets, ['id' => $tid]);
            }
            wp_safe_redirect(ms_support_desk_url(['box' => $box, 'notice' => 'deleted']));
            exit;
        }

        if ($act === 'compose_email') {
            $to_raw  = sanitize_email(wp_unslash($_POST['to_email'] ?? ''));
            $subject = sanitize_text_field(wp_unslash($_POST['email_subject'] ?? ''));
            $body    = trim((string) wp_unslash($_POST['email_body'] ?? ''));
            if ($to_raw && $subject !== '' && $body !== '') {
                $mail_ok = function_exists('ms_send_support_email')
                    ? ms_send_support_email($to_raw, $subject, $body . "\n\n--\nMarev Stars FC · support@marevstars.com · 089 917 3417")
                    : wp_mail($to_raw, $subject, $body);
                $wpdb->insert($t_tickets, [
                    'sender_name'  => $to_raw,
                    'sender_email' => $to_raw,
                    'subject'      => $subject,
                    'direction'    => 'outbound',
                    'status'       => 'in_progress',
                    'created_at'   => $now,
                    'updated_at'   => $now,
                ]);
                $new_id = (int) $wpdb->insert_id;
                $wpdb->insert($t_msgs, [
                    'ticket_id'    => $new_id,
                    'author_label' => $staff_lbl . ' (support@marevstars.com)',
                    'is_staff'     => 1,
                    'body'         => $body,
                    'created_at'   => $now,
                ]);
                wp_safe_redirect(ms_support_desk_url(['box' => 'sent', 'tid' => $new_id, 'notice' => ($mail_ok ? 'sent' : 'mail_err')]));
                exit;
            }
            wp_safe_redirect(ms_support_desk_url(['view' => 'compose', 'notice' => 'err']));
            exit;
        }
    }

    // 4. Load Tickets & Render Full-Viewport Support Desk UI
    $box  = sanitize_key($_GET['box'] ?? 'waiting');
    $view = sanitize_key($_GET['view'] ?? 'inbox');
    if (!in_array($box, ['waiting', 'in_progress', 'sent', 'archived'], true)) {
        $box = 'waiting';
    }
    $notice = sanitize_key($_GET['notice'] ?? '');
    $all_tickets = $wpdb->get_results("SELECT * FROM {$t_tickets} ORDER BY updated_at DESC LIMIT 120");
    if (!is_array($all_tickets)) {
        $all_tickets = [];
    }

    $grouped = [
        'waiting'     => [],
        'in_progress' => [],
        'sent'        => [],
        'archived'    => [],
    ];
    foreach ($all_tickets as $tk) {
        if ($tk->status === 'archived') {
            $grouped['archived'][] = $tk;
            continue;
        }
        if (($tk->direction ?? 'inbound') === 'outbound') {
            $grouped['sent'][] = $tk;
            continue;
        }
        $st = isset($grouped[$tk->status]) ? $tk->status : 'waiting';
        $grouped[$st][] = $tk;
    }

    // Preload last message preview snippet for every ticket in current folder
    $list = $grouped[$box];
    $snippets = [];
    if (!empty($list)) {
        $ids = implode(',', array_map(function ($r) { return (int) $r->id; }, $list));
        $last_rows = $wpdb->get_results("SELECT m.ticket_id, m.body FROM {$t_msgs} m INNER JOIN (SELECT ticket_id, MAX(id) AS max_id FROM {$t_msgs} WHERE ticket_id IN ({$ids}) GROUP BY ticket_id) x ON x.max_id = m.id");
        if (is_array($last_rows)) {
            foreach ($last_rows as $lr) {
                $clean = function_exists('ms_clean_email_body') ? ms_clean_email_body($lr->body) : trim((string) $lr->body);
                $snippets[(int) $lr->ticket_id] = wp_trim_words(preg_replace('/\s+/', ' ', $clean), 14, '...');
            }
        }
    }

    $active_tid = (int) ($_GET['tid'] ?? 0);
    $selected   = null;
    foreach ($list as $cand) {
        if ((int) $cand->id === $active_tid) {
            $selected = $cand;
            break;
        }
    }
    if (!$selected && !empty($list) && $active_tid === 0 && !wp_is_mobile()) {
        $selected = $list[0];
    }

    $msgs = [];
    if ($selected && $view !== 'compose') {
        $msgs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t_msgs} WHERE ticket_id = %d ORDER BY id ASC", (int) $selected->id));
        if (!is_array($msgs)) {
            $msgs = [];
        }
    }

    $all_users = get_users(['orderby' => 'display_name', 'order' => 'ASC', 'number' => 150]);
    ms_render_support_desk_app([
        'assets'    => $assets,
        'staff_lbl' => $staff_lbl,
        'box'       => $box,
        'view'      => $view,
        'notice'    => $notice,
        'grouped'   => $grouped,
        'list'      => $list,
        'snippets'  => $snippets,
        'selected'  => $selected,
        'msgs'      => $msgs,
        'all_users' => $all_users,
    ]);
    exit;
}, 2);

function ms_render_support_desk_denied($assets, $acct_url) {
    $switch_url = wp_logout_url(add_query_arg('redirect_to', ms_support_desk_url(), $acct_url));
    ?>
    <!DOCTYPE html>
    <html lang="bg">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>Достъп · Marev Stars Support</title>
        <link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url($assets . '/favicon-tab.png'); ?>">
        <link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url($assets . '/favicon-dark.png'); ?>">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Roboto+Condensed:wght@700&display=swap&subset=cyrillic,latin">
        <style>
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 20px; background: #05111c; color: #f3f6fa; font-family: 'Inter', sans-serif; }
            .box { width: 100%; max-width: 410px; padding: 30px 26px; border: 1px solid #213e58; border-top: 3px solid #e7bd53; border-radius: 12px; background: #0b1f31; text-align: center; }
            img { width: 52px; height: 52px; margin: 0 auto 14px; display: block; object-fit: contain; }
            h1 { margin: 0 0 10px; font-family: 'Roboto Condensed', sans-serif; font-size: 1.55rem; }
            p { margin: 0 0 20px; color: #98b1c7; font-size: .92rem; line-height: 1.55; }
            .btn { display: block; width: 100%; padding: 12px 16px; border-radius: 7px; background: #e7bd53; color: #06131f; font-weight: 800; text-decoration: none; margin-bottom: 10px; }
            .link { color: #e7bd53; text-decoration: none; font-size: .85rem; font-weight: 600; }
        </style>
    </head>
    <body>
        <main class="box">
            <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс">
            <h1>Само за треньори и администратори</h1>
            <p>Влезли сте с родителски профил, който няма достъп до Support Desk.</p>
            <a class="btn" href="<?php echo esc_url($switch_url); ?>">Влез с треньорски / админ профил →</a>
            <a class="link" href="<?php echo esc_url($acct_url); ?>">← Към моя профил</a>
        </main>
    </body>
    </html>
    <?php
}

function ms_get_support_desk_templates() {
    return [
        [
            'label' => 'Такса (Напомняне)',
            'subj'  => 'Напомняне за месечна такса - ФК Марев Старс',
            'text'  => "Здравейте,\n\nНапомняме ви за месечната тренировъчна такса (65,00 €). Можете да я отчетете на треньора на терена преди или след тренировка.\n\nАко имате още въпроси, отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Такса (Потвърдена)',
            'subj'  => 'Потвърждение за месечна такса - ФК Марев Старс',
            'text'  => "Здравейте,\n\nПотвърждаваме, че месечната тренировъчна такса (65,00 €) е отчетена успешно. При допълнителни въпроси можете да отговорите директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['reply', 'compose'],
        ],
        [
            'label' => 'График и терен',
            'subj'  => 'График на тренировките - ФК Марев Старс',
            'text'  => "Здравейте,\n\nТренировките се провеждат на СК „Студентска“ (игрище „Жечка Карамфилова“), Варна:\n- Деца 7-12 г.: Понеделник, Сряда и Четвъртък от 18:00 до 19:00 ч.\n- Юноши 13-16 г.: Понеделник, Сряда и Петък от 20:00 до 21:00 ч.\n\nАко имате още въпроси, отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Пробна тренировка',
            'subj'  => 'Безплатна пробна тренировка - ФК Марев Старс',
            'text'  => "Здравейте,\n\nЗаповядайте на безплатна първа тренировка на СК „Студентска“ (игрище „Жечка Карамфилова“)! Моля носете спортно облекло, стоножки/маратонки (без метални бутони) и вода.\n\nЗа потвърждение на ден и група или при още въпроси отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Промяна / Отмяна',
            'subj'  => 'Важно: промяна в тренировката - ФК Марев Старс',
            'text'  => "Здравейте,\n\nУведомяваме ви, че планираната тренировка днес ще бъде с променен час / се отменя. Ще ви пишем своевременно за следващата тренировка.\n\nАко имате още въпроси, отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Екипировка',
            'subj'  => 'Клубна екипировка - ФК Марев Старс',
            'text'  => "Здравейте,\n\nЗа поръчка или смяна на размер на клубен екип / анцуг, моля уточнете желания размер с треньора на терена или в отговор директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Документи / Преглед',
            'subj'  => 'Необходими документи - ФК Марев Старс',
            'text'  => "Здравейте,\n\nЗа участие в тренировки и мачове е необходим актуален медицински преглед за спорт и попълнено съгласие от родител. Документите се предават на треньора на терена.\n\nАко имате още въпроси, отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Профил / Парола',
            'subj'  => 'Помощ с профила - marevstars.com',
            'text'  => "Здравейте,\n\nМожете да влезете в родителския си профил на https://marevstars.com/moyat-profil/. При забравена парола използвайте бутона „Забравена парола?“ под формата за вход.\n\nАко имате още въпроси, отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['compose', 'reply'],
        ],
        [
            'label' => 'Благодарим',
            'subj'  => 'Отговор от ФК Марев Старс',
            'text'  => "Здравейте,\n\nБлагодарим ви за съобщението! Ако имате още въпроси, отговорете директно на този имейл.\n\nПоздрави,\nФК Марев Старс",
            'modes' => ['reply'],
        ],
    ];
}

function ms_render_support_chips($target_selector, $mode = 'compose', $prefix_label = 'Шаблони:') {
    echo '<div class="sd-chips">';
    echo '<span>' . esc_html($prefix_label) . '</span>';
    foreach (ms_get_support_desk_templates() as $tpl) {
        if (!in_array($mode, $tpl['modes'], true)) {
            continue;
        }
        $subj_attr = ($mode === 'compose' && !empty($tpl['subj'])) ? ' data-subj="' . esc_attr($tpl['subj']) . '"' : '';
        echo '<button type="button" class="sd-chip"' . $subj_attr . ' data-target="' . esc_attr($target_selector) . '" data-text="' . esc_attr($tpl['text']) . '">' . esc_html($tpl['label']) . '</button>';
    }
    echo '</div>';
}

function ms_render_support_desk_app(array $d) {
    $assets   = $d['assets'];
    $box      = $d['box'];
    $view     = $d['view'];
    $notice   = $d['notice'];
    $grouped  = $d['grouped'];
    $list     = $d['list'];
    $snippets = $d['snippets'];
    $selected = $d['selected'];
    $msgs     = $d['msgs'];

    $folders = [
        'waiting'     => ['label' => 'Чакащи отговор', 'dot' => '#e7bd53'],
        'in_progress' => ['label' => 'В обработка', 'dot' => '#5ba3ff'],
        'sent'        => ['label' => 'Изпратени', 'dot' => '#4fd190'],
        'archived'    => ['label' => 'Архив', 'dot' => '#7a93a8'],
    ];

    $notices = [
        'replied'      => ['ok', 'Отговорът беше изпратен от support@marevstars.com.'],
        'replied_arch' => ['ok', 'Отговорът е изпратен и запитването е архивирано.'],
        'sent'         => ['ok', 'Новият имейл беше изпратен успешно.'],
        'archived'     => ['ok', 'Писмото беше преместено в „Архив“.'],
        'status'       => ['ok', 'Статусът беше променен.'],
        'deleted'      => ['ok', 'Запитването беше изтрито.'],
        'mail_err'     => ['err', 'Записът е запазен, но SMTP изпращането върна грешка.'],
        'err'          => ['err', 'Моля попълнете валиден имейл, тема и текст.'],
    ];
    $has_open_mobile = ($selected !== null && isset($_GET['tid'])) || $view === 'compose';
    ?>
    <!DOCTYPE html>
    <html lang="bg">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex, nofollow">
        <title>Support Desk · Marev Stars FC</title>
        <link rel="icon" type="image/png" sizes="32x32" href="<?php echo esc_url($assets . '/favicon-tab.png'); ?>">
        <link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url($assets . '/favicon-dark.png'); ?>">
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Roboto+Condensed:wght@700&display=swap&subset=cyrillic,latin">
        <style>
            :root {
                --bg: #05111c; --rail: #071625; --panel: #0a1e30; --panel-2: #0d253b;
                --line: #1d3952; --gold: #e7bd53; --gold-soft: #f5db90; --green: #27a967;
                --blue: #5ba3ff; --text: #f3f6fa; --muted: #93adc4; --danger: #ff8f9b;
            }
            * { box-sizing: border-box; }
            html, body { height: 100%; margin: 0; background: var(--bg); color: var(--text); font-family: 'Inter', sans-serif; font-size: 14px; }
            a { color: inherit; text-decoration: none; }
            button, input, textarea { font: inherit; }

            .sd-app { display: grid; grid-template-columns: 245px 350px minmax(0, 1fr); height: 100vh; overflow: hidden; }
            .sd-rail { display: flex; flex-direction: column; padding: 18px 14px; background: var(--rail); border-right: 1px solid var(--line); }
            .sd-brand { display: flex; align-items: center; gap: 11px; padding: 4px 6px 16px; border-bottom: 1px solid var(--line); margin-bottom: 16px; }
            .sd-brand img { width: 38px; height: 38px; object-fit: contain; }
            .sd-brand strong { display: block; font-family: 'Roboto Condensed', sans-serif; font-size: 1.2rem; letter-spacing: .03em; }
            .sd-brand small { display: block; color: var(--gold); font-size: .72rem; font-weight: 600; }

            .sd-compose-cta {
                display: flex; align-items: center; justify-content: center; gap: 8px;
                padding: 11px 14px; border-radius: 8px; background: var(--gold); color: #06131f;
                font-weight: 800; font-size: .88rem; margin-bottom: 18px; transition: background .15s;
            }
            .sd-compose-cta:hover { background: var(--gold-soft); }

            .sd-nav { display: flex; flex-direction: column; gap: 4px; }
            .sd-nav-item {
                display: flex; align-items: center; justify-content: space-between; gap: 10px;
                padding: 10px 12px; border-radius: 8px; color: var(--muted); font-weight: 600; transition: background .15s, color .15s;
            }
            .sd-nav-item:hover { background: #0d2338; color: #fff; }
            .sd-nav-item.is-active { background: rgba(231, 189, 83, .14); color: var(--gold); }
            .sd-nav-left { display: flex; align-items: center; gap: 9px; min-width: 0; }
            .sd-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; }
            .sd-cnt { min-width: 24px; padding: 2px 7px; border-radius: 999px; background: #102a42; color: #d5e3f0; font-size: .74rem; font-weight: 700; text-align: center; }
            .sd-nav-item.is-active .sd-cnt { background: var(--gold); color: #06131f; }

            .sd-rail-foot { margin-top: auto; padding-top: 14px; border-top: 1px solid var(--line); display: grid; gap: 6px; font-size: .8rem; color: var(--muted); }
            .sd-rail-foot .sd-user { color: #fff; font-weight: 700; margin-bottom: 4px; }
            .sd-rail-link { display: inline-flex; align-items: center; justify-content: space-between; padding: 6px 8px; border-radius: 6px; }
            .sd-rail-link:hover { background: #0d2338; color: var(--gold); }

            /* Middle Thread Column */
            .sd-list-col { display: flex; flex-direction: column; background: var(--panel); border-right: 1px solid var(--line); overflow: hidden; }
            .sd-list-top { padding: 14px; border-bottom: 1px solid var(--line); display: grid; gap: 10px; }
            .sd-list-title { display: flex; align-items: center; justify-content: space-between; }
            .sd-list-title h2 { margin: 0; font-size: 1.05rem; font-weight: 800; }
            .sd-live-badge { display: inline-flex; align-items: center; gap: 6px; font-size: .72rem; color: #8ff0ba; font-weight: 700; }
            .sd-live-badge i { width: 7px; height: 7px; border-radius: 50%; background: var(--green); box-shadow: 0 0 0 3px rgba(39, 169, 103, .25); }
            .sd-search { width: 100%; padding: 9px 12px; border: 1px solid #284866; border-radius: 7px; background: #071625; color: #fff; font-size: .86rem; }
            .sd-search:focus { outline: 2px solid var(--gold); border-color: var(--gold); }

            .sd-threads { flex: 1; overflow-y: auto; padding: 8px; display: flex; flex-direction: column; gap: 6px; }
            .sd-thread-row {
                display: flex; gap: 10px; padding: 11px 12px; border-radius: 8px;
                border: 1px solid transparent; border-left: 3px solid transparent; background: #081928;
                transition: background .12s, border-color .12s;
            }
            .sd-thread-row:hover { background: var(--panel-2); border-color: #284764; }
            .sd-thread-row.is-active { background: rgba(231, 189, 83, .1); border-color: rgba(231, 189, 83, .45); border-left-color: var(--gold); }
            .sd-avatar {
                width: 34px; height: 34px; border-radius: 50%; background: #14334f; color: var(--gold);
                font-weight: 800; font-size: .82rem; display: grid; place-items: center; flex-shrink: 0; margin-top: 2px;
            }
            .sd-thread-body { flex: 1; min-width: 0; }
            .sd-thread-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 2px; }
            .sd-thread-top strong { color: #fff; font-size: .86rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
            .sd-thread-top time { color: var(--muted); font-size: .72rem; white-space: nowrap; }
            .sd-thread-subj { color: var(--gold); font-size: .8rem; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-bottom: 2px; }
            .sd-thread-snip { color: var(--muted); font-size: .76rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

            /* Right Reader / Compose Stage */
            .sd-stage { display: flex; flex-direction: column; height: 100%; overflow: hidden; background: var(--bg); }
            .sd-toast { margin: 14px 24px 0; padding: 10px 14px; border-radius: 8px; font-size: .86rem; font-weight: 600; }
            .sd-toast.ok { background: rgba(39, 169, 103, .16); border: 1px solid rgba(143, 240, 186, .4); color: #9cf5c7; }
            .sd-toast.err { background: #2c151a; border: 1px solid #8a3542; color: #ffbfc6; }

            .sd-reader-head {
                display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;
                padding: 18px 24px 16px; border-bottom: 1px solid var(--line); background: #071625;
            }
            .sd-reader-head h1 { margin: 2px 0 4px; font-size: 1.25rem; line-height: 1.3; }
            .sd-reader-meta { color: var(--muted); font-size: .82rem; }
            .sd-reader-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }

            .sd-btn {
                display: inline-flex; align-items: center; justify-content: center; gap: 6px;
                padding: 8px 14px; border-radius: 7px; border: 1px solid #2e506e; background: #0b2033;
                color: #fff; font-weight: 700; font-size: .82rem; cursor: pointer; white-space: nowrap;
            }
            .sd-btn:hover { border-color: var(--gold); color: var(--gold); }
            .sd-btn-primary { background: var(--gold); border-color: var(--gold); color: #06131f; }
            .sd-btn-primary:hover { background: var(--gold-soft); color: #06131f; }
            .sd-btn-green { background: rgba(39, 169, 103, .18); border-color: rgba(143, 240, 186, .45); color: #9cf5c7; }
            .sd-btn-green:hover { background: var(--green); color: #fff; }
            .sd-btn-danger { border-color: #6b2b36; color: var(--danger); }
            .sd-btn-danger:hover { background: #3b181f; border-color: #b44a5c; color: #ffd4d8; }

            .sd-thread-scroll { flex: 1; overflow-y: auto; padding: 22px 24px; display: flex; flex-direction: column; gap: 14px; }
            .sd-bubble { max-width: 820px; padding: 14px 18px; border-radius: 10px; border: 1px solid var(--line); background: var(--panel); }
            .sd-bubble.is-staff { align-self: flex-end; background: #0c263d; border-color: #2c5273; border-right: 3px solid var(--gold); }
            .sd-bubble-head { display: flex; justify-content: space-between; gap: 14px; margin-bottom: 6px; font-size: .78rem; }
            .sd-bubble-head strong { color: var(--gold); }
            .sd-bubble-head time { color: var(--muted); }
            .sd-bubble-text { color: #e6eef5; line-height: 1.6; overflow-wrap: anywhere; }

            .sd-reply-dock { padding: 14px 24px 18px; border-top: 1px solid var(--line); background: #071625; }
            .sd-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 10px; }
            .sd-chips span { font-size: .75rem; color: var(--muted); font-weight: 700; margin-right: 4px; }
            .sd-chip { padding: 5px 10px; border-radius: 999px; border: 1px solid #2b4c69; background: #0b2033; color: var(--gold); font-size: .75rem; font-weight: 700; cursor: pointer; }
            .sd-chip:hover { border-color: var(--gold); background: rgba(231, 189, 83, .14); }
            .sd-reply-dock textarea { width: 100%; min-height: 92px; padding: 11px 13px; border: 1px solid #2c4c6a; border-radius: 8px; background: #05111c; color: #fff; resize: vertical; line-height: 1.5; }
            .sd-reply-dock textarea:focus { outline: 2px solid var(--gold); border-color: var(--gold); }
            .sd-reply-bar { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 10px; }
            .sd-kbd-hint { color: var(--muted); font-size: .75rem; }

            /* Standalone Compose View */
            .sd-compose-wrap { max-width: 720px; width: 100%; margin: 28px auto; padding: 26px; border: 1px solid var(--line); border-top: 3px solid var(--gold); border-radius: 10px; background: var(--panel); overflow-y: auto; }
            .sd-compose-wrap h1 { margin: 0 0 18px; font-family: 'Roboto Condensed', sans-serif; font-size: 1.6rem; }
            .sd-field { margin-bottom: 14px; }
            .sd-field label { display: block; font-size: .8rem; font-weight: 700; color: var(--muted); margin-bottom: 6px; }
            .sd-field input, .sd-field textarea { width: 100%; padding: 10px 12px; border: 1px solid #2e506e; border-radius: 7px; background: #071625; color: #fff; }
            .sd-empty { margin: auto; text-align: center; padding: 40px 24px; color: var(--muted); max-width: 380px; }
            .sd-mobile-back { display: none; }

            @media (max-width: 980px) {
                .sd-app { grid-template-columns: 1fr; grid-template-rows: auto 1fr; height: auto; min-height: 100vh; overflow: visible; }
                .sd-rail { border-right: 0; border-bottom: 1px solid var(--line); padding: 12px; }
                .sd-nav { flex-direction: row; flex-wrap: wrap; gap: 6px; }
                .sd-nav-item { padding: 7px 10px; font-size: .8rem; }
                .sd-rail-foot { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; margin-top: 10px; padding-top: 10px; }
                .sd-list-col { height: auto; border-right: 0; <?php echo $has_open_mobile ? 'display:none;' : ''; ?> }
                .sd-stage { <?php echo $has_open_mobile ? '' : 'display:none;'; ?> min-height: 75vh; }
                .sd-mobile-back { display: inline-flex; margin-bottom: 8px; }
                .sd-reader-head, .sd-thread-scroll, .sd-reply-dock { padding-left: 14px; padding-right: 14px; }
                .sd-compose-wrap { margin: 14px; padding: 18px; }
            }
        </style>
    </head>
    <body>
    <!--email_off-->
        <div class="sd-app">
            <aside class="sd-rail">
                <a class="sd-brand" href="<?php echo esc_url(ms_support_desk_url()); ?>">
                    <img src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс">
                    <div>
                        <strong>Marev Stars Desk</strong>
                        <small>support@marevstars.com</small>
                    </div>
                </a>

                <a class="sd-compose-cta" href="<?php echo esc_url(ms_support_desk_url(['view' => 'compose'])); ?>">
                    + Нов имейл
                </a>

                <nav class="sd-nav" aria-label="Папки">
                    <?php foreach ($folders as $f_key => $f_meta) :
                        $is_cur = ($view !== 'compose' && $box === $f_key);
                    ?>
                        <a class="sd-nav-item <?php echo $is_cur ? 'is-active' : ''; ?>" href="<?php echo esc_url(ms_support_desk_url(['box' => $f_key])); ?>">
                            <span class="sd-nav-left">
                                <span class="sd-dot" style="background:<?php echo esc_attr($f_meta['dot']); ?>;"></span>
                                <span><?php echo esc_html($f_meta['label']); ?></span>
                            </span>
                            <span class="sd-cnt" id="sd-cnt-<?php echo esc_attr($f_key); ?>"><?php echo count($grouped[$f_key]); ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>

                <div class="sd-rail-foot">
                    <?php $logout_dest = add_query_arg('redirect_to', ms_support_desk_url(), function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/moyat-profil/')); ?>
                    <div class="sd-user"><?php echo esc_html($d['staff_lbl']); ?></div>
                    <a class="sd-rail-link" href="<?php echo esc_url(home_url('/admin-portal/')); ?>"><span>Клубен админ панел</span><span>↗</span></a>
                    <a class="sd-rail-link" href="<?php echo esc_url(home_url('/')); ?>"><span>Към сайта marevstars.com</span><span>↗</span></a>
                    <a class="sd-rail-link" href="<?php echo esc_url(wp_logout_url($logout_dest)); ?>"><span>Изход</span><span>→</span></a>
                </div>
            </aside>

            <section class="sd-list-col" id="sd-list-zone">
                <div class="sd-list-top">
                    <div class="sd-list-title">
                        <h2><?php echo esc_html($folders[$box]['label']); ?></h2>
                        <span class="sd-live-badge"><i aria-hidden="true"></i> На живо</span>
                    </div>
                    <input class="sd-search" id="sd-search-inp" type="search" placeholder="Бързо търсене по име, имейл или тема..." autocomplete="off">
                </div>
                <div class="sd-threads" id="sd-threads-box">
                    <?php if (empty($list)) : ?>
                        <div class="sd-empty">Няма писма в тази папка.</div>
                    <?php else : ?>
                        <?php foreach ($list as $tk) :
                            $tid    = (int) $tk->id;
                            $is_cur = ($selected && (int) $selected->id === $tid && $view !== 'compose');
                            $name_d = ms_decode_mime_header($tk->sender_name) ?: $tk->sender_email;
                            $subj_d = ms_decode_mime_header($tk->subject);
                            $init   = mb_strtoupper(mb_substr(trim($name_d), 0, 2));
                            $snip   = $snippets[$tid] ?? $tk->sender_email;
                            $hay    = mb_strtolower($name_d . ' ' . $tk->sender_email . ' ' . $subj_d . ' ' . $snip);
                        ?>
                            <a class="sd-thread-row <?php echo $is_cur ? 'is-active' : ''; ?>"
                               data-search="<?php echo esc_attr($hay); ?>"
                               href="<?php echo esc_url(ms_support_desk_url(['box' => $box, 'tid' => $tid])); ?>">
                                <div class="sd-avatar"><?php echo esc_html($init); ?></div>
                                <div class="sd-thread-body">
                                    <div class="sd-thread-top">
                                        <strong><?php echo esc_html($name_d); ?></strong>
                                        <time><?php echo esc_html(mysql2date('d.m H:i', $tk->updated_at)); ?></time>
                                    </div>
                                    <div class="sd-thread-subj">#<?php echo $tid; ?> · <?php echo esc_html($subj_d); ?></div>
                                    <div class="sd-thread-snip"><?php echo esc_html($snip); ?></div>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <main class="sd-stage" id="sd-stage-zone">
                <?php if ($notice && isset($notices[$notice])) : ?>
                    <div class="sd-toast <?php echo esc_attr($notices[$notice][0]); ?>"><?php echo esc_html($notices[$notice][1]); ?></div>
                <?php endif; ?>

                <?php if ($view === 'compose') : ?>
                    <div class="sd-compose-wrap">
                        <a class="sd-btn sd-mobile-back" href="<?php echo esc_url(ms_support_desk_url(['box' => $box])); ?>">← Назад</a>
                        <h1>Изпрати нов имейл от support@marevstars.com</h1>
                        <form method="post">
                            <?php wp_nonce_field('ms_sd_act', 'ms_sd_nonce'); ?>
                            <input type="hidden" name="ms_sd_action" value="compose_email">
                            <div class="sd-field">
                                <label for="sd_to">До (Имейл на родител / получател) *</label>
                                <input id="sd_to" type="email" name="to_email" list="sd-parent-list" required placeholder="parent@example.com">
                                <datalist id="sd-parent-list">
                                    <?php foreach ($d['all_users'] as $u) : if (!empty($u->user_email)) : ?>
                                        <option value="<?php echo esc_attr($u->user_email); ?>"><?php echo esc_html(($u->display_name ?: $u->user_login) . ' (' . $u->user_email . ')'); ?></option>
                                    <?php endif; endforeach; ?>
                                </datalist>
                            </div>
                            <div class="sd-field">
                                <label for="sd_subj">Тема (Относно) *</label>
                                <input id="sd_subj" type="text" name="email_subject" required placeholder="Относно тренировка / месечна такса">
                            </div>
                            <div class="sd-field">
                                <label for="sd_body">Съобщение *</label>
                                <?php ms_render_support_chips('#sd_body', 'compose', 'Шаблони:'); ?>
                                <textarea id="sd_body" name="email_body" rows="7" required placeholder="Здравейте,..."></textarea>
                            </div>
                            <div style="display:flex;gap:10px;flex-wrap:wrap;">
                                <button class="sd-btn sd-btn-primary" type="submit">Изпрати имейл →</button>
                                <a class="sd-btn" href="<?php echo esc_url(ms_support_desk_url(['box' => $box])); ?>">Откажи</a>
                            </div>
                        </form>
                    </div>

                <?php elseif (!$selected) : ?>
                    <div class="sd-empty">
                        <strong style="display:block;color:#fff;font-size:1.1rem;margin-bottom:8px;">Няма избрано запитване</strong>
                        <span>Изберете имейл от списъка вляво или натиснете „+ Нов имейл“, за да пишете на родител.</span>
                    </div>

                <?php else :
                    $sel_id   = (int) $selected->id;
                    $sel_subj = ms_decode_mime_header($selected->subject);
                    $sel_name = ms_decode_mime_header($selected->sender_name) ?: $selected->sender_email;
                ?>
                    <header class="sd-reader-head">
                        <div>
                            <a class="sd-btn sd-mobile-back" href="<?php echo esc_url(ms_support_desk_url(['box' => $box])); ?>">← Списък</a>
                            <div class="sd-reader-meta">#<?php echo $sel_id; ?> · <?php echo esc_html($sel_name); ?> &lt;<?php echo esc_html($selected->sender_email); ?>&gt;</div>
                            <h1><?php echo esc_html($sel_subj); ?></h1>
                        </div>
                        <div class="sd-reader-actions">
                            <form method="post" style="display:flex;gap:8px;margin:0;">
                                <?php wp_nonce_field('ms_sd_act', 'ms_sd_nonce'); ?>
                                <input type="hidden" name="ms_sd_action" value="ticket_status">
                                <input type="hidden" name="ticket_id" value="<?php echo $sel_id; ?>">
                                <input type="hidden" name="box" value="<?php echo esc_attr($box); ?>">
                                <?php if ($box !== 'archived') : ?>
                                    <button class="sd-btn sd-btn-green" type="submit" name="new_status" value="archived">Архивирай ✓</button>
                                <?php else : ?>
                                    <button class="sd-btn" type="submit" name="new_status" value="waiting"><?php echo (($selected->direction ?? 'inbound') === 'outbound') ? 'Върни в Изпратени' : 'Върни в Чакащи'; ?></button>
                                <?php endif; ?>
                            </form>
                            <form method="post" style="margin:0;" onsubmit="return confirm('Да изтрием ли това запитване завинаги?');">
                                <?php wp_nonce_field('ms_sd_act', 'ms_sd_nonce'); ?>
                                <input type="hidden" name="ms_sd_action" value="delete_ticket">
                                <input type="hidden" name="ticket_id" value="<?php echo $sel_id; ?>">
                                <input type="hidden" name="box" value="<?php echo esc_attr($box); ?>">
                                <button class="sd-btn sd-btn-danger" type="submit">Изтрий</button>
                            </form>
                        </div>
                    </header>

                    <div class="sd-thread-scroll" id="sd-thread-scroll">
                        <?php foreach ($msgs as $m) :
                            $clean_m = function_exists('ms_clean_email_body') ? ms_clean_email_body($m->body) : trim((string) $m->body);
                            if ($clean_m === '') $clean_m = trim((string) $m->body);
                        ?>
                            <article class="sd-bubble <?php echo $m->is_staff ? 'is-staff' : ''; ?>">
                                <div class="sd-bubble-head">
                                    <strong><?php echo esc_html(ms_decode_mime_header($m->author_label)); ?></strong>
                                    <time><?php echo esc_html(mysql2date('d.m.Y H:i', $m->created_at)); ?></time>
                                </div>
                                <div class="sd-bubble-text"><?php echo nl2br(esc_html($clean_m)); ?></div>
                            </article>
                        <?php endforeach; ?>
                    </div>

                    <?php if ($box === 'archived') : ?>
                        <div class="sd-reply-dock">
                            <span style="color:var(--muted);font-size:.86rem;">Запитването е приключено и архивирано на <?php echo esc_html(mysql2date('d.m.Y H:i', $selected->updated_at)); ?>. При нужда го върнете в „Чакащи“.</span>
                        </div>
                    <?php else : ?>
                        <form method="post" class="sd-reply-dock" id="sd-reply-form">
                            <?php wp_nonce_field('ms_sd_act', 'ms_sd_nonce'); ?>
                            <input type="hidden" name="ticket_id" value="<?php echo $sel_id; ?>">
                            <input type="hidden" name="box" value="<?php echo esc_attr($box); ?>">
                            <?php ms_render_support_chips('#sd-reply-ta', 'reply', 'Бърз отговор:'); ?>
                            <textarea id="sd-reply-ta" name="reply_body" required placeholder="Напишете отговор до <?php echo esc_attr($selected->sender_email); ?>..."></textarea>
                            <div class="sd-reply-bar">
                                <span class="sd-kbd-hint">Ctrl + Enter за бързо изпращане · От: support@marevstars.com</span>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                    <button class="sd-btn sd-btn-green" type="submit" name="ms_sd_action" value="reply_archive">Изпрати и архивирай ✓</button>
                                    <button class="sd-btn sd-btn-primary" type="submit" name="ms_sd_action" value="reply_ticket">Изпрати отговор →</button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
        </div>

        <script>
        (function(){
          function bindStage(){
            var ta = document.getElementById('sd-reply-ta');
            var form = document.getElementById('sd-reply-form');
            var scrollBox = document.getElementById('sd-thread-scroll');
            if (scrollBox) scrollBox.scrollTop = scrollBox.scrollHeight;

            var sElInit = document.getElementById('sd_subj');
            if (sElInit && !sElInit.dataset.bound) {
              sElInit.dataset.bound = '1';
              sElInit.addEventListener('input', function(){ delete sElInit.dataset.fromTpl; });
            }

            document.querySelectorAll('.sd-chip').forEach(function(btn){
              if (btn.dataset.bound) return;
              btn.dataset.bound = '1';
              btn.addEventListener('click', function(){
                var t = document.querySelector(btn.getAttribute('data-target'));
                var s = btn.getAttribute('data-subj');
                var sEl = document.getElementById('sd_subj');
                if (s && sEl && (!sEl.value.trim() || sEl.dataset.fromTpl === '1')) {
                  sEl.value = s;
                  sEl.dataset.fromTpl = '1';
                }
                if (t) { t.value = btn.getAttribute('data-text'); t.focus(); }
              });
            });

            if (ta && form && !ta.dataset.bound) {
              ta.dataset.bound = '1';
              ta.addEventListener('keydown', function(e){
                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                  e.preventDefault();
                  var h = document.createElement('input');
                  h.type = 'hidden'; h.name = 'ms_sd_action'; h.value = 'reply_ticket';
                  form.appendChild(h);
                  form.submit();
                }
              });
            }
          }
          bindStage();

          function applySearchFilter(){
            var search = document.getElementById('sd-search-inp');
            if (!search) return;
            var q = search.value.trim().toLowerCase();
            document.querySelectorAll('.sd-thread-row').forEach(function(row){
              var hay = row.getAttribute('data-search') || '';
              row.style.display = (!q || hay.indexOf(q) !== -1) ? '' : 'none';
            });
          }

          var search = document.getElementById('sd-search-inp');
          if (search) {
            search.addEventListener('input', applySearchFilter);
          }

          // Real-time background polling every 5 seconds + instant check when tab gains focus
          <?php $init_snap = function_exists('ms_get_inbox_poll_snapshot') ? ms_get_inbox_poll_snapshot() : ['inbox_sig' => '']; ?>
          var pollUrl = '/wp-admin/admin-ajax.php?action=ms_portal_poll';
          var lastSig = <?php echo wp_json_encode((string) ($init_snap['inbox_sig'] ?? '')); ?>;
          var isRefreshing = false;

          function decodeCfEmails(root){
            if (!root) return;
            root.querySelectorAll('[data-cfemail]').forEach(function(el){
              var hex = el.getAttribute('data-cfemail') || '';
              if (hex.length < 4) return;
              var key = parseInt(hex.substr(0, 2), 16), out = '';
              for (var i = 2; i < hex.length; i += 2) {
                out += String.fromCharCode(parseInt(hex.substr(i, 2), 16) ^ key);
              }
              el.replaceWith(document.createTextNode(out));
            });
          }

          function refreshDeskDom(){
            if (isRefreshing) return;
            var activeReply = document.getElementById('sd-reply-ta');
            var activeBody  = document.getElementById('sd_body');
            var typingReply = activeReply && activeReply.value.trim() !== '';
            var typingNew   = activeBody && activeBody.value.trim() !== '';
            isRefreshing = true;

            var u = new URL(window.location.href);
            u.searchParams.set('_sd_t', String(Date.now()));
            fetch(u.toString(), { credentials: 'same-origin', cache: 'no-store' })
              .then(function(r){ return r.text(); })
              .then(function(html){
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var curList = document.getElementById('sd-threads-box');
                var newList = doc.getElementById('sd-threads-box');
                if (curList && newList) {
                  decodeCfEmails(newList);
                  curList.innerHTML = newList.innerHTML;
                  applySearchFilter();
                }
                if (!typingReply && !typingNew) {
                  var curStage = document.getElementById('sd-stage-zone');
                  var newStage = doc.getElementById('sd-stage-zone');
                  if (curStage && newStage) {
                    decodeCfEmails(newStage);
                    curStage.innerHTML = newStage.innerHTML;
                    bindStage();
                  }
                } else if (typingReply) {
                  var curMsg = document.getElementById('sd-thread-scroll');
                  var newMsg = doc.getElementById('sd-thread-scroll');
                  if (curMsg && newMsg) {
                    decodeCfEmails(newMsg);
                    curMsg.innerHTML = newMsg.innerHTML;
                    curMsg.scrollTop = curMsg.scrollHeight;
                  }
                }
              })
              .catch(function(){})
              .finally(function(){ isRefreshing = false; });
          }

          function pollNow(){
            if (document.hidden) return;
            fetch(pollUrl + '&_t=' + Date.now(), { credentials: 'same-origin', cache: 'no-store' })
              .then(function(r){ return r.json(); })
              .then(function(res){
                if (!res || !res.success || !res.data) return;
                var d = res.data;
                var w = document.getElementById('sd-cnt-waiting');
                var p = document.getElementById('sd-cnt-in_progress');
                var s = document.getElementById('sd-cnt-sent');
                var a = document.getElementById('sd-cnt-archived');
                if (w && typeof d.waiting_inbox !== 'undefined') w.textContent = d.waiting_inbox;
                if (p && typeof d.in_progress_inbox !== 'undefined') p.textContent = d.in_progress_inbox;
                if (s && typeof d.sent_inbox !== 'undefined') s.textContent = d.sent_inbox;
                if (a && typeof d.archived_inbox !== 'undefined') a.textContent = d.archived_inbox;
                if (d.inbox_sig && d.inbox_sig !== lastSig) {
                  lastSig = d.inbox_sig;
                  refreshDeskDom();
                }
              }).catch(function(){});
          }

          setInterval(pollNow, 5000);
          document.addEventListener('visibilitychange', function(){
            if (!document.hidden) pollNow();
          });
        })();
        </script>
    <!--/email_off-->
    </body>
    </html>
    <?php
}
