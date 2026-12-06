from django.core.management.base import BaseCommand

from team.reminders import dispatch_monthly_payment_reminders


class Command(BaseCommand):
    help = 'Send monthly payment reminder emails to parents who have not paid the current month fee.'

    def add_arguments(self, parser):
        parser.add_argument('--month', type=str, default='', help='Target billing month (YYYY-MM). Defaults to current month.')
        parser.add_argument('--only-on-first', action='store_true', help='Only send when local day of month is 01.')

    def handle(self, *args, **options):
        month = (options.get('month') or '').strip() or None
        only_on_first = bool(options.get('only_on_first'))
        result = dispatch_monthly_payment_reminders(billing_month=month, only_on_first=only_on_first)
        if not result.get('ran'):
            self.stdout.write(f"Skipped ({result.get('reason')}) for {result.get('month')}.")
            return
        self.stdout.write(
            self.style.SUCCESS(
                f"Monthly reminders ({result['month']}): sent={result['sent']}, failed={result['failed']}, already_reminded={result['already_reminded']}."
            )
        )
