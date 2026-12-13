<?php
/**
 * Custom Marev Stars FC Email Header:
 * Single crisp white card on soft gray backdrop with slim navy top accent (no bulky dark banner).
 */
if (!defined('ABSPATH')) {
    exit;
}
$en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=<?php bloginfo('charset'); ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title><?php echo esc_html(get_bloginfo('name', 'display')); ?></title>
</head>
<body leftmargin="0" marginwidth="0" topmargin="0" marginheight="0" offset="0" style="margin:0;padding:0;background-color:#f3f5f8;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;">
<table border="0" cellpadding="0" cellspacing="0" width="100%" style="background-color:#f3f5f8;padding:28px 14px;">
    <tr>
        <td align="center" valign="top">
            <table border="0" cellpadding="0" cellspacing="0" width="100%" style="max-width:560px;background-color:#ffffff;border:1px solid #dfe6ee;border-top:4px solid #0b2033;border-radius:10px;overflow:hidden;">
                <tr>
                    <td style="padding:26px 32px 18px;border-bottom:1px solid #eef2f6;background-color:#ffffff;">
                        <div style="font-size:11px;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:#144d7e;margin:0 0 8px;">
                            <?php echo $en ? 'MAREV STARS FC · VARNA' : 'ФК МАРЕВ СТАРС · ВАРНА'; ?>
                        </div>
                        <h1 style="margin:0;font-size:21px;line-height:1.3;font-weight:700;color:#0f172a;letter-spacing:-.01em;">
                            <?php echo wp_kses_post($email_heading); ?>
                        </h1>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px 32px 26px;background-color:#ffffff;color:#1e293b;font-size:15px;line-height:1.6;">
