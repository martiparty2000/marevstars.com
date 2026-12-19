<?php
/**
 * Marev Stars FC - WooCommerce Order Statuses, Waybill Tracking,
 * Bulk/Quick List Actions, Electronic Receipt PDF & Status Emails.
 */
if (!defined('ABSPATH')) {
    exit;
}

/* -------------------------------------------------------------------------
 * 1. Clean Order Statuses (add Delivery & Pickup, rename Completed -> Завършена,
 *    remove On-Hold, Failed, Quick Order, Checkout Draft / Draft)
 * ---------------------------------------------------------------------- */
add_action('init', function () {
    $en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
    register_post_status('wc-in-delivery', [
        'label'                     => $en ? 'In delivery' : 'В процес на доставка',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop('В процес на доставка <span class="count">(%s)</span>', 'В процес на доставка <span class="count">(%s)</span>', 'marevstars'),
    ]);
    register_post_status('wc-ready-pickup', [
        'label'                     => $en ? 'Ready for pickup' : 'Очакване да се вземе от клиент',
        'public'                    => true,
        'show_in_admin_status_list' => true,
        'show_in_admin_all_list'    => true,
        'exclude_from_search'       => false,
        'label_count'               => _n_noop('Очаква вземане <span class="count">(%s)</span>', 'Очаква вземане <span class="count">(%s)</span>', 'marevstars'),
    ]);
}, 20);

add_filter('wc_order_statuses', function ($statuses) {
    $en  = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
    $ban_keys = ['wc-on-hold', 'wc-failed', 'wc-checkout-draft', 'wc-draft', 'auto-draft', 'wc-quick-order'];
    $out = [];
    foreach ($statuses as $k => $v) {
        if (in_array($k, $ban_keys, true)) {
            continue;
        }
        $low = mb_strtolower((string) $v . ' ' . (string) $k);
        if (strpos($low, 'бърза поръчка') !== false || strpos($low, 'quick') !== false || strpos($low, 'чернова') !== false || strpos($low, 'задържана') !== false || strpos($low, 'провалена') !== false) {
            continue;
        }
        if (!$en) {
            if ($k === 'wc-pending')    $v = 'В очакване на плащане';
            if ($k === 'wc-processing') $v = 'Обработва се';
            if ($k === 'wc-completed')  $v = 'Завършена';
            if ($k === 'wc-cancelled')  $v = 'Отказана';
            if ($k === 'wc-refunded')   $v = 'Възстановена сума';
        }
        $out[$k] = $v;
        if ($k === 'wc-processing') {
            $out['wc-in-delivery']  = $en ? 'In delivery' : 'В процес на доставка';
            $out['wc-ready-pickup'] = $en ? 'Ready for pickup' : 'Очакване да се вземе от клиент';
        }
    }
    if (!isset($out['wc-in-delivery'])) {
        $out['wc-in-delivery'] = $en ? 'In delivery' : 'В процес на доставка';
    }
    if (!isset($out['wc-ready-pickup'])) {
        $out['wc-ready-pickup'] = $en ? 'Ready for pickup' : 'Очакване да се вземе от клиент';
    }
    if (isset($out['wc-completed']) && !$en) {
        $out['wc-completed'] = 'Завършена';
    }
    return $out;
}, 999);

add_filter('wc_order_is_editable', function ($editable, $order) {
    if ($order && is_object($order) && in_array($order->get_status(), ['in-delivery', 'ready-pickup'], true)) {
        return true;
    }
    return $editable;
}, 10, 2);

add_action('admin_head', function () {
    ?>
    <style>
        .order-status.status-in-delivery { background: #dbeafe; color: #1e40af; }
        .order-status.status-ready-pickup { background: #fef3c7; color: #92400e; }
        .ms-preset-chips { display: flex; flex-wrap: wrap; gap: 5px; margin: 6px 0 10px; }
        .ms-preset-btn {
            display: inline-block; padding: 3px 8px; border-radius: 4px; border: 1px solid #8c8f94;
            background: #f6f7f7; color: #1d2327; font-size: 11px; font-weight: 600; cursor: pointer;
        }
        .ms-preset-btn:hover { background: #2271b1; border-color: #2271b1; color: #fff; }
        .ms-quick-row { display: inline-flex; flex-wrap: wrap; gap: 4px; margin-top: 4px; }
        .ms-quick-btn {
            display: inline-block; padding: 2px 7px; border-radius: 4px; border: 1px solid #c3c4c7;
            background: #fff; color: #1d2327; font-size: 11px; font-weight: 600; text-decoration: none;
        }
        .ms-quick-btn:hover { background: #2271b1; border-color: #2271b1; color: #fff; }
    </style>
    <?php
});

add_filter('woocommerce_payment_complete_order_status', function ($status, $order_id, $order) {
    return 'processing';
}, 20, 3);

add_filter('woocommerce_shop_order_list_table_prepare_items_query_args', function ($query_args) {
    if (is_admin() && empty($_GET['status']) && empty($_GET['s'])) {
        $query_args['status'] = ['wc-processing', 'wc-pending', 'wc-in-delivery', 'wc-ready-pickup'];
    }
    return $query_args;
});

/* Hide unused Nashenski empty invoice box on Edit Order when Nashenski invoices are turned off */
add_action('add_meta_boxes', function () {
    $nc_docs = (array) get_option('nashenski_documents', []);
    if (($nc_docs['invoices'] ?? 'no') !== 'yes') {
        $screens = ['shop_order'];
        if (function_exists('wc_get_page_screen_id')) {
            $screens[] = wc_get_page_screen_id('shop-order');
        }
        foreach (array_unique(array_filter($screens)) as $scr) {
            remove_meta_box('nashenski_order_documents', $scr, 'side');
            remove_meta_box('nashenski-order-documents', $scr, 'side');
            remove_meta_box('nashenski_documents', $scr, 'side');
        }
    }
}, 99);

/* -------------------------------------------------------------------------
 * 2. Order Shipping, Waybill Tracking Links & Receipt Helpers
 * ---------------------------------------------------------------------- */
function ms_get_order_shipping_info($order): array {
    $courier = ($order && is_object($order)) ? trim((string) $order->get_meta('_ms_courier')) : '';
    $waybill = ($order && is_object($order)) ? trim((string) $order->get_meta('_ms_waybill_number')) : '';
    $note    = ($order && is_object($order)) ? trim((string) $order->get_meta('_ms_delivery_note')) : '';
    if (is_admin() && isset($_POST['ms_delivery_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_delivery_nonce'])), 'ms_save_order_delivery')) {
        if (isset($_POST['ms_courier']))        $courier = sanitize_text_field(wp_unslash($_POST['ms_courier']));
        if (isset($_POST['ms_waybill_number'])) $waybill = sanitize_text_field(wp_unslash($_POST['ms_waybill_number']));
        if (isset($_POST['ms_delivery_note']))  $note    = sanitize_text_field(wp_unslash($_POST['ms_delivery_note']));
    }
    return [
        'courier' => $courier,
        'waybill' => $waybill,
        'note'    => $note,
    ];
}

function ms_get_tracking_url(string $courier, string $waybill): string {
    $w = trim($waybill);
    if ($w === '') {
        return '';
    }
    $c = mb_strtolower($courier);
    if (strpos($c, 'еконт') !== false || strpos($c, 'econt') !== false) {
        return 'https://www.econt.com/services/track-shipment/' . rawurlencode($w);
    }
    if (strpos($c, 'спиди') !== false || strpos($c, 'speedy') !== false) {
        return 'https://www.speedy.bg/bg/track-shipment?shipmentNumber=' . rawurlencode($w);
    }
    return '';
}

function ms_set_order_admin_notice(string $type, string $msg): void {
    $uid = get_current_user_id();
    if ($uid > 0) {
        set_transient('ms_wc_act_notice_' . $uid, ['type' => $type, 'msg' => $msg], 90);
    }
}

add_action('admin_notices', function () {
    $uid = get_current_user_id();
    if (!$uid) {
        return;
    }
    $n = get_transient('ms_wc_act_notice_' . $uid);
    if (is_array($n) && !empty($n['msg'])) {
        delete_transient('ms_wc_act_notice_' . $uid);
        $cls = ($n['type'] === 'error') ? 'notice-error' : (($n['type'] === 'warning') ? 'notice-warning' : 'notice-success');
        echo '<div class="notice ' . esc_attr($cls) . ' is-dismissible"><p>' . esc_html($n['msg']) . '</p></div>';
    }
});

/* -------------------------------------------------------------------------
 * 3. Electronic Cash Receipt PDF (Електронен касов бон PDF)
 * ---------------------------------------------------------------------- */
function ms_ensure_receipt_number($order): string {
    if (!$order || !is_object($order)) {
        return '';
    }
    $num = trim((string) $order->get_meta('_ms_receipt_number'));
    if ($num !== '') {
        return $num;
    }
    $seq = (int) get_option('ms_receipt_seq_counter', 0) + 1;
    update_option('ms_receipt_seq_counter', $seq, false);
    $num = 'MS-' . date('Y') . '-' . str_pad((string) $seq, 5, '0', STR_PAD_LEFT);
    $order->update_meta_data('_ms_receipt_number', $num);
    $order->update_meta_data('_ms_receipt_issued_at', current_time('mysql'));
    $order->save_meta_data();
    return $num;
}

function ms_render_electronic_receipt_html($order): string {
    if (!$order || !is_object($order)) {
        return '';
    }
    $receipt_no = ms_ensure_receipt_number($order);
    $issued_at  = trim((string) $order->get_meta('_ms_receipt_issued_at')) ?: current_time('mysql');
    $ord_num    = $order->get_order_number();
    $cust_name  = trim($order->get_formatted_billing_full_name()) ?: $order->get_billing_email();
    $cust_email = $order->get_billing_email();
    $cust_phone = $order->get_billing_phone();
    $player     = trim((string) $order->get_meta('_ms_player_name'));
    $group      = trim((string) $order->get_meta('_ms_age_group'));
    $month      = trim((string) $order->get_meta('_ms_billing_month'));
    $method     = $order->get_payment_method_title() ?: ($order->get_payment_method() === 'cod' ? 'В брой на терена' : 'Плащане с карта (myPOS)');
    $txn_id     = $order->get_transaction_id();
    $ship       = ms_get_order_shipping_info($order);
    $total      = wp_strip_all_tags($order->get_formatted_order_total());

    $st_map = [
        'completed'    => 'Завършена',
        'processing'   => 'Обработва се',
        'in-delivery'  => 'В процес на доставка',
        'ready-pickup' => 'Очакване да се вземе от клиент',
        'pending'      => 'В очакване на плащане',
        'cancelled'    => 'Отказана',
        'refunded'     => 'Възстановена сума',
    ];
    $st_label = $st_map[$order->get_status()] ?? $order->get_status();

    $rows = '';
    foreach ($order->get_items() as $item) {
        $qty   = max(1, (int) $item->get_quantity());
        $line  = (float) $item->get_total() + (float) $item->get_total_tax();
        $unit  = $line / $qty;
        $rows .= '<tr>'
               . '<td>' . esc_html($item->get_name()) . '</td>'
               . '<td style="text-align:center;">' . $qty . '</td>'
               . '<td style="text-align:right;">' . number_format($unit, 2, ',', ' ') . ' €</td>'
               . '<td style="text-align:right;"><strong>' . number_format($line, 2, ',', ' ') . ' €</strong></td>'
               . '</tr>';
    }
    if ((float) $order->get_shipping_total() > 0) {
        $sh = (float) $order->get_shipping_total() + (float) $order->get_shipping_tax();
        $rows .= '<tr><td>Доставка</td><td style="text-align:center;">1</td><td style="text-align:right;">' . number_format($sh, 2, ',', ' ') . ' €</td><td style="text-align:right;"><strong>' . number_format($sh, 2, ',', ' ') . ' €</strong></td></tr>';
    }

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="bg">
    <head>
        <meta charset="UTF-8">
        <title>Електронен бон <?php echo esc_html($receipt_no); ?></title>
        <style>
            @page { margin: 28px 34px; }
            body { font-family: "DejaVu Sans", Arial, sans-serif; color: #0f172a; font-size: 12px; line-height: 1.5; margin: 0; }
            .top { border-bottom: 2px solid #0b2033; padding-bottom: 14px; margin-bottom: 16px; }
            .top-tbl { width: 100%; border-collapse: collapse; }
            .club { font-size: 16px; font-weight: 700; color: #0b2033; margin: 0 0 4px; }
            .muted { color: #475569; font-size: 11px; }
            .doc-title { font-size: 18px; font-weight: 700; color: #144d7e; text-align: right; margin: 0 0 4px; }
            .meta-box { width: 100%; border-collapse: collapse; margin-bottom: 16px; background: #f8fafc; border: 1px solid #cbd5e1; }
            .meta-box td { padding: 8px 12px; vertical-align: top; width: 50%; font-size: 11.5px; }
            .items { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
            .items th { background: #0b2033; color: #ffffff; padding: 8px 10px; font-size: 11px; text-align: left; }
            .items td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; }
            .tot-box { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
            .tot-box td { padding: 10px 12px; background: #f1f5f9; border: 1px solid #cbd5e1; font-size: 14px; }
            .foot { border-top: 1px solid #cbd5e1; padding-top: 10px; font-size: 10.5px; color: #475569; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="top">
            <table class="top-tbl">
                <tr>
                    <td>
                        <div class="club">Сдружение „Футболен клуб Марев Старс“</div>
                        <div class="muted">ЕИК / БУЛСТАТ: 177117526 · Нерегистриран по ЗДДС (чл. 113, ал. 9)</div>
                        <div class="muted">гр. Варна, п.к. 9000, ул. „Баучер“ № 4, вх. В, ет. 8, ап. 44</div>
                        <div class="muted">support@marevstars.com · +359 899 173 417 · marevstars.com</div>
                    </td>
                    <td style="text-align:right;vertical-align:top;">
                        <div class="doc-title">ЕЛЕКТРОНЕН БОН</div>
                        <div><strong>№ <?php echo esc_html($receipt_no); ?></strong></div>
                        <div class="muted">Дата: <?php echo esc_html(mysql2date('d.m.Y H:i', $issued_at)); ?></div>
                        <div class="muted">Поръчка № <?php echo esc_html($ord_num); ?> · <?php echo esc_html($st_label); ?></div>
                    </td>
                </tr>
            </table>
        </div>

        <table class="meta-box">
            <tr>
                <td>
                    <strong>Получател / Клиент:</strong><br>
                    <?php echo esc_html($cust_name); ?><br>
                    <?php if ($cust_email) : ?><?php echo esc_html($cust_email); ?><br><?php endif; ?>
                    <?php if ($cust_phone) : ?>Тел: <?php echo esc_html($cust_phone); ?><br><?php endif; ?>
                    <?php if ($player !== '') : ?>Състезател: <?php echo esc_html($player . ($group ? ' (' . $group . ' г.)' : '')); ?><br><?php endif; ?>
                    <?php if ($month !== '') : ?>Период / Месец: <?php echo esc_html($month); ?><?php endif; ?>
                </td>
                <td>
                    <strong>Плащане и доставка:</strong><br>
                    Метод: <?php echo esc_html($method); ?><br>
                    <?php if ($txn_id) : ?>Транзакция / Реф.: <?php echo esc_html($txn_id); ?><br><?php endif; ?>
                    <?php if ($ship['courier'] !== '') : ?>Доставка: <?php echo esc_html($ship['courier']); ?><br><?php endif; ?>
                    <?php if ($ship['waybill'] !== '') : ?>Товарителница №: <?php echo esc_html($ship['waybill']); ?><br><?php endif; ?>
                    <?php if ($ship['note'] !== '') : ?>Уточнение: <?php echo esc_html($ship['note']); ?><?php endif; ?>
                </td>
            </tr>
        </table>

        <table class="items">
            <thead>
                <tr>
                    <th>Наименование / Услуга</th>
                    <th style="text-align:center;">Кол.</th>
                    <th style="text-align:right;">Ед. цена</th>
                    <th style="text-align:right;">Стойност</th>
                </tr>
            </thead>
            <tbody><?php echo $rows; ?></tbody>
        </table>

        <table class="tot-box">
            <tr>
                <td><strong>ОБЩО СУМА ЗА ПЛАЩАНЕ (без ДДС / 0%):</strong></td>
                <td style="text-align:right;"><strong><?php echo esc_html($total); ?></strong></td>
            </tr>
        </table>

        <div class="foot">
            Документът е електронно генериран касов бон / разписка от системата на ФК „Марев Старс“ (https://marevstars.com) и не изисква подпис и печат.
        </div>
    </body>
    </html>
    <?php
    return (string) ob_get_clean();
}

function ms_find_pdf_engine(): array {
    $load_autoloads = function () {
        $cands = array_merge(
            glob(WP_PLUGIN_DIR . '/*/vendor/autoload.php') ?: [],
            glob(WP_PLUGIN_DIR . '/*/*/vendor/autoload.php') ?: [],
            glob(WP_PLUGIN_DIR . '/*/dompdf/autoload.inc.php') ?: []
        );
        foreach ($cands as $f) {
            if (is_readable($f)) {
                require_once $f;
            }
        }
    };
    if (!class_exists('\\Dompdf\\Dompdf')) {
        $load_autoloads();
    }
    if (class_exists('\\Dompdf\\Dompdf')) {
        return ['type' => 'dompdf', 'class' => '\\Dompdf\\Dompdf', 'opts' => '\\Dompdf\\Options'];
    }
    foreach (get_declared_classes() as $cls) {
        if (preg_match('/\\\\Dompdf\\\\Dompdf$/i', $cls)) {
            $opts = preg_replace('/\\\\Dompdf$/i', '\\Options', $cls);
            return ['type' => 'dompdf', 'class' => $cls, 'opts' => (class_exists($opts) ? $opts : '')];
        }
    }
    if (class_exists('\\Mpdf\\Mpdf')) {
        return ['type' => 'mpdf', 'class' => '\\Mpdf\\Mpdf'];
    }
    if (class_exists('\\TCPDF')) {
        return ['type' => 'tcpdf', 'class' => '\\TCPDF'];
    }
    return ['type' => 'none'];
}

function ms_generate_order_receipt_pdf($order_id, bool $force = false): string {
    if (!function_exists('wc_get_order')) {
        return '';
    }
    $order = wc_get_order($order_id);
    if (!$order || !is_object($order)) {
        return '';
    }
    $receipt_no = ms_ensure_receipt_number($order);
    $up   = wp_upload_dir();
    $dir  = trailingslashit($up['basedir']) . 'marevstars-receipts';
    if (!is_dir($dir)) {
        wp_mkdir_p($dir);
    }
    $htaccess = $dir . '/.htaccess';
    if (!file_exists($htaccess)) {
        @file_put_contents($htaccess, "Deny from all\n");
    }
    $safe_no = preg_replace('/[^a-zA-Z0-9\-_]/', '', $receipt_no);
    $pdf_path = $dir . '/bon-' . (int) $order->get_id() . '-' . $safe_no . '.pdf';
    if (!$force && file_exists($pdf_path) && filesize($pdf_path) > 500) {
        return $pdf_path;
    }

    $html   = ms_render_electronic_receipt_html($order);
    $engine = ms_find_pdf_engine();
    try {
        if ($engine['type'] === 'dompdf') {
            $cls = $engine['class'];
            if (!empty($engine['opts'])) {
                $ocls = $engine['opts'];
                $opts = new $ocls();
                if (method_exists($opts, 'set')) {
                    $opts->set('defaultFont', 'DejaVu Sans');
                    $opts->set('isRemoteEnabled', false);
                    $opts->set('isHtml5ParserEnabled', true);
                }
                $dompdf = new $cls($opts);
            } else {
                $dompdf = new $cls();
            }
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $bin = $dompdf->output();
            if ($bin && strlen($bin) > 400) {
                file_put_contents($pdf_path, $bin);
                return $pdf_path;
            }
        } elseif ($engine['type'] === 'mpdf') {
            $cls  = $engine['class'];
            $mpdf = new $cls(['tempDir' => $dir]);
            $mpdf->WriteHTML($html);
            $bin  = $mpdf->Output('', 'S');
            if ($bin && strlen($bin) > 400) {
                file_put_contents($pdf_path, $bin);
                return $pdf_path;
            }
        }
    } catch (\Throwable $e) {
        error_log('[marevstars_pdf] ' . $e->getMessage());
    }
    return '';
}

function ms_get_receipt_download_url(int $order_id, bool $regen = false): string {
    $args = [
        'action'   => 'ms_download_receipt_pdf',
        'order_id' => $order_id,
    ];
    if ($regen) {
        $args['regen'] = '1';
    }
    return wp_nonce_url(add_query_arg($args, admin_url('admin-ajax.php')), 'ms_dl_receipt_' . $order_id);
}

$ms_serve_receipt_pdf = function () {
    $order_id = (int) ($_GET['order_id'] ?? 0);
    if ($order_id <= 0 || !isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'ms_dl_receipt_' . $order_id)) {
        wp_die('Невалиден или изтекъл достъп до документа.', 403);
    }
    $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
    if (!$order) {
        wp_die('Поръчката не е намерена.', 404);
    }
    $uid      = get_current_user_id();
    $is_staff = current_user_can('manage_woocommerce') || (function_exists('ms_user_is_staff') && ms_user_is_staff());
    $is_owner = ($uid > 0 && (int) $order->get_customer_id() === $uid);
    if (!$is_staff && !$is_owner) {
        wp_die('Нямате права за достъп до този документ.', 403);
    }
    $force    = !empty($_GET['regen']);
    $pdf_path = ms_generate_order_receipt_pdf($order_id, $force);
    $rno      = ms_ensure_receipt_number($order);
    if ($pdf_path !== '' && file_exists($pdf_path)) {
        nocache_headers();
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Elektronen-bon-' . preg_replace('/[^a-zA-Z0-9\-_]/', '', $rno) . '.pdf"');
        header('Content-Length: ' . filesize($pdf_path));
        readfile($pdf_path);
        exit;
    }
    // Graceful HTML print-to-PDF fallback if no PHP PDF library is present
    nocache_headers();
    header('Content-Type: text/html; charset=UTF-8');
    echo ms_render_electronic_receipt_html($order);
    echo '<div class="no-print" style="margin:18px 0;text-align:center;"><button onclick="window.print()" style="padding:10px 20px;background:#0b2033;color:#fff;border:0;border-radius:6px;font-weight:700;cursor:pointer;">Запази като PDF / Принтирай</button></div>';
    exit;
};
add_action('wp_ajax_ms_download_receipt_pdf', $ms_serve_receipt_pdf);

/* -------------------------------------------------------------------------
 * 4. Edit Order Sidebar Box: Presets + Waybill + Tracking Link + Support + PDF
 * ---------------------------------------------------------------------- */
add_action('add_meta_boxes', function () {
    $screens = ['shop_order'];
    if (function_exists('wc_get_page_screen_id')) {
        $screens[] = wc_get_page_screen_id('shop-order');
    }
    foreach (array_unique(array_filter($screens)) as $scr) {
        add_meta_box(
            'ms_order_delivery_box',
            'Доставка, товарителница и Електронен бон',
            function ($post_or_order) {
                $order = is_a($post_or_order, 'WC_Order') ? $post_or_order : (function_exists('wc_get_order') ? wc_get_order($post_or_order->ID) : null);
                if (!$order) {
                    return;
                }
                $oid  = (int) $order->get_id();
                $info = ms_get_order_shipping_info($order);
                $rno  = trim((string) $order->get_meta('_ms_receipt_number'));
                $trk  = ms_get_tracking_url($info['courier'], $info['waybill']);
                $pdf_url  = ms_get_receipt_download_url($oid, true);
                $sd_url   = add_query_arg('q', $order->get_billing_email(), function_exists('ms_support_desk_url') ? ms_support_desk_url() : home_url('/support-desk/'));
                wp_nonce_field('ms_save_order_delivery', 'ms_delivery_nonce');
                $couriers = [
                    ''                            => '- Изберете куриер / метод -',
                    'Еконт'                       => 'Еконт Експрес',
                    'Спиди'                       => 'Спиди',
                    'На стадиона (СК Студентска)' => 'На стадиона (СК „Студентска“)',
                    'Друг куриер'                 => 'Друг куриер',
                ];
                ?>
                <div class="ms-preset-chips">
                    <button type="button" class="ms-preset-btn" data-ms-preset="stadium">СК „Студентска“ (18:00)</button>
                    <button type="button" class="ms-preset-btn" data-ms-preset="econt">Еконт офис</button>
                    <button type="button" class="ms-preset-btn" data-ms-preset="speedy">Спиди офис</button>
                </div>
                <p style="margin:4px 0 8px;">
                    <label for="ms_courier" style="display:block;font-weight:600;margin-bottom:4px;">Куриер / Начин на получаване</label>
                    <select id="ms_courier" name="ms_courier" style="width:100%;">
                        <?php foreach ($couriers as $ck => $cl) : ?>
                            <option value="<?php echo esc_attr($ck); ?>" <?php selected($info['courier'], $ck); ?>><?php echo esc_html($cl); ?></option>
                        <?php endforeach; ?>
                        <?php if ($info['courier'] !== '' && !isset($couriers[$info['courier']])) : ?>
                            <option value="<?php echo esc_attr($info['courier']); ?>" selected><?php echo esc_html($info['courier']); ?></option>
                        <?php endif; ?>
                    </select>
                </p>
                <p style="margin:0 0 8px;">
                    <label for="ms_waybill_number" style="display:block;font-weight:600;margin-bottom:4px;">Номер на товарителница</label>
                    <input type="text" id="ms_waybill_number" name="ms_waybill_number" value="<?php echo esc_attr($info['waybill']); ?>" placeholder="напр. 1050012345678" style="width:100%;font-family:monospace;">
                </p>
                <?php if ($trk !== '') : ?>
                    <p style="margin:0 0 8px;">
                        <a class="button button-small" href="<?php echo esc_url($trk); ?>" target="_blank" rel="noopener">Проследи пратката ↗</a>
                    </p>
                <?php endif; ?>
                <p style="margin:0 0 10px;">
                    <label for="ms_delivery_note" style="display:block;font-weight:600;margin-bottom:4px;">Офис / адрес или бележка за взимане</label>
                    <input type="text" id="ms_delivery_note" name="ms_delivery_note" value="<?php echo esc_attr($info['note']); ?>" placeholder="напр. Офис Еконт Чайка / Преди тренировка" style="width:100%;">
                </p>
                <div style="border-top:1px solid #dcdcde;padding-top:10px;display:flex;flex-direction:column;gap:6px;">
                    <div style="font-size:12px;">
                        <strong>Електронен касов бон (PDF):</strong>
                        <?php echo $rno !== '' ? ('<code>' . esc_html($rno) . '</code>') : '<span style="color:#646970;">Ще се генерира при отваряне</span>'; ?>
                    </div>
                    <a class="button button-secondary" href="<?php echo esc_url($pdf_url); ?>" target="_blank" rel="noopener" style="text-align:center;">📄 Издай / Изтегли Електронен бон (PDF)</a>
                    <?php if ($order->get_billing_email()) : ?>
                        <a class="button button-link" href="<?php echo esc_url($sd_url); ?>" target="_blank" rel="noopener" style="padding:2px 0;">✉ Отвори имейлите с клиента в Support Desk ↗</a>
                    <?php endif; ?>
                </div>
                <script>
                (function(){
                  document.querySelectorAll('[data-ms-preset]').forEach(function(btn){
                    btn.addEventListener('click', function(){
                      var p = btn.getAttribute('data-ms-preset');
                      var c = document.getElementById('ms_courier');
                      var w = document.getElementById('ms_waybill_number');
                      var n = document.getElementById('ms_delivery_note');
                      if (p === 'stadium') {
                        if (c) c.value = 'На стадиона (СК Студентска)';
                        if (n && !n.value.trim()) n.value = 'Получаване преди тренировка на СК „Студентска“ (18:00)';
                        if (n) n.focus();
                      } else if (p === 'econt') {
                        if (c) c.value = 'Еконт';
                        if (w) w.focus();
                      } else if (p === 'speedy') {
                        if (c) c.value = 'Спиди';
                        if (w) w.focus();
                      }
                    });
                  });
                })();
                </script>
                <?php
            },
            $scr,
            'side',
            'high'
        );
    }
});

add_action('woocommerce_process_shop_order_meta', function ($order_id) {
    if (!isset($_POST['ms_delivery_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['ms_delivery_nonce'])), 'ms_save_order_delivery')) {
        return;
    }
    $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
    if (!$order) {
        return;
    }
    $courier = isset($_POST['ms_courier']) ? sanitize_text_field(wp_unslash($_POST['ms_courier'])) : '';
    $waybill = isset($_POST['ms_waybill_number']) ? sanitize_text_field(wp_unslash($_POST['ms_waybill_number'])) : '';
    $note    = isset($_POST['ms_delivery_note']) ? sanitize_text_field(wp_unslash($_POST['ms_delivery_note'])) : '';
    $order->update_meta_data('_ms_courier', $courier);
    $order->update_meta_data('_ms_waybill_number', $waybill);
    $order->update_meta_data('_ms_delivery_note', $note);
    $order->save_meta_data();
}, 5);

add_action('woocommerce_admin_order_data_after_shipping_address', function ($order) {
    $info = ms_get_order_shipping_info($order);
    if ($info['waybill'] === '' && $info['courier'] === '' && $info['note'] === '') {
        return;
    }
    $trk = ms_get_tracking_url($info['courier'], $info['waybill']);
    echo '<div style="margin-top:8px;padding:8px 10px;background:#f0f6fc;border-left:3px solid #2271b1;">';
    if ($info['courier'] !== '') {
        echo '<div><strong>Куриер:</strong> ' . esc_html($info['courier']) . '</div>';
    }
    if ($info['waybill'] !== '') {
        echo '<div><strong>Товарителница:</strong> <code>' . esc_html($info['waybill']) . '</code>';
        if ($trk !== '') {
            echo ' <a href="' . esc_url($trk) . '" target="_blank" rel="noopener">Проследи ↗</a>';
        }
        echo '</div>';
    }
    if ($info['note'] !== '') {
        echo '<div><strong>Бележка доставка:</strong> ' . esc_html($info['note']) . '</div>';
    }
    echo '</div>';
});

/* -------------------------------------------------------------------------
 * 5. Main Orders List Columns, Quick Row Buttons & Bulk Actions (HPOS + Legacy)
 * ---------------------------------------------------------------------- */
$ms_add_orders_col = function ($cols) {
    $out = [];
    foreach ($cols as $k => $v) {
        $out[$k] = $v;
        if ($k === 'order_status') {
            $out['ms_delivery_col'] = 'Доставка / Бързи действия';
        }
    }
    if (!isset($out['ms_delivery_col'])) {
        $out['ms_delivery_col'] = 'Доставка / Бързи действия';
    }
    return $out;
};
add_filter('manage_edit-shop_order_columns', $ms_add_orders_col, 20);
add_filter('manage_woocommerce_page_wc-orders_columns', $ms_add_orders_col, 20);

$ms_render_orders_col = function ($col, $order_or_id) {
    if ($col !== 'ms_delivery_col') {
        return;
    }
    $order = is_a($order_or_id, 'WC_Order') ? $order_or_id : (function_exists('wc_get_order') ? wc_get_order($order_or_id) : null);
    if (!$order) {
        return;
    }
    $oid    = (int) $order->get_id();
    $st     = $order->get_status();
    $info   = ms_get_order_shipping_info($order);
    $player = trim((string) $order->get_meta('_ms_player_name'));
    $grp    = trim((string) $order->get_meta('_ms_age_group'));
    $trk    = ms_get_tracking_url($info['courier'], $info['waybill']);

    if ($player !== '') {
        echo '<div><strong>' . esc_html($player) . '</strong>' . ($grp !== '' ? ' (' . esc_html($grp) . ' г.)' : '') . '</div>';
    }
    if ($info['courier'] !== '' || $info['waybill'] !== '') {
        echo '<div style="font-size:12px;">';
        if ($info['courier'] !== '') echo esc_html($info['courier']) . ' ';
        if ($info['waybill'] !== '') {
            echo $trk !== ''
                ? '<a href="' . esc_url($trk) . '" target="_blank" rel="noopener"><code>' . esc_html($info['waybill']) . '</code> ↗</a>'
                : '<code>' . esc_html($info['waybill']) . '</code>';
        }
        echo '</div>';
    } elseif ($info['note'] !== '') {
        echo '<div style="font-size:12px;color:#50575e;">' . esc_html($info['note']) . '</div>';
    }

    $nonce = wp_create_nonce('ms_quick_st_' . $oid);
    $base  = add_query_arg([
        'action'   => 'ms_quick_order_status',
        'order_id' => $oid,
        '_wpnonce' => $nonce,
    ], admin_url('admin-post.php'));

    echo '<div class="ms-quick-row">';
    if ($st !== 'in-delivery') {
        echo '<a class="ms-quick-btn" href="' . esc_url(add_query_arg('to', 'in-delivery', $base)) . '" title="Премести в В процес на доставка + имейл">🚚 В доставка</a>';
    }
    if ($st !== 'ready-pickup') {
        echo '<a class="ms-quick-btn" href="' . esc_url(add_query_arg('to', 'ready-pickup', $base)) . '" title="Премести в Очаква вземане + имейл">📦 За взимане</a>';
    }
    if ($st !== 'completed') {
        echo '<a class="ms-quick-btn" href="' . esc_url(add_query_arg('to', 'completed', $base)) . '" title="Маркирай като Завършена + имейл">✓ Завършена</a>';
    }
    echo '<a class="ms-quick-btn" href="' . esc_url(ms_get_receipt_download_url($oid, false)) . '" target="_blank" rel="noopener" title="Електронен касов бон PDF">📄 Бон</a>';
    echo '</div>';
};
add_action('manage_shop_order_posts_custom_column', $ms_render_orders_col, 20, 2);
add_action('manage_woocommerce_page_wc-orders_custom_column', $ms_render_orders_col, 20, 2);

add_action('admin_post_ms_quick_order_status', function () {
    $oid = (int) ($_GET['order_id'] ?? 0);
    $to  = sanitize_key($_GET['to'] ?? '');
    if (!current_user_can('manage_woocommerce') || $oid <= 0 || !isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'ms_quick_st_' . $oid)) {
        wp_die('Невалидна заявка.', 403);
    }
    $allowed = [
        'in-delivery'  => 'В процес на доставка',
        'ready-pickup' => 'Очакване да се вземе от клиент',
        'completed'    => 'Завършена',
    ];
    if (!isset($allowed[$to])) {
        wp_die('Невалиден статус.', 400);
    }
    $order = function_exists('wc_get_order') ? wc_get_order($oid) : null;
    if ($order) {
        $order->update_status($to, 'Бърза смяна на статус от списъка -> ' . $allowed[$to] . '.', true);
        ms_set_order_admin_notice('success', 'Поръчка #' . $order->get_order_number() . ' -> „' . $allowed[$to] . '“ (клиентът е уведомен по имейл).');
    }
    $back = wp_get_referer() ?: admin_url('admin.php?page=wc-orders');
    wp_safe_redirect($back);
    exit;
});

/* Bulk Actions on Orders List */
$ms_add_bulk_actions = function ($bulk) {
    $bulk['ms_bulk_in_delivery']  = 'Промени статус -> В процес на доставка (+ имейл)';
    $bulk['ms_bulk_ready_pickup'] = 'Промени статус -> Очакване да се вземе от клиент (+ имейл)';
    $bulk['ms_bulk_completed']    = 'Промени статус -> Завършена (+ имейл)';
    return $bulk;
};
add_filter('bulk_actions-edit-shop_order', $ms_add_bulk_actions, 20);
add_filter('bulk_actions-woocommerce_page_wc-orders', $ms_add_bulk_actions, 20);

$ms_handle_bulk_actions = function ($redirect, $action, $ids) {
    $map = [
        'ms_bulk_in_delivery'  => ['st' => 'in-delivery',  'lbl' => 'В процес на доставка'],
        'ms_bulk_ready_pickup' => ['st' => 'ready-pickup', 'lbl' => 'Очакване да се вземе от клиент'],
        'ms_bulk_completed'    => ['st' => 'completed',    'lbl' => 'Завършена'],
    ];
    if (!isset($map[$action]) || empty($ids) || !function_exists('wc_get_order')) {
        return $redirect;
    }
    $cnt = 0;
    foreach ((array) $ids as $id) {
        $o = wc_get_order((int) $id);
        if ($o && is_object($o)) {
            $o->update_status($map[$action]['st'], 'Масова промяна на статус -> ' . $map[$action]['lbl'], true);
            $cnt++;
        }
    }
    if ($cnt > 0) {
        ms_set_order_admin_notice('success', "Обновени {$cnt} поръчки в статус „{$map[$action]['lbl']}“ и изпратени имейл известия.");
    }
    return $redirect;
};
add_filter('handle_bulk_actions-edit-shop_order', $ms_handle_bulk_actions, 20, 3);
add_filter('handle_bulk_actions-woocommerce_page_wc-orders', $ms_handle_bulk_actions, 20, 3);

/* -------------------------------------------------------------------------
 * 6. Customer Portal (My Account -> Orders & Order Details)
 * ---------------------------------------------------------------------- */
add_action('woocommerce_order_details_after_order_table', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $en   = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
    $info = ms_get_order_shipping_info($order);
    $trk  = ms_get_tracking_url($info['courier'], $info['waybill']);
    $show_pdf = in_array($order->get_status(), ['processing', 'in-delivery', 'ready-pickup', 'completed'], true);
    if ($info['waybill'] === '' && $info['courier'] === '' && $info['note'] === '' && !$show_pdf) {
        return;
    }
    echo '<section class="club-surface" style="margin-top:16px;">';
    echo '<h2 style="margin:0 0 10px;font-size:1.1rem;">' . ($en ? 'Delivery, Tracking & Receipt' : 'Доставка, товарителница и електронен бон') . '</h2>';
    if ($info['courier'] !== '') {
        echo '<p style="margin:4px 0;"><strong>' . ($en ? 'Courier:' : 'Куриер:') . '</strong> ' . esc_html($info['courier']) . '</p>';
    }
    if ($info['waybill'] !== '') {
        echo '<p style="margin:4px 0;"><strong>' . ($en ? 'Tracking number:' : 'Номер на товарителница:') . '</strong> <code>' . esc_html($info['waybill']) . '</code>';
        if ($trk !== '') {
            echo ' &nbsp;<a class="button button-small" href="' . esc_url($trk) . '" target="_blank" rel="noopener">' . ($en ? 'Track shipment' : 'Проследи пратката') . ' →</a>';
        }
        echo '</p>';
    }
    if ($info['note'] !== '') {
        echo '<p style="margin:4px 0;"><strong>' . ($en ? 'Pickup / note:' : 'Уточнение:') . '</strong> ' . esc_html($info['note']) . '</p>';
    }
    if ($show_pdf) {
        echo '<p style="margin:12px 0 0;"><a class="button" href="' . esc_url(ms_get_receipt_download_url((int) $order->get_id(), false)) . '" target="_blank" rel="noopener">📄 ' . ($en ? 'Download Electronic Receipt (PDF)' : 'Изтегли Електронен бон (PDF)') . '</a></p>';
    }
    echo '</section>';
});

add_filter('woocommerce_my_account_my_orders_actions', function ($actions, $order) {
    if ($order && is_object($order) && in_array($order->get_status(), ['processing', 'in-delivery', 'ready-pickup', 'completed'], true)) {
        $en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
        $actions['ms_receipt_pdf'] = [
            'url'  => ms_get_receipt_download_url((int) $order->get_id(), false),
            'name' => $en ? 'Receipt (PDF)' : 'Бон (PDF)',
        ];
    }
    return $actions;
}, 20, 2);

/* -------------------------------------------------------------------------
 * 7. Branded WooCommerce Receipt Card & Status-Change Emails + Order Actions
 * ---------------------------------------------------------------------- */
add_filter('woocommerce_email_additional_content_new_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_processing_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_completed_order', '__return_empty_string');
add_filter('woocommerce_email_additional_content_customer_invoice', '__return_empty_string');

add_filter('woocommerce_email_heading_customer_processing_order', function ($heading, $order) {
    return (function_exists('marevstars_lang') && marevstars_lang() === 'en') ? 'Order Processing' : 'Поръчката се обработва';
}, 10, 2);
add_filter('woocommerce_email_subject_customer_processing_order', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (function_exists('marevstars_lang') && marevstars_lang() === 'en') ? ('Marev Stars FC - Order Processing' . $num) : ('ФК Марев Старс - Поръчката се обработва' . $num);
}, 10, 2);
add_filter('woocommerce_email_heading_customer_completed_order', function ($heading, $order) {
    return (function_exists('marevstars_lang') && marevstars_lang() === 'en') ? 'Order Completed' : 'Поръчката е завършена';
}, 10, 2);
add_filter('woocommerce_email_subject_customer_completed_order', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (function_exists('marevstars_lang') && marevstars_lang() === 'en') ? ('Marev Stars FC - Order Completed' . $num) : ('ФК Марев Старс - Завършена поръчка' . $num);
}, 10, 2);
add_filter('woocommerce_email_heading_customer_invoice', function ($heading, $order) {
    return (function_exists('marevstars_lang') && marevstars_lang() === 'en') ? 'Order Details' : 'Данни и статус на поръчката';
}, 10, 2);
add_filter('woocommerce_email_subject_customer_invoice', function ($subject, $order) {
    $num = $order ? (' #' . $order->get_order_number()) : '';
    return (function_exists('marevstars_lang') && marevstars_lang() === 'en') ? ('Marev Stars FC - Order Details' . $num) : ('ФК Марев Старс - Данни за поръчка' . $num);
}, 10, 2);
add_filter('woocommerce_email_heading_new_order', function ($heading, $order) {
    return $order ? ('Нова онлайн поръчка #' . $order->get_order_number()) : $heading;
}, 10, 2);

add_filter('woocommerce_email_order_items_args', function ($args) {
    $args['show_image'] = false;
    $args['show_sku']   = false;
    return $args;
}, 999);
add_filter('woocommerce_order_item_thumbnail', '__return_empty_string', 999);
add_filter('woocommerce_order_item_permalink', function ($link, $item, $order) {
    if (did_action('woocommerce_email_header') > did_action('woocommerce_email_footer')) {
        return '';
    }
    return $link;
}, 999, 3);

function ms_render_receipt_email_card($order, $type, $en = false) {
    if (!$order || !is_object($order)) {
        return '';
    }
    $num    = $order->get_order_number();
    $name   = $order->get_billing_first_name() ?: ($order->get_formatted_billing_full_name() ?: ($en ? 'Member' : 'родител'));
    $month  = $order->get_meta('_ms_billing_month');
    $player = $order->get_meta('_ms_player_name');
    $group  = $order->get_meta('_ms_age_group');
    $total  = wp_strip_all_tags($order->get_formatted_order_total());
    $method = $order->get_payment_method_title();
    $ship   = ms_get_order_shipping_info($order);
    $trk    = ms_get_tracking_url($ship['courier'], $ship['waybill']);
    $rno    = trim((string) $order->get_meta('_ms_receipt_number'));
    $orders_url = function_exists('wc_get_account_endpoint_url') ? wc_get_account_endpoint_url('orders') : home_url('/moyat-profil/');

    $items_list = [];
    foreach ($order->get_items() as $item) {
        $items_list[] = $item->get_name() . ' × ' . $item->get_quantity();
    }
    $items_txt = implode(', ', $items_list);

    $cfg = [
        'completed'       => [
            'pill' => $en ? 'Completed' : 'Завършена',
            'p_bg' => '#dcfce7', 'p_fg' => '#15803d',
            'msg'  => $en ? "Your order (#{$num}) has been verified and marked as completed." : "Поръчка №{$num} беше проверена и завършена успешно.",
            'foot' => $en ? 'Your electronic receipt PDF is attached and also saved in your profile.' : 'Електронният бон (PDF) е прикачен към имейла и е достъпен в профила ви.',
        ],
        'processing'      => [
            'pill' => $en ? 'Processing' : 'Обработва се',
            'p_bg' => '#e0f2fe', 'p_fg' => '#0369a1',
            'msg'  => $en ? "Your order (#{$num}) has been received and is now being processed." : "Поръчка №{$num} беше получена и в момента се обработва.",
            'foot' => $en ? 'We will send you an email as soon as the status updates.' : 'Ще получите имейл веднага при следваща промяна в статуса.',
        ],
        'in-delivery'     => [
            'pill' => $en ? 'In delivery' : 'В процес на доставка',
            'p_bg' => '#dbeafe', 'p_fg' => '#1e40af',
            'msg'  => $en ? "Great news! Your order (#{$num}) is now in delivery." : "Страхотни новини! Поръчка №{$num} е предадена за доставка.",
            'foot' => $en ? 'Use the tracking link below to follow your parcel.' : 'Използвайте бутона по-долу или номера на товарителницата, за да проследите пратката.',
        ],
        'ready-pickup'    => [
            'pill' => $en ? 'Ready for pickup' : 'Очаква получаване',
            'p_bg' => '#fef3c7', 'p_fg' => '#92400e',
            'msg'  => $en ? "Your order (#{$num}) is ready and waiting to be picked up." : "Поръчка №{$num} е готова и очаква да бъде взета.",
            'foot' => $en ? 'If you have questions about pickup time, reply to support@marevstars.com or call 089 917 3417.' : 'При въпроси относно получаването пишете на support@marevstars.com или се обадете на 089 917 3417.',
        ],
        'pickup-reminder' => [
            'pill' => $en ? 'Pickup reminder' : 'Напомняне за получаване',
            'p_bg' => '#fef3c7', 'p_fg' => '#92400e',
            'msg'  => $en ? "Friendly reminder: your order (#{$num}) is still waiting to be picked up." : "Напомняме Ви, че поръчка №{$num} Ви очаква за получаване.",
            'foot' => $en ? 'Reply to support@marevstars.com or call 089 917 3417 if you want to arrange pickup.' : 'Пишете на support@marevstars.com или се обадете на 089 917 3417, ако желаете да уточним ден и час.',
        ],
        'unpaid-reminder' => [
            'pill' => $en ? 'Pending payment' : 'Очаква плащане',
            'p_bg' => '#fee2e2', 'p_fg' => '#b91c1c',
            'msg'  => $en ? "Friendly reminder: your order (#{$num}) is awaiting payment." : "Напомняне: поръчка №{$num} все още очаква потвърждение на плащането.",
            'foot' => $en ? 'You can complete payment in your profile or contact the club.' : 'Можете да завършите плащането от профила си или да се свържете с нас.',
        ],
        'cancelled'       => [
            'pill' => $en ? 'Cancelled' : 'Отказана',
            'p_bg' => '#fee2e2', 'p_fg' => '#b91c1c',
            'msg'  => $en ? "Your order (#{$num}) has been cancelled. No payment is due." : "Поръчка №{$num} беше отказана. Не се дължи плащане по нея.",
            'foot' => $en ? 'If this was unexpected, reply to support@marevstars.com or call 089 917 3417.' : 'Ако имате въпроси, пишете на support@marevstars.com или се обадете на 089 917 3417.',
        ],
        'refunded'        => [
            'pill' => $en ? 'Refunded' : 'Възстановена сума',
            'p_bg' => '#ede9fe', 'p_fg' => '#5b21b6',
            'msg'  => $en ? "A refund has been issued for your order (#{$num})." : "Сумата по поръчка №{$num} беше възстановена.",
            'foot' => $en ? 'Card refunds usually appear within 5-14 business days depending on your bank.' : 'Възстановяването по карта обикновено се отразява в рамките на 5-14 работни дни според банката.',
        ],
        'pending'         => [
            'pill' => $en ? 'Pending payment' : 'Очаква плащане',
            'p_bg' => '#fef3c7', 'p_fg' => '#b45309',
            'msg'  => $en ? "Your order (#{$num}) is awaiting payment." : "Поръчка №{$num} очаква потвърждение на плащането.",
            'foot' => $en ? 'You can view or complete your order from your profile.' : 'Можете да прегледате поръчката от профила си.',
        ],
    ];
    $c = $cfg[$type] ?? $cfg['processing'];

    $kv_rows = '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Order' : 'Поръчка') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">#' . esc_html($num) . '</td></tr>';
    if ($rno !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Receipt No.' : 'Електронен бон') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($rno) . '</td></tr>';
    }
    if ($items_txt !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Items' : 'Артикули') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($items_txt) . '</td></tr>';
    }
    if ($month) {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Month' : 'Месец') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($month) . '</td></tr>';
    }
    if ($player) {
        $p_disp = $player . ($group ? ' (' . $group . ($en ? ' yrs' : ' г.') . ')' : '');
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Player' : 'Състезател') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($p_disp) . '</td></tr>';
    }
    if ($ship['courier'] !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Courier / Method' : 'Доставка') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:700;text-align:right;">' . esc_html($ship['courier']) . '</td></tr>';
    }
    if ($ship['waybill'] !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Tracking number' : 'Товарителница №') . '</td><td style="padding:10px 0;color:#144d7e;font-size:14px;font-weight:800;font-family:monospace;text-align:right;">' . esc_html($ship['waybill']) . '</td></tr>';
    }
    if ($ship['note'] !== '') {
        $kv_rows .= '<tr style="border-bottom:1px solid #e2e8f0;"><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Note' : 'Уточнение') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:600;text-align:right;">' . esc_html($ship['note']) . '</td></tr>';
    }
    if ($method) {
        $kv_rows .= '<tr><td style="padding:10px 0;color:#64748b;font-size:13px;">' . ($en ? 'Payment' : 'Плащане') . '</td><td style="padding:10px 0;color:#0f172a;font-size:13px;font-weight:600;text-align:right;">' . esc_html($method) . '</td></tr>';
    }

    $html  = '<p style="margin:0 0 10px;color:#0f172a;font-weight:600;">' . esc_html(($en ? 'Hello ' : 'Здравейте, ') . $name . ',') . '</p>';
    $html .= '<p style="margin:0 0 20px;color:#334155;">' . esc_html($c['msg']) . '</p>';
    $html .= '<table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin:0 0 20px;">'
           . '<tr><td style="padding:16px 18px 14px;border-bottom:1px solid #e2e8f0;">'
           . '<table border="0" cellpadding="0" cellspacing="0" width="100%"><tr>'
           . '<td style="font-size:22px;font-weight:800;color:#0f172a;letter-spacing:-.02em;">' . esc_html($total) . '</td>'
           . '<td align="right"><span style="display:inline-block;padding:5px 12px;border-radius:999px;background-color:' . $c['p_bg'] . ';color:' . $c['p_fg'] . ';font-size:12px;font-weight:700;">' . esc_html($c['pill']) . '</span></td>'
           . '</tr></table></td></tr>'
           . '<tr><td style="padding:6px 18px 10px;"><table border="0" cellpadding="0" cellspacing="0" width="100%" style="border-collapse:collapse;">' . $kv_rows . '</table></td></tr>'
           . '</table>';
    $html .= '<p style="margin:0 0 20px;color:#475569;font-size:14px;">' . esc_html($c['foot']) . '</p>';
    $html .= '<table border="0" cellpadding="0" cellspacing="0"><tr><td>';
    if ($trk !== '') {
        $html .= '<a href="' . esc_url($trk) . '" style="display:inline-block;padding:11px 18px;background-color:#144d7e;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;border-radius:7px;margin-right:8px;">'
               . ($en ? 'Track shipment' : 'Проследи пратката') . ' →</a> ';
    }
    $html .= '<a href="' . esc_url($orders_url) . '" style="display:inline-block;padding:11px 18px;background-color:#0b2033;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;border-radius:7px;">'
           . ($en ? 'View in Member Portal' : 'Виж в профила') . ' →</a>';
    $html .= '</td></tr></table>';
    return $html;
}

function ms_send_customer_status_notice($order_id, string $type, bool $attach_pdf = false): bool {
    static $sent_req = [];
    $req_key = (int) $order_id . ':' . $type;
    if (isset($sent_req[$req_key])) {
        return false;
    }
    if (!function_exists('wc_get_order') || !function_exists('WC')) {
        return false;
    }
    $order = wc_get_order($order_id);
    if (!$order || !is_object($order)) {
        return false;
    }
    $to = $order->get_billing_email();
    if (!$to || !is_email($to)) {
        return false;
    }
    $sent_req[$req_key] = true;

    $attachments = [];
    if ($attach_pdf || in_array($type, ['completed', 'in-delivery', 'ready-pickup'], true)) {
        $pdf = ms_generate_order_receipt_pdf((int) $order_id, false);
        if ($pdf !== '' && file_exists($pdf)) {
            $attachments[] = $pdf;
        }
    }

    $en   = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
    $num  = $order->get_order_number();
    $ship = ms_get_order_shipping_info($order);

    $titles = [
        'in-delivery'     => [
            's' => $en ? "Marev Stars FC - Order In Delivery #{$num}" : "ФК Марев Старс - Поръчката пътува #{$num}",
            'h' => $en ? 'Order In Delivery' : ('Поръчката е в процес на доставка' . ($ship['waybill'] !== '' ? ' · ' . $ship['waybill'] : '')),
        ],
        'ready-pickup'    => [
            's' => $en ? "Marev Stars FC - Ready for Pickup #{$num}" : "ФК Марев Старс - Поръчката очаква получаване #{$num}",
            'h' => $en ? 'Order Ready for Pickup' : 'Поръчката очаква да бъде взета',
        ],
        'pickup-reminder' => [
            's' => $en ? "Marev Stars FC - Pickup Reminder #{$num}" : "ФК Марев Старс - Напомняне за получаване #{$num}",
            'h' => $en ? 'Pickup Reminder' : 'Поръчката Ви очаква да бъде взета',
        ],
        'unpaid-reminder' => [
            's' => $en ? "Marev Stars FC - Payment Reminder #{$num}" : "ФК Марев Старс - Напомняне за плащане #{$num}",
            'h' => $en ? 'Payment Reminder' : 'Напомняне за неплатена поръчка',
        ],
        'processing'      => [
            's' => $en ? "Marev Stars FC - Order Processing #{$num}" : "ФК Марев Старс - Поръчката се обработва #{$num}",
            'h' => $en ? 'Order Processing' : 'Поръчката се обработва',
        ],
        'completed'       => [
            's' => $en ? "Marev Stars FC - Order Completed #{$num}" : "ФК Марев Старс - Завършена поръчка #{$num}",
            'h' => $en ? 'Order Completed' : 'Поръчката е завършена',
        ],
        'cancelled'       => [
            's' => $en ? "Marev Stars FC - Order Cancelled #{$num}" : "ФК Марев Старс - Отказана поръчка #{$num}",
            'h' => $en ? 'Order Cancelled' : 'Поръчката е отказана',
        ],
        'refunded'        => [
            's' => $en ? "Marev Stars FC - Order Refunded #{$num}" : "ФК Марев Старс - Възстановена сума #{$num}",
            'h' => $en ? 'Order Refunded' : 'Възстановена сума по поръчката',
        ],
    ];
    $t = $titles[$type] ?? [
        's' => $en ? "Marev Stars FC - Order Update #{$num}" : "ФК Марев Старс - Данни за поръчка #{$num}",
        'h' => $en ? 'Order Details' : 'Данни за поръчката',
    ];

    $mailer  = WC()->mailer();
    $wrapped = $mailer->wrap_message($t['h'], ms_render_receipt_email_card($order, $type, $en));
    return (bool) $mailer->send($to, $t['s'], $wrapped, "Content-Type: text/html; charset=UTF-8\r\n", $attachments);
}

/* Always attach Electronic Receipt PDF if WooCommerce built-in customer emails fire */
add_filter('woocommerce_email_attachments', function ($attachments, $email_id, $order) {
    if ($order && is_a($order, 'WC_Order') && in_array($email_id, ['customer_completed_order', 'customer_invoice'], true)) {
        $pdf = ms_generate_order_receipt_pdf((int) $order->get_id(), false);
        if ($pdf !== '' && file_exists($pdf)) {
            $attachments[] = $pdf;
        }
    }
    return $attachments;
}, 20, 3);

add_action('woocommerce_order_status_changed', function ($order_id, $old_status, $new_status, $order) {
    if ($old_status === $new_status) {
        return;
    }
    if (in_array($new_status, ['in-delivery', 'ready-pickup', 'cancelled', 'refunded'], true)) {
        ms_send_customer_status_notice($order_id, $new_status, in_array($new_status, ['in-delivery', 'ready-pickup'], true));
        return;
    }
    if (is_admin() && in_array($new_status, ['processing', 'completed', 'pending'], true)) {
        ms_send_customer_status_notice($order_id, $new_status, ($new_status === 'completed'));
    }
}, 25, 4);

$ms_skip_cash_or_admin_dup = function ($enabled, $order) {
    if (!$enabled || !$order || !is_a($order, 'WC_Order')) {
        return $enabled;
    }
    if (is_admin()) {
        return false;
    }
    if ($order->get_payment_method() === 'cod') {
        return false;
    }
    return $enabled;
};
add_filter('woocommerce_email_enabled_customer_processing_order', $ms_skip_cash_or_admin_dup, 10, 2);
add_filter('woocommerce_email_enabled_customer_completed_order', $ms_skip_cash_or_admin_dup, 10, 2);
add_filter('woocommerce_email_enabled_customer_refunded_order', function ($enabled) {
    return is_admin() ? false : $enabled;
}, 10, 1);
add_filter('woocommerce_email_enabled_customer_invoice', '__return_true', 99);
add_filter('woocommerce_email_enabled_new_order', function ($enabled, $order) {
    if (!is_admin() && $order && is_a($order, 'WC_Order') && $order->get_payment_method() === 'cod') {
        return false;
    }
    return $enabled;
}, 10, 2);

/* Order Actions Dropdown (Поръчка действия) */
add_filter('woocommerce_order_actions', function ($actions) {
    unset($actions['regenerate_download_permissions'], $actions['send_order_details']);
    foreach (array_keys($actions) as $k) {
        if (stripos($k, 'nashenski') !== false || stripos($k, 'invoice') !== false || stripos($k, 'pdf') !== false || stripos($k, 'translit') !== false) {
            unset($actions[$k]);
        }
    }
    $actions['ms_send_order_details']    = 'Изпрати данни и статус на поръчката до клиента (имейл)';
    $actions['ms_send_receipt_pdf']      = 'Издай и изпрати Електронен бон (PDF) до клиента';
    $actions['ms_send_tracking']         = 'Изпрати номер на товарителница до клиента (имейл)';
    $actions['ms_send_pickup_reminder']  = 'Изпрати напомняне: поръчката чака получаване';
    $actions['ms_send_unpaid_reminder']  = 'Изпрати напомняне за неплатена поръчка';
    $actions['ms_mark_in_delivery']      = 'Смени статус -> В процес на доставка + изпрати имейл';
    $actions['ms_mark_ready_pickup']     = 'Смени статус -> Очаква да се вземе + изпрати имейл';
    $actions['ms_mark_completed_email']  = 'Смени статус -> Завършена + изпрати потвърждение и PDF';
    $actions['ms_sync_member_portal']    = 'Обнови статуса в профила на родителя';
    $actions['send_order_details_admin'] = 'Изпрати известие за поръчката до клуба';
    return $actions;
}, 999);

add_action('woocommerce_order_action_send_order_details_admin', function ($order) {
    if ($order && is_object($order)) {
        ms_set_order_admin_notice('success', 'Известието за поръчка #' . $order->get_order_number() . ' беше изпратено до имейла на клуба.');
    }
}, 20);

add_action('woocommerce_order_action_ms_send_order_details', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $ok = ms_send_customer_status_notice($order->get_id(), $order->get_status(), false);
    if ($ok) {
        $order->add_order_note('Изпратен имейл с данни и статус на поръчката до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Данните за поръчка #' . $order->get_order_number() . ' бяха изпратени до ' . $order->get_billing_email() . '.');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете дали клиентът има валиден имейл адрес.');
    }
});

add_action('woocommerce_order_action_ms_send_receipt_pdf', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $pdf = ms_generate_order_receipt_pdf((int) $order->get_id(), true);
    $rno = ms_ensure_receipt_number($order);
    $ok  = ms_send_customer_status_notice($order->get_id(), $order->get_status(), true);
    if ($ok && $pdf !== '') {
        $order->add_order_note('Издаден и изпратен Електронен бон ' . $rno . ' (PDF) до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Електронен бон ' . $rno . ' (PDF) беше генериран и изпратен до ' . $order->get_billing_email() . '.');
    } elseif ($ok) {
        $order->add_order_note('Изпратено потвърждение ' . $rno . ' (без PDF прикачен файл - липсва PDF библиотека на сървъра).');
        ms_set_order_admin_notice('warning', 'Имейлът е изпратен, но PHP PDF библиотеката не беше намерена за прикачен файл (бутонът „Изтегли“ отваря версия за печат/PDF).');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете имейла на клиента.');
    }
});

add_action('woocommerce_order_action_ms_send_tracking', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $info = ms_get_order_shipping_info($order);
    if ($info['waybill'] === '') {
        ms_set_order_admin_notice('error', 'Липсва номер на товарителница! Въведете го в полето „Доставка и товарителница“ и опитайте отново.');
        return;
    }
    $ok = ms_send_customer_status_notice($order->get_id(), 'in-delivery', true);
    if ($ok) {
        $order->add_order_note('Изпратен номер на товарителница (' . $info['waybill'] . ') до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Товарителница №' . $info['waybill'] . ' беше изпратена по имейл до ' . $order->get_billing_email() . '.');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете имейла на клиента.');
    }
});

add_action('woocommerce_order_action_ms_send_pickup_reminder', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $ok = ms_send_customer_status_notice($order->get_id(), 'pickup-reminder', false);
    if ($ok) {
        $order->add_order_note('Изпратено напомняне за получаване до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Напомнянето за получаване беше изпратено до ' . $order->get_billing_email() . '.');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете имейла на клиента.');
    }
});

add_action('woocommerce_order_action_ms_send_unpaid_reminder', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $ok = ms_send_customer_status_notice($order->get_id(), 'unpaid-reminder', false);
    if ($ok) {
        $order->add_order_note('Изпратено напомняне за плащане до ' . $order->get_billing_email() . '.');
        ms_set_order_admin_notice('success', 'Напомнянето за плащане беше изпратено до ' . $order->get_billing_email() . '.');
    } else {
        ms_set_order_admin_notice('error', 'Неуспешно изпращане: проверете имейла на клиента.');
    }
});

add_action('woocommerce_order_action_ms_mark_in_delivery', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $info = ms_get_order_shipping_info($order);
    $note = 'Поръчката е преместена в „В процес на доставка“.' . ($info['waybill'] !== '' ? ' Товарителница: ' . $info['waybill'] : '');
    if ($order->get_status() === 'in-delivery') {
        $ok = ms_send_customer_status_notice($order->get_id(), 'in-delivery', true);
    } else {
        $order->update_status('in-delivery', $note, true);
        $ok = true;
    }
    ms_set_order_admin_notice(
        !$ok ? 'warning' : ($info['waybill'] === '' ? 'warning' : 'success'),
        $info['waybill'] === ''
            ? 'Статусът е сменен на „В процес на доставка“, но все още няма номер на товарителница - попълнете го в полето „Доставка и товарителница“.'
            : 'Статусът е „В процес на доставка“ (Товарителница: ' . $info['waybill'] . ') и клиентът е уведомен по имейл.'
    );
});

add_action('woocommerce_order_action_ms_mark_ready_pickup', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    if ($order->get_status() === 'ready-pickup') {
        ms_send_customer_status_notice($order->get_id(), 'ready-pickup', true);
    } else {
        $order->update_status('ready-pickup', 'Поръчката очаква да бъде взета от клиент.', true);
    }
    ms_set_order_admin_notice('success', 'Статусът е „Очакване да се вземе от клиент“ и клиентът беше уведомен по имейл.');
});

add_action('woocommerce_order_action_ms_mark_completed_email', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    if ($order->get_status() === 'completed') {
        ms_send_customer_status_notice($order->get_id(), 'completed', true);
    } else {
        $order->update_status('completed', 'Поръчката е завършена и клиентът е уведомен.', true);
    }
    ms_set_order_admin_notice('success', 'Поръчката е отбелязана като „Завършена“ и електронният бон беше изпратен по имейл.');
});

add_action('woocommerce_order_action_ms_sync_member_portal', function ($order) {
    if (!$order || !is_object($order)) {
        return;
    }
    $uid = (int) $order->get_customer_id();
    if ($uid <= 0 && $order->get_billing_email()) {
        $u = get_user_by('email', $order->get_billing_email());
        if ($u) {
            $order->set_customer_id($u->ID);
            $uid = (int) $u->ID;
        }
    }
    $order->save();
    $order->add_order_note('Синхронизирано към профила на клиента (Потребител #' . $uid . ', Статус: ' . $order->get_status() . ').');
    ms_set_order_admin_notice('success', 'Данните на поръчка #' . $order->get_order_number() . ' са обновени и свързани с профила на клиента (#' . $uid . ').');
});
