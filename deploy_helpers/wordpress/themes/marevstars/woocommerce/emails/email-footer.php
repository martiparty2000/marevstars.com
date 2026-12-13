<?php
/**
 * Custom Marev Stars FC Email Footer:
 * Clean single-card footer inside the white container.
 */
if (!defined('ABSPATH')) {
    exit;
}
$en = (function_exists('marevstars_lang') && marevstars_lang() === 'en');
?>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 32px;background-color:#f8fafc;border-top:1px solid #eef2f6;font-size:12px;line-height:1.55;color:#64748b;">
                        <div style="color:#475569;font-weight:600;">
                            <?php echo $en ? 'Marev Stars FC · Varna, Bulgaria' : 'ФК Марев Старс · Варна'; ?>
                        </div>
                        <div style="margin-top:3px;">
                            <a href="mailto:support@marevstars.com" style="color:#144d7e;font-weight:700;text-decoration:none;">support@marevstars.com</a>
                            &nbsp;·&nbsp;
                            <a href="tel:+359899173417" style="color:#475569;text-decoration:none;">089 917 3417</a>
                            &nbsp;·&nbsp;
                            <a href="https://marevstars.com" style="color:#475569;text-decoration:none;">marevstars.com</a>
                        </div>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
