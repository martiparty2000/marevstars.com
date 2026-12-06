import logging

from django.db import IntegrityError
from django.utils import timezone

from .emails import send_monthly_reminder_email
from .models import MonthlyReminderLog, TrainingPayment, UserProfile
from .sheets import sync_members_to_sheet

logger = logging.getLogger(__name__)


def dispatch_monthly_payment_reminders(billing_month=None, only_on_first=False, base_url=''):
    """Send monthly payment reminder emails to unpaid parents for billing_month."""
    today = timezone.localdate()
    month = billing_month or today.strftime('%Y-%m')

    if only_on_first and today.day != 1:
        return {'ran': False, 'reason': 'not_first_of_month', 'month': month, 'sent': 0, 'skipped': 0}

    paid_ids = set(
        TrainingPayment.objects.filter(billing_month=month, status='paid').values_list('user_id', flat=True)
    )
    already_sent_ids = set(
        MonthlyReminderLog.objects.filter(billing_month=month).values_list('user_id', flat=True)
    )
    candidates = (
        UserProfile.objects
        .filter(role='player', is_active=True)
        .exclude(email='')
        .exclude(pk__in=paid_ids | already_sent_ids)
        .order_by('pk')
    )

    sent = 0
    failed = 0
    for member in candidates:
        res = send_monthly_reminder_email(member, month, base_url=base_url)
        if res.get('sent'):
            try:
                MonthlyReminderLog.objects.create(
                    user=member,
                    billing_month=month,
                    method=res.get('method', ''),
                )
                sent += 1
            except IntegrityError:
                pass
        else:
            failed += 1
            logger.warning('Monthly reminder was not delivered for %s (%s).', member.email, res.get('method'))

    if sent or failed:
        print(f'[monthly-reminder] {month}: sent={sent}, failed={failed}.', flush=True)

    # Refresh Google Sheet on the 1st of the month so the sheet advances to the new month automatically
    if only_on_first and today.day == 1 and not already_sent_ids:
        sync_members_to_sheet(month)

    return {
        'ran': True,
        'month': month,
        'sent': sent,
        'failed': failed,
        'already_reminded': len(already_sent_ids),
    }
