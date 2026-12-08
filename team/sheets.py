import json
import logging
from pathlib import Path
from urllib import error as urlerror, request as urlrequest

from django.conf import settings
from django.utils import timezone

from .emails import format_month_bg, resolve_base_url
from .models import TrainingPayment, UserProfile

logger = logging.getLogger(__name__)

SHEET_HEADERS = [
    'Дете',
    'Родител',
    'Телефон',
    'Имейл',
    'Група',
    'За плащане (€)',
    'Статус',
    'Месец',
    'Дата на плащане',
    'Поръчка',
    'Разписка',
]


def build_sheet_rows(billing_month=None, base_url=''):
    """Build spreadsheet rows and monthly accounting summary for Google Sheets."""
    from decimal import Decimal

    month = billing_month or timezone.localdate().strftime('%Y-%m')
    month_label = format_month_bg(month)
    origin = (base_url or resolve_base_url()).rstrip('/')
    fee_decimal = Decimal(str(settings.MONTHLY_FEE_EUR)).quantize(Decimal('0.01'))
    fee = f'{fee_decimal:.2f}'
    members = UserProfile.objects.filter(role='player').order_by('child_full_name', 'full_name')

    payments_by_user = {}
    for payment in TrainingPayment.objects.filter(billing_month=month, status='paid').order_by('-paid_at', '-created_at'):
        payments_by_user.setdefault(payment.user_id, payment)

    rows = []
    paid_count = 0
    unpaid_count = 0
    collected_eur = Decimal('0.00')
    remaining_eur = Decimal('0.00')

    for member in members:
        paid_order = payments_by_user.get(member.pk)
        is_paid = paid_order is not None
        if is_paid:
            paid_count += 1
            collected_eur += paid_order.amount_eur
        else:
            unpaid_count += 1
            remaining_eur += fee_decimal
        receipt_url = f'{origin}/checkout/{paid_order.order_id}/receipt/' if is_paid else ''
        rows.append([
            member.child_full_name or member.full_name,
            member.full_name,
            member.phone or '-',
            member.email or '',
            member.training_group or '-',
            '0.00' if is_paid else fee,
            'Платено' if is_paid else 'Неплатено',
            month_label,
            timezone.localtime(paid_order.paid_at).strftime('%d.%m.%Y %H:%M') if is_paid and paid_order.paid_at else '',
            paid_order.order_id if is_paid else '',
            receipt_url,
        ])

    summary = [
        ['Финансов отчет', month_label],
        ['Записани', len(rows)],
        ['Платили', paid_count],
        ['Неплатили', unpaid_count],
        ['Събрана сума (€)', f'{collected_eur:.2f}'],
        ['Остават за събиране (€)', f'{remaining_eur:.2f}'],
    ]
    return month, rows, summary


def google_sheets_configured():
    if settings.GOOGLE_SHEETS_WEBHOOK_URL.strip():
        return True
    if settings.GOOGLE_SERVICE_ACCOUNT_JSON.strip():
        return True
    if (Path(settings.BASE_DIR) / 'google_secret.json').exists():
        return True
    return False


def _load_service_account_creds():
    raw = settings.GOOGLE_SERVICE_ACCOUNT_JSON.strip()
    if raw:
        if raw.startswith('{'):
            return json.loads(raw)
        path = Path(raw)
        if path.exists():
            return json.loads(path.read_text(encoding='utf-8'))
    local_file = Path(settings.BASE_DIR) / 'google_secret.json'
    if local_file.exists():
        return json.loads(local_file.read_text(encoding='utf-8'))
    return None


def sync_members_to_sheet(billing_month=None):
    """Sync kids, parents, amount due, status, and monthly accounting summary to Google Sheets."""
    month, rows, summary = build_sheet_rows(billing_month)
    sheet_id = settings.GOOGLE_SHEET_ID.strip()
    if not sheet_id:
        return {'synced': False, 'reason': 'Липсва GOOGLE_SHEET_ID.'}

    # Option 1: Direct gspread + Service Account
    creds_dict = _load_service_account_creds()
    if creds_dict:
        try:
            import gspread
            from google.oauth2.service_account import Credentials

            scopes = ['https://www.googleapis.com/auth/spreadsheets']
            creds = Credentials.from_service_account_info(creds_dict, scopes=scopes)
            client = gspread.authorize(creds)
            spreadsheet = client.open_by_key(sheet_id)
            worksheet = spreadsheet.worksheet(settings.GOOGLE_SHEET_TAB) if settings.GOOGLE_SHEET_TAB else spreadsheet.sheet1
            worksheet.clear()
            worksheet.update([SHEET_HEADERS] + rows, range_name='A1', value_input_option='USER_ENTERED')
            worksheet.update(summary, range_name='M1', value_input_option='USER_ENTERED')
            return {'synced': True, 'method': 'gspread', 'rows': len(rows), 'month': month}
        except Exception as exc:
            logger.exception('Google Sheets gspread sync failed: %s', exc)
            return {'synced': False, 'reason': f'Грешка при gspread: {exc}'}

    # Option 2: Google Apps Script Web App attached to the Sheet
    webhook_url = settings.GOOGLE_SHEETS_WEBHOOK_URL.strip()
    if webhook_url:
        payload = json.dumps({
            'secret': settings.GOOGLE_SHEETS_WEBHOOK_SECRET,
            'sheet_id': sheet_id,
            'tab': settings.GOOGLE_SHEET_TAB,
            'month': month,
            'headers': SHEET_HEADERS,
            'rows': rows,
            'summary': summary,
        }).encode('utf-8')
        try:
            req = urlrequest.Request(
                webhook_url,
                data=payload,
                headers={'Content-Type': 'application/json', 'Accept': 'application/json'},
                method='POST',
            )
            with urlrequest.urlopen(req, timeout=12) as resp:
                body = json.loads(resp.read().decode('utf-8', errors='replace') or '{}')
                if 200 <= resp.status < 300 and body.get('ok'):
                    return {'synced': True, 'method': 'apps_script', 'rows': len(rows), 'month': month}
                return {'synced': False, 'reason': body.get('error') or f'Apps Script HTTP {resp.status}'}
        except urlerror.HTTPError as exc:
            logger.exception('Google Sheets Apps Script sync HTTP error: %s', exc)
            if exc.code == 401:
                return {
                    'synced': False,
                    'reason': (
                        'Грешка 401 от Google Apps Script: в настройките на Web App '
                        '(Deploy → Manage deployments → Edit) изберете „Who has access: Anyone“ (Всеки), '
                        'а не „Само аз“ или „Всеки с профил в Google“.'
                    ),
                }
            return {'synced': False, 'reason': f'Грешка при Apps Script: HTTP {exc.code}'}
        except Exception as exc:
            logger.exception('Google Sheets Apps Script sync failed: %s', exc)
            return {'synced': False, 'reason': f'Грешка при Apps Script: {exc}'}

    return {
        'synced': False,
        'reason': 'Не е настроен достъп до Google Sheet (GOOGLE_SERVICE_ACCOUNT_JSON или GOOGLE_SHEETS_WEBHOOK_URL).',
    }


def sync_members_to_sheet_async(billing_month=None):
    """Fire-and-forget Google Sheet sync so user requests return immediately without waiting on Apps Script."""
    if not google_sheets_configured():
        return
    import threading
    from django.db import connections

    def _runner():
        try:
            sync_members_to_sheet(billing_month=billing_month)
        except Exception as exc:
            logger.exception('Background Google Sheets sync failed: %s', exc)
        finally:
            connections.close_all()

    threading.Thread(target=_runner, daemon=True).start()
