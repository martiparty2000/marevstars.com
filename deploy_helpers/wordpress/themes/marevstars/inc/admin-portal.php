<?php
/**
 * Marev Stars FC - Frontend Staff & Coach Admin Portal + Support Inbound Webhook.
 * Tabs:
 *  1) profiles : Create parent/coach accounts, manage members, toggle Email 2FA
 *  2) inbox    : Inbound emails from support@marevstars.com (Waiting / In Progress / Archived)
 *  3) compose  : Send new emails from support@marevstars.com + Sent history
 *  4) news     : Add/delete Club News with live preview card + photo upload
 *  5) fees     : Monthly Fee orders (65 EUR) + 1-click Mark Paid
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
    $ver = '1.1';
    if (get_option('ms_support_db_ver') === $ver) {
        return;
    }
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $charset   = $wpdb->get_charset_collate();
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';

    dbDelta("CREATE TABLE {$t_tickets} (
        id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
        sender_name VARCHAR(160) NOT NULL DEFAULT '',
        sender_email VARCHAR(200) NOT NULL DEFAULT '',
        subject VARCHAR(255) NOT NULL DEFAULT '',
        direction VARCHAR(16) NOT NULL DEFAULT 'inbound',
        status VARCHAR(32) NOT NULL DEFAULT 'waiting',
        email_message_id VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY  (id),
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
        PRIMARY KEY  (id),
        KEY ticket_idx (ticket_id)
    ) {$charset};");

    update_option('ms_support_db_ver', $ver);
});

/* One-time cleanup of old Resend bounce & automated WooCommerce order notification tickets */
add_action('init', function () {
    if (get_option('ms_support_cleanup_v2') === '1') {
        return;
    }
    global $wpdb;
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';
    $bad_ids   = $wpdb->get_col(
        "SELECT id FROM {$t_tickets}
         WHERE sender_email LIKE '%resend.marevstars.com%'
            OR sender_email LIKE '%mailer-daemon%'
            OR sender_email LIKE '%bounce%'
            OR subject LIKE 'Нова онлайн поръчка%'
            OR subject LIKE 'Разписка за месечна такса%'
            OR subject LIKE 'Плащането на таксата%'
            OR subject LIKE '=?UTF-8?%'"
    );
    if (!empty($bad_ids)) {
        $in = implode(',', array_map('intval', $bad_ids));
        $wpdb->query("DELETE FROM {$t_msgs} WHERE ticket_id IN ({$in})");
        $wpdb->query("DELETE FROM {$t_tickets} WHERE id IN ({$in})");
    }
    update_option('ms_support_cleanup_v2', '1');
}, 20);

function ms_decode_mime_header($str) {
    $str = trim((string) $str);
    if ($str === '' || strpos($str, '=?') === false) {
        return $str;
    }
    if (function_exists('mb_decode_mimeheader')) {
        $decoded = @mb_decode_mimeheader($str);
        if (is_string($decoded) && $decoded !== '' && strpos($decoded, '=?') === false) {
            return trim($decoded);
        }
    }
    $out = preg_replace_callback('/=\?([^?]+)\?([BQ])\?([^?]+)\?=/i', function ($m) {
        $enc = strtoupper($m[2]);
        $val = ($enc === 'B') ? base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));
        $cs  = strtoupper(trim($m[1]));
        if ($cs !== 'UTF-8' && function_exists('mb_convert_encoding')) {
            $val = @mb_convert_encoding($val, 'UTF-8', $cs);
        }
        return $val;
    }, $str);
    $out = preg_replace('/\?\=\s+\=\?/i', '?==?', (string) $out);
    return trim((string) $out);
}

function ms_clean_email_body($text) {
    $text = str_replace(["\r\n", "\r"], "\n", trim((string) $text));
    if ($text === '') {
        return '';
    }
    // Cut standard Gmail / Outlook / Apple Mail quoted reply chains
    $quote_patterns = [
        '/\n+\s*На\s+[^\n]{5,140}?\s+написа\s*:[\s\S]*/iu',
        '/\n+\s*On\s+[^\n]{5,140}?\s+wrote\s*:[\s\S]*/iu',
        '/\n+\s*-{3,}\s*(?:Original Message|Оригинално съобщение|Forwarded message)[\s\S]*/iu',
        '/\n+\s*_{10,}[\s\S]*/u',
        '/\n+\s*--\s*\n[\s\S]*/u',
    ];
    foreach ($quote_patterns as $pat) {
        $text = (string) preg_replace($pat, '', $text);
    }

    $lines = explode("\n", $text);
    $clean = [];
    $skip_headers = true;
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($skip_headers && $trim === '') {
            continue;
        }
        if ($skip_headers && preg_match('/^(Content-Type|Content-Transfer-Encoding|MIME-Version|Return-Path|Delivered-To|From|To|Subject|Date):/i', $trim)) {
            continue;
        }
        if (preg_match('/^--[A-Za-z0-9_=.-]{10,}(--)?$/', $trim)) {
            continue;
        }
        if (preg_match('/^>/', $trim)) {
            continue;
        }
        if ($trim === 'MAREV STARS FC · ВАРНА' || preg_match('/^ФК Марев Старс\s*·\s*Варна\s*·/u', $trim)) {
            continue;
        }
        $skip_headers = false;
        $clean[] = $line;
    }
    return trim(implode("\n", $clean));
}

/* Helper: send plain black-on-white support email (no fancy backgrounds) */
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
        wp_safe_redirect(home_url('/admin-portal/?tab=inbox'));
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

    $from_raw   = ms_decode_mime_header((string) ($data['from_email'] ?? ''));
    $subject    = ms_decode_mime_header((string) ($data['subject'] ?? 'Ново запитване'));
    $body_text  = ms_clean_email_body((string) ($data['text'] ?? ''));
    $msg_id     = trim((string) ($data['message_id'] ?? ''));
    $in_reply   = trim((string) ($data['in_reply_to'] ?? ''));
    $references = trim((string) ($data['references'] ?? ''));
    if ($subject === '') {
        $subject = 'Ново запитване';
    }
    if ($body_text === '') {
        $body_text = '(' . $subject . ')';
    }

    $sender_name  = '';
    $sender_email = $from_raw;
    if (preg_match('/^(.*)<([^>]+)>/', $from_raw, $m)) {
        $sender_name  = trim(trim($m[1]), "\"' ");
        $sender_email = trim($m[2]);
    }
    $sender_email = sanitize_email($sender_email);
    $low_em = strtolower($sender_email);
    $blocked_tokens = ['@marevstars.com', '@resend.marevstars.com', '@resend.dev', '@amazonses.com', 'mailer-daemon', 'postmaster', 'bounce', 'no-reply', 'noreply'];
    $is_blocked = !$sender_email;
    foreach ($blocked_tokens as $bt) {
        if ($sender_email && strpos($low_em, $bt) !== false) {
            $is_blocked = true;
            break;
        }
    }
    // Never ingest automated WooCommerce order emails or login 2FA codes into Support Inbox
    if (!$is_blocked && preg_match('/^(Нова онлайн поръчка|Плащането на таксата|Разписка за месечна такса|New order|Order #|Код за вход|Код за потвърждение|\[.*\].*(?:поръчка|order))/iu', $subject)) {
        $is_blocked = true;
    }
    if ($is_blocked) {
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

    $ticket = null;
    if (preg_match('/#(\d+)/', $subject, $tm)) {
        $tid    = (int) $tm[1];
        $ticket = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t_tickets} WHERE id = %d", $tid));
    }
    if (!$ticket && $sender_email !== '' && ($in_reply !== '' || $references !== '')) {
        $ticket = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$t_tickets} WHERE sender_email = %s ORDER BY id DESC LIMIT 1",
            $sender_email
        ));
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
            $closed_reply = "Здравейте,\n\nЗапитването ви с номер #{$ticket->id} е вече приключено и архивирано.\nАко имате нов въпрос, моля пишете с нова тема на support@marevstars.com или се обадете на 089 917 3417.\n\nПоздрави,\nMarev Stars FC";
            ms_send_support_email($sender_email, "Re: {$subject} [#{$ticket->id}]", $closed_reply, $msg_id);
            $wpdb->insert($t_msgs, [
                'ticket_id'    => (int) $ticket->id,
                'author_label' => 'Автоматичен отговор (Архив)',
                'is_staff'     => 1,
                'body'         => $closed_reply,
                'created_at'   => $now,
            ]);
        } else {
            $has_staff_reply = ((int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$t_msgs} WHERE ticket_id = %d AND is_staff = 1", (int) $ticket->id))) > 0;
            $next_status     = ($ticket->status === 'in_progress' || $has_staff_reply) ? 'in_progress' : 'waiting';
            $wpdb->update($t_tickets, [
                'status'           => $next_status,
                'direction'        => 'inbound',
                'email_message_id' => $msg_id ?: $ticket->email_message_id,
                'updated_at'       => $now,
            ], ['id' => (int) $ticket->id]);
        }

        header('Content-Type: application/json');
        echo wp_json_encode(['ok' => true, 'ticket_id' => (int) $ticket->id]);
        exit;
    }

    $wpdb->insert($t_tickets, [
        'sender_name'      => $sender_name,
        'sender_email'     => $sender_email,
        'subject'          => mb_substr($subject, 0, 240),
        'direction'        => 'inbound',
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

    $ack = "Здравейте,\n\nПолучихме вашето съобщение (запитване #{$new_id}) и ще ви отговорим възможно най-скоро.\nПри спешен въпрос можете да се свържете с треньора Благовест Марев на 089 917 3417.\n\nПоздрави,\nMarev Stars FC\nhttps://marevstars.com";
    ms_send_support_email($sender_email, "Re: {$subject} [#{$new_id}]", $ack, $msg_id);

    header('Content-Type: application/json');
    echo wp_json_encode(['ok' => true, 'ticket_id' => $new_id]);
    exit;
}, 1);

/* Handle Staff Portal POST Actions cleanly before output */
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

    if ($act === 'create_account') {
        $child   = sanitize_text_field(wp_unslash($_POST['child_full_name'] ?? ''));
        $name    = sanitize_text_field(wp_unslash($_POST['full_name'] ?? ''));
        $phone   = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $email   = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $grp     = sanitize_text_field(wp_unslash($_POST['training_group'] ?? '7-12'));
        $role_in = sanitize_key($_POST['role'] ?? 'customer');
        $pass    = (string) wp_unslash($_POST['password'] ?? '');
        $use_2fa = !empty($_POST['enable_2fa']);

        if (!$email || email_exists($email) || strlen($pass) < 8 || $name === '') {
            wp_safe_redirect($redir . '?tab=profiles&notice=user_err');
            exit;
        }
        $wp_role = in_array($role_in, ['customer', 'ms_coach', 'administrator'], true) ? $role_in : 'customer';
        if ($wp_role === 'administrator' && !current_user_can('manage_options')) {
            $wp_role = 'customer';
        }
        $uname = sanitize_user(strstr($email, '@', true) . '_' . wp_rand(10, 99), true);
        if (username_exists($uname)) {
            $uname .= '_' . wp_rand(100, 999);
        }
        $parts = preg_split('/\s+/', trim($name), 2);
        $uid = wp_insert_user([
            'user_login'   => $uname,
            'user_email'   => $email,
            'user_pass'    => $pass,
            'display_name' => $name,
            'first_name'   => $parts[0] ?? $name,
            'last_name'    => $parts[1] ?? '',
            'role'         => $wp_role,
        ]);
        if (!is_wp_error($uid) && $uid) {
            update_user_meta($uid, 'billing_first_name', $parts[0] ?? $name);
            update_user_meta($uid, 'billing_last_name', $parts[1] ?? '');
            update_user_meta($uid, 'billing_email', $email);
            update_user_meta($uid, 'billing_phone', $phone);
            update_user_meta($uid, 'billing_city', 'Варна');
            update_user_meta($uid, 'billing_country', 'BG');
            update_user_meta($uid, '_ms_child_name', $child);
            update_user_meta($uid, '_ms_training_group', $grp);
            if ($use_2fa && function_exists('ms_set_user_2fa')) {
                ms_set_user_2fa($uid, true);
            }
            wp_safe_redirect($redir . '?tab=profiles&notice=user_created');
            exit;
        }
        wp_safe_redirect($redir . '?tab=profiles&notice=user_err');
        exit;
    }

    if ($act === 'edit_account') {
        $uid   = (int) ($_POST['user_id'] ?? 0);
        $name  = sanitize_text_field(wp_unslash($_POST['new_name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['new_email'] ?? ''));
        $phone = sanitize_text_field(wp_unslash($_POST['new_phone'] ?? ''));
        $child = sanitize_text_field(wp_unslash($_POST['new_child'] ?? ''));
        $grp   = sanitize_text_field(wp_unslash($_POST['new_group'] ?? ''));
        $pass  = (string) wp_unslash($_POST['new_password'] ?? '');
        if ($uid > 0 && get_userdata($uid)) {
            $upd = ['ID' => $uid];
            if ($name !== '') {
                $parts = preg_split('/\s+/', trim($name), 2);
                $upd['display_name'] = $name;
                $upd['first_name']   = $parts[0] ?? $name;
                $upd['last_name']    = $parts[1] ?? '';
                update_user_meta($uid, 'billing_first_name', $parts[0] ?? $name);
                update_user_meta($uid, 'billing_last_name', $parts[1] ?? '');
            }
            if ($email && !email_exists($email)) {
                $upd['user_email'] = $email;
                update_user_meta($uid, 'billing_email', $email);
            }
            if (strlen($pass) >= 8) {
                $upd['user_pass'] = $pass;
            }
            wp_update_user($upd);
            if ($phone !== '') update_user_meta($uid, 'billing_phone', $phone);
            update_user_meta($uid, '_ms_child_name', $child);
            update_user_meta($uid, '_ms_training_group', $grp);
        }
        wp_safe_redirect($redir . '?tab=profiles&notice=user_updated');
        exit;
    }

    if ($act === 'toggle_2fa') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid > 0 && get_userdata($uid) && function_exists('ms_user_has_2fa') && function_exists('ms_set_user_2fa')) {
            ms_set_user_2fa($uid, !ms_user_has_2fa($uid));
        }
        wp_safe_redirect($redir . '?tab=profiles&notice=user_updated');
        exit;
    }

    if ($act === 'delete_account') {
        $uid = (int) ($_POST['user_id'] ?? 0);
        if ($uid > 0 && $uid !== get_current_user_id() && !user_can($uid, 'manage_options')) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($uid);
        }
        wp_safe_redirect($redir . '?tab=profiles&notice=user_deleted');
        exit;
    }

    if ($act === 'reply_ticket') {
        $tid  = (int) ($_POST['ticket_id'] ?? 0);
        $box  = sanitize_key($_POST['box'] ?? 'in_progress');
        $body = trim((string) wp_unslash($_POST['reply_body'] ?? ''));
        $row  = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$t_tickets} WHERE id = %d", $tid));
        $mail_ok = false;
        if ($row && $body !== '') {
            $subj = (strpos($row->subject, "#{$tid}") !== false) ? "Re: {$row->subject}" : "Re: {$row->subject} [#{$tid}]";
            $mail_ok = ms_send_support_email($row->sender_email, ms_decode_mime_header($subj), $body . "\n\n--\nMarev Stars FC · support@marevstars.com · 089 917 3417", $row->email_message_id);
            $wpdb->insert($t_msgs, [
                'ticket_id'    => $tid,
                'author_label' => $staff_lbl,
                'is_staff'     => 1,
                'body'         => $body,
                'created_at'   => $now,
            ]);
            $wpdb->update($t_tickets, ['status' => 'in_progress', 'updated_at' => $now], ['id' => $tid]);
        }
        wp_safe_redirect($redir . '?tab=inbox&box=in_progress&tid=' . $tid . '&notice=' . ($mail_ok ? 'replied' : 'mail_err'));
        exit;
    }

    if ($act === 'ticket_status') {
        $tid    = (int) ($_POST['ticket_id'] ?? 0);
        $status = sanitize_key($_POST['new_status'] ?? 'archived');
        if (in_array($status, ['waiting', 'in_progress', 'archived'], true)) {
            $wpdb->update($t_tickets, ['status' => $status, 'updated_at' => $now], ['id' => $tid]);
        }
        wp_safe_redirect($redir . '?tab=inbox&box=' . $status . '&tid=' . $tid . '&notice=status');
        exit;
    }

    if ($act === 'delete_ticket') {
        $tid  = (int) ($_POST['ticket_id'] ?? 0);
        $back = sanitize_key($_POST['back_tab'] ?? 'inbox');
        $box  = sanitize_key($_POST['box'] ?? 'waiting');
        if ($tid > 0) {
            $wpdb->delete($t_msgs, ['ticket_id' => $tid]);
            $wpdb->delete($t_tickets, ['id' => $tid]);
        }
        wp_safe_redirect($redir . '?tab=' . $back . '&box=' . $box . '&notice=deleted_ticket');
        exit;
    }

    if ($act === 'compose_email') {
        $to_raw  = sanitize_email(wp_unslash($_POST['to_email'] ?? ''));
        $subject = sanitize_text_field(wp_unslash($_POST['email_subject'] ?? ''));
        $body    = trim((string) wp_unslash($_POST['email_body'] ?? ''));
        if ($to_raw && $subject !== '' && $body !== '') {
            $mail_ok = ms_send_support_email($to_raw, $subject, $body . "\n\n--\nMarev Stars FC · support@marevstars.com · 089 917 3417");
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
            wp_safe_redirect($redir . '?tab=compose&tid=' . $new_id . '&notice=' . ($mail_ok ? 'sent' : 'mail_err'));
            exit;
        }
        wp_safe_redirect($redir . '?tab=compose&notice=err');
        exit;
    }

    if ($act === 'add_news') {
        $title   = sanitize_text_field(wp_unslash($_POST['news_title'] ?? ''));
        $cat     = sanitize_text_field(wp_unslash($_POST['news_category'] ?? 'Мач'));
        $summary = sanitize_text_field(wp_unslash($_POST['news_summary'] ?? ''));
        $fb_url  = esc_url_raw(trim((string) wp_unslash($_POST['news_fb_url'] ?? '')));
        $content = wp_kses_post(wp_unslash($_POST['news_body'] ?? ''));
        $publish = !empty($_POST['news_publish']);
        if ($title !== '' && $content !== '') {
            $post_id = wp_insert_post([
                'post_type'    => 'post',
                'post_status'  => $publish ? 'publish' : 'draft',
                'post_title'   => $title,
                'post_excerpt' => $summary,
                'post_content' => $content,
                'post_author'  => get_current_user_id(),
            ]);
            if ($post_id && !is_wp_error($post_id)) {
                update_post_meta($post_id, '_ms_news_category', $cat);
                if ($fb_url !== '') {
                    update_post_meta($post_id, '_ms_fb_url', $fb_url);
                }
                if (!empty($_FILES['news_image']['name'])) {
                    require_once ABSPATH . 'wp-admin/includes/image.php';
                    require_once ABSPATH . 'wp-admin/includes/file.php';
                    require_once ABSPATH . 'wp-admin/includes/media.php';
                    $att_id = media_handle_upload('news_image', $post_id);
                    if (!is_wp_error($att_id)) {
                        $mime = (string) get_post_mime_type($att_id);
                        if (strpos($mime, 'video/') === 0) {
                            update_post_meta($post_id, '_ms_fb_is_video', '1');
                            $vid_file = get_attached_file($att_id);
                            $vid_url  = wp_get_attachment_url($att_id);
                            if ($vid_url) {
                                wp_update_post([
                                    'ID'           => $post_id,
                                    'post_content' => $content . "\n\n[video src=\"" . esc_url($vid_url) . "\"]",
                                ]);
                            }
                            if ($vid_file && function_exists('ms_extract_video_frame_banner')) {
                                ms_extract_video_frame_banner($vid_file, $post_id, $title);
                            }
                        } else {
                            set_post_thumbnail($post_id, $att_id);
                        }
                    }
                } elseif ($fb_url !== '' && function_exists('ms_resolve_fb_og_image') && function_exists('ms_news_sideload_image')) {
                    if (strpos($fb_url, '/reel/') !== false || strpos($fb_url, '/videos/') !== false) {
                        update_post_meta($post_id, '_ms_fb_is_video', '1');
                    }
                    $og_img = ms_resolve_fb_og_image($fb_url);
                    if ($og_img !== '') {
                        ms_news_sideload_image($og_img, $post_id, $title);
                    }
                }
                if (function_exists('pll_set_post_language')) {
                    pll_set_post_language($post_id, 'bg');
                }
            }
        }
        wp_safe_redirect($redir . '?tab=news&notice=published');
        exit;
    }

    if ($act === 'save_fb_sync') {
        $rss_url = esc_url_raw(trim((string) wp_unslash($_POST['fb_rss_url'] ?? '')));
        update_option('ms_fb_rss_url', $rss_url, false);
        $res = function_exists('ms_sync_facebook_news') ? ms_sync_facebook_news() : ['imported' => 0, 'errors' => []];
        $has_cfg = ($rss_url !== '' || (defined('MS_FB_PAGE_ID') && MS_FB_PAGE_ID && defined('MS_FB_PAGE_TOKEN') && MS_FB_PAGE_TOKEN));
        $nc = ($has_cfg && empty($res['errors'])) ? 'fb_synced' : 'fb_sync_err';
        wp_safe_redirect($redir . '?tab=news&notice=' . $nc);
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
        $oid   = (int) ($_POST['order_id'] ?? 0);
        $backf = sanitize_key($_POST['back_f'] ?? 'pending');
        $order = function_exists('wc_get_order') ? wc_get_order($oid) : null;
        if ($order && is_object($order) && method_exists($order, 'update_status')) {
            $order->update_status('completed', 'Отбелязано като платено от ' . $staff_lbl);
        }
        wp_safe_redirect($redir . '?tab=fees&f=' . $backf . '&notice=paid');
        exit;
    }

    if ($act === 'record_cash_month' && function_exists('wc_create_order')) {
        $uid       = (int) ($_POST['user_id'] ?? 0);
        $mo_label  = sanitize_text_field(wp_unslash($_POST['month_label'] ?? ''));
        $u_obj     = $uid ? get_userdata($uid) : null;
        $fee_id    = function_exists('wc_get_product_id_by_sku') ? wc_get_product_id_by_sku('MS-FEE-65') : 0;
        if ($u_obj && $fee_id && ($prod = wc_get_product($fee_id))) {
            $order = wc_create_order(['customer_id' => $uid]);
            if ($order && !is_wp_error($order)) {
                $child = get_user_meta($uid, '_ms_child_name', true);
                $grp   = get_user_meta($uid, '_ms_training_group', true);
                $phone = get_user_meta($uid, 'billing_phone', true);
                $order->add_product($prod, 1);
                $order->set_address([
                    'first_name' => $u_obj->first_name ?: ($u_obj->display_name ?: $u_obj->user_login),
                    'last_name'  => $u_obj->last_name ?: '',
                    'email'      => $u_obj->user_email,
                    'phone'      => $phone,
                    'city'       => 'Варна',
                    'country'    => 'BG',
                ], 'billing');
                $order->set_payment_method('cod');
                $order->set_payment_method_title('Плащане в брой на терена');
                $order->update_meta_data('_ms_billing_month', $mo_label);
                if ($child) $order->update_meta_data('_ms_player_name', $child);
                if ($grp)   $order->update_meta_data('_ms_age_group', $grp);
                $note_parts = [];
                if ($mo_label) $note_parts[] = 'Месец: ' . $mo_label;
                if ($child)    $note_parts[] = 'Дете: ' . $child . ($grp ? ' (' . $grp . ' г.)' : '');
                if ($note_parts) $order->set_customer_note(implode(' · ', $note_parts));
                $order->calculate_totals();
                $order->update_status('completed', 'Отчетено в брой на терена от ' . $staff_lbl);
            }
        }
        wp_safe_redirect($redir . '?tab=fees&f=check&notice=paid');
        exit;
    }
});

/* Live AJAX Polling for Real-Time Inbox Tickets & Fee Orders (Zero Full-Page Refresh) */
add_action('wp_ajax_ms_portal_poll', function () {
    if (!ms_user_is_staff()) {
        wp_send_json_error(['error' => 'forbidden'], 403);
    }
    global $wpdb;
    $t_tickets = $wpdb->prefix . 'ms_support_tickets';
    $t_msgs    = $wpdb->prefix . 'ms_support_messages';
    $rows      = $wpdb->get_results("SELECT status, updated_at FROM {$t_tickets} WHERE direction <> 'outbound' ORDER BY id DESC LIMIT 100");
    $waiting = 0; $in_prog = 0; $archived = 0;
    if (is_array($rows)) {
        foreach ($rows as $r) {
            if ($r->status === 'archived') $archived++;
            elseif ($r->status === 'in_progress') $in_prog++;
            else $waiting++;
        }
    }
    $max_t   = (int) $wpdb->get_var("SELECT COALESCE(MAX(id), 0) FROM {$t_tickets}");
    $max_m   = (int) $wpdb->get_var("SELECT COALESCE(MAX(id), 0) FROM {$t_msgs}");
    $max_upd = (string) $wpdb->get_var("SELECT COALESCE(MAX(updated_at), '') FROM {$t_tickets}");

    $orders  = function_exists('wc_get_orders') ? wc_get_orders(['type' => 'shop_order', 'limit' => 80, 'orderby' => 'date', 'order' => 'DESC']) : [];
    $pending_fees = 0; $completed_fees = 0;
    $fee_sig_parts = [];
    if (is_array($orders)) {
        foreach ($orders as $o) {
            if (!is_object($o) || !method_exists($o, 'get_status')) continue;
            $s = $o->get_status();
            if ($s === 'completed') $completed_fees++;
            else $pending_fees++;
            if (count($fee_sig_parts) < 15) {
                $fee_sig_parts[] = $o->get_id() . ':' . $s;
            }
        }
    }

    wp_send_json_success([
        'waiting_inbox'     => $waiting,
        'in_progress_inbox' => $in_prog,
        'archived_inbox'    => $archived,
        'pending_fees'      => $pending_fees,
        'completed_fees'    => $completed_fees,
        'total_fees'        => $pending_fees + $completed_fees,
        'inbox_sig'         => $max_t . '|' . $max_m . '|' . $waiting . '|' . $in_prog . '|' . $max_upd,
        'fees_sig'          => implode(',', $fee_sig_parts),
    ]);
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
        $tab       = sanitize_key($_GET['tab'] ?? 'profiles');
        $notice    = sanitize_key($_GET['notice'] ?? '');
        $base_url  = get_permalink();
        $assets    = get_template_directory_uri() . '/assets';

        // Tickets split cleanly into Inbox (inbound) and Outbox (outbound)
        $tickets = $wpdb->get_results("SELECT * FROM {$t_tickets} ORDER BY updated_at DESC LIMIT 80");
        if (!is_array($tickets)) {
            $tickets = [];
        }
        $inbound_grouped = ['waiting' => [], 'in_progress' => [], 'archived' => []];
        $outbound_list   = [];
        foreach ($tickets as $tk) {
            if (($tk->direction ?? 'inbound') === 'outbound') {
                $outbound_list[] = $tk;
                continue;
            }
            $st = isset($inbound_grouped[$tk->status]) ? $tk->status : 'waiting';
            $inbound_grouped[$st][] = $tk;
        }

        // Club users & current-month payment status
        $all_users     = get_users(['orderby' => 'registered', 'order' => 'DESC', 'number' => 150]);
        $recent_orders = function_exists('wc_get_orders') ? wc_get_orders(['type' => 'shop_order', 'limit' => 80, 'orderby' => 'date', 'order' => 'DESC']) : [];
        if (!is_array($recent_orders)) {
            $recent_orders = [];
        }

        $cur_ym         = date('Y-m');
        $paid_emails    = [];
        $paid_this_mo   = 0;
        $total_eur      = 0.0;
        $parent_emails  = [];
        foreach ($recent_orders as $ro) {
            if (!is_object($ro) || !method_exists($ro, 'get_billing_email')) {
                continue;
            }
            $em = strtolower(trim((string) $ro->get_billing_email()));
            if ($em) {
                $parent_emails[$em] = trim($ro->get_formatted_billing_full_name() . ' (' . $em . ')');
            }
            if ($ro->get_status() === 'completed') {
                if ($ro->get_date_created() && $ro->get_date_created()->date('Y-m') === $cur_ym) {
                    $paid_this_mo++;
                    $total_eur += (float) $ro->get_total();
                    if ($em) $paid_emails[$em] = true;
                }
            }
        }
        foreach ($all_users as $u) {
            if (!empty($u->user_email) && !isset($parent_emails[strtolower($u->user_email)])) {
                $parent_emails[strtolower($u->user_email)] = ($u->display_name ?: $u->user_login) . ' (' . $u->user_email . ')';
            }
        }

        $news_posts = get_posts(['post_type' => 'post', 'posts_per_page' => 25, 'post_status' => ['publish', 'draft']]);
        $months_bg  = [1 => 'Януари', 2 => 'Февруари', 3 => 'Март', 4 => 'Април', 5 => 'Май', 6 => 'Юни', 7 => 'Юли', 8 => 'Август', 9 => 'Септември', 10 => 'Октомври', 11 => 'Ноември', 12 => 'Декември'];
        $cur_label  = $months_bg[(int) date('n')] . ' ' . date('Y');

        ob_start();
        ?>
        <header class="club-panel-head">
            <div class="club-panel-title">
                <p class="eyebrow">ФК Марев Старс · Клубно управление</p>
                <h1>Клубен админ панел</h1>
                <p class="club-panel-sub">Отчетен месец: <strong><?php echo esc_html($cur_label); ?></strong> · Поддръжка: support@marevstars.com</p>
            </div>
            <div class="portal-header-actions">
                <span class="ms-live-pill" id="ms-live-pill" title="Автоматично обновяване при нови имейли и поръчки"><i aria-hidden="true"></i> На живо</span>
                <a class="button button-outline" href="<?php echo esc_url(admin_url()); ?>">WP Табло (Играчи / Мачове) ↗</a>
            </div>
        </header>

        <section class="club-stat-strip club-stat-strip-4">
            <div class="club-stat-cell">
                <span>Активни профили</span>
                <strong><?php echo count($all_users); ?></strong>
                <small>Родители и треньори</small>
            </div>
            <div class="club-stat-cell">
                <span>Платили · <?php echo esc_html($cur_label); ?></span>
                <strong class="is-ok"><?php echo intval($paid_this_mo); ?></strong>
                <small>Отчетени за месеца</small>
            </div>
            <div class="club-stat-cell">
                <span>Събрана сума</span>
                <strong class="is-due"><?php echo esc_html(number_format($total_eur, 0)); ?> €</strong>
                <small><?php echo esc_html($cur_label); ?></small>
            </div>
            <div class="club-stat-cell">
                <span>Входящи запитвания</span>
                <strong id="ms-stat-waiting"><?php echo count($inbound_grouped['waiting']); ?></strong>
                <small>Чакат отговор</small>
            </div>
        </section>

        <?php if ($notice) : ?>
            <div class="<?php echo ($notice === 'mail_err' || $notice === 'user_err' || $notice === 'err') ? 'woocommerce-error' : 'woocommerce-message'; ?>" style="margin-bottom:22px;">
                <?php
                $msgs_map = [
                    'user_created' => 'Профилът беше създаден успешно.',
                    'user_updated' => 'Профилът и настройките са обновени.',
                    'user_deleted' => 'Профилът беше изтрит.',
                    'user_err'     => 'Грешка: имейлът може да е зает или паролата е под 8 символа.',
                    'replied'      => 'Отговорът беше изпратен от support@marevstars.com.',
                    'sent'         => 'Имейлът беше изпратен успешно от support@marevstars.com.',
                    'mail_err'     => 'Внимание: записът е запазен, но SMTP изпращането върна грешка. Проверете WP Mail SMTP настройките.',
                    'status'         => 'Статусът на запитването е обновен.',
                    'deleted_ticket' => 'Съобщението беше изтрито.',
                    'published'      => 'Новината беше публикувана успешно.',
                    'deleted'      => 'Новината беше премахната.',
                    'fb_synced'    => 'Facebook настройките са запазени и синхронизацията приключи.',
                    'fb_sync_err'  => 'Няма активен RSS/Graph API източник или възникна грешка при връзката с Facebook.',
                    'paid'         => 'Месечната такса е приключена и отбелязана като платена.',
                    'err'          => 'Моля попълнете валиден имейл, тема и текст.',
                ];
                echo esc_html($msgs_map[$notice] ?? 'Запазено.');
                ?>
            </div>
        <?php endif; ?>

        <nav class="admin-tabs-bar" aria-label="Секции в админ панела">
            <a class="admin-tab-btn <?php echo $tab === 'profiles' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'profiles', $base_url)); ?>">
                <span>Профили и 2FA</span><span class="tab-count"><?php echo count($all_users); ?></span>
            </a>
            <a class="admin-tab-btn <?php echo $tab === 'inbox' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'inbox', $base_url)); ?>">
                <span>Входящи имейли</span><span class="tab-count" id="ms-tab-inbox-cnt"><?php echo count($inbound_grouped['waiting']); ?></span>
            </a>
            <a class="admin-tab-btn <?php echo $tab === 'compose' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'compose', $base_url)); ?>">
                <span>Изпрати имейл (support@)</span><span class="tab-count"><?php echo count($outbound_list); ?></span>
            </a>
            <a class="admin-tab-btn <?php echo $tab === 'news' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'news', $base_url)); ?>">
                <span>Новини</span><span class="tab-count"><?php echo count($news_posts); ?></span>
            </a>
            <a class="admin-tab-btn <?php echo $tab === 'fees' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg('tab', 'fees', $base_url)); ?>">
                <span>Плащания</span><span class="tab-count" id="ms-tab-fees-cnt"><?php echo count($recent_orders); ?></span>
            </a>
        </nav>

        <?php if ($tab === 'profiles') : ?>
            <div class="admin-workspace">
                <aside class="club-surface club-surface-gold admin-sticky-side">
                    <div class="club-surface-head">
                        <h2>+ Нов профил</h2>
                    </div>
                    <form method="post" class="club-form compact-form" autocomplete="off">
                        <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                        <input type="hidden" name="ms_portal_action" value="create_account">
                        <div class="form-group">
                            <label>Име на детето</label>
                            <input name="child_full_name" type="text" placeholder="Георги Петров">
                        </div>
                        <div class="form-group">
                            <label>Име на родител / член *</label>
                            <input name="full_name" type="text" required placeholder="Иван Петров">
                        </div>
                        <div class="form-group">
                            <label>Телефон на родител</label>
                            <input name="phone" type="tel" placeholder="088 123 4567">
                        </div>
                        <div class="form-group">
                            <label>Имейл *</label>
                            <input name="email" type="email" required placeholder="parent@example.com">
                        </div>
                        <div class="ms-portal-row2">
                            <div class="form-group">
                                <label>Група</label>
                                <select name="training_group">
                                    <option value="7-12">7-12 г.</option>
                                    <option value="13-16">13-16 г.</option>
                                    <option value="">Треньор / Без</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Роля</label>
                                <select name="role">
                                    <option value="customer">Родител</option>
                                    <option value="ms_coach">Треньор</option>
                                    <?php if (current_user_can('manage_options')) : ?>
                                        <option value="administrator">Администратор</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Парола (мин. 8 символа) *</label>
                            <input name="password" type="password" minlength="8" required autocomplete="new-password">
                        </div>
                        <label class="news-publish-toggle">
                            <input type="checkbox" name="enable_2fa" value="1" checked>
                            <span>Активирай 2FA код по имейл при вход</span>
                        </label>
                        <button class="button btn-full" type="submit">+ Създай профил</button>
                    </form>
                </aside>

                <section class="club-surface">
                    <div class="club-surface-head">
                        <h2>Профили в клуба</h2>
                        <span class="small"><?php echo count($all_users); ?> профила</span>
                    </div>
                    <div style="overflow-x:auto;">
                        <table class="shop_table" style="width:100%;">
                            <thead>
                                <tr>
                                    <th>Дете и родител</th>
                                    <th>Контакти</th>
                                    <th>Статус / Роля</th>
                                    <th>2FA</th>
                                    <th>Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($all_users as $u) :
                                    $child = get_user_meta($u->ID, '_ms_child_name', true);
                                    $grp   = get_user_meta($u->ID, '_ms_training_group', true);
                                    $phone = get_user_meta($u->ID, 'billing_phone', true);
                                    $roles = (array) $u->roles;
                                    $is_staff_u = in_array('administrator', $roles, true) || in_array('ms_coach', $roles, true) || in_array('shop_manager', $roles, true);
                                    $tfa_provs = get_user_meta($u->ID, '_two_factor_enabled_providers', true);
                                    $has_2fa = function_exists('ms_user_has_2fa') ? ms_user_has_2fa($u->ID) : (is_array($tfa_provs) && !empty($tfa_provs));
                                    $em_low = strtolower($u->user_email);
                                    $is_paid = isset($paid_emails[$em_low]);
                                ?>
                                <tr>
                                    <td>
                                        <strong><?php echo esc_html($child ?: ($u->display_name ?: $u->user_login)); ?></strong>
                                        <div style="color:var(--muted);font-size:.82rem;">
                                            <?php echo $child ? esc_html($u->display_name . ' · ') : ''; ?>
                                            <?php echo in_array('administrator', $roles, true) ? 'Админ' : (in_array('ms_coach', $roles, true) ? 'Треньор' : 'Родител'); ?>
                                            <?php echo $grp ? esc_html(' · ' . $grp . ' г.') : ''; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div><?php echo esc_html($u->user_email); ?></div>
                                        <?php if ($phone) : ?><small style="color:var(--muted);"><?php echo esc_html($phone); ?></small><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($is_staff_u) : ?>
                                            <span class="club-tag">Служебен</span>
                                        <?php elseif ($is_paid) : ?>
                                            <span class="status-badge status-paid">Платено</span>
                                        <?php else : ?>
                                            <span class="status-badge status-unpaid">Неплатено · 65 €</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="post">
                                            <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                            <input type="hidden" name="ms_portal_action" value="toggle_2fa">
                                            <input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
                                            <button type="submit" class="status-badge <?php echo $has_2fa ? 'status-paid' : 'status-unpaid'; ?>" style="cursor:pointer;border:0;">
                                                <?php echo $has_2fa ? '2FA Вкл.' : '2FA Изкл.'; ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <details class="inline-reset">
                                            <summary>Редактирай</summary>
                                            <form method="post" class="inline-edit-form" autocomplete="off">
                                                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                                <input type="hidden" name="ms_portal_action" value="edit_account">
                                                <input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
                                                <input type="text" name="new_name" value="<?php echo esc_attr($u->display_name); ?>" placeholder="Родител / име">
                                                <input type="text" name="new_child" value="<?php echo esc_attr($child); ?>" placeholder="Дете">
                                                <select name="new_group" style="padding:7px 10px;border:1px solid #486883;border-radius:4px;background:#071726;color:var(--text);font-size:.8rem;">
                                                    <option value="7-12" <?php selected($grp, '7-12'); ?>>7-12 г.</option>
                                                    <option value="13-16" <?php selected($grp, '13-16'); ?>>13-16 г.</option>
                                                    <option value="" <?php selected($grp, ''); ?>>Треньор / Без</option>
                                                </select>
                                                <input type="email" name="new_email" value="<?php echo esc_attr($u->user_email); ?>" placeholder="Имейл">
                                                <input type="tel" name="new_phone" value="<?php echo esc_attr($phone); ?>" placeholder="Телефон">
                                                <input type="password" name="new_password" minlength="8" autocomplete="new-password" placeholder="Нова парола (8+)">
                                                <button class="button" type="submit" style="min-height:36px;padding:6px 12px;">Запази</button>
                                            </form>
                                            <?php if ($u->ID !== get_current_user_id() && !user_can($u->ID, 'manage_options')) : ?>
                                                <form method="post" style="margin-top:8px;" onsubmit="return confirm('Сигурни ли сте?');">
                                                    <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                                    <input type="hidden" name="ms_portal_action" value="delete_account">
                                                    <input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
                                                    <button class="button button-outline" type="submit" style="min-height:34px;padding:4px 10px;border-color:#d9534f !important;color:#ff9b99 !important;">Изтрий</button>
                                                </form>
                                            <?php endif; ?>
                                        </details>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

        <?php elseif ($tab === 'inbox') : ?>
            <div id="ms-inbox-live-zone">
            <?php
            $box       = sanitize_key($_GET['box'] ?? 'waiting');
            if (!in_array($box, ['waiting', 'in_progress', 'archived'], true)) {
                $box = 'waiting';
            }
            $search_q  = sanitize_text_field(wp_unslash($_GET['q'] ?? ''));
            $box_list  = $inbound_grouped[$box];
            if ($search_q !== '') {
                $ql = mb_strtolower($search_q);
                $box_list = array_values(array_filter($box_list, function ($item) use ($ql) {
                    $hay = mb_strtolower($item->sender_email . ' ' . $item->sender_name . ' ' . ms_decode_mime_header($item->subject));
                    return strpos($hay, $ql) !== false;
                }));
            }
            $active_tid = (int) ($_GET['tid'] ?? 0);
            $selected   = null;
            foreach ($box_list as $cand) {
                if ((int) $cand->id === $active_tid) {
                    $selected = $cand;
                    break;
                }
            }
            if (!$selected && !empty($box_list)) {
                $selected = $box_list[0];
            }
            $sections = [
                'waiting'     => 'Чакащи отговор',
                'in_progress' => 'В обработка',
                'archived'    => 'Архивирани',
            ];
            ?>
            <div class="ms-subtabs-row">
                <div class="ms-subtabs-nav">
                    <?php foreach ($sections as $st_key => $st_title) : ?>
                        <a class="ms-subtab <?php echo $box === $st_key ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['tab' => 'inbox', 'box' => $st_key], $base_url)); ?>">
                            <span><?php echo esc_html($st_title); ?></span>
                            <span class="tab-count"><?php echo count($inbound_grouped[$st_key]); ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                <form method="get" class="ms-inbox-search">
                    <input type="hidden" name="tab" value="inbox">
                    <input type="hidden" name="box" value="<?php echo esc_attr($box); ?>">
                    <input type="search" name="q" value="<?php echo esc_attr($search_q); ?>" placeholder="Търси по имейл или тема...">
                    <button type="submit" class="button button-outline" style="min-height:38px;padding:6px 14px;">Търси</button>
                </form>
            </div>

            <div class="ms-inbox-split">
                <aside class="club-surface ms-inbox-list-panel">
                    <div class="club-surface-head">
                        <h2><?php echo esc_html($sections[$box]); ?></h2>
                        <span class="small"><?php echo count($box_list); ?></span>
                    </div>
                    <?php if (empty($box_list)) : ?>
                        <p style="color:var(--muted);">Няма имейли в тази папка.</p>
                    <?php else : ?>
                        <div class="ms-inbox-list">
                            <?php foreach ($box_list as $tk) :
                                $is_cur = $selected && ((int) $selected->id === (int) $tk->id);
                                $subj_d = ms_decode_mime_header($tk->subject);
                                $link_t = add_query_arg(['tab' => 'inbox', 'box' => $box, 'tid' => (int) $tk->id, 'q' => $search_q ?: null], $base_url);
                            ?>
                            <a class="ms-inbox-row <?php echo $is_cur ? 'is-active' : ''; ?>" href="<?php echo esc_url($link_t); ?>">
                                <div class="ms-inbox-row-top">
                                    <strong><?php echo esc_html(ms_decode_mime_header($tk->sender_name) ?: $tk->sender_email); ?></strong>
                                    <time><?php echo esc_html(mysql2date('d.m H:i', $tk->updated_at)); ?></time>
                                </div>
                                <div class="ms-inbox-row-subj">#<?php echo (int) $tk->id; ?> · <?php echo esc_html($subj_d); ?></div>
                                <small><?php echo esc_html($tk->sender_email); ?></small>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </aside>

                <section class="club-surface club-surface-gold ms-inbox-reader">
                    <?php if (!$selected) : ?>
                        <p style="color:var(--muted);">Изберете имейл от списъка вляво, за да видите цялото съобщение и да отговорите.</p>
                    <?php else :
                        $msgs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t_msgs} WHERE ticket_id = %d ORDER BY id ASC", (int) $selected->id));
                        $msgs = is_array($msgs) ? $msgs : [];
                        $sel_subj = ms_decode_mime_header($selected->subject);
                    ?>
                        <div class="ms-ticket-head">
                            <div>
                                <span class="eyebrow">#<?php echo (int) $selected->id; ?> · <?php echo esc_html($selected->sender_email); ?></span>
                                <h3><?php echo esc_html($sel_subj); ?></h3>
                                <small style="color:var(--muted);">От: <?php echo esc_html(ms_decode_mime_header($selected->sender_name)); ?> · <?php echo esc_html($selected->updated_at); ?></small>
                            </div>
                            <div class="ms-ticket-head-actions">
                                <form method="post" style="display:flex;gap:8px;flex-wrap:wrap;margin:0;">
                                    <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                    <input type="hidden" name="ms_portal_action" value="ticket_status">
                                    <input type="hidden" name="ticket_id" value="<?php echo (int) $selected->id; ?>">
                                    <?php if ($box !== 'archived') : ?>
                                        <button class="button button-outline" type="submit" name="new_status" value="archived" style="min-height:36px;padding:6px 12px;">Архивирай</button>
                                    <?php else : ?>
                                        <button class="button button-outline" type="submit" name="new_status" value="waiting" style="min-height:36px;padding:6px 12px;">Отвори отново</button>
                                    <?php endif; ?>
                                </form>
                                <form method="post" style="margin:0;" onsubmit="return confirm('Да изтрием ли това запитване завинаги?');">
                                    <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                    <input type="hidden" name="ms_portal_action" value="delete_ticket">
                                    <input type="hidden" name="ticket_id" value="<?php echo (int) $selected->id; ?>">
                                    <input type="hidden" name="back_tab" value="inbox">
                                    <input type="hidden" name="box" value="<?php echo esc_attr($box); ?>">
                                    <button class="button button-outline" type="submit" style="min-height:36px;padding:6px 12px;border-color:#7d303c !important;color:#ffb4be !important;">Изтрий</button>
                                </form>
                            </div>
                        </div>
                        <div class="ms-ticket-thread">
                            <?php foreach ($msgs as $m) :
                                $clean_m = ms_clean_email_body($m->body);
                                if ($clean_m === '') $clean_m = trim((string) $m->body);
                            ?>
                                <div class="ms-msg <?php echo $m->is_staff ? 'is-staff' : 'is-user'; ?>">
                                    <strong><?php echo esc_html(ms_decode_mime_header($m->author_label)); ?> <small><?php echo esc_html(mysql2date('d.m H:i', $m->created_at)); ?></small></strong>
                                    <p><?php echo nl2br(esc_html($clean_m)); ?></p>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($box === 'archived') : ?>
                            <div class="ms-archived-banner">
                                <strong>Билетът е приключен и архивиран</strong>
                                <span>Затворено на <?php echo esc_html(mysql2date('d.m.Y H:i', $selected->updated_at)); ?>. Ако подателят отговори на този имейл, системата автоматично му изпраща уведомление, че запитването е затворено.</span>
                            </div>
                        <?php else : ?>
                            <form method="post" class="ms-reply-form">
                                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                <input type="hidden" name="ms_portal_action" value="reply_ticket">
                                <input type="hidden" name="ticket_id" value="<?php echo (int) $selected->id; ?>">
                                <input type="hidden" name="box" value="<?php echo esc_attr($box); ?>">
                                <div class="ms-quick-chips">
                                    <span>Бърз отговор:</span>
                                    <button type="button" class="ms-chip-btn" data-target="#ms-reply-txt" data-text="Здравейте, потвърждаваме, че месечната такса е отчетена. Очакваме ви на тренировка!">Потвърди такса</button>
                                    <button type="button" class="ms-chip-btn" data-target="#ms-reply-txt" data-text="Здравейте, тренировките се провеждат на СК Студентска - 7-12 г. (Пон, Сря, Четв 18:00-19:00) и 13-16 г. (Пон, Сря, Пет 20:00-21:00).">График</button>
                                    <button type="button" class="ms-chip-btn" data-target="#ms-reply-txt" data-text="Здравейте, заповядайте на безплатна първа тренировка! Обадете се на 089 917 3417 за точен час.">Пробна тренировка</button>
                                </div>
                                <textarea id="ms-reply-txt" name="reply_body" rows="4" required placeholder="Отговор до <?php echo esc_attr($selected->sender_email); ?> (изпраща се от support@marevstars.com)..."></textarea>
                                <button class="button" type="submit" style="margin-top:8px;">Изпрати отговор →</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
            <script>
            document.querySelectorAll('.ms-chip-btn').forEach(function(btn){
              btn.addEventListener('click', function(){
                var target = document.querySelector(btn.getAttribute('data-target'));
                if (target) { target.value = btn.getAttribute('data-text'); target.focus(); }
              });
            });
            </script>
            </div>

        <?php elseif ($tab === 'compose') : ?>
            <div class="admin-workspace">
                <aside class="club-surface club-surface-gold admin-sticky-side">
                    <div class="club-surface-head">
                        <h2>+ Нов имейл (support@)</h2>
                    </div>
                    <form method="post" class="club-form compact-form">
                        <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                        <input type="hidden" name="ms_portal_action" value="compose_email">
                        <div class="form-group">
                            <label>До (Имейл на родител / получател) *</label>
                            <input type="email" name="to_email" list="ms-parent-emails" required placeholder="parent@example.com">
                            <datalist id="ms-parent-emails">
                                <?php foreach ($all_users as $pu) : if (!empty($pu->user_email)) : ?>
                                    <option value="<?php echo esc_attr($pu->user_email); ?>"><?php echo esc_html(($pu->display_name ?: $pu->user_login) . ' (' . $pu->user_email . ')'); ?></option>
                                <?php endif; endforeach; ?>
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label>Тема (Относно) *</label>
                            <input id="ms-comp-subj" type="text" name="email_subject" required placeholder="Относно тренировка / месечна такса">
                        </div>
                        <div class="form-group">
                            <label>Съобщение *</label>
                            <div class="ms-quick-chips">
                                <button type="button" class="ms-chip-btn" data-subj="Напомняне за месечна такса" data-target="#ms-comp-body" data-text="Здравейте, напомняме ви за месечната тренировъчна такса (65,00 €). Можете да я отчетете в профила си на marevstars.com или на терена преди тренировка.">Такса</button>
                                <button type="button" class="ms-chip-btn" data-subj="График на тренировките - ФК Марев Старс" data-target="#ms-comp-body" data-text="Здравейте, тренировките тази седмица са по редовния график на СК Студентска. При въпроси пишете или се обадете на 089 917 3417.">График</button>
                            </div>
                            <textarea id="ms-comp-body" name="email_body" rows="6" required placeholder="Здравейте,..."></textarea>
                        </div>
                        <button class="button btn-full" type="submit">Изпрати от support@marevstars.com →</button>
                    </form>
                </aside>

                <section class="club-surface">
                    <div class="club-surface-head">
                        <h2>Изпратени имейли</h2>
                        <span class="small"><?php echo count($outbound_list); ?> изпратени</span>
                    </div>
                    <?php if (empty($outbound_list)) : ?>
                        <p style="color:var(--muted);">Все още няма изпратени директни имейли от тази форма.</p>
                    <?php else : ?>
                        <div class="ms-sent-list">
                            <?php foreach ($outbound_list as $ob) :
                                $msgs = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$t_msgs} WHERE ticket_id = %d ORDER BY id ASC", (int) $ob->id));
                                $msgs = is_array($msgs) ? $msgs : [];
                                $first_msg = !empty($msgs) ? ms_clean_email_body($msgs[0]->body) : '';
                            ?>
                            <details class="ms-sent-item">
                                <summary>
                                    <span class="ms-sent-subj"><?php echo esc_html(ms_decode_mime_header($ob->subject)); ?></span>
                                    <span class="ms-sent-meta">До: <?php echo esc_html($ob->sender_email); ?> · <?php echo esc_html(mysql2date('d.m H:i', $ob->created_at)); ?></span>
                                </summary>
                                <div class="ms-sent-body">
                                    <p><?php echo nl2br(esc_html($first_msg)); ?></p>
                                    <form method="post" style="margin-top:10px;text-align:right;" onsubmit="return confirm('Да изтрием ли този запис?');">
                                        <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                        <input type="hidden" name="ms_portal_action" value="delete_ticket">
                                        <input type="hidden" name="ticket_id" value="<?php echo (int) $ob->id; ?>">
                                        <input type="hidden" name="back_tab" value="compose">
                                        <button class="button button-outline" type="submit" style="min-height:32px;padding:4px 10px;font-size:.76rem;">Изтрий</button>
                                    </form>
                                </div>
                            </details>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
            <script>
            document.querySelectorAll('.ms-chip-btn').forEach(function(btn){
              btn.addEventListener('click', function(){
                var target = document.querySelector(btn.getAttribute('data-target'));
                var subj   = btn.getAttribute('data-subj');
                var subjEl = document.getElementById('ms-comp-subj');
                if (subj && subjEl && !subjEl.value.trim()) subjEl.value = subj;
                if (target) { target.value = btn.getAttribute('data-text'); target.focus(); }
              });
            });
            </script>

        <?php elseif ($tab === 'news') : ?>
            <div class="admin-workspace">
                <aside class="club-surface club-surface-gold admin-sticky-side">
                    <div class="club-surface-head">
                        <h2>+ Нова публикация</h2>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="club-form compact-form" autocomplete="off">
                        <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                        <input type="hidden" name="ms_portal_action" value="add_news">
                        <div class="form-group">
                            <label for="ms_n_title">Заглавие *</label>
                            <input id="ms_n_title" name="news_title" type="text" maxlength="180" required placeholder="Силен турнир за ФК Марев Старс!">
                        </div>
                        <div class="form-group">
                            <label for="ms_n_cat">Категория</label>
                            <select id="ms_n_cat" name="news_category">
                                <option value="Мач">Мач</option>
                                <option value="Турнир">Турнир</option>
                                <option value="Школа">Школа</option>
                                <option value="Съобщение">Съобщение</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="ms_n_img">Качи снимка или видео (JPG, PNG, WebP, MP4)</label>
                            <input id="ms_n_img" name="news_image" type="file" accept="image/*,video/mp4,video/quicktime,video/webm" class="file-upload-field">
                        </div>
                        <div class="form-group">
                            <label for="ms_n_sum">Кратко резюме (по избор)</label>
                            <input id="ms_n_sum" name="news_summary" type="text" maxlength="300" placeholder="Кратко изречение за картата в новини">
                        </div>
                        <div class="form-group">
                            <label for="ms_n_fb">Линк към Facebook публикация (по избор)</label>
                            <input id="ms_n_fb" name="news_fb_url" type="url" maxlength="400" placeholder="https://www.facebook.com/marevstars/posts/...">
                        </div>
                        <div class="form-group">
                            <label for="ms_n_body">Текст на новината *</label>
                            <textarea id="ms_n_body" name="news_body" rows="5" required placeholder="Напишете подробности за мача, турнира или школата..."></textarea>
                        </div>
                        <label class="news-publish-toggle">
                            <input id="ms_n_pub" type="checkbox" name="news_publish" value="1" checked>
                            <span>Публикувай веднага</span>
                        </label>
                        <button class="button btn-full" type="submit">Запази публикацията →</button>
                    </form>
                </aside>

                <div class="news-right-stack">
                    <?php
                    $fb_rss_cur = function_exists('ms_get_fb_rss_url') ? ms_get_fb_rss_url() : '';
                    $fb_last    = get_option('ms_fb_last_sync', []);
                    $has_graph  = (defined('MS_FB_PAGE_ID') && MS_FB_PAGE_ID && defined('MS_FB_PAGE_TOKEN') && MS_FB_PAGE_TOKEN);
                    ?>
                    <section class="ms-fb-sync-card">
                        <div class="ms-fb-sync-head">
                            <div>
                                <h2 style="margin:0;font-size:1.25rem;">Автоматичен синхрон (Facebook и YouTube)</h2>
                                <p class="small" style="margin:4px 0 0;color:#b7cadb;">Новите видеа от <a href="https://www.youtube.com/@marevstars" target="_blank" rel="noopener" style="color:var(--gold);">YouTube (@marevstars)</a> се синхронизират автоматично на всеки 30 мин. За Facebook постове поставете RSS или Meta API.</p>
                            </div>
                            <span class="status-badge <?php echo ($has_graph || $fb_rss_cur !== '') ? 'status-paid' : 'status-pending'; ?>">
                                <?php echo $has_graph ? 'YT + Meta API' : ($fb_rss_cur !== '' ? 'YT + FB RSS' : 'YouTube активен'); ?>
                            </span>
                        </div>
                        <form method="post" class="ms-fb-sync-form">
                            <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                            <input type="hidden" name="ms_portal_action" value="save_fb_sync">
                            <input type="url" name="fb_rss_url" value="<?php echo esc_attr($fb_rss_cur); ?>" placeholder="Поставете RSS линк на Facebook страницата (напр. от rss.app) и натиснете Синхронизирай">
                            <button class="button" type="submit" style="min-height:40px;padding:8px 16px;">Запази и синхронизирай</button>
                        </form>
                        <?php if (!empty($fb_last['time'])) : ?>
                            <p class="small" style="margin:8px 0 0;color:#8da9c2;">
                                Последна проверка: <?php echo esc_html($fb_last['time']); ?> · Обновени: <?php echo (int) ($fb_last['imported'] ?? 0); ?>
                                <?php if (!empty($fb_last['errors'])) echo ' · Грешка: ' . esc_html(implode('; ', (array) $fb_last['errors'])); ?>
                            </p>
                        <?php endif; ?>
                        <details class="inline-reset" style="margin-top:10px;">
                            <summary>Настройка за 2 минути (RSS или Make.com Webhook)</summary>
                            <div class="inline-edit-form" style="font-size:.82rem;color:#cad8e4;line-height:1.55;">
                                <div><strong>Вариант 1 (Най-лесен с RSS):</strong> Влезте в <code>rss.app</code> -> New Feed -> Facebook Page (<code>https://www.facebook.com/marevstars/</code>), копирайте RSS XML адреса и го поставете в полето по-горе.</div>
                                <div><strong>Вариант 2 (Make.com в реално време):</strong> Свържете модул <em>Facebook Pages - Watch Posts</em> към <em>HTTP POST</em> до <code><?php echo esc_html(home_url('/wp-json/marevstars/v1/fb-news')); ?></code> с хедър <code>X-Marev-Secret</code> (ключа от <code>.env</code>).</div>
                            </div>
                        </details>
                    </section>

                    <section class="club-surface news-preview-box">
                        <div class="club-surface-head">
                            <h2>Преглед преди публикуване</h2>
                            <div class="news-preview-badges">
                                <span class="preview-mode-badge is-sample">ПРИМЕР · НЕ Е ПУБЛИКУВАНО</span>
                                <span id="ms-prev-status" class="status-badge status-paid">Ще се публикува веднага</span>
                            </div>
                        </div>
                        <p class="small news-preview-hint">Това е само примерен изглед - обновява се на живо докато попълвате формата вляво, преди нищо да бъде публикувано.</p>
                        <div class="news-preview-card-wrap">
                            <article class="news-card ms-social-card news-preview-card is-sample">
                                <div class="ms-news-head">
                                    <div class="ms-news-author">
                                        <img class="ms-news-avatar" src="<?php echo esc_url($assets . '/logo.png'); ?>" alt="ФК Марев Старс" width="38" height="38">
                                        <div class="ms-news-author-meta">
                                            <strong>ФК Марев Старс</strong>
                                            <time><?php echo esc_html(date('d.m.Y')); ?></time>
                                        </div>
                                    </div>
                                    <span id="ms-prev-cat" class="club-tag">Мач</span>
                                </div>
                                <div class="ms-news-copy">
                                    <h3 id="ms-prev-headline">Примерно заглавие на новината…</h3>
                                    <p id="ms-prev-excerpt">Започнете да пишете във формата вляво, за да видите как ще изглежда картата преди публикуване.</p>
                                </div>
                                <div class="ms-news-media news-preview-media">
                                    <img id="ms-prev-img" src="<?php echo esc_url($assets . '/privateteren.png'); ?>" alt="Преглед" hidden>
                                    <div id="ms-prev-placeholder" class="news-preview-placeholder">
                                        <span>Примерно място за снимка - качете кадър вляво или ще се ползва снимката на терена</span>
                                    </div>
                                </div>
                                <div class="ms-news-foot">
                                    <span class="text-link">Прочети →</span>
                                    <span id="ms-prev-fb-btn" class="ms-fb-link-btn" hidden>Виж във Facebook ↗</span>
                                </div>
                            </article>
                        </div>
                    </section>

                    <section class="club-surface">
                        <div class="club-surface-head">
                            <h2>Публикации в сайта</h2>
                            <a class="text-link" href="<?php echo esc_url(home_url('/novini/')); ?>" target="_blank">Отвори Новини ↗</a>
                        </div>
                        <?php if (empty($news_posts)) : ?>
                            <p style="color:var(--muted);">Все още няма публикации.</p>
                        <?php else : ?>
                            <div class="admin-news-list">
                                <?php foreach ($news_posts as $np) :
                                    $thumb   = get_the_post_thumbnail_url($np->ID, 'medium') ?: ($assets . '/privateteren.png');
                                    $ncat    = get_post_meta($np->ID, '_ms_news_category', true) ?: 'Новина';
                                    $np_fb   = trim((string) get_post_meta($np->ID, '_ms_fb_url', true));
                                ?>
                                <article class="admin-news-item">
                                    <div class="admin-news-thumb">
                                        <img src="<?php echo esc_url($thumb); ?>" alt="<?php echo esc_attr($np->post_title); ?>">
                                    </div>
                                    <div class="admin-news-info">
                                        <div class="admin-news-top">
                                            <span class="club-tag"><?php echo esc_html($ncat); ?></span>
                                            <small style="color:var(--muted);"><?php echo esc_html(get_the_date('d.m.Y', $np)); ?></small>
                                            <?php if ($np_fb !== '') : ?>
                                                <a class="ms-fb-link-btn" href="<?php echo esc_url($np_fb); ?>" target="_blank" rel="noopener">Facebook ↗</a>
                                            <?php endif; ?>
                                        </div>
                                        <h3><a href="<?php echo esc_url(get_permalink($np)); ?>" style="color:#fff;text-decoration:none;"><?php echo esc_html($np->post_title); ?></a></h3>
                                    </div>
                                    <form method="post">
                                        <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                        <input type="hidden" name="ms_portal_action" value="delete_news">
                                        <input type="hidden" name="post_id" value="<?php echo (int) $np->ID; ?>">
                                        <button class="button button-outline" type="submit" style="min-height:36px;padding:6px 12px;">Изтрий</button>
                                    </form>
                                </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                </div>
            </div>
            <script>
            (function(){
              var t = document.getElementById('ms_n_title');
              var c = document.getElementById('ms_n_cat');
              var s = document.getElementById('ms_n_sum');
              var fb = document.getElementById('ms_n_fb');
              var b = document.getElementById('ms_n_body');
              var p = document.getElementById('ms_n_pub');
              var f = document.getElementById('ms_n_img');
              var pHead = document.getElementById('ms-prev-headline');
              var pCat  = document.getElementById('ms-prev-cat');
              var pExc  = document.getElementById('ms-prev-excerpt');
              var pStat = document.getElementById('ms-prev-status');
              var pFb   = document.getElementById('ms-prev-fb-btn');
              var pImg  = document.getElementById('ms-prev-img');
              var pPh   = document.getElementById('ms-prev-placeholder');
              function sync(){
                if(pHead) pHead.textContent = (t && t.value.trim()) || 'Примерно заглавие на новината…';
                if(pCat && c) pCat.textContent = c.value;
                if(pExc) pExc.textContent = (s && s.value.trim()) || (b && b.value.trim().slice(0, 140)) || 'Започнете да пишете във формата вляво, за да видите как ще изглежда картата преди публикуване.';
                if(pFb && fb) pFb.hidden = !fb.value.trim();
                if(pStat && p) { pStat.textContent = p.checked ? 'Ще се публикува веднага' : 'Чернова (скрита)'; pStat.className = 'status-badge ' + (p.checked ? 'status-paid' : 'status-unpaid'); }
              }
              [t, c, s, fb, b, p].forEach(function(el){ if(el){ el.addEventListener('input', sync); el.addEventListener('change', sync); } });
              if(f && pImg && pPh){
                f.addEventListener('change', function(){
                  if(f.files && f.files[0]){
                    if (f.files[0].type && f.files[0].type.indexOf('video/') === 0) {
                      pImg.hidden = true;
                      pPh.style.display = '';
                      var sp = pPh.querySelector('span');
                      if (sp) sp.textContent = 'Видео: ' + f.files[0].name + ' (кадър за банера ще се извлече при запазване)';
                    } else {
                      var r = new FileReader();
                      r.onload = function(ev){ pImg.src = ev.target.result; pImg.hidden = false; pPh.style.display = 'none'; };
                      r.readAsDataURL(f.files[0]);
                    }
                  }
                });
              }
            })();
            </script>

        <?php elseif ($tab === 'fees') : ?>
            <div id="ms-fees-live-zone">
            <?php
            $fee_filter = sanitize_key($_GET['f'] ?? 'check');
            if (!in_array($fee_filter, ['check', 'pending', 'completed', 'all'], true)) {
                $fee_filter = 'check';
            }
            $check_sub = sanitize_key($_GET['cs'] ?? 'all');
            if (!in_array($check_sub, ['all', 'unpaid', 'paid'], true)) {
                $check_sub = 'all';
            }
            $cnt_pending   = 0;
            $cnt_completed = 0;
            foreach ($recent_orders as $co_ord) {
                if (!is_object($co_ord) || !method_exists($co_ord, 'get_status')) continue;
                if ($co_ord->get_status() === 'completed') {
                    $cnt_completed++;
                } else {
                    $cnt_pending++;
                }
            }
            $filtered_orders = array_values(array_filter($recent_orders, function ($o) use ($fee_filter) {
                if (!is_object($o) || !method_exists($o, 'get_status')) return false;
                $s = $o->get_status();
                if ($fee_filter === 'pending') return $s !== 'completed';
                if ($fee_filter === 'completed') return $s === 'completed';
                return true;
            }));

            // Build automatic Current Month Roster Check (excludes Coaches & Admins!)
            $en_month_label = date('F Y');
            $month_orders_by_uid   = [];
            $month_orders_by_email = [];
            foreach ($recent_orders as $ro_item) {
                if (!is_object($ro_item) || !method_exists($ro_item, 'get_status')) continue;
                $ost = $ro_item->get_status();
                if (in_array($ost, ['cancelled', 'failed', 'refunded', 'trash'], true)) continue;
                $om_meta = trim((string) $ro_item->get_meta('_ms_billing_month'));
                $is_cur_mo = false;
                if ($om_meta !== '') {
                    $is_cur_mo = ($om_meta === $cur_label || strcasecmp($om_meta, $en_month_label) === 0);
                } elseif ($ro_item->get_date_created()) {
                    $is_cur_mo = ($ro_item->get_date_created()->date('Y-m') === $cur_ym);
                }
                if (!$is_cur_mo) continue;
                $cid = (int) $ro_item->get_customer_id();
                $cem = strtolower(trim((string) $ro_item->get_billing_email()));
                if ($cid > 0 && !isset($month_orders_by_uid[$cid])) {
                    $month_orders_by_uid[$cid] = $ro_item;
                } elseif ($cid > 0 && $ost === 'completed' && $month_orders_by_uid[$cid]->get_status() !== 'completed') {
                    $month_orders_by_uid[$cid] = $ro_item;
                }
                if ($cem !== '' && !isset($month_orders_by_email[$cem])) {
                    $month_orders_by_email[$cem] = $ro_item;
                } elseif ($cem !== '' && $ost === 'completed' && $month_orders_by_email[$cem]->get_status() !== 'completed') {
                    $month_orders_by_email[$cem] = $ro_item;
                }
            }

            $roster_rows = [];
            $chk_paid = 0; $chk_proc = 0; $chk_unpaid = 0; $staff_skipped = 0;
            foreach ($all_users as $mu) {
                $rls = (array) $mu->roles;
                if (in_array('administrator', $rls, true) || in_array('ms_coach', $rls, true) || in_array('shop_manager', $rls, true)) {
                    $staff_skipped++;
                    continue;
                }
                $u_ord = $month_orders_by_uid[$mu->ID] ?? ($month_orders_by_email[strtolower($mu->user_email)] ?? null);
                $u_st  = 'unpaid';
                if ($u_ord) {
                    $u_st = ($u_ord->get_status() === 'completed') ? 'paid' : 'processing';
                }
                if ($u_st === 'paid') $chk_paid++;
                elseif ($u_st === 'processing') $chk_proc++;
                else $chk_unpaid++;

                if ($check_sub === 'paid' && $u_st !== 'paid') continue;
                if ($check_sub === 'unpaid' && $u_st === 'paid') continue;

                $roster_rows[] = [
                    'user'  => $mu,
                    'order' => $u_ord,
                    'state' => $u_st,
                ];
            }
            $total_members = $chk_paid + $chk_proc + $chk_unpaid;
            ?>
            <div class="ms-subtabs-row" style="margin-bottom:16px;">
                <div class="ms-subtabs-nav">
                    <a class="ms-subtab <?php echo $fee_filter === 'check' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'check'], $base_url)); ?>">Проверка · <?php echo esc_html($cur_label); ?> <span class="tab-count"><?php echo $chk_paid . '/' . $total_members; ?></span></a>
                    <a class="ms-subtab <?php echo $fee_filter === 'pending' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'pending'], $base_url)); ?>">Обработва се <span class="tab-count"><?php echo $cnt_pending; ?></span></a>
                    <a class="ms-subtab <?php echo $fee_filter === 'completed' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'completed'], $base_url)); ?>">Приключени <span class="tab-count"><?php echo $cnt_completed; ?></span></a>
                    <a class="ms-subtab <?php echo $fee_filter === 'all' ? 'is-active' : ''; ?>" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'all'], $base_url)); ?>">Всички <span class="tab-count"><?php echo count($recent_orders); ?></span></a>
                </div>
            </div>

            <?php if ($fee_filter === 'check') : ?>
            <section class="club-surface club-surface-gold">
                <div class="club-surface-head">
                    <div>
                        <h2>Проверка на плащанията · <?php echo esc_html($cur_label); ?></h2>
                        <span class="small">Платили: <strong style="color:#7ae2a8;"><?php echo $chk_paid; ?></strong> / <?php echo $total_members; ?> състезатели · Остават: <strong style="color:var(--gold);"><?php echo ($chk_unpaid + $chk_proc); ?></strong> · <?php echo $staff_skipped; ?> служебни (без такса)</span>
                    </div>
                    <div class="ms-quick-chips" style="margin:0;">
                        <a class="ms-chip-btn <?php echo $check_sub === 'all' ? 'is-active' : ''; ?>" style="text-decoration:none;" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'check', 'cs' => 'all'], $base_url)); ?>">Всички (<?php echo $total_members; ?>)</a>
                        <a class="ms-chip-btn <?php echo $check_sub === 'unpaid' ? 'is-active' : ''; ?>" style="text-decoration:none;" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'check', 'cs' => 'unpaid'], $base_url)); ?>">Неплатили (<?php echo ($chk_unpaid + $chk_proc); ?>)</a>
                        <a class="ms-chip-btn <?php echo $check_sub === 'paid' ? 'is-active' : ''; ?>" style="text-decoration:none;" href="<?php echo esc_url(add_query_arg(['tab' => 'fees', 'f' => 'check', 'cs' => 'paid'], $base_url)); ?>">Платили (<?php echo $chk_paid; ?>)</a>
                    </div>
                </div>
                <?php if (empty($roster_rows)) : ?>
                    <p style="color:var(--muted);">Няма регистрирани състезатели в тази група.</p>
                <?php else : ?>
                    <div class="ms-table-scroll">
                        <table class="shop_table ms-fees-table" style="width:100%;">
                            <thead>
                                <tr>
                                    <th>Дете / Група</th>
                                    <th>Родител и контакти</th>
                                    <th>Статус · <?php echo esc_html($cur_label); ?></th>
                                    <th>Метод / Поръчка</th>
                                    <th>Действие</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($roster_rows as $row) :
                                    $mu    = $row['user'];
                                    $u_ord = $row['order'];
                                    $u_st  = $row['state'];
                                    $child = get_user_meta($mu->ID, '_ms_child_name', true);
                                    $grp   = get_user_meta($mu->ID, '_ms_training_group', true);
                                    $phone = get_user_meta($mu->ID, 'billing_phone', true);
                                ?>
                                <tr>
                                    <td data-label="Дете / Група">
                                        <strong><?php echo esc_html($child ?: ($mu->display_name ?: $mu->user_login)); ?></strong>
                                        <?php if ($grp) : ?><br><small style="color:var(--muted);">Група <?php echo esc_html($grp); ?> г.</small><?php endif; ?>
                                    </td>
                                    <td data-label="Родител">
                                        <?php echo esc_html($mu->display_name ?: $mu->user_login); ?>
                                        <br><small style="color:var(--muted);"><?php echo esc_html($mu->user_email . ($phone ? ' · ' . $phone : '')); ?></small>
                                    </td>
                                    <td data-label="Статус">
                                        <?php if ($u_st === 'paid') : ?>
                                            <span class="status-badge status-paid">Платено</span>
                                        <?php elseif ($u_st === 'processing') : ?>
                                            <span class="status-badge status-pending">Обработва се</span>
                                        <?php else : ?>
                                            <span class="status-badge status-unpaid">Неплатено · 65 €</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Поръчка">
                                        <?php if ($u_ord) : ?>
                                            <strong>#<?php echo esc_html($u_ord->get_order_number()); ?></strong> · <small style="color:var(--muted);"><?php echo esc_html($u_ord->get_payment_method_title()); ?></small>
                                        <?php else : ?>
                                            <span style="color:var(--muted);">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Действие">
                                        <?php if ($u_st === 'paid') : ?>
                                            <span class="ms-done-tag">Отчетено ✓</span>
                                        <?php elseif ($u_st === 'processing' && $u_ord) : ?>
                                            <form method="post" style="margin:0;">
                                                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                                <input type="hidden" name="ms_portal_action" value="mark_paid">
                                                <input type="hidden" name="order_id" value="<?php echo (int) $u_ord->get_id(); ?>">
                                                <input type="hidden" name="back_f" value="check">
                                                <button class="button" type="submit" style="min-height:36px;padding:6px 12px;white-space:nowrap;">Приключи ✓</button>
                                            </form>
                                        <?php else : ?>
                                            <form method="post" style="margin:0;" onsubmit="return confirm('Да отчетем ли 65,00 € в брой за <?php echo esc_attr($cur_label); ?>?');">
                                                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                                <input type="hidden" name="ms_portal_action" value="record_cash_month">
                                                <input type="hidden" name="user_id" value="<?php echo (int) $mu->ID; ?>">
                                                <input type="hidden" name="month_label" value="<?php echo esc_attr($cur_label); ?>">
                                                <button class="button button-outline" type="submit" style="min-height:36px;padding:6px 12px;white-space:nowrap;">Отчети В брой ✓</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            <?php else : ?>
            <section class="club-surface">
                <div class="club-surface-head">
                    <h2><?php echo $fee_filter === 'completed' ? 'Приключени плащания' : ($fee_filter === 'all' ? 'Всички плащания (65,00 €)' : 'Поръчки за обработка (65,00 €)'); ?></h2>
                    <span class="small"><?php echo count($filtered_orders); ?> поръчки</span>
                </div>
                <?php if (empty($filtered_orders)) : ?>
                    <p style="color:var(--muted);">Няма поръчки в тази категория.</p>
                <?php else : ?>
                    <div class="ms-table-scroll">
                        <table class="shop_table ms-fees-table" style="width:100%;">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Месец / Дете / Група</th>
                                    <th>Родител</th>
                                    <th>Сума</th>
                                    <th>Метод</th>
                                    <th>Статус</th>
                                    <th>Действие</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($filtered_orders as $ord) :
                                    $st = $ord->get_status();
                                    $is_done = ($st === 'completed');
                                ?>
                                <tr>
                                    <td data-label="#"><strong>#<?php echo esc_html($ord->get_order_number()); ?></strong></td>
                                    <td data-label="Дете / Месец"><?php echo esc_html($ord->get_customer_note() ?: '-'); ?></td>
                                    <td data-label="Родител"><?php echo esc_html($ord->get_formatted_billing_full_name()); ?><br><small style="color:var(--muted);"><?php echo esc_html($ord->get_billing_email()); ?></small></td>
                                    <td data-label="Сума"><strong style="white-space:nowrap;"><?php echo wp_kses_post($ord->get_formatted_order_total()); ?></strong></td>
                                    <td data-label="Метод"><?php echo esc_html($ord->get_payment_method_title()); ?></td>
                                    <td data-label="Статус">
                                        <?php if ($is_done) : ?>
                                            <span class="status-badge status-paid">Приключена</span>
                                        <?php else : ?>
                                            <span class="status-badge status-pending"><?php echo esc_html(wc_get_order_status_name($st)); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td data-label="Действие">
                                        <?php if (!$is_done) : ?>
                                            <form method="post" style="margin:0;">
                                                <?php wp_nonce_field('ms_portal_act', 'ms_portal_nonce'); ?>
                                                <input type="hidden" name="ms_portal_action" value="mark_paid">
                                                <input type="hidden" name="order_id" value="<?php echo (int) $ord->get_id(); ?>">
                                                <input type="hidden" name="back_f" value="<?php echo esc_attr($fee_filter); ?>">
                                                <button class="button" type="submit" style="min-height:36px;padding:6px 12px;white-space:nowrap;">Приключи ✓</button>
                                            </form>
                                        <?php else : ?>
                                            <span class="ms-done-tag">Приключена ✓</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            </div>
        <?php endif; ?>
        <script>
        (function(){
          var pollUrl = <?php echo wp_json_encode(admin_url('admin-ajax.php?action=ms_portal_poll')); ?>;
          var curTab  = <?php echo wp_json_encode($tab); ?>;
          var lastInboxSig = null;
          var lastFeesSig  = null;
          var isBusy = false;

          function updateBadges(d){
            var elWait = document.getElementById('ms-stat-waiting');
            var elInb  = document.getElementById('ms-tab-inbox-cnt');
            var elFee  = document.getElementById('ms-tab-fees-cnt');
            if (elWait && typeof d.waiting_inbox !== 'undefined') elWait.textContent = d.waiting_inbox;
            if (elInb  && typeof d.waiting_inbox !== 'undefined') elInb.textContent  = d.waiting_inbox;
            if (elFee  && typeof d.total_fees !== 'undefined')    elFee.textContent  = d.total_fees;
          }

          function swapZone(zoneId, preserveTextareaId){
            var zone = document.getElementById(zoneId);
            if (!zone || isBusy) return;
            var ta = preserveTextareaId ? document.getElementById(preserveTextareaId) : null;
            var draftVal = ta ? ta.value : '';
            var wasFocused = ta && (document.activeElement === ta);
            isBusy = true;
            fetch(window.location.href, { credentials: 'same-origin' })
              .then(function(r){ return r.text(); })
              .then(function(html){
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextZone = doc.getElementById(zoneId);
                if (!nextZone) return;
                if (wasFocused && draftVal) {
                  // Only refresh left list & message bubbles so typing is never interrupted
                  var curList = zone.querySelector('.ms-inbox-list-panel');
                  var newList = nextZone.querySelector('.ms-inbox-list-panel');
                  if (curList && newList) curList.innerHTML = newList.innerHTML;
                  var curThread = zone.querySelector('.ms-ticket-thread');
                  var newThread = nextZone.querySelector('.ms-ticket-thread');
                  if (curThread && newThread) curThread.innerHTML = newThread.innerHTML;
                } else {
                  zone.innerHTML = nextZone.innerHTML;
                  zone.querySelectorAll('.ms-chip-btn').forEach(function(btn){
                    btn.addEventListener('click', function(){
                      var t = document.querySelector(btn.getAttribute('data-target'));
                      if (t) { t.value = btn.getAttribute('data-text'); t.focus(); }
                    });
                  });
                }
              })
              .catch(function(){})
              .finally(function(){ isBusy = false; });
          }

          setInterval(function(){
            if (document.hidden) return;
            fetch(pollUrl, { credentials: 'same-origin', cache: 'no-store' })
              .then(function(r){ return r.json(); })
              .then(function(res){
                if (!res || !res.success || !res.data) return;
                var d = res.data;
                updateBadges(d);
                if (lastInboxSig === null) { lastInboxSig = d.inbox_sig; }
                else if (d.inbox_sig !== lastInboxSig) {
                  lastInboxSig = d.inbox_sig;
                  if (curTab === 'inbox') swapZone('ms-inbox-live-zone', 'ms-reply-txt');
                }
                if (lastFeesSig === null) { lastFeesSig = d.fees_sig; }
                else if (d.fees_sig !== lastFeesSig) {
                  lastFeesSig = d.fees_sig;
                  if (curTab === 'fees') swapZone('ms-fees-live-zone', null);
                }
              })
              .catch(function(){});
          }, 5000);
        })();
        </script>
        <?php
        return ob_get_clean();
    } catch (\Throwable $e) {
        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        return '<div class="entry-card"><h2>Админ панел - грешка при зареждане</h2><p>' . esc_html($e->getMessage()) . '</p></div>';
    }
});
