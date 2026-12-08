import html
import json
import logging
import re
from email.mime.image import MIMEImage
from pathlib import Path
from urllib import error as urlerror, request as urlrequest

from django.conf import settings
from django.core.mail import EmailMultiAlternatives
from django.templatetags.static import static
from django.utils import timezone

logger = logging.getLogger(__name__)

BG_MONTHS = (
    '', 'Януари', 'Февруари', 'Март', 'Април', 'Май', 'Юни',
    'Юли', 'Август', 'Септември', 'Октомври', 'Ноември', 'Декември',
)


def format_month_bg(billing_month):
    """Return 'Декември 2026 (2026-12)' for '2026-12'."""
    try:
        year_str, month_str = str(billing_month).split('-', 1)
        m = int(month_str)
        if 1 <= m <= 12:
            return f'{BG_MONTHS[m]} {year_str}'
    except (ValueError, IndexError):
        pass
    return str(billing_month)


def resolve_base_url(request=None):
    if request is not None:
        try:
            return request.build_absolute_uri('/').rstrip('/')
        except Exception:
            pass
    return (getattr(settings, 'SITE_BASE_URL', '') or 'https://marevstars-com.onrender.com').rstrip('/')


def club_logo_url(base_url=''):
    fallback_origin = (getattr(settings, 'SITE_BASE_URL', '') or 'https://marevstars-com.onrender.com').rstrip('/')
    origin = (base_url or fallback_origin).rstrip('/')
    if '127.0.0.1' in origin or 'localhost' in origin:
        origin = fallback_origin
    logo_path = static('images/logo.png')
    if logo_path.startswith('http://') or logo_path.startswith('https://'):
        return logo_path
    if not logo_path.startswith('/'):
        logo_path = '/' + logo_path
    return f'{origin}{logo_path}'


def _render_club_email_html(
    *,
    base_url='',
    eyebrow,
    title,
    greeting,
    intro,
    highlight_html='',
    details=None,
    cta_label='',
    cta_url='',
    footer_note='',
):
    logo = html.escape(club_logo_url(base_url))
    details_html = ''
    if details:
        rows_html = ''.join(
            '<tr>'
            f'<td style="padding:11px 16px;border-bottom:1px solid #1b3a57;color:#9bb5cd;font-size:13px;font-weight:600;width:44%;">{html.escape(str(label))}</td>'
            f'<td style="padding:11px 16px;border-bottom:1px solid #1b3a57;color:#ffffff;font-size:14px;font-weight:700;text-align:right;">{html.escape(str(value))}</td>'
            '</tr>'
            for label, value in details
        )
        details_html = (
            '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" '
            'style="margin:18px 0 8px;border:1px solid #234768;border-radius:12px;background:#081a2b;border-collapse:separate;overflow:hidden;">'
            f'{rows_html}'
            '</table>'
        )

    cta_html = ''
    if cta_label and cta_url:
        cta_html = (
            '<div style="margin:24px 0 8px;text-align:center;">'
            f'<a href="{html.escape(cta_url)}" style="display:inline-block;padding:14px 30px;border-radius:10px;'
            'background:linear-gradient(135deg,#2b82df 0%,#14529e 100%);background-color:#1f6fc9;border:1px solid #63b0ff;'
            'color:#ffffff;font-size:15px;font-weight:800;text-decoration:none;letter-spacing:0.3px;">'
            f'{html.escape(cta_label)}'
            '</a></div>'
        )

    return f'''<!DOCTYPE html>
<html lang="bg">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>
<body style="margin:0;padding:0;background:#05101b;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#05101b;padding:30px 12px;">
  <tr>
    <td align="center">
      <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:570px;background:#0c2236;border:1px solid #214362;border-radius:16px;overflow:hidden;border-top:5px solid #e7bd53;box-shadow:0 20px 48px rgba(0,0,0,0.48);">
        <tr>
          <td style="background:linear-gradient(135deg,#081929 0%,#133350 100%);background-color:#081929;padding:24px 28px;border-bottom:1px solid #1e3f5e;">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0">
              <tr>
                <td width="64" valign="middle">
                  <img src="{logo}" width="56" height="56" alt="ФК Марев Старс" style="display:block;width:56px;height:56px;border:0;outline:none;margin:0;">
                </td>
                <td valign="middle" style="padding-left:14px;">
                  <div style="display:inline-block;padding:3px 10px;border-radius:999px;background:rgba(231,189,83,0.14);border:1px solid rgba(231,189,83,0.4);font-size:10px;font-weight:800;letter-spacing:1.8px;text-transform:uppercase;color:#f3cd64;margin:0 0 6px;">{html.escape(eyebrow)}</div>
                  <div style="font-size:22px;font-weight:800;color:#ffffff;margin:0;line-height:1.15;">ФК Марев Старс</div>
                  <div style="font-size:12px;color:#a8c1d8;margin:3px 0 0;">Варна · Детско-юношеска футболна школа</div>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="padding:28px 28px 24px;color:#e8f1f8;">
            <h1 style="margin:0 0 12px;font-size:22px;font-weight:800;color:#ffffff;line-height:1.3;">{html.escape(title)}</h1>
            <p style="margin:0 0 10px;font-size:15px;line-height:1.6;color:#d6e4f0;">{html.escape(greeting)}</p>
            <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#b8cde0;">{html.escape(intro)}</p>
            {highlight_html}
            {details_html}
            {cta_html}
            <p style="margin:20px 0 0;font-size:12.5px;line-height:1.55;color:#8ea9c2;">{html.escape(footer_note)}</p>
            <div style="margin:20px 0 0;padding-top:16px;border-top:1px solid #1d3c59;font-size:14px;line-height:1.6;color:#d6e4f0;">
              С уважение,<br>
              <strong style="color:#f3cd64;">Екипът на ФК Марев Старс · Варна</strong>
            </div>
          </td>
        </tr>
        <tr>
          <td style="padding:18px 26px;background:#081726;border-top:1px solid #1d3c59;text-align:center;font-size:12px;color:#89a5be;line-height:1.6;">
            <strong style="color:#e7bd53;">Футболен клуб „Марев Старс“</strong> · гр. Варна<br>
            СК „Студентска“ · Тел.: 089 917 3417 · support@marevstars.com
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>'''


def _load_club_logo_bytes():
    for candidate in (
        Path(settings.BASE_DIR) / 'team' / 'static' / 'images' / 'logo.png',
        Path(settings.BASE_DIR) / 'staticfiles' / 'images' / 'logo.png',
    ):
        try:
            if candidate.is_file():
                return candidate.read_bytes()
        except OSError:
            continue
    return b''


def send_club_email(recipient_email, subject, text_body, html_body, dev_tag='EMAIL'):
    """Deliver email via Brevo API, then SMTP fallback, else log dev output."""
    recipient_email = (recipient_email or '').strip()
    if not recipient_email:
        return {'sent': False, 'method': 'missing_email'}

    if settings.BREVO_API_KEY:
        payload = json.dumps({
            'sender': {'name': settings.BREVO_SENDER_NAME, 'email': settings.BREVO_SENDER_EMAIL},
            'to': [{'email': recipient_email}],
            'subject': subject,
            'textContent': text_body,
            'htmlContent': html_body,
        }).encode('utf-8')
        try:
            req = urlrequest.Request(
                'https://api.brevo.com/v3/smtp/email',
                data=payload,
                headers={
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'api-key': settings.BREVO_API_KEY,
                    'User-Agent': 'MarevStarsMail/1.0',
                },
                method='POST',
            )
            with urlrequest.urlopen(req, timeout=10) as resp:
                if 200 <= resp.status < 300:
                    return {'sent': True, 'method': 'brevo'}
        except (urlerror.HTTPError, Exception) as exc:
            logger.exception('Brevo %s email failed for %s: %s', dev_tag, recipient_email, exc)

    if settings.EMAIL_HOST_PASSWORD or 'locmem' in (settings.EMAIL_BACKEND or ''):
        try:
            logo_bytes = _load_club_logo_bytes()
            email_html = html_body
            msg = EmailMultiAlternatives(
                subject,
                text_body,
                settings.DEFAULT_FROM_EMAIL,
                [recipient_email],
            )
            if logo_bytes:
                email_html = re.sub(
                    r'src="[^"]*logo[^"]*"',
                    'src="cid:club-logo"',
                    email_html,
                    count=1,
                )
            msg.attach_alternative(email_html, 'text/html')
            if logo_bytes:
                crest = MIMEImage(logo_bytes, _subtype='png')
                crest.add_header('Content-ID', '<club-logo>')
                crest.add_header('Content-Disposition', 'inline', filename='logo.png')
                msg.attach(crest)
            msg.send(fail_silently=False)
            return {'sent': True, 'method': 'smtp'}
        except Exception as exc:
            logger.exception('SMTP %s email failed for %s: %s', dev_tag, recipient_email, exc)

    print(f'[{dev_tag}] Email for {recipient_email}: {subject}', flush=True)
    return {'sent': False, 'method': 'console'}


def send_2fa_email(user, recipient_email, code, purpose='login', base_url=''):
    """Send styled 6-digit 2FA code email with Marev Stars club branding."""
    purpose_copy = {
        'login': (
            'Код за вход — ФК Марев Старс',
            'ДВУСТЕПЕННА ЗАЩИТА',
            'Потвърдете входа си в клубния портал',
            'Използвайте следния 6-цифрен код, за да завършите влизането в профила си:',
        ),
        'change_email': (
            'Код за смяна на имейл — ФК Марев Старс',
            'ЗАЩИТА НА ПРОФИЛА',
            'Потвърдете смяната на имейл адрес',
            'Заявена е смяна на имейл адреса на профила ви. Този код е изпратен на текущия ви имейл за сигурност:',
        ),
        'change_password': (
            'Код за смяна на парола — ФК Марев Старс',
            'ЗАЩИТА НА ПРОФИЛА',
            'Потвърдете смяната на парола',
            'Заявена е смяна на паролата на профила ви. Въведете следния код за потвърждение:',
        ),
        'reset_password': (
            'Код за нова парола — ФК Марев Старс',
            'ВЪЗСТАНОВЯВАНЕ НА ПАРОЛА',
            'Задайте нова парола за профила си',
            'Получихме заявка за забравена парола. Въведете следния 6-цифрен код, за да зададете нова парола:',
        ),
    }
    subject, eyebrow, heading, intro = purpose_copy.get(purpose, purpose_copy['login'])
    display_name = user.full_name or recipient_email

    text_body = (
        f'Здравейте, {display_name},\n\n'
        f'{intro}\n\n'
        f'    {code}\n\n'
        'Кодът е валиден 10 минути. Ако не сте направили тази заявка, незабавно се свържете с клуба на 089 917 3417.\n\n'
        'С уважение,\n'
        'Екипът на ФК Марев Старс · Варна\n'
    )
    highlight_html = (
        '<div style="margin:22px 0;padding:26px 20px;border-radius:14px;'
        'background:linear-gradient(135deg,#071625 0%,#0f2942 100%);background-color:#071625;'
        'border:2px solid #e7bd53;text-align:center;">'
        '<div style="font-size:11px;font-weight:800;letter-spacing:2px;text-transform:uppercase;'
        'color:#9bb5cd;margin-bottom:10px;">КОД ЗА ПОТВЪРЖДЕНИЕ</div>'
        f'<div style="font-size:36px;font-weight:900;letter-spacing:10px;color:#f3cd64;'
        f'font-family:\'Courier New\',Consolas,monospace;line-height:1.1;">{html.escape(code)}</div>'
        '<div style="margin-top:14px;display:inline-block;padding:5px 14px;border-radius:999px;'
        'background:rgba(231,189,83,0.16);border:1px solid rgba(231,189,83,0.38);color:#f3cd64;'
        'font-size:12px;font-weight:700;">Валиден 10 минути</div>'
        '</div>'
    )
    html_body = _render_club_email_html(
        base_url=base_url,
        eyebrow=eyebrow,
        title=heading,
        greeting=f'Здравейте, {display_name},',
        intro=intro,
        highlight_html=highlight_html,
        footer_note='Ако не сте заявили този код, не го споделяйте с никого и се свържете с клуба.',
    )
    res = send_club_email(recipient_email, subject, text_body, html_body, dev_tag='2FA-DEV')
    if not res['sent']:
        print(f'[2FA-DEV] ({purpose}) Verification code for {recipient_email}: {code}', flush=True)
    return res


def send_payment_receipt_email(payment, base_url='', is_test=False):
    """Send stylized payment receipt email to member after successful payment."""
    recipient = (payment.display_payer_email or '').strip()
    if not recipient:
        return {'sent': False, 'method': 'missing_email'}

    payer_name = payment.display_payer_name
    child_name = payment.display_child_name or payer_name
    group_name = payment.display_group
    origin = resolve_base_url() if not base_url else base_url.rstrip('/')
    month_label = format_month_bg(payment.billing_month)
    paid_dt = timezone.localtime(payment.paid_at or timezone.now()).strftime('%d.%m.%Y · %H:%M')
    status_text = 'Платено (тестов режим)' if is_test or payment.provider_ref == 'TEST-PREVIEW' else 'Платено (myPOS)'
    receipt_url = f'{origin}/checkout/{payment.order_id}/receipt/'
    subject = f'Разписка за плащане {payment.order_id} — ФК Марев Старс'

    text_body = (
        f'Здравейте, {payer_name},\n\n'
        f'Плащането за месечна такса ({month_label}) към ФК Марев Старс беше успешно отчетено.\n\n'
        f'Поръчка: {payment.order_id}\n'
        f'Дете: {child_name}\n'
        f'Месец: {month_label} ({payment.billing_month})\n'
        f'Сума: {payment.amount_eur:.2f} €\n'
        f'Статус: {status_text}\n'
        f'Дата: {paid_dt}\n\n'
        f'Разписка: {receipt_url}\n\n'
        'С уважение,\n'
        'Екипът на ФК Марев Старс · Варна\n'
    )

    highlight_html = (
        '<div style="margin:18px 0 20px;padding:22px 20px;border-radius:12px;'
        'background:linear-gradient(135deg,#133d2c 0%,#0b281d 100%);background-color:#103526;'
        'border:1px solid #3fa370;text-align:center;">'
        '<div style="display:inline-block;padding:4px 12px;border-radius:999px;background:rgba(46,196,120,0.18);'
        'border:1px solid rgba(114,235,172,0.45);font-size:11px;font-weight:800;letter-spacing:1.6px;'
        'text-transform:uppercase;color:#8cf2be;margin-bottom:10px;">✓ УСПЕШНО ПЛАЩАНЕ</div>'
        f'<div style="font-size:36px;font-weight:900;color:#f3cd64;line-height:1.05;margin:2px 0 6px;">{payment.amount_eur:.2f} €</div>'
        f'<div style="font-size:13px;color:#c9f5de;font-weight:600;">{html.escape(status_text)} · {html.escape(month_label)}</div>'
        '</div>'
        '<div style="border-top:2px dashed #244a6b;margin:4px 0 18px;"></div>'
    )

    details = [
        ('Номер на поръчка', payment.order_id),
        ('Дете / Играч', child_name),
        ('Родител', payer_name),
        ('Месец', f'{month_label} ({payment.billing_month})'),
        ('Сума', f'{payment.amount_eur:.2f} €'),
        ('Дата на плащане', paid_dt),
    ]
    if getattr(payment, 'promo_code', '') and getattr(payment, 'discount_eur', 0):
        details.insert(-2, ('Промо код', f'{payment.promo_code} (-{payment.discount_eur:.2f} €)'))
    if group_name:
        details.insert(3, ('Група', f'{group_name} г.'))

    html_body = _render_club_email_html(
        base_url=origin,
        eyebrow='РАЗПИСКА ЗА ПЛАЩАНЕ',
        title='Благодарим ви! Таксата е платена',
        greeting=f'Здравейте, {payer_name},',
        intro=f'Получихме плащането ви за месечната тренировъчна такса за {month_label}.',
        highlight_html=highlight_html,
        details=details,
        cta_label='Отвори разписката →',
        cta_url=receipt_url,
        footer_note='Запазете този имейл като електронна разписка за извършеното плащане.',
    )
    return send_club_email(recipient, subject, text_body, html_body, dev_tag='RECEIPT-DEV')


def send_monthly_reminder_email(user, billing_month, base_url=''):
    """Send 1st-of-month payment reminder email to parent with unpaid monthly fee."""
    recipient = (user.email or '').strip()
    if not recipient:
        return {'sent': False, 'method': 'missing_email'}

    origin = resolve_base_url() if not base_url else base_url.rstrip('/')
    month_label = format_month_bg(billing_month)
    fee = str(settings.MONTHLY_FEE_EUR)
    subject = f'Напомняне за месечна такса ({month_label}) — ФК Марев Старс'

    text_body = (
        f'Здравейте, {user.full_name},\n\n'
        f'Напомняме ви, че започна новият месец ({month_label}) и месечната тренировъчна такса '
        f'за {user.child_full_name or user.full_name} е {fee} €.\n\n'
        f'Можете да платите удобно онлайн с карта в клубния портал:\n'
        f'{origin}/login/?next=/account/\n\n'
        'При въпроси се свържете с нас на 089 917 3417.\n\n'
        'С уважение,\n'
        'Екипът на ФК Марев Старс · Варна\n'
    )

    highlight_html = (
        '<div style="margin:18px 0 20px;padding:22px 20px;border-radius:14px;'
        'background:linear-gradient(135deg,#071625 0%,#102b44 100%);background-color:#08192a;'
        'border:2px solid #e7bd53;text-align:center;">'
        f'<div style="display:inline-block;padding:4px 12px;border-radius:999px;background:rgba(231,189,83,0.14);'
        f'border:1px solid rgba(231,189,83,0.4);font-size:11px;font-weight:800;letter-spacing:1.6px;'
        f'text-transform:uppercase;color:#f3cd64;margin-bottom:8px;">МЕСЕЧНА ТАКСА · {html.escape(month_label.upper())}</div>'
        f'<div style="font-size:36px;font-weight:900;color:#ffffff;line-height:1.05;margin:4px 0 6px;">{html.escape(fee)} €</div>'
        '<div style="font-size:13px;color:#b8cbe0;">Срок: началото на месеца</div>'
        '</div>'
        '<div style="border-top:2px dashed #244a6b;margin:4px 0 18px;"></div>'
    )
    details = [
        ('Дете / Играч', user.child_full_name or user.full_name),
        ('Родител', user.full_name),
        ('Период', f'{month_label} ({billing_month})'),
        ('Дължима сума', f'{fee} €'),
    ]
    if user.training_group:
        details.insert(2, ('Група', f'{user.training_group} г.'))

    html_body = _render_club_email_html(
        base_url=origin,
        eyebrow='МЕСЕЧНО НАПОМНЯНЕ',
        title=f'Месечна такса за {month_label}',
        greeting=f'Здравейте, {user.full_name},',
        intro='Напомняме ви за месечната тренировъчна такса в детско-юношеската школа на ФК Марев Старс.',
        highlight_html=highlight_html,
        details=details,
        cta_label=f'Плати {fee} € онлайн →',
        cta_url=f'{origin}/login/?next=/account/',
        footer_note='Ако вече сте заплатили за този месец, можете да игнорирате това съобщение.',
    )
    return send_club_email(recipient, subject, text_body, html_body, dev_tag='REMINDER-DEV')
